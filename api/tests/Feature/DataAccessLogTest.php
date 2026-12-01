<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class DataAccessLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_viewing_orders_is_logged(): void
    {
        $user = User::factory()->create(['email' => 'staff@example.com']);
        $user->givePermissionTo(Permission::findOrCreate('view orders', 'web'));

        $this->actingAs($user)->getJson('/api/orders?search=smith');

        $row = DB::table('data_access_logs')->first();
        $this->assertNotNull($row);
        $this->assertSame('user', $row->actor_type);
        $this->assertSame($user->id, (int) $row->actor_id);
        $this->assertSame('/api/orders', $row->path);
        $this->assertSame('search=smith', $row->query);
    }

    public function test_non_personal_routes_are_not_logged(): void
    {
        $user = User::factory()->create();
        $user->givePermissionTo(Permission::findOrCreate('view orders', 'web'));

        $this->actingAs($user)->getJson('/api/products');

        $this->assertSame(0, DB::table('data_access_logs')->count());
    }
}
