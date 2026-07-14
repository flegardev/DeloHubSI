<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleAndPermissionSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            RoleName::Candidate->value => ['label' => 'Candidate', 'description' => 'Searches and applies for jobs.'],
            RoleName::Employer->value => ['label' => 'Employer', 'description' => 'Manages a company and its vacancies.'],
            RoleName::Admin->value => ['label' => 'Administrator', 'description' => 'Moderates and administers the platform.'],
        ];

        $permissions = [
            'jobs.apply' => 'Apply for a published vacancy.',
            'jobs.manage' => 'Create and manage company vacancies.',
            'platform.admin' => 'Access platform administration.',
        ];

        foreach ($roles as $name => $attributes) {
            Role::query()->updateOrCreate(['name' => $name], $attributes);
        }

        foreach ($permissions as $name => $description) {
            Permission::query()->updateOrCreate(['name' => $name], ['description' => $description]);
        }

        Role::query()->where('name', RoleName::Candidate->value)->firstOrFail()
            ->permissions()->sync(Permission::query()->where('name', 'jobs.apply')->pluck('id'));
        Role::query()->where('name', RoleName::Employer->value)->firstOrFail()
            ->permissions()->sync(Permission::query()->where('name', 'jobs.manage')->pluck('id'));
        Role::query()->where('name', RoleName::Admin->value)->firstOrFail()
            ->permissions()->sync(Permission::query()->pluck('id'));
    }
}
