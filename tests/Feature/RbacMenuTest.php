<?php

namespace Tests\Feature;

use App\Models\AcademicYear;
use App\Models\Menu;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RbacSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class RbacMenuTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): User
    {
        $this->seed([RbacSeeder::class, MenuSeeder::class]);

        $admin = User::factory()->create();
        $superAdminRoleId = DB::table('roles')->where('code', 'SUPER_ADMIN')->value('id');

        DB::table('user_role_assignments')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $admin->id,
            'role_id' => $superAdminRoleId,
            'scope_type' => 'YAYASAN',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $admin;
    }

    public function test_menus_endpoint_returns_seeded_menus_with_web_routes_and_api_endpoints(): void
    {
        $admin = $this->createSuperAdmin();

        $res = $this->actingAs($admin, 'api')
            ->getJson('/api/v1/rbac/menus')
            ->assertOk()
            ->assertJsonPath('success', true);

        $menus = $res->json('data');
        $this->assertNotEmpty($menus);

        $unitsMenu = collect($menus)->firstWhere('code', 'master.units');
        $this->assertNotNull($unitsMenu);
        $this->assertContains('/master/units', $unitsMenu['web_routes']);
        $this->assertContains('/master/units/create', $unitsMenu['web_routes']);
        $this->assertNotEmpty($unitsMenu['api_endpoints']);
        $this->assertNotEmpty($unitsMenu['permissions']);
    }

    public function test_store_and_update_role_with_menu_ids_and_permission_ids(): void
    {
        $admin = $this->createSuperAdmin();

        $unitsMenu = Menu::with('permissions')->where('code', 'master.units')->firstOrFail();
        $wavesMenu = Menu::with('permissions')->where('code', 'ppdb.waves')->firstOrFail();

        $readPermIds = [
            $unitsMenu->permissions->firstWhere('action', 'READ')->id,
            $wavesMenu->permissions->firstWhere('action', 'READ')->id,
        ];

        $createRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/rbac/roles', [
                'code' => 'KOORDINATOR_PPDB',
                'name' => 'Koordinator PPDB',
                'scope_mode' => 'UNIT',
                'description' => 'Mengelola gelombang PPDB dan melihat unit',
                'menu_ids' => [$unitsMenu->id, $wavesMenu->id],
                'permission_ids' => $readPermIds,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.code', 'KOORDINATOR_PPDB');

        $roleId = $createRes->json('data.id');
        $this->assertCount(2, $createRes->json('data.menus'));
        $this->assertCount(2, $createRes->json('data.permissions'));

        $this->assertDatabaseHas('role_menus', [
            'role_id' => $roleId,
            'menu_id' => $wavesMenu->id,
            'deleted_at' => null,
        ]);

        // Update role to only have wavesMenu
        $updateRes = $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/rbac/roles/{$roleId}", [
                'menu_ids' => [$wavesMenu->id],
                'permission_ids' => [$wavesMenu->permissions->firstWhere('action', 'READ')->id],
            ])
            ->assertOk();

        $this->assertCount(1, $updateRes->json('data.menus'));
        $this->assertSame('ppdb.waves', $updateRes->json('data.menus.0.code'));

        // List roles includes menus_count and users_count
        $listRes = $this->actingAs($admin, 'api')
            ->getJson('/api/v1/rbac/roles?per_page=50')
            ->assertOk();

        $koord = collect($listRes->json('data'))->firstWhere('id', $roleId);
        $this->assertSame(1, $koord['menus_count']);
        $this->assertSame(1, $koord['permissions_count']);
        $this->assertInstanceOf(Role::class, Role::find($roleId));
    }

    public function test_store_and_update_user_with_role_assignments_and_privileges(): void
    {
        $admin = $this->createSuperAdmin();
        $role = Role::where('code', 'ADMIN_UNIT')->firstOrFail();
        $perm = Permission::firstOrFail();

        $createRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/rbac/users', [
                'name' => 'Operator SMP',
                'email' => 'operator.smp@sekolah.id',
                'password' => 'Secret123!',
                'is_active' => true,
                'role_assignments' => [
                    [
                        'role_id' => $role->id,
                        'assignment_type' => 'MAIN',
                        'scope_type' => 'YAYASAN',
                        'scope_id' => null,
                        'starts_at' => '2026-01-01',
                        'ends_at' => '2026-12-31',
                        'reason' => 'Operator awal',
                    ],
                ],
                'privileges' => [
                    [
                        'permission_id' => $perm->id,
                        'effect' => 'ALLOW',
                        'scope_type' => 'YAYASAN',
                        'scope_id' => null,
                        'reason' => 'Izin khusus sementara',
                    ],
                ],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'operator.smp@sekolah.id');

        $userId = $createRes->json('data.id');
        $this->assertCount(1, $createRes->json('data.role_assignments'));
        $this->assertCount(1, $createRes->json('data.privileges'));

        $this->actingAs($admin, 'api')
            ->patchJson("/api/v1/rbac/users/{$userId}", [
                'name' => 'Operator SMP Updated',
                'role_assignments' => [],
                'privileges' => [],
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Operator SMP Updated')
            ->assertJsonCount(0, 'data.role_assignments')
            ->assertJsonCount(0, 'data.privileges');
    }

    public function test_roles_endpoint_filters_by_scope_and_unit_ids(): void
    {
        $admin = $this->createSuperAdmin();
        $unitA = Unit::create(['code' => 'SMP-F1', 'name' => 'SMP Filter 1', 'level_type' => 'SMP', 'is_active' => true]);
        $unitB = Unit::create(['code' => 'SMA-F2', 'name' => 'SMA Filter 2', 'level_type' => 'SMA', 'is_active' => true]);

        $roleA = Role::create(['code' => 'KHUSUS_SMP_F1', 'name' => 'Khusus SMP F1', 'scope_mode' => 'UNIT', 'unit_id' => $unitA->id, 'is_active' => true]);
        $roleB = Role::create(['code' => 'KHUSUS_SMA_F2', 'name' => 'Khusus SMA F2', 'scope_mode' => 'UNIT', 'unit_id' => $unitB->id, 'is_active' => true]);

        $yayasanRes = $this->actingAs($admin, 'api')
            ->getJson('/api/v1/rbac/roles?scope=YAYASAN&per_page=100')
            ->assertOk();
        $yayasanIds = collect($yayasanRes->json('data'))->pluck('id');
        $this->assertFalse($yayasanIds->contains($roleA->id));
        $this->assertFalse($yayasanIds->contains($roleB->id));

        $unitARes = $this->actingAs($admin, 'api')
            ->getJson("/api/v1/rbac/roles?unit_ids={$unitA->id}&per_page=100")
            ->assertOk();
        $unitAIds = collect($unitARes->json('data'))->pluck('id');
        $this->assertTrue($unitAIds->contains($roleA->id));
        $this->assertFalse($unitAIds->contains($roleB->id));
        $this->assertCount(1, $unitAIds);
    }

    public function test_user_unit_placement_without_role_scopes_me_and_master_queries(): void
    {
        $admin = $this->createSuperAdmin();
        $unitA = Unit::create(['code' => 'TK-P1', 'name' => 'TK Penempatan 1', 'level_type' => 'TK', 'is_active' => true]);
        $unitB = Unit::create(['code' => 'SD-P2', 'name' => 'SD Penempatan 2', 'level_type' => 'SD', 'is_active' => true]);

        AcademicYear::create(['unit_id' => $unitA->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);
        AcademicYear::create(['unit_id' => $unitB->id, 'name' => '2026/2027', 'semester' => 'GANJIL', 'is_active' => true]);

        $createRes = $this->actingAs($admin, 'api')
            ->postJson('/api/v1/rbac/users', [
                'name' => 'Staff TK Tanpa Role',
                'email' => 'staff.tk@sekolah.id',
                'is_active' => true,
                'is_yayasan_scope' => false,
                'unit_ids' => [$unitA->id],
                'role_assignments' => [],
            ])
            ->assertStatus(201);

        $staff = User::findOrFail($createRes->json('data.id'));

        $meRes = $this->actingAs($staff, 'api')
            ->getJson('/api/v1/auth/me')
            ->assertOk();

        $this->assertCount(1, $meRes->json('data.units'));
        $this->assertSame($unitA->id, $meRes->json('data.units.0.id'));

        $ayRes = $this->actingAs($staff, 'api')
            ->getJson('/api/v1/academic-years')
            ->assertOk();
        $this->assertCount(1, $ayRes->json('data'));
        $this->assertSame($unitA->id, $ayRes->json('data.0.unit_id'));

        // Attempting to query unitB still restricts to unitA
        $ayCrossRes = $this->actingAs($staff, 'api')
            ->getJson("/api/v1/academic-years?unit_id={$unitB->id}")
            ->assertOk();
        $this->assertCount(1, $ayCrossRes->json('data'));
        $this->assertSame($unitA->id, $ayCrossRes->json('data.0.unit_id'));
    }
}
