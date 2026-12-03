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
 * Đăng nhập bằng Google.
 *
 * "Continue with Google": the browser opens Google's account chooser (OAuth token client) and sends the
 * access token here. tokeninfo proves the token was issued to our client id and is still valid (a token
 * from another app must not sign in); userinfo gives the account's id, verified email and name.
 */
class GoogleSignInService
{
    private const TOKENINFO_URL = 'https://oauth2.googleapis.com/tokeninfo';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function __construct(private AuditService $audit) {}

    /** Đã cấu hình Google client id hay chưa. */
    public function configured(): bool
    {
        return filled(config('services.google.client_id'));
    }

    /**
     * Kiểm tra token với Google và lấy thông tin tài khoản; null nếu không hợp lệ.
     *
     * The verified profile (sub, email, name), or null for a token that is invalid, expired,
     * issued to another app, or without a verified email.
     *
     * @return array{sub: string, email: string, name: string}|null
     */
    public function verify(string $accessToken): ?array
    {
        try {
            $token = Http::timeout(10)->acceptJson()->get(self::TOKENINFO_URL, ['access_token' => $accessToken]);
            if (! $token->ok()) {
                return null;
            }
            $token = $token->json();
            if (! is_array($token) || ($token['aud'] ?? null) !== config('services.google.client_id')
                || (int) ($token['expires_in'] ?? 0) <= 0) {
                return null;
            }
            $profile = Http::timeout(10)->acceptJson()->withToken($accessToken)->get(self::USERINFO_URL);
        } catch (ConnectionException) {
            return null;
        }
        $profile = $profile->ok() ? $profile->json() : null;
        $sub = $profile['sub'] ?? null;
        $email = $profile['email'] ?? null;
        if (! is_array($profile) || ! is_string($sub) || $sub === '' || ! is_string($email) || $email === ''
            || (isset($token['sub']) && $token['sub'] !== $sub)
            || ! in_array($profile['email_verified'] ?? null, [true, 'true'], true)) {
            return null;
        }

        return ['sub' => $sub, 'email' => Str::lower(trim($email)), 'name' => trim((string) ($profile['name'] ?? ''))];
    }

    /**
     * Tìm tài khoản tương ứng, liên kết theo email hoặc tạo mới.
     *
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

    /** Tìm theo Google id, rồi theo email, cuối cùng mới tạo tài khoản. */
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

    /** Tạo tài khoản mới từ thông tin Google. */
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
