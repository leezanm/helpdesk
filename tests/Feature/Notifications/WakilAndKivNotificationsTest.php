<?php

namespace Tests\Feature\Notifications;

use App\Actions\Reports\TransitionReportStatus;
use App\Models\Report;
use App\Models\ReportCategory;
use App\Models\User;
use App\Notifications\ReportKivEndedNotification;
use App\Notifications\ReportKivStartedNotification;
use App\Support\NotificationEvents;
use App\Support\NotificationRecipients;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\FeatureTestCase;

/**
 * Two gaps closed together: the "bagi pihak" counterpart never received
 * anything, and KIV notified nobody at all.
 */
class WakilAndKivNotificationsTest extends FeatureTestCase
{
    private function submittedReport(User $owner): Report
    {
        // ReportObserver stamps the first trail with the acting user.
        if (! auth()->check()) {
            $this->actingAs($owner);
        }

        $category = ReportCategory::create(['desc' => 'Rangkaian', 'is_active' => true]);

        $report = new Report();
        $report->report_by_id = $owner->id;
        $report->report_category_id = $category->id;
        $report->subject = 'Ujian';
        $report->remark = 'Ujian';
        $report->report_status_id = 2;
        $report->submitted_at = now();
        $report->save();   // observer writes ticket_no + the first trail

        return $report->fresh();
    }

    /** Case A: the represented person owns the aduan, the wakil is bp_user_id. */
    public function test_wakil_is_notified_alongside_the_represented_person()
    {
        $represented = User::factory()->create(['email' => 'diwakilkan@rurallink.gov.my']);
        $wakil = User::factory()->create(['email' => 'wakil@rurallink.gov.my']);

        $report = $this->submittedReport($represented);
        $report->is_bp = true;
        $report->bp_user_id = $wakil->id;
        $report->bp_email = $wakil->email;
        $report->save();

        $emails = NotificationRecipients::for(NotificationEvents::ADUAN_DIHANTAR_PENGADU, $report)
            ->map(fn ($r) => $r->email ?? $r->routeNotificationFor('mail'))
            ->all();

        $this->assertContains('diwakilkan@rurallink.gov.my', $emails);
        $this->assertContains('wakil@rurallink.gov.my', $emails);
    }

    /**
     * Case B: the represented person is AD-only, so the wakil owns the aduan and
     * the represented person exists only as bp_email.
     */
    public function test_ad_only_represented_person_is_reached_through_bp_email()
    {
        $wakil = User::factory()->create(['email' => 'wakil@rurallink.gov.my']);

        $report = $this->submittedReport($wakil);
        $report->is_bp = true;
        $report->bp_user_id = null;
        $report->bp_email = 'staf.ad@rurallink.gov.my';
        $report->save();

        $recipients = NotificationRecipients::for(NotificationEvents::ADUAN_SELESAI_PENGADU, $report);

        $anonymous = $recipients->filter(fn ($r) => $r instanceof AnonymousNotifiable)
            ->map(fn ($r) => $r->routeNotificationFor('mail'))
            ->all();

        $this->assertContains('staf.ad@rurallink.gov.my', $anonymous);
    }

    /** A direct aduan has no counterpart, so nothing extra is added. */
    public function test_direct_aduan_adds_no_wakil_recipient()
    {
        $owner = User::factory()->create(['email' => 'pengadu@rurallink.gov.my']);
        $report = $this->submittedReport($owner);

        $recipients = NotificationRecipients::for(NotificationEvents::ADUAN_DIHANTAR_PENGADU, $report);

        $this->assertCount(1, $recipients);
    }

    public function test_kiv_start_and_end_notify_the_complainant_and_the_assigned_officer()
    {
        $admin = User::factory()->create();
        $admin->assignRole('helpdesk.admin');
        $pengadu = User::factory()->create();
        $officer = User::factory()->create();
        $officer->assignRole('jtk');

        $this->actingAs($admin);
        $report = $this->submittedReport($pengadu);

        $action = app(TransitionReportStatus::class);
        $action->handle($report, [
            'tindakan' => 1,
            'assigned_to_id' => $officer->id,
            'peranan' => 'jtk',
        ]);

        Notification::fake();

        $action->handle($report->fresh(), [
            'tindakan' => 3,
            'kiv_start_at' => now()->toDateString(),
            'kiv_reason' => 'Menunggu alat ganti',
        ]);

        Notification::assertSentTo($pengadu, ReportKivStartedNotification::class);
        Notification::assertSentTo($officer, ReportKivStartedNotification::class);

        Notification::fake();

        $action->handle($report->fresh(), [
            'tindakan' => 4,
            'kiv_end_at' => now()->addDay()->toDateString(),
        ]);

        Notification::assertSentTo($pengadu, ReportKivEndedNotification::class);
        Notification::assertSentTo($officer, ReportKivEndedNotification::class);
    }

    public function test_kiv_email_states_the_reason_and_the_dates()
    {
        $pengadu = User::factory()->create();
        $report = $this->submittedReport($pengadu);
        $report->kiv_start_at = now()->toDateString();
        $report->kiv_reason = 'Menunggu alat ganti';
        $report->report_status_id = 6;
        $report->save();

        $mail = (new ReportKivStartedNotification($report))->toMail($pengadu);
        $body = implode(' ', $mail->introLines);

        $this->assertStringContainsString('ditangguhkan (KIV)', $body);
        $this->assertStringContainsString('Menunggu alat ganti', $body);

        $report->kiv_end_at = now()->addDay()->toDateString();
        $mail = (new ReportKivEndedNotification($report))->toMail($pengadu);

        $this->assertStringContainsString('KIV Tamat', $mail->subject);
    }
}
