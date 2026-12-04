<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\VerificationCode;
use App\Platform\Events\Events;
use App\Support\AccountMessages;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rules\Password as PasswordRule;

class AuthController extends Controller
{
    public function __construct(private readonly AccountMessages $messages) {}

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
        ]);

        $user = DB::transaction(function () use ($validated) {
            $user = User::create($validated);
            Events::publish('user.registered', ['user_id' => $user->id, 'name' => $user->name, 'email' => $user->email]);

            return $user;
        });

        $sent = $this->messages->sendVerificationCode($user);
        $token = $user->createToken('auth-token')->plainTextToken;

        return response()->json([
            'message' => $sent
                ? 'Account created. We sent a 6-digit code to your email.'
                : 'Account created. We could not send the verification email just now; request a new code in a minute.',
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => $user->refresh()->toIdentity(),
        ], 201);
    }

    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $validated['email'])->first();

        // Hash even when the user does not exist, so timing does not reveal registered emails.
        $valid = Hash::check($validated['password'], $user?->password ?? '$2y$12$abcdefghijklmnopqrstuuJ3a6fN6YhB1r3v0j8m3lq9mJ5Y9i2Gi');

        if (! $user || ! $valid) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        return response()->json([
            'message' => 'Login successful.',
            'token' => $user->createToken('auth-token')->plainTextToken,
            'token_type' => 'Bearer',
            'user' => $user->toIdentity(),
        ]);
    }

    public function user(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()->toIdentity()]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function verifyEmail(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();

        if ($user->email_verified) {
            return response()->json(['message' => 'Email already verified.', 'user' => $user->toIdentity()]);
        }

        $record = VerificationCode::where('user_id', $user->id)->where('purpose', 'email')->latest('id')->first();

        if (! $record || $record->expires_at->isPast() || $record->attempts >= 5) {
            return response()->json(['message' => 'This code has expired. Request a new one.'], 422);
        }

        if (! Hash::check($data['code'], $record->code_hash)) {
            $record->increment('attempts');

            return response()->json(['message' => 'That code is not right.', 'attempts_left' => max(0, 5 - $record->attempts)], 422);
        }

        $user->forceFill(['email_verified_at' => now()])->save();
        $record->delete();

        return response()->json(['message' => 'Email verified.', 'user' => $user->toIdentity()]);
    }

    public function resendVerification(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified) {
            return response()->json(['message' => 'Email already verified.']);
        }

        $sent = $this->messages->sendVerificationCode($user);

        return response()->json(['message' => $sent ? 'We sent a new code.' : 'We could not send the email just now. Try again shortly.'], $sent ? 200 : 503);
    }

    /** Always 200, so it never reveals whether an email is registered. */
    public function forgotPassword(Request $request): JsonResponse
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        if ($user = User::where('email', $data['email'])->first()) {
            $this->messages->sendPasswordReset($user, Password::broker()->createToken($user));
        }

        return response()->json(['message' => 'If that email has an account, a reset link is on its way.']);
    }

    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', PasswordRule::min(8), 'confirmed'],
        ]);

        $status = Password::broker()->reset($data, function (User $user, string $password) {
            $user->forceFill(['password' => $password])->save();
            $user->tokens()->delete(); // sign out everywhere
            event(new PasswordReset($user));
        });

        return $status === Password::PASSWORD_RESET
            ? response()->json(['message' => 'Password changed. Sign in with your new password.'])
            : response()->json(['message' => 'This reset link is invalid or has expired.'], 422);
    }
}
