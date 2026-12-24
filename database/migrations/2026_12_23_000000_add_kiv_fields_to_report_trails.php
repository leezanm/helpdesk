<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak KIV pada setiap trail.
 *
 * Sebelum ini sebab dan tarikh KIV hanya disimpan pada `reports`
 * (kiv_reason, kiv_start_at, kiv_end_at), yang ditulis ganti setiap kali
 * aduan di-KIV semula. Akibatnya sebab KIV yang lebih awal hilang.
 *
 * Kini trail "KIV Mula" (7) menyimpan sebab + tarikh mula, dan trail
 * "KIV Tamat" (8) menyimpan tarikh tamat. Lajur pada `reports` kekal sebagai
 * KIV semasa.
 *
 * Isi semula data sedia ada: hanya nilai TERKINI yang masih wujud pada
 * `reports`, jadi ia disalin ke trail 7/8 terkini setiap aduan. Sebab untuk
 * KIV yang lebih awal memang sudah ditulis ganti dan tidak dapat dipulihkan.
 */
return new class extends Migration
{
    private const TRAIL_KIV_MULA = 7;

    private const TRAIL_KIV_TAMAT = 8;

    public function up(): void
    {
        Schema::table('report_trails', function (Blueprint $table) {
            if (! Schema::hasColumn('report_trails', 'kiv_reason')) {
                $table->text('kiv_reason')->nullable()->after('kenapa_lanjut');
            }
            if (! Schema::hasColumn('report_trails', 'kiv_date')) {
                $table->timestamp('kiv_date')->nullable()->after('kiv_reason');
            }
        });

        // Dikumpul dalam satu kurungan: chunkById() menambah "id > ?" dan
        // orWhere tanpa kurungan akan memecahkan syarat itu.
        DB::table('reports')
            ->where(fn ($q) => $q->whereNotNull('kiv_start_at')
                ->orWhereNotNull('kiv_reason')
                ->orWhereNotNull('kiv_end_at'))
            ->select('id', 'kiv_start_at', 'kiv_end_at', 'kiv_reason')
            ->orderBy('id')
            ->chunkById(500, function ($reports) {
                foreach ($reports as $report) {
                    $this->fillLatest($report->id, self::TRAIL_KIV_MULA, [
                        'kiv_reason' => $report->kiv_reason,
                        'kiv_date' => $report->kiv_start_at,
                    ]);
                    $this->fillLatest($report->id, self::TRAIL_KIV_TAMAT, [
                        'kiv_date' => $report->kiv_end_at,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('report_trails', function (Blueprint $table) {
            $table->dropColumn(['kiv_reason', 'kiv_date']);
        });
    }

    /** Isi trail terkini bagi status tersebut, tanpa menulis ganti nilai sedia ada. */
    private function fillLatest(int $reportId, int $statusId, array $values): void
    {
        $trailId = DB::table('report_trails')
            ->where('report_id', $reportId)
            ->where('status_id', $statusId)
            ->max('id');

        if ($trailId === null) {
            return;
        }

        foreach ($values as $column => $value) {
            if ($value === null) {
                continue;
            }

            DB::table('report_trails')
                ->where('id', $trailId)
                ->whereNull($column)
                ->update([$column => $value]);
        }
    }
};
