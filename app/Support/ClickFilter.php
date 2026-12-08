<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * Decides whether a redirect request is a human visit worth recording as a click.
 *
 * Every chat app, social network and mail scanner that sees a short link fetches it
 * to build a preview, and browsers fetch links they only expect to be opened. Counting
 * those as clicks inflates the totals the owner sees, so they are left out. The
 * redirect itself is served to them as normal.
 */
class ClickFilter
{
    /**
     * Case-insensitive fragments of user agents that fetch links without a person
     * opening them: link-preview fetchers, search crawlers and HTTP libraries.
     */
    private const AUTOMATED_AGENT_PATTERN = '~(?<!cu)bot\b|bot/|crawl|spider|slurp|preview|facebookexternalhit|'
        .'facebookcatalog|embedly|vkshare|w3c_validator|whatsapp|skypeuripreview|'
        .'headlesschrome|python-requests|python-urllib|go-http-client|okhttp|curl/|wget/|'
        .'libwww-perl|java/|axios/|node-fetch|guzzlehttp|'
        // Fediverse servers each fetch a posted link for its preview, so one post
        // brings a burst of fetches from every server its followers are on.
        .'mastodon/|pleroma |akkoma |misskey/~i';

    public static function shouldRecord(Request $request): bool
    {
        // HEAD comes from link checkers and unfurlers probing the target; no one is visiting.
        if ($request->isMethod('HEAD')) {
            return false;
        }

        if (self::isSpeculative($request)) {
            return false;
        }

        $userAgent = (string) $request->userAgent();

        return $userAgent === '' || preg_match(self::AUTOMATED_AGENT_PATTERN, $userAgent) !== 1;
    }

    /**
     * Prefetch and prerender requests are made in case the user follows the link,
     * and are announced by `Sec-Purpose` (current browsers) or the older `Purpose`,
     * `X-Purpose` and `X-Moz` headers.
     */
    private static function isSpeculative(Request $request): bool
    {
        foreach (['Sec-Purpose', 'Purpose', 'X-Purpose', 'X-Moz'] as $header) {
            $value = strtolower((string) $request->header($header));

            if (str_contains($value, 'prefetch') || str_contains($value, 'prerender') || str_contains($value, 'preview')) {
                return true;
            }
        }

        return false;
    }
}
