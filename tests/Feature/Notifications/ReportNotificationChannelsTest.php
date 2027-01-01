<?php

namespace Tests\Feature\Notifications;

use App\Models\Report;
use App\Models\ReportCategory;
use App\Models\User;
use App\Notifications\ReportDoneAdminNotification;
use App\Notifications\ReportDoneReporterNotification;
use App\Notifications\ReportOfficerOutcomeNotification;
use App\Support\ReportStatuses;
use Illuminate\Notifications\AnonymousNotifiable;
use Tests\FeatureTestCase;

/**
 * Channel routing and payload of the aduan notifications that also feed the
 * header bell.
 */
class ReportNotificationChannelsTest extends FeatureTestCase
{
    private function makeReport(int $statusId): Report
    {
        $user = User::factory()->create();
        $category = ReportCategory::create(['desc' => 'Rangkaian', 'is_active' => true]);

        $report = new Report();
        $report->report_by_id = $user->id;
        $report->report_category_id = $category->id;
        $report->subject = 'Ujian';
        $report->remark = 'Ujian';
        $report->report_status_id = $statusId;
        $report->ticket_no = '260903/HQ/001';
        $report->submitted_at = now();
        $report->save();

        return $report;
    }

    /**
     * An "emel tambahan" recipient is an AnonymousNotifiable with no database
     * route: including the database channel for it kills the send.
     */
    public function test_extra_email_recipients_only_get_the_mail_channel()
    {
        $report = $this->makeReport(ReportStatuses::SELESAI);
        $anonymous = (new AnonymousNotifiable)->route('mail', 'ketua@rurallink.gov.my');
        $user = User::factory()->create();

        foreach ([
            new ReportDoneAdminNotification($report),
            new ReportDoneReporterNotification($report),
            new ReportOfficerOutcomeNotification($report),
        ] as $notification) {
            $this->assertSame(['mail'], $notification->via($anonymous));
            $this->assertSame(['mail', 'database'], $notification->via($user));
        }
    }

    /** Closing an aduan must leave a bell entry, not an empty row. */
    public function test_done_notifications_carry_a_bell_payload()
    {
        $report = $this->makeReport(ReportStatuses::SELESAI);
        $user = User::factory()->create();

        foreach ([
            new ReportDoneAdminNotification($report),
            new ReportDoneReporterNotification($report),
        ] as $notification) {
            $data = $notification->toArray($user);

            $this->assertNotEmpty($data['title'] ?? '');
            $this->assertStringContainsString('260903/HQ/001', $data['message'] ?? '');
            $this->assertNotEmpty($data['url'] ?? '');
        }
    }

    public function test_officer_outcome_distinguishes_selesai_from_tindakan_lanjut()
    {
        $user = User::factory()->create();

        $done = new ReportOfficerOutcomeNotification($this->makeReport(ReportStatuses::SELESAI_TINDAKAN));
        $this->assertSame('Selesai Tindakan', $done->toArray($user)['title']);
        $this->assertStringContainsString(
            'Pegawai Selesai Tindakan',
            $done->toMail($user)->subject
        );

        $further = new ReportOfficerOutcomeNotification($this->makeReport(ReportStatuses::TINDAKAN_LANJUT));
        $this->assertSame('Perlu Tindakan Lanjut', $further->toArray($user)['title']);
        $this->assertStringContainsString(
            'Perlu Tindakan Lanjut',
            $further->toMail($user)->subject
        );
    }
}
