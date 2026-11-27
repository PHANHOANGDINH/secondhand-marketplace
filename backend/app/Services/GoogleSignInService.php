<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * "Continue with Google": the browser gets an ID token from Google Identity Services and sends it here.
 * Google checks the signature (tokeninfo); this side checks it was issued for our client id.
 */
class GoogleSignInService
{
    private const TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    private const ISSUERS = ['accounts.google.com', 'https://accounts.google.com'];

    public function __construct(private AuditService $audit) {}

    public function configured(): bool
    {
        return filled(config('services.google.client_id'));
    }

    /**
     * The verified claims (sub, email, name), or null for a token that is invalid, expired,
     * for another app, or without a verified email.
     *
     * @return array{sub: string, email: string, name: string}|null
     */
    public function verify(string $idToken): ?array
    {
        try {
            $response = Http::timeout(10)->acceptJson()->get(self::TOKENINFO_URL, ['id_token' => $idToken]);
        } catch (ConnectionException) {
            return null;
        }
        if (! $response->ok()) {
            return null;
        }
        $claims = $response->json();
        $sub = $claims['sub'] ?? null;
        $email = $claims['email'] ?? null;
        if (! is_array($claims) || ! is_string($sub) || $sub === '' || ! is_string($email) || $email === ''
            || ($claims['aud'] ?? null) !== config('services.google.client_id')
            || ! in_array($claims['iss'] ?? null, self::ISSUERS, true)
            || (int) ($claims['exp'] ?? 0) <= now()->getTimestamp()
            || ! in_array($claims['email_verified'] ?? null, [true, 'true'], true)) {
            return null;
        }

        return ['sub' => $sub, 'email' => Str::lower(trim($email)), 'name' => trim((string) ($claims['name'] ?? ''))];
    }

    /**
     * The account for these claims: the one already linked to the Google id, else the one with the
     * same email (linked now; Google has verified the address), else a new USER account.
     * Returns null when the email belongs to a deleted account or is linked to another Google id.
     */
    public function resolve(array $claims): ?User
    {
        try {
            return $this->findOrCreate($claims);
        } catch (UniqueConstraintViolationException) {
            // A parallel request created or linked the same account first: it is there now.
            return $this->findOrCreate($claims);
        }
    }

    private function findOrCreate(array $claims): ?User
    {
        return DB::transaction(function () use ($claims): ?User {
            $user = User::withTrashed()->where('google_id', $claims['sub'])->lockForUpdate()->first()
                ?? User::withTrashed()->where('email', $claims['email'])->lockForUpdate()->first();
            if ($user?->trashed() || ($user?->google_id !== null && $user?->google_id !== $claims['sub'])) {
                return null;
            }
            if ($user === null) {
                return $this->create($claims);
            }
            if ($user->google_id === null) {
                $user->forceFill(['google_id' => $claims['sub']]);
                if (! $user->hasVerifiedEmail()) {
                    $user->forceFill([
                        'email_verified_at' => now(), 'email_verification_code' => null,
                        'email_verification_code_expires_at' => null, 'email_verification_code_attempts' => 0,
                    ]);
                }
                $user->save();
                $this->audit->record($user, 'users', $user->id, 'user.google_linked', null, null, 'google');
            }

            return $user;
        });
    }

    private function create(array $claims): User
    {
        $name = Str::limit($claims['name'], 100, '');
        if (mb_strlen($name) < 2) {
            $name = Str::limit(Str::before($claims['email'], '@'), 100, '');
        }
        // No password is chosen: a random one nobody knows. "Forgot password" can set a real one.
        $user = new User(['name' => $name, 'email' => $claims['email'], 'password' => Str::random(40)]);
        $user->forceFill([
            'google_id' => $claims['sub'], 'email_verified_at' => now(),
            'role' => UserRole::USER, 'status' => UserStatus::ACTIVE,
        ])->save();
        $this->audit->record($user, 'users', $user->id, 'user.registered_google', null, UserStatus::ACTIVE->value, 'google');

        return $user;
    }
}
