<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsReportMail;
use App\Notifications\Concerns\RoutesReportChannels;
use App\Support\ReportStatuses;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Outcome recorded by the pegawai bertanggungjawab (TransitionReportStatus
 * @see officerAction), for the configurable event ADUAN_SELESAI_TINDAKAN:
 *
 *   - status 7 (Selesai Tindakan)           — the officer finished the work
 *   - status 8 (Tindakan Lanjut Diperlukan) — the officer needs it escalated
 *
 * Previously both outcomes reused ReportAssignedNotification, so helpdesk was
 * told "Tugasan Baru — satu aduan telah ditugaskan untuk tindakan" at the exact
 * moment the officer had finished it, and an escalation looked identical to a
 * completion.
 */
class ReportOfficerOutcomeNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use BuildsReportMail;
    use RoutesReportChannels;

    public $report;

    public function __construct($report)
    {
        $this->report = $report;
    }

    public function via($notifiable)
    {
        return $this->reportChannels($notifiable);
    }

    /** Whether this aduan needs further action (status 8) rather than being done. */
    protected function needsFurtherAction(): bool
    {
        return (int) $this->report->report_status_id === ReportStatuses::TINDAKAN_LANJUT;
    }

    public function toMail($notifiable): MailMessage
    {
        if ($this->needsFurtherAction()) {
            return $this->buildReportMail(
                $this->report,
                'Sistem Meja Bantuan KKDW - Aduan Perlu Tindakan Lanjut: '.$this->report->ticket_no,
                'Pegawai bertanggungjawab melaporkan aduan ini memerlukan tindakan lanjut. Berikut adalah maklumat aduan:'
            );
        }

        return $this->buildReportMail(
            $this->report,
            'Sistem Meja Bantuan KKDW - Pegawai Selesai Tindakan: '.$this->report->ticket_no,
            'Pegawai bertanggungjawab telah menyelesaikan tindakan bagi aduan ini. Berikut adalah maklumat aduan:'
        );
    }

    public function toArray($notifiable)
    {
        $report = $this->report;

        if ($this->needsFurtherAction()) {
            return [
                'title' => 'Perlu Tindakan Lanjut',
                'message' => 'Aduan bernombor '.$report->ticket_no.' memerlukan tindakan lanjut.',
                'url' => route('aduan.show', $report),
                'icon' => 'bx bx-error',
                'color' => 'bg-danger',
            ];
        }

        return [
            'title' => 'Selesai Tindakan',
            'message' => 'Pegawai bertanggungjawab telah menyelesaikan tindakan bagi aduan '.$report->ticket_no.'.',
            'url' => route('aduan.show', $report),
            'icon' => 'bx bx-check-circle',
            'color' => 'bg-success',
        ];
    }
}
