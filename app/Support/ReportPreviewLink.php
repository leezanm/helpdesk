<?php

namespace App\Support;

use App\Models\Report;
use Illuminate\Support\Str;

/**
 * The login-free, read-only preview link carried by every aduan email.
 *
 * Why a stored token instead of Laravel's signed URL: both public hostnames
 * resolve to the ministry WAF, which drops or rejects a request carrying the
 * signed URL's 64-character hex query parameter, so the link never reached the
 * application at all. The token travels in the path — no query string, nothing
 * for a WAF rule to match on.
 *
 * Security properties:
 *
 *  - 40 random characters from Str::random (CSPRNG), so guessing is infeasible.
 *  - Expiry is a column checked server-side, so a link can be revoked — which a
 *    signed URL cannot be.
 *  - The token is reused while valid, so every email about an aduan shares one
 *    link and an older email keeps working after a newer one is sent.
 *
 * The token is stored in plain text, unlike a password reset token. That choice
 * is deliberate: the link grants read-only sight of one aduan's details, which
 * the database already holds. Hashing would protect the token from a database
 * leak, but that leak hands over the aduan itself, so it buys nothing here —
 * while costing the ability to reuse a link across requests, since the
 * plaintext could not be recovered to put in the next email. A token that
 * unlocked anything beyond the data at rest would be hashed.
 */
class ReportPreviewLink
{
    public const TTL_DAYS = 7;
    private const LENGTH = 40;

    /** Absolute URL for the email. */
    public static function for(Report $report): string
    {
        return url()->route('aduan.public-view', ['token' => self::token($report)]);
    }

    /** Issue a token, or reuse the current one while it is still valid. */
    private static function token(Report $report): string
    {
        if (filled($report->preview_token) && $report->preview_token_expires_at?->isFuture()) {
            return $report->preview_token;
        }

        $token = Str::random(self::LENGTH);

        $report->forceFill([
            'preview_token' => $token,
            'preview_token_expires_at' => now()->addDays(self::TTL_DAYS),
        ])->save();

        return $token;
    }

    /** Resolve a token from the URL. Null when unknown or expired. */
    public static function resolve(string $token): ?Report
    {
        if ($token === '') {
            return null;
        }

        $report = Report::where('preview_token', $token)->first();

        if (! $report || ! $report->preview_token_expires_at?->isFuture()) {
            return null;
        }

        return $report;
    }

    /** Drop the current link for an aduan (revocation). */
    public static function revoke(Report $report): void
    {
        $report->forceFill([
            'preview_token' => null,
            'preview_token_expires_at' => null,
        ])->save();
    }
}
