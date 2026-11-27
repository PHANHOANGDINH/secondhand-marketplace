<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAuthTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'test-client.apps.googleusercontent.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withHeaders(['Origin' => 'http://localhost:5173', 'Referer' => 'http://localhost:5173/']);
        config(['services.google.client_id' => self::CLIENT_ID]);
    }

    private function fakeGoogle(array $overrides = [], int $status = 200): void
    {
        Http::preventStrayRequests();
        Http::fake(['oauth2.googleapis.com/tokeninfo*' => Http::response(array_replace([
            'iss' => 'https://accounts.google.com', 'aud' => self::CLIENT_ID, 'sub' => '1234567890',
            'email' => 'Buyer@Gmail.com', 'email_verified' => 'true', 'name' => 'Nguyễn Văn A',
            'exp' => (string) (now()->getTimestamp() + 3600),
        ], $overrides), $status)]);
    }

    private function signIn(array $payload = ['credential' => 'google-id-token'])
    {
        return $this->postJson('/api/v1/auth/google', $payload);
    }

    public function test_new_google_account_creates_a_verified_user_and_signs_in(): void
    {
        $this->fakeGoogle();
        $this->signIn()->assertCreated()->assertJsonPath('data.email', 'buyer@gmail.com')
            ->assertJsonPath('data.name', 'Nguyễn Văn A')->assertJsonPath('data.role', 'USER')
            ->assertJsonPath('data.status', 'ACTIVE')->assertJsonMissingPath('data.google_id');
        $user = User::where('email', 'buyer@gmail.com')->firstOrFail();
        $this->assertSame('1234567890', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $user->id, 'action' => 'user.registered_google']);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'id_token=google-id-token'));
    }

    public function test_existing_email_is_linked_verified_and_keeps_its_password(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'buyer@gmail.com', 'name' => 'Old Name']);
        $this->fakeGoogle();
        $this->signIn()->assertOk()->assertJsonPath('data.id', (string) $user->id)->assertJsonPath('data.name', 'Old Name');
        $user->refresh();
        $this->assertSame('1234567890', $user->google_id);
        $this->assertTrue($user->hasVerifiedEmail());
        $this->assertTrue(Hash::check('LocalDemoOnly2026!', $user->password));
        $this->assertAuthenticatedAs($user, 'web');
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('audit_logs', ['actor_id' => $user->id, 'action' => 'user.google_linked']);
    }

    public function test_linked_google_id_signs_in_even_after_the_gmail_address_changed(): void
    {
        $user = User::factory()->create(['email' => 'old@gmail.com']);
        $user->forceFill(['google_id' => '1234567890'])->save();
        $this->fakeGoogle(['email' => 'new@gmail.com']);
        $this->signIn()->assertOk()->assertJsonPath('data.id', (string) $user->id);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'user.google_linked']);
    }

    public function test_tokens_that_fail_verification_are_rejected(): void
    {
        $cases = [
            'other app' => [['aud' => 'someone-else.apps.googleusercontent.com'], 200],
            'unverified email' => [['email_verified' => 'false'], 200],
            'wrong issuer' => [['iss' => 'https://evil.example'], 200],
            'expired' => [['exp' => (string) (now()->getTimestamp() - 1)], 200],
            'invalid token' => [['error' => 'invalid_token'], 400],
        ];
        foreach ($cases as $case => [$overrides, $status]) {
            $this->fakeGoogle($overrides, $status);
            $this->signIn()->assertUnprocessable()->assertJsonValidationErrors(['credential']);
            $this->assertGuest('web');
            $this->assertDatabaseCount('users', 0);
        }
    }

    public function test_missing_credential_is_a_validation_error_without_calling_google(): void
    {
        $this->fakeGoogle();
        $this->signIn([])->assertUnprocessable()->assertJsonValidationErrors(['credential']);
        Http::assertNothingSent();
    }

    public function test_suspended_account_is_not_signed_in(): void
    {
        User::factory()->create(['email' => 'buyer@gmail.com', 'status' => UserStatus::SUSPENDED]);
        $this->fakeGoogle();
        $this->signIn()->assertForbidden()->assertJsonPath('code', 'ACCOUNT_INACTIVE');
        $this->assertGuest('web');
    }

    public function test_email_linked_to_another_google_account_or_deleted_is_refused(): void
    {
        $other = User::factory()->create(['email' => 'buyer@gmail.com']);
        $other->forceFill(['google_id' => 'another-sub'])->save();
        $this->fakeGoogle();
        $this->signIn()->assertConflict()->assertJsonPath('code', 'GOOGLE_ACCOUNT_CONFLICT');
        $this->assertSame('another-sub', $other->refresh()->google_id);

        $deleted = User::factory()->create(['email' => 'gone@gmail.com']);
        $deleted->delete();
        $this->fakeGoogle(['email' => 'gone@gmail.com', 'sub' => '999']);
        $this->signIn()->assertConflict();
        $this->assertGuest('web');
        $this->assertDatabaseCount('users', 2);
    }

    public function test_unconfigured_google_sign_in_answers_503(): void
    {
        config(['services.google.client_id' => null]);
        $this->fakeGoogle();
        $this->signIn()->assertStatus(503)->assertJsonPath('code', 'GOOGLE_NOT_CONFIGURED');
        Http::assertNothingSent();
    }

    public function test_already_signed_in_session_is_a_conflict(): void
    {
        $this->actingAs(User::factory()->create(), 'web');
        $this->fakeGoogle();
        $this->signIn()->assertConflict();
    }
}
