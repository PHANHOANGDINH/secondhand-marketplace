<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\GoogleLoginRequest;
use App\Http\Resources\AuthUserResource;
use App\Services\GoogleSignInService;
use App\Services\TemporaryPasswordService;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/** API đăng nhập bằng Google. */
class GoogleAuthController extends Controller
{
    /**
     * Đăng nhập hoặc tạo tài khoản bằng Google.
     *
     * Signs in (linking or creating the account) with the access token from Google's account chooser.
     */
    public function login(GoogleLoginRequest $request, GoogleSignInService $google, TemporaryPasswordService $temporary): AuthUserResource
    {
        abort_if(Auth::guard('web')->check(), 409, 'Already authenticated.');
        if (! $google->configured()) {
            throw new HttpResponseException(response()->json(['message' => 'Google sign-in is not configured.', 'code' => 'GOOGLE_NOT_CONFIGURED'], 503));
        }
        $claims = $google->verify($request->validated('access_token'));
        if ($claims === null) {
            throw ValidationException::withMessages(['access_token' => ['The Google sign-in could not be verified.']]);
        }
        $user = $google->resolve($claims);
        if ($user === null) {
            throw new HttpResponseException(response()->json(['message' => 'This email cannot be signed in with this Google account.', 'code' => 'GOOGLE_ACCOUNT_CONFLICT'], 409));
        }
        if ($user->status !== UserStatus::ACTIVE) {
            throw new HttpResponseException(response()->json(['message' => 'This account is not active.', 'code' => 'ACCOUNT_INACTIVE'], 403));
        }
        $temporary->discard($user);
        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return new AuthUserResource($user);
    }
}
