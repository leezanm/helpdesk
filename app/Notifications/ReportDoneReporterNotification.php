<?php

namespace App\Notifications;

use App\Notifications\Concerns\BuildsReportMail;
use App\Notifications\Concerns\RoutesReportChannels;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ReportDoneReporterNotification extends Notification implements ShouldQueue
{
    use Queueable;
    use BuildsReportMail;
    use RoutesReportChannels;

    public $report;

    public function __construct($report)
    {
        $this->report = $report;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function via($notifiable)
    {
        return $this->reportChannels($notifiable);
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return \Illuminate\Notifications\Messages\MailMessage
     */
    public function toMail($notifiable)
    {
        return $this->buildReportMail(
            $this->report,
            'Sistem Meja Bantuan KKDW - Maklum Balas Aduan Berjaya Dihantar',
            'Maklum balas bagi aduan '.$this->report->ticket_no.' berjaya dihantar. Aduan kini Selesai.',
            withActionButton: false
        );
    }

    /**
     * Get the array representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return array
     */
    public function toArray($notifiable)
    {
        $report = $this->report;

        return [
            'title' => 'Aduan Selesai',
            'message' => 'Maklum balas bagi aduan '.$report->ticket_no.' telah dihantar. Aduan kini Selesai.',
            'url' => route('aduan.show', $report),
            'icon' => 'bx bx-check-double',
            'color' => 'bg-success',
        ];
    }
}
