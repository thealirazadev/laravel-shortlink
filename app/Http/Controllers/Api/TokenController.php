<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTokenRequest;
use App\Http\Resources\TokenResource;
use App\Support\ApiResponse;
use App\Support\Pagination;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a user see and revoke the API tokens issued to their account, and
 * issue named tokens for scripts or other devices.
 *
 * Tokens are always looked up through the caller's own token relation, so
 * another user's token id answers 404 and its existence is never confirmed.
 */
class TokenController extends Controller
{
    public function index(Request $request): Response
    {
        $paginator = $request->user()->tokens()
            ->latest()
            ->orderByDesc('id')
            ->paginate(Pagination::perPage($request));

        return ApiResponse::success(
            TokenResource::collection($paginator->items()),
            Pagination::meta($paginator),
        );
    }

    public function store(StoreTokenRequest $request): Response
    {
        $newToken = $request->user()->createToken(
            $request->input('name'),
            expiresAt: $request->date('expires_at')?->utc(),
        );

        Log::info('auth.token_issued', [
            'user_id' => $request->user()->id,
            'token_id' => $newToken->accessToken->id,
        ]);

        return ApiResponse::success([
            'token' => new TokenResource($newToken->accessToken),
            'plain_text_token' => $newToken->plainTextToken,
        ], status: 201);
    }

    public function destroy(Request $request, string $id): Response
    {
        /** @var PersonalAccessToken $token */
        $token = $request->user()->tokens()->whereKey($id)->firstOrFail();
        $token->delete();

        Log::info('auth.token_revoked', ['user_id' => $request->user()->id, 'token_id' => $token->id]);

        return response()->noContent();
    }

    /**
     * Revokes every token on the account except the one making the request:
     * "sign out everywhere else" after a lost device or a leaked token.
     */
    public function destroyOthers(Request $request): Response
    {
        $current = $request->user()->currentAccessToken();

        $revoked = $request->user()->tokens()
            ->when($current instanceof PersonalAccessToken, fn ($query) => $query->whereKeyNot($current->getKey()))
            ->delete();

        Log::info('auth.tokens_revoked', ['user_id' => $request->user()->id, 'count' => $revoked]);

        return ApiResponse::success(['revoked' => $revoked]);
    }
}
