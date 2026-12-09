<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local permanent administrator (specification §4.4, architecture §8.3).
 *
 * Never creates a default password: the row is only written when
 * HSE_LOCAL_ADMIN_PASSWORD_HASH (a bcrypt/argon hash) is present in the
 * environment. Otherwise the seeder is a no-op and the operator must run
 * `php artisan hse:create-local-admin`.
 */
class LocalAdminSeeder extends Seeder
{
    public function run(): void
    {
        $username = mb_strtolower(trim((string) config('cod.local_admin.username')));
        $passwordHash = (string) env('HSE_LOCAL_ADMIN_PASSWORD_HASH', '');

        if ($username === '' || $passwordHash === '') {
            $this->command?->warn('LocalAdminSeeder skipped: HSE_LOCAL_ADMIN_PASSWORD_HASH is not set.');

            return;
        }

        User::updateOrCreate(
            ['username' => $username],
            [
                'ad_guid' => null,
                'display_name' => (string) config('cod.local_admin.display_name'),
                'email' => null,
                'service' => null,
                'role' => UserRole::Admin,
                'is_local_admin' => true,
                'is_active' => true,
                'locale' => config('cod.ui.default_locale'),
                'theme' => config('cod.ui.default_theme'),
                'password' => $passwordHash,
            ]
        );
    }
}
