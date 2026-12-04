<?php

namespace App\Http\Controllers;

use App\Models\UserProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        return response()->json($this->profile($request)->toApi());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+\d{10,15}$/'],
            'avatar' => ['sometimes', 'nullable', 'url', 'max:500'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ], ['phone.regex' => 'Use the international format, for example +2348012345678.']);

        $profile = $this->profile($request);
        $profile->update($data);

        return response()->json($profile->toApi());
    }

    /**
     * Created from user.registered; created here too if that event has not arrived yet.
     */
    private function profile(Request $request): UserProfile
    {
        $user = $request->user();

        return UserProfile::firstOrCreate(['user_id' => $user->id], ['name' => $user->name]);
    }
}
