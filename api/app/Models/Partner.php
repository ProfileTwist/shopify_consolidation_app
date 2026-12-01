<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A partner organization. Owns one or more connected stores and has partner
 * users (with roles on the partner).
 */
class Partner extends Model
{
    protected $fillable = ['name', 'is_active', 'sync_interval_seconds', 'connect_token', 'shopify_app'];

    protected static function booted(): void
    {
        // Every partner gets a public connect token for self-serve store onboarding.
        static::creating(function (Partner $partner) {
            $partner->connect_token ??= Str::random(40);
        });
    }

    /** Public self-serve connect link to share with a client/store owner. */
    public function connectUrl(): string
    {
        return rtrim(config('shopify.frontend_url'), '/') . '/connect/' . $this->connect_token;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'sync_interval_seconds' => 'integer',
        ];
    }

    public function stores(): HasMany
    {
        return $this->hasMany(Store::class);
    }

    public function partnerUsers(): HasMany
    {
        return $this->hasMany(PartnerUser::class);
    }
}
