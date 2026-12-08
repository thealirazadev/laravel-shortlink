<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreLinkRequest;
use App\Http\Resources\LinkResource;
use App\Models\Link;
use App\Support\ApiResponse;
use App\Support\CodeGenerator;
use App\Support\Pagination;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class LinkController extends Controller
{
    public function index(Request $request): Response
    {
        // created_at has one-second precision, so links made in the same second tie on it.
        // The id breaks the tie, keeping the list newest first and pages from repeating
        // or skipping rows (the database may order tied rows differently per query).
        $paginator = $request->user()->links()
            ->latest()
            ->orderByDesc('id')
            ->paginate(Pagination::perPage($request));

        return ApiResponse::success(LinkResource::collection($paginator->items()), Pagination::meta($paginator));
    }

    public function store(StoreLinkRequest $request): Response
    {
        $link = $request->user()->links()->create([
            'code' => CodeGenerator::generate(),
            'target_url' => $request->input('target_url'),
            // Stored as UTC: the datetime cast formats a parsed value in its own offset, so a
            // "+05:00" timestamp would otherwise be saved as wall-clock time and read back as UTC.
            'expires_at' => $request->date('expires_at')?->utc(),
        ]);

        Log::info('link.created', ['link_id' => $link->id, 'user_id' => $request->user()->id]);

        return ApiResponse::success(new LinkResource($link), status: 201);
    }

    public function show(Request $request, string $id): Response
    {
        $link = $this->findOwnedOrFail($request, $id);

        return ApiResponse::success(new LinkResource($link));
    }

    public function destroy(Request $request, string $id): Response
    {
        $link = $this->findOwnedOrFail($request, $id);
        $link->delete();

        Log::info('link.deleted', ['link_id' => $link->id, 'user_id' => $request->user()->id]);

        return response()->noContent();
    }

    private function findOwnedOrFail(Request $request, string $id): Link
    {
        $link = Link::findOrFail($id);

        if ($link->user_id !== $request->user()->id) {
            throw new AuthorizationException;
        }

        return $link;
    }
}
