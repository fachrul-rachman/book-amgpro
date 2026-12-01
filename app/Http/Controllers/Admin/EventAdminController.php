<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\EventAdminRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Event Admin accounts. Main Admin accounts are made by the developer in the terminal and never appear here. */
class EventAdminController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/accounts/index', [
            'accounts' => User::query()->where('role', Role::EventAdmin->value)->orderBy('name')->get()->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'phone' => Phone::display($u->phone),
                'is_active' => $u->is_active,
            ]),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('admin/accounts/form', ['account' => null]);
    }

    public function store(EventAdminRequest $request): RedirectResponse
    {
        $account = User::query()->create([
            'name' => $request->string('name')->toString(),
            'phone' => $request->string('phone')->toString(),
            'password' => $request->string('password')->toString(),
            'role' => Role::EventAdmin,
        ]);

        AuditLog::record('user.created', 'user', $account->id, ['name' => $account->name]);

        return redirect()->route('admin.accounts.index')->with('status', 'Akun Admin Acara dibuat.');
    }

    public function edit(User $user): Response
    {
        $this->ensureEventAdmin($user);

        return Inertia::render('admin/accounts/form', [
            'account' => ['id' => $user->id, 'name' => $user->name, 'phone' => Phone::display($user->phone)],
        ]);
    }

    public function update(EventAdminRequest $request, User $user): RedirectResponse
    {
        $this->ensureEventAdmin($user);

        $user->fill(['name' => $request->string('name')->toString(), 'phone' => $request->string('phone')->toString()]);
        $changed = array_keys($user->getDirty());

        if ($request->filled('password')) {
            $user->password = $request->string('password')->toString();
            $changed[] = 'password'; // only the fact that it changed, never the value
        }

        $user->save();
        AuditLog::record('user.updated', 'user', $user->id, ['changed' => $changed]);

        return redirect()->route('admin.accounts.index')->with('status', 'Akun diperbarui.');
    }

    public function deactivate(User $user): RedirectResponse
    {
        return $this->setActive($user, false, 'user.deactivated', 'Akun dinonaktifkan. Akses langsung dicabut.');
    }

    public function reactivate(User $user): RedirectResponse
    {
        return $this->setActive($user, true, 'user.reactivated', 'Akun diaktifkan kembali.');
    }

    private function setActive(User $user, bool $active, string $auditAction, string $message): RedirectResponse
    {
        $this->ensureEventAdmin($user);

        DB::transaction(function () use ($user, $active, $auditAction) {
            $user->update(['is_active' => $active]);

            if (! $active) {
                // Belt and braces: the active check already blocks every request, this also removes the session rows.
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            AuditLog::record($auditAction, 'user', $user->id);
        });

        return back()->with('status', $message);
    }

    private function ensureEventAdmin(User $user): void
    {
        abort_unless($user->role === Role::EventAdmin, 404);
    }
}
