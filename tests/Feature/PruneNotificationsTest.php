<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\FeatureTestCase;

class PruneNotificationsTest extends FeatureTestCase
{
    private function notification(User $user, int $ageInDays, bool $read): void
    {
        $created = now()->subDays($ageInDays);

        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\ReportSendNotification',
            'data' => ['title' => 'A', 'message' => 'a', 'url' => null],
            'read_at' => $read ? $created : null,
            'created_at' => $created,
            'updated_at' => $created,
        ]);
    }

    public function test_prunes_old_read_notifications_and_keeps_recent_ones()
    {
        $user = User::factory()->create();
        $this->notification($user, 200, read: true);   // dibuang
        $this->notification($user, 10, read: true);    // dikekalkan
        $this->notification($user, 200, read: false);  // dikekalkan (bawah 365 hari)

        $this->artisan('notifications:prune')->assertSuccessful();

        $this->assertSame(2, DB::table('notifications')->count());
        $this->assertSame(1, DB::table('notifications')->whereNotNull('read_at')->count());
    }

    public function test_unread_notifications_are_pruned_only_past_their_own_window()
    {
        $user = User::factory()->create();
        $this->notification($user, 400, read: false);
        $this->notification($user, 100, read: false);

        $this->artisan('notifications:prune')->assertSuccessful();
        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_unread_days_zero_keeps_every_unread_row()
    {
        $user = User::factory()->create();
        $this->notification($user, 999, read: false);

        $this->artisan('notifications:prune --unread-days=0')->assertSuccessful();

        $this->assertSame(1, DB::table('notifications')->count());
    }

    public function test_dry_run_deletes_nothing()
    {
        $user = User::factory()->create();
        $this->notification($user, 400, read: true);

        $this->artisan('notifications:prune --dry-run')->assertSuccessful();

        $this->assertSame(1, DB::table('notifications')->count());
    }

    /** More rows than one batch, to exercise the chunked delete loop. */
    public function test_prunes_beyond_a_single_chunk()
    {
        $user = User::factory()->create();
        for ($i = 0; $i < 7; $i++) {
            $this->notification($user, 200, read: true);
        }

        $this->artisan('notifications:prune --chunk=2')->assertSuccessful();

        $this->assertSame(0, DB::table('notifications')->count());
    }
}
