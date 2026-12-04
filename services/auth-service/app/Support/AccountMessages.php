<?php

namespace App\Support;

use App\Models\User;
use App\Models\VerificationCode;
use App\Platform\Http\Internal;
use Illuminate\Support\Facades\Hash;

/**
 * Verification codes and reset links go straight to notification-service over
 * internal HTTP. They are secrets, so they never travel on the event bus.
 */
class AccountMessages
{
    public const CODE_MINUTES = 30;
    public const RESET_MINUTES = 60;

    /** Issue a new email verification code and send it. Returns false if sending failed. */
    public function sendVerificationCode(User $user): bool
    {
        $code = (string) random_int(100000, 999999);

        VerificationCode::where('user_id', $user->id)->where('purpose', 'email')->delete();
        VerificationCode::create([
            'user_id' => $user->id,
            'purpose' => 'email',
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::CODE_MINUTES),
        ]);

        return $this->send('verify_email', $user, ['code' => $code, 'expires_minutes' => self::CODE_MINUTES]);
    }

    public function sendPasswordReset(User $user, string $token): bool
    {
        $url = rtrim(config('platform.frontend_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]);

        return $this->send('password_reset', $user, ['reset_url' => $url, 'expires_minutes' => self::RESET_MINUTES]);
    }

    private function send(string $template, User $user, array $data): bool
    {
        try {
            $response = Internal::http()->post('/api/internal/notifications/send', [
                'template' => $template,
                'to' => ['user_id' => $user->id, 'email' => $user->email, 'name' => $user->name],
                'data' => $data,
            ]);

            if (! $response->successful()) {
                logger()->error("notification-service refused {$template}", ['status' => $response->status()]);
            }

            return $response->successful();
        } catch (\Throwable $e) {
            report($e);

            return false;
        }
    }
}
