<?php

namespace Tests\Feature\Aduan;

use App\Models\Report;
use App\Models\ReportCategory;
use App\Models\User;
use App\Notifications\ReportSendNotification;
use App\Support\ReportPreviewLink;
use Tests\FeatureTestCase;

/**
 * The "Lihat Aduan" link in every aduan email: a login-free, read-only preview.
 *
 * It carries a random expiring token in the PATH. A signed URL was used before,
 * but the ministry WAF in front of both public hostnames drops requests with
 * the ?signature= query parameter, so the link never reached the application.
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
    private function emailPreviewUrl(Report $report): string
    {
        return (new ReportSendNotification($report))->toMail($report->reportBy)->actionUrl;
    }

    public function test_preview_opens_without_login()
    {
        $report = $this->report();

        $this->get($this->emailPreviewUrl($report))
            ->assertOk()
            ->assertSee($report->ticket_no);
    }

    /** The whole point of the change: nothing for a WAF rule to match. */
    public function test_link_has_no_query_string()
    {
        $report = $this->report();
        $url = $this->emailPreviewUrl($report);

        $this->assertNull(parse_url($url, PHP_URL_QUERY));
        $this->assertStringNotContainsString('signature', $url);
        $this->assertStringNotContainsString('expires', $url);
    }

    /** Host and scheme are irrelevant to a path token. */
    public function test_preview_opens_on_a_different_host()
    {
        $report = $this->report();
        $path = parse_url($this->emailPreviewUrl($report), PHP_URL_PATH);

        $this->withServerVariables(['HTTP_HOST' => 'helpdesk2.rurallink.gov.my'])
            ->get('https://helpdesk2.rurallink.gov.my'.$path)
            ->assertOk()
            ->assertSee($report->ticket_no);
    }

    public function test_unknown_token_is_not_found()
    {
        $this->report();

        $this->get('/aduan/pratonton/'.str_repeat('a', 40))->assertNotFound();
    }

    public function test_expired_token_is_not_found()
    {
        $report = $this->report();
        $url = $this->emailPreviewUrl($report);

        $this->travel(ReportPreviewLink::TTL_DAYS + 1)->days();

        $this->get($url)->assertNotFound();
    }

    public function test_revoked_token_is_not_found()
    {
        $report = $this->report();
        $url = $this->emailPreviewUrl($report);

        ReportPreviewLink::revoke($report);

        $this->get($url)->assertNotFound();
    }

    /** Several emails about one aduan must share one working link. */
    public function test_token_is_reused_while_valid()
    {
        $report = $this->report();

        $first = $this->emailPreviewUrl($report);
        $second = $this->emailPreviewUrl($report->fresh());

        $this->assertSame($first, $second);
        $this->get($first)->assertOk();
    }

    /** An expired token is replaced, not reused. */
    public function test_expired_token_is_replaced_on_the_next_email()
    {
        $report = $this->report();
        $first = $this->emailPreviewUrl($report);

        $this->travel(ReportPreviewLink::TTL_DAYS + 1)->days();

        $second = $this->emailPreviewUrl($report->fresh());

        $this->assertNotSame($first, $second);
        $this->get($first)->assertNotFound();
        $this->get($second)->assertOk();
    }

    public function test_token_is_long_and_random()
    {
        $a = $this->report();
        $b = $this->report();

        $this->emailPreviewUrl($a);
        $this->emailPreviewUrl($b);

        $this->assertSame(40, strlen($a->fresh()->preview_token));
        $this->assertNotSame($a->fresh()->preview_token, $b->fresh()->preview_token);
    }
}
