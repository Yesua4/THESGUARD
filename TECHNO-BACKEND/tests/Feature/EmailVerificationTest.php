<?php

namespace Tests\Feature;

use App\Mail\VerifyEmailMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// Self-registration sends a single-use, expiring verification link, and the
// account can't use ThesisGuard until the email is verified.
class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function register(): array
    {
        Mail::fake();
        $this->postJson('/api/register', [
            'last_name' => 'Cruz', 'first_name' => 'Ana', 'email' => 'ana@example.com',
            'password' => 'AnaPassword123', 'student_id' => '2022-0001',
        ])->assertCreated();

        $url = null;
        Mail::assertSent(VerifyEmailMail::class, function ($mail) use (&$url) {
            $url = $mail->url;
            return $mail->hasTo('ana@example.com');
        });
        parse_str(parse_url($url, PHP_URL_QUERY), $q);
        return $q; // email, token
    }

    public function test_registration_sends_a_verification_email_and_blocks_access_until_verified(): void
    {
        $q = $this->register();
        $user = User::where('email', 'ana@example.com')->first();
        $this->assertNull($user->email_verified_at);

        Sanctum::actingAs($user);
        $this->getJson('/api/projects')->assertStatus(403)->assertJsonPath('code', 'email_unverified');
        $this->getJson('/api/me')->assertOk()->assertJsonPath('user.email_verified_at', null);

        $this->postJson('/api/email/verify', $q)->assertOk()->assertJsonPath('status', 'verified');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'email_verified', 'user_id' => $user->id, 'status' => 'success']);
    }

    public function test_link_works_only_once_and_a_wrong_token_is_refused(): void
    {
        $q = $this->register();

        $this->postJson('/api/email/verify', ['email' => $q['email'], 'token' => 'wrong'])->assertStatus(422)->assertJsonPath('status', 'invalid');
        $this->postJson('/api/email/verify', $q)->assertOk()->assertJsonPath('status', 'verified');
        // Used: the token is gone; a second click just says "already verified".
        $this->assertNull(User::where('email', 'ana@example.com')->value('email_verification_token'));
        $this->postJson('/api/email/verify', $q)->assertOk()->assertJsonPath('status', 'already');
    }

    public function test_an_expired_link_is_refused_and_a_new_one_can_be_requested(): void
    {
        $q = $this->register();
        $this->travel(25)->hours();
        $this->postJson('/api/email/verify', $q)->assertStatus(422)->assertJsonPath('status', 'expired');

        $user = User::where('email', 'ana@example.com')->first();
        Mail::fake();
        Sanctum::actingAs($user);
        $this->postJson('/api/email/resend')->assertOk();
        Mail::assertSent(VerifyEmailMail::class);
        // The old link stays dead even after a new one is sent.
        $this->postJson('/api/email/verify', $q)->assertStatus(422);
    }

    public function test_a_verified_account_is_not_blocked(): void
    {
        $user = User::factory()->role('student')->create(); // factory: verified
        Sanctum::actingAs($user);
        $this->getJson('/api/notifications')->assertOk();
    }

    public function test_an_unverified_imported_account_gets_a_link_when_it_signs_in(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->role('student')->create([
            'password' => Hash::make('Imported12345' . env('PASSWORD_PEPPER', '')),
        ]);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Imported12345'])->assertOk();
        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo($user->email));
    }

    public function test_school_registration_also_verifies_the_admins_email(): void
    {
        Mail::fake();
        $this->postJson('/api/schools/register', [
            'school_name' => 'New School', 'school_email' => 'school@example.com',
            'admin_name' => 'Dana Admin', 'admin_email' => 'dana@example.com',
            'admin_password' => 'password12345', 'admin_password_confirmation' => 'password12345',
        ])->assertCreated();

        Mail::assertSent(VerifyEmailMail::class, fn ($m) => $m->hasTo('dana@example.com'));
        $admin = User::where('email', 'dana@example.com')->first();
        $this->assertNull($admin->email_verified_at);
        Sanctum::actingAs($admin);
        $this->getJson('/api/activity-logs')->assertStatus(403)->assertJsonPath('code', 'email_unverified');
    }

    public function test_the_verification_email_is_branded(): void
    {
        $html = (new VerifyEmailMail('Ana', 'https://example.test/verify-email?token=x', 24))->render();
        $this->assertStringContainsString('email-logo.png', $html);
        $this->assertStringContainsString('ThesisGuard', $html);
        $this->assertStringContainsString('expires in 24 hours', $html);
    }
}
