<?php

namespace Tests\Feature\Aduan;

use App\Models\Report;
use App\Models\ReportCategory;
use App\Models\User;
use App\Notifications\ReportSendNotification;
use Tests\FeatureTestCase;

/**
 * The "Lihat Aduan" link in every aduan email.
 *
 * It is a signed, expiring, login-free preview. The signature must cover the
 * path only: the queue worker builds the link from APP_URL with no request
 * context, while the recipient may open it on another hostname or through a TLS
 * terminating proxy. An absolute signature returns 403 in that case.
 */
class PublicPreviewLinkTest extends FeatureTestCase
{
    private function report(): Report
    {
        $owner = User::factory()->create();
        $this->actingAs($owner);   // ReportObserver stamps the first trail

        $category = ReportCategory::create(['desc' => 'Rangkaian', 'is_active' => true]);

        $report = new Report();
        $report->report_by_id = $owner->id;
        $report->report_category_id = $category->id;
        $report->subject = 'Pencetak rosak';
        $report->remark = 'Tidak boleh cetak';
        $report->report_status_id = 2;
        $report->submitted_at = now();
        $report->save();

        $this->app['auth']->logout();

        return $report->fresh();
    }

    /** @return string the preview URL carried by the email */
    private function previewUrl(Report $report): string
    {
        $mail = (new ReportSendNotification($report))->toMail($report->reportBy);

        return $mail->actionUrl;
    }

    public function test_preview_opens_without_login()
    {
        $report = $this->report();

        $this->get($this->previewUrl($report))
            ->assertOk()
            ->assertSee($report->ticket_no);
    }

    /** The regression: the same link opened on the other hostname. */
    public function test_preview_still_opens_on_a_different_host()
    {
        $report = $this->report();
        $path = parse_url($this->previewUrl($report), PHP_URL_PATH);
        $query = parse_url($this->previewUrl($report), PHP_URL_QUERY);

        $this->withServerVariables(['HTTP_HOST' => 'helpdesk2.rurallink.gov.my'])
            ->get('https://helpdesk2.rurallink.gov.my'.$path.'?'.$query)
            ->assertOk()
            ->assertSee($report->ticket_no);
    }

    public function test_tampered_link_is_rejected()
    {
        $report = $this->report();
        $url = $this->previewUrl($report);

        $this->get($url.'&extra=1')->assertForbidden();
    }

    public function test_unsigned_link_is_rejected()
    {
        $report = $this->report();

        $this->get(route('aduan.public-view', $report, absolute: false))->assertForbidden();
    }

    public function test_expired_link_is_rejected()
    {
        $report = $this->report();
        $url = $this->previewUrl($report);

        $this->travel(8)->days();

        $this->get($url)->assertForbidden();
    }
}
