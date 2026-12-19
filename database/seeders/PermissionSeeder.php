<?php

namespace Database\Seeders;

use App\Support\WorkspaceRoles;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Create every "{area}.{action}" permission. Roles are created per workspace when it is created.
     */
    public function run(): void
    {
        WorkspaceRoles::ensurePermissionsExist();
    }
}
