<?php

namespace App\Livewire\Shared;

use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Header notification bell. Replaces the @php block + dropdown that was inlined
 * in layouts/app.blade.php and the jQuery polling in notification.js.
 *
 * Polls for unread database notifications, shows the count + list, and marks a
 * notification read (then redirects to its url) when clicked.
 */
class NotificationBell extends Component
{
    /** How many unread notifications the dropdown lists at once. */
    private const LIST_LIMIT = 15;

    /** Mark a notification read and redirect to its stored url. */
    public function open(string $notificationId)
    {
        $notification = Auth::user()->notifications()->find($notificationId);

        if (! $notification) {
            return null;
        }

        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        return $url ? redirect($url) : redirect()->back();
    }

    /**
     * Mark all of the user's unread notifications as read.
     *
     * The update runs as ONE query on the relation's query builder. The
     * previous version read the whole relation into memory and called
     * markAsRead() on each model — one UPDATE per notification. At production
     * volumes (users sitting on thousands of unread rows) that request never
     * finishes, so the button appeared to do nothing.
     *
     * Dropping the loaded relations afterwards keeps anything else in the same
     * request from reading a stale collection.
     */
    public function markAllRead(): void
    {
        $user = Auth::user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        $user->unsetRelation('notifications')->unsetRelation('unreadNotifications');
    }

    protected function humanTime($createdAt): string
    {
        // Preserve the Bahasa Malaysia relative-time wording from the old code.
        $text = $createdAt->diffForHumans();
        $text = str_replace('detik', 'saat', $text);
        $text = str_replace('menit', 'minit', $text);

        return str_replace(' yang lalu', '', $text);
    }

    public function render()
    {
        $user = Auth::user();

        // Only the newest few are listed. Rendering every unread notification
        // meant a user with thousands of them shipped megabytes of markup on
        // every 30-second poll, and again on every click in the dropdown.
        $notifications = $user->unreadNotifications()->limit(self::LIST_LIMIT)->get();
        $count = $user->unreadNotifications()->count();

        $items = $notifications->map(function ($notification) {
            return [
                'id' => $notification->id,
                'color' => $notification->data['color'] ?? 'bg-primary',
                'icon' => $notification->data['icon'] ?? 'bx bx-bell',
                'title' => $notification->data['title'] ?? '',
                'message' => $notification->data['message'] ?? '',
                'time' => $this->humanTime($notification->created_at),
            ];
        });

        return view('livewire.shared.notification-bell', [
            'items' => $items,
            'count' => $count,
        ]);
    }
}
