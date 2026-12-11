<?php
namespace App\Services;

use App\Mail\TemporaryPasswordMail;
use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

// Email verification links and system-generated temporary passwords.
class AccountSecurityService {
    public const VERIFY_HOURS = 24;
    public const TEMP_PASSWORD_HOURS = 72;

    public static function pepper(): string {
        return env('PASSWORD_PEPPER', '');
    }

    // Emails a fresh single-use link; any earlier link stops working.
    // Returns false when the email could not be sent.
    public function sendVerificationLink(User $user): bool {
        $token = Str::random(64);
        $user->forceFill([
            'email_verification_token'      => hash('sha256', $token),
            'email_verification_expires_at' => now()->addHours(self::VERIFY_HOURS),
        ])->save();

        $url = config('app.frontend_url') . '/verify-email?' . http_build_query(['email' => $user->email, 'token' => $token]);
        try {
            Mail::to($user->email)->send(new VerifyEmailMail($user->name ?: 'there', $url, self::VERIFY_HOURS));
            return true;
        } catch (Throwable $e) {
            Log::warning("Failed to send verification email to user {$user->id}: {$e->getMessage()}");
            return false;
        }
    }

    // 'verified' | 'already' | 'expired' | 'invalid'
    public function verify(string $email, string $token): array {
        $user = User::where('email', $email)->first();
        if (!$user) return ['invalid', null];
        if ($user->email_verified_at) return ['already', $user];
        if (!$user->email_verification_token || !hash_equals($user->email_verification_token, hash('sha256', $token))) {
            return ['invalid', $user];
        }
        if (!$user->email_verification_expires_at || now()->greaterThan($user->email_verification_expires_at)) {
            return ['expired', $user];
        }
        $user->forceFill([
            'email_verified_at'             => now(),
            'email_verification_token'      => null, // single use
            'email_verification_expires_at' => null,
        ])->save();
        return ['verified', $user];
    }

    // Easy to read out loud or type: no 0/O, 1/l/I. 12 random characters
    // from a 54-letter alphabet, e.g. "Kp7d-Rm4x-Tq9w".
    public static function generatePassword(): string {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $temp = '';
        for ($n = 0; $n < 12; $n++) $temp .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return substr($temp, 0, 4) . '-' . substr($temp, 4, 4) . '-' . substr($temp, 8, 4);
    }

    // Sets a new temporary password, signs the person out everywhere and
    // emails it to them. Returns [password, emailed].
    public function issueTemporaryPassword(User $user, ?User $by, bool $isReset): array {
        $temp = self::generatePassword();
        $expires = now()->addHours(self::TEMP_PASSWORD_HOURS);
        $user->forceFill([
            'password'                 => Hash::make($temp . self::pepper()),
            'must_change_password'     => true,
            'temp_password_expires_at' => $expires,
        ])->save();
        $user->tokens()->delete();

        $emailed = false;
        try {
            Mail::to($user->email)->send(new TemporaryPasswordMail(
                name: $user->name ?: 'there',
                email: $user->email,
                password: $temp,
                expires: $expires->timezone('Asia/Manila')->format('F j, Y g:i A') . ' (PH time)',
                by: $by ? "{$by->name} ({$this->roleName($by)})" : 'Your ThesisGuard administrator',
                isReset: $isReset,
                loginUrl: config('app.frontend_url') . '/login',
            ));
            $emailed = true;
        } catch (Throwable $e) {
            Log::warning("Failed to email temporary password to user {$user->id}: {$e->getMessage()}");
        }
        return [$temp, $emailed];
    }

    private function roleName(User $user): string {
        return match ($user->role) {
            'admin' => 'administrator',
            default => (string) $user->role,
        };
    }
}
