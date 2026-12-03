<?php

use App\Enums\PlatformRole;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Platform permissions for Legal Tools content management (existing databases; fresh installs get
 * them from PlatformRolesSeeder): legal_content.manage (write, edit, submit for review) and
 * legal_content.publish (review, publish, archive). Super Admin and Admin get both, Support manage.
 */
return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $manage = Permission::findOrCreate('legal_content.manage', 'web');
        $publish = Permission::findOrCreate('legal_content.publish', 'web');

        foreach ([PlatformRole::SuperAdmin->value, PlatformRole::Admin->value] as $name) {
            Role::query()->where('name', $name)->where('guard_name', 'web')->first()?->givePermissionTo([$manage, $publish]);
        }
        Role::query()->where('name', PlatformRole::Support->value)->where('guard_name', 'web')->first()?->givePermissionTo($manage);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::query()->whereIn('name', ['legal_content.manage', 'legal_content.publish'])->where('guard_name', 'web')->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
