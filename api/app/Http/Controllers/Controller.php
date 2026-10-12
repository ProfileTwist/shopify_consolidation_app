<?php

namespace App\Http\Controllers;

use App\Models\PartnerUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

abstract class Controller
{
    /**
     * Restrict a query to the current partner's stores when a partner admin is
     * signed in. Internal staff (User) see everything; a partner admin
     * (PartnerUser) sees every store under their partner organization.
     */
    protected function scopeToVendor(Builder $query, Request $request, string $column = 'store_id'): Builder
    {
        $user = $request->user();

        if ($user instanceof PartnerUser) {
            $query->whereIn($column, $user->storeIds() ?: [0]);
        }

        return $query;
    }

    /**
     * Abort with 404 if a partner admin reaches a record outside their partner's stores.
     */
    protected function authorizeStoreAccess(Request $request, ?int $storeId): void
    {
        $user = $request->user();

        if ($user instanceof PartnerUser && ! in_array($storeId, $user->storeIds(), true)) {
            abort(404);
        }
    }
}
