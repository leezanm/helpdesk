<?php

namespace App\Actions\Reports;

use App\Models\Report;
use App\Models\ReportTrail;
use App\Models\User;
use App\Notifications\ReportAssignedNotification;
use App\Notifications\ReportKivEndedNotification;
use App\Notifications\ReportKivStartedNotification;
use App\Notifications\ReportOfficerOutcomeNotification;
use App\Support\NotificationEvents;
use App\Support\NotificationRecipients;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

/**
 * Admin task transition on a report (aduan). Extracted from
 * ReportController::adminTask. Handles the four "tindakan":
 *   1 = Majukan Kepada (assign to a technical officer)  -> status 4, trail 4
 *   2 = Penugasan Semula (reassign)                     -> status 4, trail 6
 *   3 = KIV                                             -> status 6, trail 7
 *   4 = Tamat KIV (end KIV)                             -> status 4, trail 8
 *
 * @param array{tindakan:int,assigned_to_id?:int,peranan?:string,reassignment_remark?:string,kiv_start_at?:string,kiv_reason?:string,kiv_end_at?:string} $data
 */
class TransitionReportStatus
{
    use NotifiesReport;

    public function handle(Report $report, array $data): Report
    {
        $tindakan = (int) $data['tindakan'];
        $user = isset($data['assigned_to_id']) ? User::find($data['assigned_to_id']) : null;
        $role = isset($data['peranan']) ? Role::where('name', $data['peranan'])->first() : null;

        // Salinan trail terakhir hanya untuk membawa penugasan (assigned_to_*).
        // Catatan milik trail itu sendiri dikecualikan supaya ia tidak muncul
        // semula pada entri kronologi yang baharu.
        $trail = $report->currentTrail->replicate([
            'technical_remark', 'reassignment_remark',
            'punca_masalah', 'langkah_tindakan', 'catatan_teknikal', 'kenapa_lanjut',
            'kiv_reason', 'kiv_date',
        ]);

        switch ($tindakan) {
            case 1:
                $report->report_status_id = 4;
                $trailStatusId = 4;
                $trail->assigned_to_id = $data['assigned_to_id'];
                $trail->assigned_to_role_id = $role?->id;
                $message = 'Aduan telah dihantar kepada <a class="userProfile" data-userId="'.$user->id.'" role="button">'.$user->name.' ('.$role->desc.')</a> untuk disemak';
                break;
            case 2:
                $report->report_status_id = 4;
                $trailStatusId = 6;
                $trail->assigned_to_id = $data['assigned_to_id'];
                $trail->assigned_to_role_id = $role?->id;
                $message = 'Aduan telah ditugaskan semula kepada <a class="userProfile" data-userId="'.$user->id.'" role="button">'.$user->name.' ('.$role->desc.')</a> untuk disemak
                            <br> <b>Sebab Penugasan</b> <br>
                            '.e($data['reassignment_remark'] ?? '');
                break;
            case 3:
                $report->report_status_id = 6;
                $report->kiv_start_at = $data['kiv_start_at'];
                $report->kiv_reason = $data['kiv_reason'] ?? null;
                // KIV baharu belum tamat: jangan bawa tarikh tamat KIV sebelumnya.
                $report->kiv_end_at = null;
                $trailStatusId = 7;
                $message = 'Aduan telah di KIV bermula pada <b>'.convertDateFormat($data['kiv_start_at'], 'LL').'</b>';
                // Setiap KIV direkod pada trailnya sendiri. Lajur pada reports
                // hanya KIV semasa dan ditulis ganti pada KIV seterusnya.
                $trail->kiv_reason = filled($data['kiv_reason'] ?? null) ? $data['kiv_reason'] : null;
                $trail->kiv_date = $data['kiv_start_at'];
                break;
            case 4:
                $report->report_status_id = 4;
                $report->kiv_end_at = $data['kiv_end_at'];
                $trail->kiv_date = $data['kiv_end_at'];
                $trailStatusId = 8;
                $message = 'KIV berakhir pada <b>'.convertDateFormat($data['kiv_end_at'], 'LL').'</b>';
                break;
            default:
                return $report;
        }

        $trail->message = $message;
        $trail->updated_by_id = Auth::id();
        $trail->reassignment_remark = $data['reassignment_remark'] ?? null;
        $trail->status_id = $trailStatusId;

        $report->save();
        $report->trails()->save($trail);

        // Recipients are configurable per event (superadmin). The default for
        // "aduan_ditugaskan" is the assigned officer.
        if (in_array($tindakan, [1, 2], true)) {
            $this->notifyGroup(
                NotificationRecipients::for(NotificationEvents::ADUAN_DITUGASKAN, $report),
                new ReportAssignedNotification($report)
            );
        }

        // KIV previously wrote a trail row and nothing else: a complainant whose
        // aduan was put on hold was never told, nor told when it resumed.
        if ($tindakan === 3) {
            $this->notifyGroup(
                NotificationRecipients::for(NotificationEvents::ADUAN_KIV_MULA, $report),
                new ReportKivStartedNotification($report)
            );
        }

        if ($tindakan === 4) {
            $this->notifyGroup(
                NotificationRecipients::for(NotificationEvents::ADUAN_KIV_TAMAT, $report),
                new ReportKivEndedNotification($report)
            );
        }

        return $report;
    }

    /**
     * Peg. bertanggungjawab records their outcome (lesson-learn capture):
     *   'selesai' -> status 7 (Selesai Tindakan), trail 9  + punca + langkah
     *   'lanjut'  -> status 8 (Tindakan Lanjut),   trail 10 + punca + kenapa
     *
     * @param array{outcome:string,punca_masalah?:string,langkah_tindakan?:string,catatan_teknikal?:string,kenapa_lanjut?:string} $data
     */
    public function officerAction(Report $report, array $data): Report
    {
        $trail = new ReportTrail();
        $trail->updated_by_id = Auth::id();
        $trail->punca_masalah = $data['punca_masalah'] ?? null;
        $trail->catatan_teknikal = $data['catatan_teknikal'] ?? null;

        if ($data['outcome'] === 'selesai') {
            $report->report_status_id = 7; // Selesai Tindakan
            $trail->status_id = 9;
            $trail->langkah_tindakan = $data['langkah_tindakan'] ?? null;
            $trail->message = 'Pegawai bertanggungjawab telah menyelesaikan tindakan.'
                .'<br><b>Punca Masalah:</b><br>'.e($data['punca_masalah'] ?? '-')
                .'<br><b>Langkah Penyelesaian:</b><br>'.e($data['langkah_tindakan'] ?? '-');
        } else { // 'lanjut'
            $report->report_status_id = 8; // Tindakan Lanjut Diperlukan
            $trail->status_id = 10;
            $trail->kenapa_lanjut = $data['kenapa_lanjut'] ?? null;
            $trail->message = 'Aduan memerlukan tindakan lanjut.'
                .'<br><b>Punca Masalah:</b><br>'.e($data['punca_masalah'] ?? '-')
                .'<br><b>Sebab Perlu Tindakan Lanjut:</b><br>'.e($data['kenapa_lanjut'] ?? '-');
        }

        $report->save();
        $report->trails()->save($trail);

        // Officer outcome — notify per the configurable "selesai tindakan"
        // event (default: helpdesk). The notification itself distinguishes
        // "Selesai Tindakan" (7) from "Tindakan Lanjut Diperlukan" (8).
        $this->notifyGroup(
            NotificationRecipients::for(NotificationEvents::ADUAN_SELESAI_TINDAKAN, $report),
            new ReportOfficerOutcomeNotification($report)
        );

        return $report;
    }
}
