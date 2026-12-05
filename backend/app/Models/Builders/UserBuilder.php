<?php

namespace App\Models\Builders;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

class UserBuilder extends Builder
{
    private const PRIVILEGE_FIELDS = [
        'role',
        'store_id',
        'is_primary',
        'activation_status',
        'activated_at',
        'activation_expires_at',
    ];

    private const SESSION_LIFECYCLE_FIELDS = ['deleted_at', 'session_generation'];

    public function delete()
    {
        throw new LogicException('Delete users individually through UserSessionRevocationService.');
    }

    public function forceDelete()
    {
        throw new LogicException('Force deleting users is not supported.');
    }

    public function restore()
    {
        throw new LogicException('Restore users individually through UserSessionRevocationService.');
    }

    public function update(array $values)
    {
        $columns = array_map($this->normalizeColumn(...), array_keys($values));
        $user = $this->getModel();

        $this->assertSafeBulkUpdate($columns, $user instanceof User && $user->allowsExplicitModelUpdate());

        $updatesLifecycle = array_intersect(self::SESSION_LIFECYCLE_FIELDS, $columns) !== [];
        if ($updatesLifecycle && (! $user instanceof User || ! $user->allowsSessionLifecycleMutation())) {
            throw new LogicException('User lifecycle fields may only be changed by UserSessionRevocationService.');
        }

        return parent::update($values);
    }

    public function upsert(array $values, $uniqueBy, $update = null)
    {
        if ($values === []) {
            return 0;
        }

        $rows = is_array(reset($values)) ? $values : [$values];
        $columns = [];
        foreach ($rows as $row) {
            $columns = [...$columns, ...array_keys($row)];
        }
        if (is_array($update)) {
            $columns = [...$columns, ...$update];
        }

        $this->assertSafeBulkUpdate(array_map($this->normalizeColumn(...), $columns), false);

        return parent::upsert($values, $uniqueBy, $update);
    }

    /** @param list<string> $columns */
    private function assertSafeBulkUpdate(array $columns, bool $modelSave): void
    {
        if (array_intersect(self::PRIVILEGE_FIELDS, $columns) !== [] && ! $modelSave) {
            throw new LogicException('User privilege and tenant attributes require an authorized model update.');
        }
    }

    private function normalizeColumn(int|string $column): string
    {
        $column = str_replace(['`', '"', '[', ']'], '', (string) $column);
        $segments = explode('.', $column);

        return strtolower((string) end($segments));
    }
}
