<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class InternalAuthController extends Controller
{
    public function validateToken(Request $request): JsonResponse
    {
        return response()->json(['authenticated' => true, 'user' => $request->user()->toIdentity()]);
    }

    public function show(User $user): JsonResponse
    {
        return response()->json(['data' => $user->toIdentity()]);
    }

    public function roles(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'add' => ['array'],
            'add.*' => [Rule::in(User::ROLES)],
            'remove' => ['array'],
            'remove.*' => [Rule::in(User::ROLES)],
        ]);

        $user->changeRoles($data['add'] ?? [], $data['remove'] ?? []);

        return response()->json(['data' => $user->toIdentity()]);
    }
}
