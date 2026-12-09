<?php

namespace App\Http\Controllers\Admin;

use App\Models\Cod;
use App\Models\CodDepartmentLink;
use App\Models\Department;
use App\Models\User;
use Closure;

/**
 * Departments cannot be deleted while users, CODs or department links point
 * at them (architecture §5.1).
 */
class DepartmentController extends ReferenceController
{
    protected function definition(): array
    {
        return [
            'model' => Department::class,
            'key' => 'departments',
            'route' => 'admin.departments',
            'table' => 'departments',
            'columns' => ['code', 'name_fr', 'name_en', 'name_ar', 'notification_emails', 'is_active'],
            'extra' => [
                'notification_emails' => ['nullable', 'string', 'max:2000', function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || trim((string) $value) === '') {
                        return;
                    }

                    foreach (explode(',', (string) $value) as $part) {
                        $part = trim($part);

                        if ($part !== '' && filter_var($part, FILTER_VALIDATE_EMAIL) === false) {
                            $fail(__('admin.common.notification_emails_invalid'));

                            return;
                        }
                    }
                }],
            ],
            'inUse' => fn (Department $department): bool => User::query()->where('department_id', $department->getKey())->exists()
                || Cod::query()->where('observer_department_id', $department->getKey())->exists()
                || Cod::query()->where('responsible_department_id', $department->getKey())->exists()
                || CodDepartmentLink::query()->where('department_id', $department->getKey())->exists(),
        ];
    }
}
