<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsReportMail;
use App\Notifications\Concerns\RoutesReportChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aduan put on hold — TransitionReportStatus tindakan 3 (status 6, KIV).
 *
 * The reason is already shown to anyone who can view the aduan (the "Sebab KIV"
 * row in the chronology), so repeating it here discloses nothing new and is the
 * substance of the message: a hold with no reason reads as abandonment.
 */
class ReportKivStartedNotification extends Notification implements ShouldQueue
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

    public function toMail($notifiable): MailMessage
    {
        $intro = 'Aduan ini telah ditangguhkan (KIV)';

        if (filled($this->report->kiv_start_at)) {
            $intro .= ' mulai '.convertDateFormat($this->report->kiv_start_at, 'LL');
        }

        $intro .= '.';

        if (filled($this->report->kiv_reason)) {
            $intro .= ' Sebab KIV: '.strip_tags((string) $this->report->kiv_reason);
        }

        return $this->buildReportMail(
            $this->report,
            'Sistem Meja Bantuan KKDW - Aduan di-KIV: '.$this->report->ticket_no,
            $intro.' Berikut adalah maklumat aduan:'
        );
    }

    public function toArray($notifiable)
    {
        $report = $this->report;

        return [
            'title' => 'Aduan di-KIV',
            'message' => 'Aduan bernombor '.$report->ticket_no.' telah ditangguhkan (KIV).',
            'url' => route('aduan.show', $report),
            'icon' => 'bx bx-pause-circle',
            'color' => 'bg-secondary',
        ];
    }
}
