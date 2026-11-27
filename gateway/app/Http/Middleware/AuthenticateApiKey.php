<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Authenticates merchants by `Authorization: Bearer sk_...`; keys are stored hashed. */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = $request->bearerToken();
        $key = $secret ? ApiKey::findBySecret($secret) : null;
        if (! $key) {
            return response()->json(['message' => 'Missing or unknown API key. Send it as "Authorization: Bearer sk_...".'], 401);
        }
        // Avoid a write on every request; minute precision is enough for "last used".
        if (! $key->last_used_at || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }
        $request->attributes->set('merchant', $key->merchant);

        return $next($request);
    }
}
