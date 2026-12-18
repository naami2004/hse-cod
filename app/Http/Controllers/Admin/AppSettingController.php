<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Runtime settings (numbering pattern, logo, default theme, department link
 * lifetime). Values live in `app_settings`, never in committed config.
 */
class AppSettingController extends Controller
{
    public function index(): View
    {
        $settings = AppSetting::query()->pluck('value', 'key')->all();

        return view('admin.settings.index', [
            'settings' => $settings,
            'themes' => (array) config('cod.ui.themes'),
            'title' => __('admin.settings'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            AppSetting::KEY_COD_NUMBER_PATTERN => [
                'required', 'string', 'max:100',
                'regex:/\{YYYY\}/', 'regex:/\{SEQ:\d{1,6}\}/',
            ],
            AppSetting::KEY_DEFAULT_THEME => [
                'required', Rule::in((array) config('cod.ui.themes')),
            ],
            AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS => ['required', 'integer', 'min:1', 'max:365'],
            AppSetting::KEY_NOTIFY_CREATOR => ['sometimes', 'boolean'],
            AppSetting::KEY_NOTIFY_INSPECTORS => ['sometimes', 'boolean'],
            AppSetting::KEY_NOTIFY_ADMINS => ['sometimes', 'boolean'],
            AppSetting::KEY_NOTIFY_LAUREATE_THANKS => ['sometimes', 'boolean'],
            AppSetting::KEY_SYSLOG_ENABLED => ['sometimes', 'boolean'],
            // Server is required when syslog is enabled (required_if on the
            // checkbox value '1'); empty is fine while disabled. A non-empty
            // value must be a bare IPv4/IPv6 address or hostname: no scheme,
            // port, path or spaces. Rule::closure keeps this checked before
            // persisting; the settings page renders the generic error.
            AppSetting::KEY_SYSLOG_SERVER => [
                'nullable', 'string', 'max:255',
                'required_if:'.AppSetting::KEY_SYSLOG_ENABLED.',1',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return; // required_if above handles the enabled case
                    }

                    $value = (string) $value;

                    // Valid IPv4 or IPv6 (no flag = either family; this alone
                    // rejects schemes/ports/paths/garbage such as 999.x).
                    if (filter_var($value, FILTER_VALIDATE_IP) !== false) {
                        return;
                    }

                    $hostname = '/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?'
                        .'(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/';

                    // A dotted-quad of numbers that failed FILTER_VALIDATE_IP
                    // (e.g. 999.999.999.999) is a broken IP, not a hostname.
                    $looksLikeIpv4 = preg_match('/^\d{1,3}(?:\.\d{1,3}){3}$/', $value) === 1;

                    if ($looksLikeIpv4 || preg_match($hostname, $value) !== 1) {
                        $fail('The syslog server must be a valid IP address or hostname (no scheme, port or path).');
                    }
                },
            ],
            // Branding names are optional: when submitted they replace the
            // config fallback; an empty value stores '' and the fallback
            // (config/cod.php) applies again. Absent keys leave any stored
            // value untouched, so older forms keep working.
            AppSetting::KEY_COMPANY_NAME => ['sometimes', 'nullable', 'string', 'max:100'],
            AppSetting::KEY_APP_NAME => ['sometimes', 'nullable', 'string', 'max:100'],
            'company_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);

        $logoPath = null;
        if ($request->hasFile('company_logo')) {
            $file = $request->file('company_logo');
            // Derive the extension from the detected MIME type, never from the
            // client-supplied file name: a valid image named `logo.php` must not
            // land in a web-served directory as `logo.php` (security review).
            $logoPath = Storage::disk('public')->putFileAs(
                'company',
                $file,
                'logo.'.Str::lower($file->extension()),
            );
        }

        DB::transaction(function () use ($validated, $logoPath, $request): void {
            $values = [
                AppSetting::KEY_COD_NUMBER_PATTERN => $validated[AppSetting::KEY_COD_NUMBER_PATTERN],
                AppSetting::KEY_DEFAULT_THEME => $validated[AppSetting::KEY_DEFAULT_THEME],
                AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS => (string) $validated[AppSetting::KEY_DEPARTMENT_LINK_TTL_DAYS],
                // Unchecked switches are absent from the request: boolean()
                // reads them as off, so toggles save immediately.
                AppSetting::KEY_NOTIFY_CREATOR => $request->boolean(AppSetting::KEY_NOTIFY_CREATOR) ? '1' : '0',
                AppSetting::KEY_NOTIFY_INSPECTORS => $request->boolean(AppSetting::KEY_NOTIFY_INSPECTORS) ? '1' : '0',
                AppSetting::KEY_NOTIFY_ADMINS => $request->boolean(AppSetting::KEY_NOTIFY_ADMINS) ? '1' : '0',
                AppSetting::KEY_NOTIFY_LAUREATE_THANKS => $request->boolean(AppSetting::KEY_NOTIFY_LAUREATE_THANKS) ? '1' : '0',
                AppSetting::KEY_SYSLOG_ENABLED => $request->boolean(AppSetting::KEY_SYSLOG_ENABLED) ? '1' : '0',
                AppSetting::KEY_SYSLOG_SERVER => (string) ($validated[AppSetting::KEY_SYSLOG_SERVER] ?? ''),
            ];

            foreach ([AppSetting::KEY_COMPANY_NAME, AppSetting::KEY_APP_NAME] as $brandingKey) {
                if (array_key_exists($brandingKey, $validated)) {
                    $values[$brandingKey] = trim((string) ($validated[$brandingKey] ?? ''));
                }
            }

            if ($logoPath !== null) {
                $values[AppSetting::KEY_COMPANY_LOGO_PATH] = $logoPath;
            }

            foreach ($values as $key => $value) {
                $setting = AppSetting::query()->firstOrCreate(
                    ['key' => $key],
                    ['value' => null, 'type' => 'string'],
                );
                $old = $setting->getAttributes();
                $setting->fill([
                    'value' => $value,
                    'updated_by_user_id' => $request->user()?->getKey(),
                ])->save();

                app(AuditLogger::class)->log(
                    'admin.settings.updated',
                    $setting,
                    $request->user(),
                    $old,
                    $setting->getAttributes(),
                    $request,
                );
            }
        });

        return back()->with('success', __('admin.settings_page.saved'));
    }
}
