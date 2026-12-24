<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Durasi aduan: hari bekerja dari tarikh hantar hingga selesai (atau sekarang),
 * tolak SEMUA tempoh KIV, dikepit pada minimum 0.
 *
 * Tempoh KIV diambil daripada trail, bukan daripada reports.kiv_*, kerana
 * lajur pada reports hanya menyimpan KIV terkini dan ditulis ganti setiap kali
 * aduan di-KIV semula:
 *
 *   setiap trail "KIV Mula" (7):
 *     mula  = trail.kiv_date, atau trail.created_at (trail lama tanpa kiv_date)
 *     tamat = trail "KIV Tamat" (8) pertama selepasnya: kiv_date atau created_at;
 *             jika tiada (masih KIV) = sekarang
 *
 * Aduan lama yang tiada langsung trail 7 tetapi ada reports.kiv_start_at
 * menggunakan lajur reports seperti dahulu.
 *
 * Dua pelaksanaan yang mesti memberi nombor sama: expression() (SQL, untuk
 * menapis/menyusun dengan pagination yang betul) dan days() (PHP, untuk
 * helper getDuration()).
 *
 * "Hari bekerja" mengikut Carbon::diffInDaysFiltered(): titik start, start+1
 * hari, ... selagi < end (hujung dikecualikan), dikira jika bukan Sabtu/Ahad.
 * Bilangan titik = ceil(saat / 86400). Apabila end < start, Carbon (tanpa
 * $absolute) memulangkan nilai negatif, dan itu juga direplikasi.
 *
 * "Sekarang" diikat daripada PHP (zon waktu aplikasi), bukan NOW() pangkalan
 * data, kerana tarikh disimpan dalam waktu tempatan aplikasi.
 */
final class ReportDuration
{
    /** Kumpulan filter, sama dengan ambang warna badge getDuration(). */
    public const BUCKETS = [
        'cepat' => ['label' => '≤ 3 hari', 'min' => null, 'max' => 3],
        'sederhana' => ['label' => '4 – 5 hari', 'min' => 4, 'max' => 5],
        'lewat' => ['label' => '> 5 hari', 'min' => 6, 'max' => null],
    ];

    /** Kelas badge mengikut nilai, sama dengan getDuration(). */
    public static function badgeClass(int $days): string
    {
        return match (true) {
            $days <= 3 => 'badge bg-success',
            $days <= 5 => 'badge bg-warning',
            default => 'badge bg-danger',
        };
    }

    public const TRAIL_KIV_MULA = 7;

    public const TRAIL_KIV_TAMAT = 8;

    /** Ungkapan SQL durasi (integer, >= 0) bagi jadual `reports`. */
    public static function expression(string $table = 'reports', string $trails = 'report_trails'): string
    {
        $now = self::quotedNow();

        $submitted = "{$table}.submitted_at";
        $end = "COALESCE({$table}.completed_at, {$now})";

        $main = self::signedWeekdays($submitted, $end);
        $kiv = self::kivExpression($table, $trails, $now);

        return "(CASE WHEN {$submitted} IS NULL THEN 0 ELSE "
            ."(CASE WHEN ({$main} - {$kiv}) < 0 THEN 0 ELSE ({$main} - {$kiv}) END) END)";
    }

    /** Jumlah hari bekerja dalam semua tempoh KIV satu aduan. */
    private static function kivExpression(string $table, string $trails, string $now): string
    {
        $mula = self::TRAIL_KIV_MULA;
        $tamat = self::TRAIL_KIV_TAMAT;

        // Tempoh daripada trail: satu baris setiap KIV Mula.
        $periods = "SELECT kt.report_id AS report_id, COALESCE(kt.kiv_date, kt.created_at) AS ps, "
            ."COALESCE((SELECT COALESCE(ke.kiv_date, ke.created_at) FROM {$trails} ke "
            ."WHERE ke.report_id = kt.report_id AND ke.status_id = {$tamat} AND ke.id > kt.id "
            ."ORDER BY ke.id LIMIT 1), {$now}) AS pe "
            ."FROM {$trails} kt WHERE kt.status_id = {$mula}";

        $fromTrails = '(SELECT COALESCE(SUM('.self::signedWeekdays('kp.ps', 'kp.pe').'), 0) '
            ."FROM ({$periods}) kp WHERE kp.report_id = {$table}.id)";

        // Aduan lama tanpa trail KIV Mula: guna lajur reports seperti dahulu.
        $legacy = "(CASE WHEN {$table}.kiv_start_at IS NULL THEN 0 ELSE "
            .self::signedWeekdays("{$table}.kiv_start_at", "COALESCE({$table}.kiv_end_at, {$now})").' END)';

        return "(CASE WHEN EXISTS (SELECT 1 FROM {$trails} kx WHERE kx.report_id = {$table}.id "
            ."AND kx.status_id = {$mula}) THEN {$fromTrails} ELSE {$legacy} END)";
    }

    /**
     * Durasi dalam PHP, setara dengan expression().
     *
     * $report: model Report atau baris DB (submitted_at, completed_at,
     * kiv_start_at, kiv_end_at, id). $kivTrails: trail berstatus 7/8 aduan
     * tersebut; jika null ia dibaca daripada $trailsTable.
     */
    public static function days(object $report, ?iterable $kivTrails = null, string $trailsTable = 'report_trails'): ?int
    {
        if (blank($report->submitted_at)) {
            return null;
        }

        $now = now();
        $end = $report->completed_at ? Carbon::parse($report->completed_at) : $now;
        $diff = self::carbonWeekdays(Carbon::parse($report->submitted_at), $end);

        $kivTrails = collect($kivTrails ?? DB::table($trailsTable)
            ->where('report_id', $report->id)
            ->whereIn('status_id', [self::TRAIL_KIV_MULA, self::TRAIL_KIV_TAMAT])
            ->orderBy('id')
            ->get())->sortBy('id')->values();

        $kiv = 0;
        $starts = $kivTrails->where('status_id', self::TRAIL_KIV_MULA);

        if ($starts->isNotEmpty()) {
            foreach ($starts as $start) {
                $close = $kivTrails->first(fn ($t) => (int) $t->status_id === self::TRAIL_KIV_TAMAT && $t->id > $start->id);
                $kiv += self::carbonWeekdays(
                    Carbon::parse($start->kiv_date ?? $start->created_at),
                    $close ? Carbon::parse($close->kiv_date ?? $close->created_at) : $now
                );
            }
        } elseif ($report->kiv_start_at) {
            $kiv = self::carbonWeekdays(
                Carbon::parse($report->kiv_start_at),
                $report->kiv_end_at ? Carbon::parse($report->kiv_end_at) : $now
            );
        }

        return max(0, $diff - $kiv);
    }

    /** Hari bekerja bertanda, sama seperti getDuration() asal. */
    private static function carbonWeekdays(Carbon $from, Carbon $to): int
    {
        return (int) $from->diffInDaysFiltered(fn (Carbon $d) => ! $d->isWeekend(), $to);
    }

    /** Syarat WHERE untuk satu kumpulan, atau null jika kunci tidak dikenali. */
    public static function bucketCondition(string $bucket, string $table = 'reports'): ?string
    {
        $def = self::BUCKETS[$bucket] ?? null;

        if ($def === null) {
            return null;
        }

        $expr = self::expression($table);
        $parts = [];

        if ($def['min'] !== null) {
            $parts[] = "{$expr} >= ".(int) $def['min'];
        }
        if ($def['max'] !== null) {
            $parts[] = "{$expr} <= ".(int) $def['max'];
        }

        return implode(' AND ', $parts);
    }

    /** Hari bekerja dari $start ke $end, negatif jika $end < $start (seperti Carbon). */
    private static function signedWeekdays(string $start, string $end): string
    {
        return "(CASE WHEN {$end} < {$start} THEN -".self::weekdays($end, $start)
            .' ELSE '.self::weekdays($start, $end).' END)';
    }

    /**
     * Hari bekerja bagi N hari berturut-turut bermula pada hari $start, dengan
     * N = ceil(saat($start -> $end) / 86400). Andaian: $end >= $start.
     *
     * Minggu penuh memberi 5 hari setiap satu; baki r (0..6) hari bermula pada
     * hari minggu w (Isnin = 0) memberi max(0, min(w + r, 5) - w) hari sebelum
     * hujung minggu, ditambah max(0, w + r - 7) hari selepas balik ke Isnin.
     */
    private static function weekdays(string $start, string $end): string
    {
        $n = self::dayCount($start, $end);
        $w = self::weekdayIndex($start);
        $r = "({$n} % 7)";

        $div = self::isSqlite() ? '/' : 'DIV';
        $fullWeeks = "(({$n} - {$r}) {$div} 7) * 5";
        $beforeWeekend = "(CASE WHEN (CASE WHEN ({$w} + {$r}) < 5 THEN ({$w} + {$r}) ELSE 5 END) - {$w} > 0 "
            ."THEN (CASE WHEN ({$w} + {$r}) < 5 THEN ({$w} + {$r}) ELSE 5 END) - {$w} ELSE 0 END)";
        $afterWrap = "(CASE WHEN ({$w} + {$r} - 7) > 0 THEN ({$w} + {$r} - 7) ELSE 0 END)";

        return "({$fullWeeks} + {$beforeWeekend} + {$afterWrap})";
    }

    /** ceil(saat / 86400) sebagai integer, 0 jika tiada beza. */
    private static function dayCount(string $start, string $end): string
    {
        if (self::isSqlite()) {
            $secs = "(CAST(strftime('%s', {$end}) AS INTEGER) - CAST(strftime('%s', {$start}) AS INTEGER))";

            return "(({$secs} + 86399) / 86400)";
        }

        return "((TIMESTAMPDIFF(SECOND, {$start}, {$end}) + 86399) DIV 86400)";
    }

    /** Hari dalam minggu, Isnin = 0 .. Ahad = 6. */
    private static function weekdayIndex(string $date): string
    {
        return self::isSqlite()
            ? "((CAST(strftime('%w', {$date}) AS INTEGER) + 6) % 7)"
            : "WEEKDAY({$date})";
    }

    private static function quotedNow(): string
    {
        // Dijana oleh aplikasi sendiri dalam format tetap, bukan input pengguna.
        return "'".now()->format('Y-m-d H:i:s')."'";
    }

    private static function isSqlite(): bool
    {
        return DB::connection()->getDriverName() === 'sqlite';
    }
}
