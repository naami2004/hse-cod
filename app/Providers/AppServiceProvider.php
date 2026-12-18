<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Auth\DirectoryAuthenticator;
use App\Services\Auth\LdapDirectoryAuthenticator;
use App\Services\Auth\LoginService;
use App\Services\Setup\SetupService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DirectoryAuthenticator::class, LdapDirectoryAuthenticator::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user): bool => $user->isAdmin());

        // Login throttling (architecture §8.5): 5/min per username+IP, 20/min per IP.
        RateLimiter::for('login', function (Request $request) {
            $username = LoginService::normaliseUsername((string) $request->input('username'));

            return [
                Limit::perMinute(5)->by($username.'|'.$request->ip()),
                Limit::perMinute(20)->by($request->ip()),
            ];
        });

        // Anonymous COD creation (spec §8.7): 6 per 10 minutes per session+IP
        // and 20 per 10 minutes per IP. Identified users are not limited here.
        RateLimiter::for('cod-create', function (Request $request) {
            if ($request->user() !== null && ! $request->boolean('anonymous')) {
                return Limit::none();
            }

            $session = $request->hasSession() ? $request->session()->getId() : 'no-session';

            return [
                Limit::perMinutes(10, 6)->by('cod-anon|'.$session.'|'.$request->ip()),
                Limit::perMinutes(10, 20)->by('cod-anon-ip|'.$request->ip()),
            ];
        });

        // Profile password change (SEC-31): 5/min per authenticated user,
        // mirroring the login limiter's per-identity budget.
        RateLimiter::for('profile-password', function (Request $request) {
            $key = $request->user()?->getKey();

            return Limit::perMinute(5)->by(
                $key !== null
                    ? 'profile-password|user|'.$key
                    : 'profile-password|ip|'.$request->ip()
            );
        });

        // Account-less department link (spec §8.8): tokens are long and random,
        // the limit mostly protects against scanning and accidental loops.
        RateLimiter::for('department-link', function (Request $request) {
            return Limit::perMinute(30)->by('dept-link|'.$request->ip());
        });

        // Internal COD attachments (SEC-27): per-user throttles so a
        // compromised or malicious insider cannot script unbounded large
        // uploads/downloads. Rate only — no size/count cap (owner R-2).
        RateLimiter::for('internal-attachments-store', function (Request $request) {
            $key = $request->user()?->getKey() ?? $request->ip();

            return Limit::perMinute(30)->by('internal-store|'.$key);
        });

        RateLimiter::for('internal-attachments-download', function (Request $request) {
            $key = $request->user()?->getKey() ?? $request->ip();

            return Limit::perMinute(120)->by('internal-download|'.$key);
        });

        // First-run setup: once completed, the stored AD/SMTP settings (and
        // the uploaded CA bundle) override the environment configuration.
        app(SetupService::class)->applyRuntimeOverrides();
    }
}
