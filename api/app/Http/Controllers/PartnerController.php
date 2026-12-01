<?php

namespace App\Http\Controllers;

use App\Models\Partner;
use App\Models\PartnerUser;
use App\Models\Store;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Admin "Manage partners" area. Staff-only (gated on the routes). A partner is an
 * organization that owns one or more stores and has partner users (with roles).
 */
class PartnerController extends Controller
{
    private const PARTNER_ROLES = ['admin', 'manager', 'viewer'];

    public function index(): JsonResponse
    {
        $partners = Partner::query()
            ->with([
                'stores' => fn ($q) => $q->withCount(['orders', 'payouts', 'products'])->orderBy('name'),
                'partnerUsers' => fn ($q) => $q->orderBy('name'),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (Partner $p) => $this->partnerPayload($p));

        // Stores not yet assigned to any partner (for the "attach store" picker).
        $unassigned = Store::whereNull('partner_id')->orderBy('name')
            ->get(['id', 'name', 'shop_domain']);

        return response()->json(['data' => $partners, 'unassigned_stores' => $unassigned]);
    }

    /** One partner org with its stores (Shopify connections) + logins. */
    public function show(Partner $partner): JsonResponse
    {
        $unassigned = Store::whereNull('partner_id')->orderBy('name')->get(['id', 'name', 'shop_domain']);

        return response()->json([
            'data' => $this->partnerPayload($this->reload($partner)),
            'unassigned_stores' => $unassigned,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sync_interval_seconds' => ['sometimes', 'integer', 'min:5', 'max:86400'],
        ]);

        // Default new partners to a daily sync.
        $data['sync_interval_seconds'] ??= 86400;
        $partner = Partner::create($data);

        return response()->json($this->partnerPayload($partner->load('stores', 'partnerUsers')), 201);
    }

    public function update(Request $request, Partner $partner): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'sync_interval_seconds' => ['sometimes', 'integer', 'min:5', 'max:86400'],
            // Which Shopify app this partner's stores connect through (null = main app).
            'shopify_app' => ['sometimes', 'nullable', Rule::in(array_keys(config('shopify.extra_apps') ?? []))],
        ]);

        $partner->update($data);

        return response()->json($this->partnerPayload($this->reload($partner)));
    }

    public function destroy(Partner $partner): JsonResponse
    {
        // Stores detach (partner_id -> null via FK); partner users cascade delete.
        $partner->delete();

        return response()->json(['message' => 'Partner removed.']);
    }

    /** Attach an existing (unassigned) store to this partner. */
    public function attachStore(Request $request, Partner $partner): JsonResponse
    {
        $data = $request->validate([
            'store_id' => ['required', Rule::exists('stores', 'id')],
        ]);

        Store::where('id', $data['store_id'])->update(['partner_id' => $partner->id]);

        return response()->json($this->partnerPayload($this->reload($partner)));
    }

    /** Detach a store from this partner. */
    public function detachStore(Partner $partner, Store $store): JsonResponse
    {
        if ($store->partner_id === $partner->id) {
            $store->update(['partner_id' => null]);
        }

        return response()->json($this->partnerPayload($this->reload($partner)));
    }

    /** Create a partner-admin login under this partner, with a role. */
    public function storeUser(Request $request, Partner $partner): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:partner_users,email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(self::PARTNER_ROLES)],
        ]);

        if (str_ends_with(strtolower($data['email']), '@liquorpilot.com')) {
            throw ValidationException::withMessages([
                'email' => ['Partner logins cannot use a @liquorpilot.com email (that domain is for internal staff).'],
            ]);
        }

        $user = PartnerUser::create([
            'partner_id' => $partner->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $data['role'],
        ]);

        return response()->json($this->userPayload($user), 201);
    }

    public function updateUser(Request $request, PartnerUser $partnerUser): JsonResponse
    {
        $data = $request->validate([
            'role' => ['required', Rule::in(self::PARTNER_ROLES)],
        ]);

        $partnerUser->update($data);

        return response()->json($this->userPayload($partnerUser));
    }

    public function destroyUser(PartnerUser $partnerUser): JsonResponse
    {
        $partnerUser->delete();

        return response()->json(['message' => 'Partner login removed.']);
    }

    /** Mint a token to view the app as this partner admin (in a new window). */
    public function impersonate(PartnerUser $partnerUser): JsonResponse
    {
        return response()->json([
            'token' => $partnerUser->createToken('impersonation')->plainTextToken,
            'user' => $this->userPayload($partnerUser),
        ]);
    }

    private function reload(Partner $partner): Partner
    {
        return $partner->fresh()->load([
            'stores' => fn ($q) => $q->withCount(['orders', 'payouts', 'products'])->orderBy('name'),
            'partnerUsers' => fn ($q) => $q->orderBy('name'),
        ]);
    }

    private function partnerPayload(Partner $partner): array
    {
        $stores = $partner->stores ?? collect();

        return [
            'id' => $partner->id,
            'name' => $partner->name,
            'is_active' => $partner->is_active,
            'sync_interval_seconds' => $partner->sync_interval_seconds,
            'shopify_app' => $partner->shopify_app,
            'connect_url' => $partner->connectUrl(),
            'orders_count' => $stores->sum('orders_count'),
            'payouts_count' => $stores->sum('payouts_count'),
            'products_count' => $stores->sum('products_count'),
            'stores' => $stores->map(fn (Store $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'shop_domain' => $s->shop_domain,
                'status' => $s->status,
                'last_synced_at' => $s->last_synced_at,
                'orders_count' => $s->orders_count ?? 0,
                'payouts_count' => $s->payouts_count ?? 0,
                'products_count' => $s->products_count ?? 0,
            ])->values(),
            'users' => ($partner->partnerUsers ?? collect())->map(fn (PartnerUser $u) => $this->userPayload($u))->values(),
        ];
    }

    private function userPayload(PartnerUser $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'partner_id' => $user->partner_id,
        ];
    }
}
