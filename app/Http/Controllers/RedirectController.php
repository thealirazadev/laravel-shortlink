<?php

namespace App\Http\Controllers;

use App\Models\Click;
use App\Models\Link;
use App\Support\ClickFilter;
use App\Support\ClientIp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function Illuminate\Support\defer;

class RedirectController extends Controller
{
    // Matches the `referrer`/`user_agent` column width (see the clicks migration);
    // truncating defensively keeps a merely long header from failing the insert.
    private const MAX_HEADER_LENGTH = 255;

    public function show(string $code, Request $request): Response
    {
        $link = Link::withTrashed()->where('code', $code)->first();

        // Codes are case-sensitive. The column uses a binary collation on MySQL,
        // but a case-insensitive collation (an older schema, a different driver)
        // would match any case variant, so the match is confirmed exactly here.
        if (! $link || $link->code !== $code) {
            Log::warning('redirect.not_found', ['code' => $code]);
            abort(404);
        }

        if ($link->trashed()) {
            Log::info('redirect.deleted', ['link_id' => $link->id]);

            return response()->view('errors.410', [], 410);
        }

        if ($link->isExpired()) {
            Log::info('redirect.expired', ['link_id' => $link->id]);

            return response()->view('errors.expired', [], 410);
        }

        if (ClickFilter::shouldRecord($request)) {
            $this->recordClickAfterResponse($link, $request);
        }

        Log::info('redirect.succeeded', ['link_id' => $link->id]);

        return redirect()->away($link->target_url, 302);
    }

    /**
     * The click row is written once the response has been sent, so the visitor's
     * redirect never waits on the insert. Every value is captured now, while the
     * request is still current.
     */
    private function recordClickAfterResponse(Link $link, Request $request): void
    {
        $attributes = [
            'link_id' => $link->id,
            'referrer' => $this->truncateHeader($request->header('referer')),
            'user_agent' => $this->truncateHeader($request->userAgent()),
            'ip' => ClientIp::hash($request->ip()),
            'created_at' => now(),
        ];

        defer(fn () => $this->recordClick($link, $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recordClick(Link $link, array $attributes): void
    {
        try {
            Click::create($attributes);
        } catch (Throwable $e) {
            Log::warning('click.record_failed', [
                'link_id' => $link->id,
                'reason' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Header bytes are whatever the client sent. Invalid UTF-8 (a Latin-1 referrer, say)
     * is replaced first, since MySQL refuses it in a utf8mb4 column and the click would
     * be lost. The cut counts characters, as the column does; Str::limit counts display
     * width, which kept only 127 of 255 wide characters.
     */
    private function truncateHeader(?string $value): ?string
    {
        return $value === null ? null : mb_substr(mb_scrub($value, 'UTF-8'), 0, self::MAX_HEADER_LENGTH, 'UTF-8');
    }
}
