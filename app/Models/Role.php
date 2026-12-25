<?php

namespace App\Models;

use App\Enums\BuiltInRole;
use App\Models\Concerns\LogsChanges;
use Spatie\Permission\Models\Role as BaseRole;

/**
 * @property string $name
 * @property string|null $name_bn
 */
class Role extends BaseRole
{
    use LogsChanges;

    public function isSuperAdmin(): bool
    {
        return $this->name === BuiltInRole::SuperAdmin->value;
    }

    public function isBuiltIn(): bool
    {
        return BuiltInRole::tryFrom($this->name) !== null;
    }

    public function auditModule(): string
    {
        return 'roles';
    }

    public function auditLabel(): string
    {
        return $this->name;
    }

    /** @return list<string> */
    public function auditIgnored(): array
    {
        return ['guard_name'];
    }
}
