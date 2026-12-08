<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ClickResource;
use App\Models\Link;
use App\Support\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class StatsController extends Controller
{
    private const RECENT_LIMIT = 20;

    public function show(Request $request, string $id): Response
    {
        $link = Link::findOrFail($id);

        if ($link->user_id !== $request->user()->id) {
            throw new AuthorizationException;
        }

        // Bursts of clicks share a created_at second; the id keeps their order defined.
        $recent = $link->clicks()
            ->latest('created_at')
            ->orderByDesc('id')
            ->take(self::RECENT_LIMIT)
            ->get();

        return ApiResponse::success([
            'link' => [
                'id' => $link->id,
                'code' => $link->code,
                'short_url' => rtrim(config('app.url'), '/').'/'.$link->code,
                'target_url' => $link->target_url,
            ],
            'totals' => $this->totals($link),
            'clicks_by_day' => $this->clicksByDay($link),
            'recent' => ClickResource::collection($recent),
        ]);
    }

    /**
     * Both totals in one aggregate query. COUNT(DISTINCT ip) skips NULL hashes,
     * matching the "distinct hashed IPs" definition in the API contract.
     *
     * @return array{clicks: int, unique_ips: int}
     */
    private function totals(Link $link): array
    {
        $row = $link->clicks()
            ->toBase()
            ->selectRaw('COUNT(*) AS clicks, COUNT(DISTINCT ip) AS unique_ips')
            ->first();

        return [
            'clicks' => (int) ($row->clicks ?? 0),
            'unique_ips' => (int) ($row->unique_ips ?? 0),
        ];
    }

    /**
     * Daily buckets aggregated by the database, so the response costs one row
     * per active day instead of one hydrated timestamp per click.
     *
     * DATE() behaves the same on MySQL and SQLite: it returns the calendar date
     * of the stored value as YYYY-MM-DD. Timestamps are written in the app
     * timezone (UTC), so the buckets are UTC days.
     *
     * @return Collection<int, array{date: string, clicks: int}>
     */
    private function clicksByDay(Link $link): Collection
    {
        return $link->clicks()
            ->toBase()
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS clicks')
            ->whereNotNull('created_at')
            ->groupByRaw('DATE(created_at)')
            ->orderBy('day')
            ->get()
            ->map(fn (object $row) => ['date' => (string) $row->day, 'clicks' => (int) $row->clicks])
            ->values();
    }
}
