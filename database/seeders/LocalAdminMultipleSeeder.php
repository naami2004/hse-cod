<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Create multiple local permanent administrators from environment variables.
 *
 * Reads HSE_LOCAL_ADMIN_PASSWORD_HASH_*, HSE_LOCAL_ADMIN_USERNAME_* and
 * HSE_LOCAL_ADMIN_DISPLAY_NAME_* pairs and creates/update the corresponding
 * user rows. Designed to be called by the operator script that generates the
 * passwords.
 */
class LocalAdminMultipleSeeder extends Seeder
{
    public function run(): void
    {
        $env = $this->loadEnv();
        $userCreated = false;

        foreach ($env as $key => $value) {
            if (preg_match('/^HSE_LOCAL_ADMIN_PASSWORD_HASH_(.+)$/', $key, $matches)) {
                $suffix = $matches[1];
                $usernameKey = "HSE_LOCAL_ADMIN_USERNAME_{$suffix}";
                $displayNameKey = "HSE_LOCAL_ADMIN_DISPLAY_NAME_{$suffix}";

                $username = $env[$usernameKey] ?? null;
                $displayName = $env[$displayNameKey] ?? null;
                $passwordHash = $value;

                if ($username === null || $displayName === null || $passwordHash === null) {
                    $this->command?->warn("Skipping incomplete user entry: {$suffix}");

                    continue;
                }

                $username = mb_strtolower(trim($username));
                $displayName = trim($displayName);

                if ($username === '' || $passwordHash === '') {
                    $this->command?->warn("Empty username or password hash for: {$suffix}");

                    continue;
                }

                User::updateOrCreate(
                    ['username' => $username],
                    [
                        'ad_guid' => null,
                        'display_name' => $displayName,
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

                $this->command?->info("Created/updated local admin: {$username}");
                $userCreated = true;
            }
        }

        if (! $userCreated) {
            $this->command?->warn('No local admin accounts were created. Ensure HSE_LOCAL_ADMIN_PASSWORD_HASH_* entries exist in .env.');
        }
    }

    /**
     * Load environment variables from .env file.
     */
    private function loadEnv(): array
    {
        $env = [];

        $file = base_path('.env');

        if (! file_exists($file)) {
            return $env;
        }

        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (str_starts_with(trim($line), '#')) {
                continue;
            }

            [$key, $value] = array_pad(explode('=', $line, 2), 2, '');
            $key = trim($key);
            $value = trim($value);

            // Remove surrounding quotes if present
            if (strlen($value) > 1 && ($value[0] === "'" || $value[0] === '"')) {
                $value = trim($value, $value[0]);
            }

            $env[$key] = $value;
        }

        return $env;
    }
}
