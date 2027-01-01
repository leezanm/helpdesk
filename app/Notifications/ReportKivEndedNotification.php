<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsReportMail;
use App\Notifications\Concerns\RoutesReportChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * KIV ended and the aduan is back in progress — TransitionReportStatus
 * tindakan 4 (status 4, Dalam Tindakan).
 */
class ReportKivEndedNotification extends Notification implements ShouldQueue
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
        $intro = 'Tempoh KIV bagi aduan ini telah tamat';

        if (filled($this->report->kiv_end_at)) {
            $intro .= ' pada '.convertDateFormat($this->report->kiv_end_at, 'LL');
        }

        return $this->buildReportMail(
            $this->report,
            'Sistem Meja Bantuan KKDW - KIV Tamat: '.$this->report->ticket_no,
            $intro.' dan aduan kini disambung semula. Berikut adalah maklumat aduan:'
        );
    }

    public function toArray($notifiable)
    {
        $report = $this->report;

        return [
            'title' => 'KIV Tamat',
            'message' => 'Aduan bernombor '.$report->ticket_no.' disambung semula selepas tempoh KIV tamat.',
            'url' => route('aduan.show', $report),
            'icon' => 'bx bx-play-circle',
            'color' => 'bg-info',
        ];
    }
}
