<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class UserGroupSeeder extends Seeder
{
    public function run(): void
    {
        $role = Role::firstOrCreate(
            ['name' => 'super_admin', 'guard_name' => 'web'],
            ['description' => 'Group sistem dengan akses penuh.']
        );
        $role->update(['description' => 'Group sistem dengan akses penuh.', 'is_active' => true]);

        $groups = [
            'Surabaya' => 'Tim operasional cabang Surabaya.',
            'Jakarta' => 'Tim operasional cabang Jakarta.',
            'Finance AR' => 'Tim Finance AR pusat.',
        ];

        foreach ($groups as $name => $description) {
            Role::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['description' => $description, 'is_active' => true]
            );
        }
    }
}
