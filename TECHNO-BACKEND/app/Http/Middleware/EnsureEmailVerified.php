<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

// A new account must confirm its email address before using ThesisGuard.
// Until then it may only see who it is (/me), ask for a new verification
// link, and log out. Accounts made before email verification existed were
// marked verified by the migration that added it.
class EnsureEmailVerified {
    public function handle(Request $request, Closure $next) {
        $user = $request->user();
        if ($user && !$user->email_verified_at) {
            return response()->json([
                'message' => 'Please verify your email address before continuing.',
                'code'    => 'email_unverified',
            ], 403);
        }
        return $next($request);
    }
}
