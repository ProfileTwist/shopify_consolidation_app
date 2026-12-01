<?php

namespace App\Http\Controllers;

use App\Mail\LoginCodeMail;
use App\Models\PartnerUser;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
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

    /**
     * Email a 6-digit sign-in code. Always answers the same way, whether or not
     * the email has an account, so the endpoint can't be used to probe for users.
     */
    public function requestCode(Request $request): JsonResponse
    {
        $email = strtolower(trim($request->validate(['email' => ['required', 'email']])['email']));

        $exists = User::where('email', $email)->exists() || PartnerUser::where('email', $email)->exists();
        if ($exists) {
            DB::table('login_codes')->where('email', $email)->whereNull('used_at')->delete();

            $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            DB::table('login_codes')->insert([
                'email' => $email,
                'code_hash' => Hash::make($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            Mail::to($email)->send(new LoginCodeMail($code, self::CODE_TTL_MINUTES));
        }

        return response()->json(['message' => 'If that email has an account, a sign-in code is on its way.']);
    }

    /** Exchange an emailed code for a Sanctum token (same payload as login()). */
    public function verifyCode(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'code' => ['required', 'digits:6'],
        ]);
        $email = strtolower(trim($data['email']));

        $row = DB::table('login_codes')
            ->where('email', $email)->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->latest('id')->first();

        $fail = fn () => throw ValidationException::withMessages(['code' => ['That code is invalid or has expired.']]);

        if (! $row || $row->attempts >= self::CODE_MAX_ATTEMPTS) {
            $fail();
        }
        if (! Hash::check($data['code'], $row->code_hash)) {
            DB::table('login_codes')->where('id', $row->id)->increment('attempts');
            $fail();
        }
        DB::table('login_codes')->where('id', $row->id)->update(['used_at' => now(), 'updated_at' => now()]);

        if ($staff = User::where('email', $email)->first()) {
            return response()->json([
                'token' => $staff->createToken('spa')->plainTextToken,
                'user' => $this->staffPayload($staff),
            ]);
        }
        if ($partner = PartnerUser::where('email', $email)->first()) {
            return response()->json([
                'token' => $partner->createToken('partner')->plainTextToken,
                'user' => $this->partnerPayload($partner),
            ]);
        }

        $fail();
    }

    private const CODE_TTL_MINUTES = 10;
    private const CODE_MAX_ATTEMPTS = 5;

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
