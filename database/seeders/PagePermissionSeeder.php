<?php

namespace Database\Seeders;

use App\Support\PageRegistry;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;

class PagePermissionSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PageRegistry::permissions() as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }
}
