<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product inbox endpoints (docs/PRODUCT_INBOX.md): 404 unless PRODUCT_IMPORT_TOKEN is set
 * (≥ 32 characters), 401 unless the request carries it as a bearer token.
 */
class VerifyProductImportToken
{
    public const MIN_TOKEN_LENGTH = 32;

    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) config('store.product_import.token');
        abort_if(strlen($token) < self::MIN_TOKEN_LENGTH, 404);
        if (! hash_equals($token, (string) $request->bearerToken())) {
            return response()->json(['message' => 'Unauthorised.'], 401);
        }

        return $next($request);
    }
}
