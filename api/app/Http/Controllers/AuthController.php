<?php

namespace App\Http\Controllers;

use App\Models\PartnerUser;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Issue a Sanctum token for valid credentials. Checks internal staff first,
     * then partner admins — both use the same login screen.
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $staff = User::where('email', $data['email'])->first();
        if ($staff && Hash::check($data['password'], $staff->password)) {
            return response()->json([
                'token' => $staff->createToken('spa')->plainTextToken,
                'user' => $this->staffPayload($staff),
            ]);
        }

        $partner = PartnerUser::where('email', $data['email'])->first();
        if ($partner && Hash::check($data['password'], $partner->password)) {
            return response()->json([
                'token' => $partner->createToken('partner')->plainTextToken,
                'user' => $this->partnerPayload($partner),
            ]);
        }

        throw ValidationException::withMessages([
            'email' => ['The provided credentials are incorrect.'],
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json(
            $user instanceof PartnerUser ? $this->partnerPayload($user) : $this->staffPayload($user)
        );
    }

    protected function staffPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'type' => 'staff',
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'partner' => null,
            'connect_url' => null,
        ];
    }

    protected function partnerPayload(PartnerUser $user): array
    {
        $user->loadMissing('partner');

        return [
            'id' => $user->id,
            'type' => 'partner',
            'name' => $user->name,
            'email' => $user->email,
            'roles' => [$user->role],
            'permissions' => [],
            'partner' => $user->partner ? ['id' => $user->partner->id, 'name' => $user->partner->name] : null,
            // Partner admins can share this self-serve connect link with store owners.
            'connect_url' => ($user->role === 'admin' && $user->partner) ? $user->partner->connectUrl() : null,
        ];
    }
}
