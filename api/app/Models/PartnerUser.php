<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

/**
 * A partner admin login. Belongs to a partner organization (not a single store)
 * and has a role on that partner (admin / manager / viewer). Sees all of the
 * partner's stores.
 */
class PartnerUser extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $fillable = ['partner_id', 'name', 'email', 'password', 'role'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    /**
     * Ids of every store under this user's partner (what they may see).
     */
    public function storeIds(): array
    {
        return Store::where('partner_id', $this->partner_id)->pluck('id')->all();
    }
}
