<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

/**
 * Internal staff (admin / manager / viewer) management. Partner admins are
 * managed separately via PartnerController.
 */
class UserController extends Controller
{
    private const INTERNAL_DOMAIN = '@liquorpilot.com';

    public function index(): JsonResponse
    {
        $users = User::with('roles')->orderBy('name')->get()->map(fn (User $u) => $this->payload($u));

        return response()->json(['data' => $users]);
    }

    /** Available staff roles for the assignment dropdown (never includes partner roles). */
    public function roles(): JsonResponse
    {
        return response()->json([
            'data' => Role::whereIn('name', ['admin', 'manager', 'viewer'])->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'manager', 'viewer'])],
        ]);

        $this->assertInternalEmail($data['email']);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
        $user->syncRoles([$data['role']]);

        return response()->json($this->payload($user->load('roles')), 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'password' => ['nullable', 'string', 'min:8'],
            'role' => ['sometimes', Rule::in(['admin', 'manager', 'viewer'])],
        ]);

        if (isset($data['email'])) {
            $this->assertInternalEmail($data['email']);
        }

        $user->fill(array_filter([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
        ]));
        if (! empty($data['password'])) {
            $user->password = Hash::make($data['password']);
        }
        $user->save();

        if (! empty($data['role'])) {
            $user->syncRoles([$data['role']]);
        }

        return response()->json($this->payload($user->load('roles')));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ($request->user()->id === $user->id) {
            return response()->json(['message' => "You can't delete your own account."], 422);
        }

        $user->delete();

        return response()->json(['message' => 'User removed.']);
    }

    /** Internal staff must use a @liquorpilot.com address. */
    private function assertInternalEmail(string $email): void
    {
        if (! str_ends_with(strtolower($email), self::INTERNAL_DOMAIN)) {
            throw ValidationException::withMessages([
                'email' => ['Internal accounts (admin, manager, viewer) must use a @liquorpilot.com email.'],
            ]);
        }
    }

    private function payload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->getRoleNames(),
            'permissions' => $user->getAllPermissions()->pluck('name'),
            'created_at' => $user->created_at,
        ];
    }
}
