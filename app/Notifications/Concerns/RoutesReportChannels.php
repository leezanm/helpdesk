<?php

namespace App\Notifications\Concerns;

use Illuminate\Notifications\AnonymousNotifiable;

/**
 * Channel selection shared by every aduan notification that also appears in the
 * header bell.
 *
 * The bell is backed by the `database` channel, which writes through
 * $notifiable->notifications(). The "emel tambahan" recipients configured in
 * /tetapan/notifikasi are AnonymousNotifiable instances: they have no database
 * route, and Laravel's DatabaseChannel calls ->create() on that null route, so
 * the send dies with a fatal error. Queued notifications swallow it into
 * failed_jobs, which means the extra address silently receives nothing at all.
 *
 * So: mail for everyone, bell only for real user records.
 */
trait RoutesReportChannels
{
    /** @return array<int,string> */
    protected function reportChannels($notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable
            ? ['mail']
            : ['mail', 'database'];
    }
}
