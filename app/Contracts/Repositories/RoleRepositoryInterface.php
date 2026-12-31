<?php

namespace App\Contracts\Repositories;

use App\Models\Role;
use Illuminate\Support\Collection;

interface RoleRepositoryInterface
{
    public function allWithMeta(): Collection;

    public function stats(): array;

    public function permissionCatalog(): Collection;

    public function create(array $attributes, array $permissionIds = []): Role;

    public function update(Role $role, array $attributes, ?array $permissionIds = null): Role;

    public function delete(Role $role): void;

    public function find(int $id): ?Role;
}
