<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Auth\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Users come from AD synchronisation: the admin view is read-only apart from
 * the active flag. A local permanent admin or one's own account cannot be
 * disabled (architecture §5.1, §8.3).
 *
 * Exception: local inspectors are users rows with role hse_inspector,
 * ad_guid null, is_local_admin false and a local password. They are created
 * and have their password reset here; directory accounts are never given a
 * local password. A local inspector with no history referencing it is also
 * deleted here (see destroyLocalInspector()).
 */
class UserController extends Controller
{
    /**
     * History references declared restrictOnDelete: an account referenced
     * by any of them cannot be deleted, or its audit trail would break.
     * Kept in sync with DeleteAdmin::BLOCKING (admin command).
     *
     * @var list<string>
     */
    private const BLOCKING_REFERENCES = [
        'cods.initiator_id',
        'cods.closed_by_user_id',
        'cod_comments.user_id',
        'cod_status_history.actor_user_id',
        'cod_signatures.signed_by_user_id',
        'cod_department_links.created_by_user_id',
        'laureate_periods.created_by_user_id',
        'laureates.selected_by_user_id',
    ];

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->with('department')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where('display_name', 'like', '%'.$search.'%')
                    ->orWhere('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%');
            })
            ->orderBy('display_name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'search' => $search,
            'title' => __('admin.users'),
        ]);
    }

    public function createLocalInspector(): View
    {
        return view('admin.users.create-local-inspector', [
            'departments' => Department::query()
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get(),
        ]);
    }

    public function storeLocalInspector(Request $request): RedirectResponse
    {
        $request->merge([
            'username' => LoginService::normaliseUsername((string) $request->input('username', '')),
        ]);

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/', 'unique:users,username'],
            'display_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:191', 'unique:users,email'],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($validated, $request): User {
            $user = User::create([
                'username' => $validated['username'],
                'display_name' => $validated['display_name'],
                'email' => $validated['email'],
                'department_id' => $validated['department_id'] ?: null,
                'ad_guid' => null,
                'role' => UserRole::HseInspector,
                'is_local_admin' => false,
                'is_active' => true,
                'password' => $validated['password'],
            ]);

            app(AuditLogger::class)->log(
                'admin.users.local_inspector.created',
                $user,
                $request->user(),
                null,
                ['username' => $user->username, 'email' => $user->email, 'role' => 'hse_inspector'],
                $request,
            );

            return $user;
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('admin.users_page.local_inspector_created'));
    }

    public function editPasswordReset(User $user): View
    {
        abort_unless($user->isLocalInspector(), 403);

        return view('admin.users.reset-password', [
            'user' => $user,
        ]);
    }

    public function updatePasswordReset(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isLocalInspector(), 403);

        $validated = $request->validate([
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);

        DB::transaction(function () use ($user, $request, $validated): void {
            $user->password = $validated['password'];
            $user->remember_token = Str::random(40);
            $user->save();

            app(AuditLogger::class)->log(
                'admin.users.local_inspector.password.reset',
                $user,
                $request->user(),
                null,
                ['username' => $user->username],
                $request,
            );
        });

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('admin.users_page.password_reset_done'));
    }

    /**
     * Delete a local inspector that no history references.
     *
     * The isLocalInspector() guard is the only gate: it refuses directory
     * (AD) inspectors and users, local admins and any other account, so
     * AD accounts and local admins never gain a web delete path here.
     * Informational nullOnDelete references (e.g. cod_attachments.uploaded_by,
     * app_settings.updated_by, audit_logs.actor) do not block: their FKs
     * null them on delete. There is no last-inspector rule.
     */
    public function destroyLocalInspector(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->isLocalInspector(), 403);

        if ($this->blockingReferencesCount((int) $user->getKey()) > 0) {
            return back()->withErrors([
                'user' => __('admin.users_page.local_inspector_delete_blocked'),
            ]);
        }

        $deleted = DB::transaction(function () use ($request, $user): bool {
            $locked = User::query()
                ->lockForUpdate()
                ->findOrFail($user->getKey());

            abort_unless($locked->isLocalInspector(), 403);

            // Re-checked under the lock so history created between the
            // first count and the delete cannot slip through.
            if ($this->blockingReferencesCount((int) $locked->getKey()) > 0) {
                return false;
            }

            $payload = [
                'id' => $locked->getKey(),
                'username' => $locked->username,
                'display_name' => $locked->display_name,
                'email' => $locked->email,
                'role' => UserRole::HseInspector->value,
            ];

            app(AuditLogger::class)->log(
                'admin.users.local_inspector.deleted',
                $locked,
                $request->user(),
                null,
                $payload,
                $request,
            );

            if (config('session.driver') === 'database' && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $locked->getKey())->delete();
            }

            $locked->delete();

            return true;
        });

        if (! $deleted) {
            return back()->withErrors([
                'user' => __('admin.users_page.local_inspector_delete_blocked'),
            ]);
        }

        return redirect()
            ->route('admin.users.index')
            ->with('success', __('admin.users_page.local_inspector_deleted'));
    }

    private function blockingReferencesCount(int $userId): int
    {
        $total = 0;

        foreach (self::BLOCKING_REFERENCES as $reference) {
            [$table, $column] = explode('.', $reference, 2);

            if (! Schema::hasTable($table)) {
                continue;
            }

            $total += (int) DB::table($table)->where($column, $userId)->count();
        }

        return $total;
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_local_admin, 422);
        abort_if($user->is($request->user()), 422);

        $old = ['is_active' => $user->is_active];

        DB::transaction(function () use ($user, $request, $old): void {
            $user->is_active = ! $user->is_active;
            $user->save();

            app(AuditLogger::class)->log(
                'admin.users.active.changed',
                $user,
                $request->user(),
                $old,
                ['is_active' => $user->is_active],
                $request,
            );
        });

        return back()->with('success', __('admin.users_page.updated'));
    }
}
