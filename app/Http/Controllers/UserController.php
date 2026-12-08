<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PageRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $tab = in_array($request->query('tab'), ['users', 'groups', 'access'], true)
            ? $request->query('tab')
            : 'users';

        $users = User::with('roles')
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString();

        $groups = Role::withCount('users')
            ->with('permissions:id,name')
            ->orderByRaw("CASE WHEN name = 'super_admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();

        $sections = PageRegistry::sections();
        $allPermissions = PageRegistry::permissions();

        $selectedGroup = null;
        $selectedPermissions = [];

        if ($tab === 'access') {
            $groupId = (int) $request->query('group');
            $selectedGroup = $groups->firstWhere('id', $groupId) ?: $groups->first();

            if ($selectedGroup) {
                $selectedPermissions = $selectedGroup->name === 'super_admin'
                    ? $allPermissions
                    : $selectedGroup->permissions->pluck('name')->all();
            }
        }

        $stats = [
            'total' => User::count(),
            'active' => User::where('is_active', true)->count(),
            'inactive' => User::where('is_active', false)->count(),
            'groups' => $groups->count(),
        ];

        return view('users.index', compact(
            'tab', 'users', 'groups', 'sections', 'allPermissions',
            'selectedGroup', 'selectedPermissions', 'stats'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:users,name'],
            'email' => ['required', 'string', 'max:150', 'unique:users,email'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'is_active' => $request->boolean('is_active'),
        ]);

        $user->syncRoles(Role::whereIn('id', $data['roles'])->get());

        return redirect()->route('users.index', ['tab' => 'users'])
            ->with('success', "Akun {$user->name} berhasil dibuat.");
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('users', 'name')->ignore($user->id)],
            'email' => ['required', 'string', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'exists:roles,id'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $active = $request->boolean('is_active');
        $roles = Role::whereIn('id', $data['roles'])->get();
        $willBeSuperAdmin = $roles->contains('name', 'super_admin');

        if ($user->id === Auth::id() && ! $active) {
            return back()->withInput()->with('error', 'Anda tidak bisa menonaktifkan akun sendiri.');
        }

        if ($user->isSuperAdmin()
            && ! $this->otherActiveSuperAdminExists($user)
            && (! $willBeSuperAdmin || ! $active)) {
            return back()->withInput()->with('error', 'Tidak bisa mencabut atau menonaktifkan super_admin terakhir.');
        }

        $user->update([
            'name' => $data['name'],
            'email' => $data['email'],
            'is_active' => $active,
        ]);

        $user->syncRoles($roles);

        return redirect()->route('users.index', ['tab' => 'users'])
            ->with('success', "Akun {$user->name} berhasil diperbarui.");
    }

    public function updatePassword(Request $request, User $user)
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user->update(['password' => $data['password']]);

        return redirect()->route('users.index', ['tab' => 'users'])
            ->with('success', "Password {$user->name} berhasil diganti.");
    }

    public function toggleActive(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak bisa menonaktifkan akun sendiri.');
        }

        if ($user->is_active
            && $user->isSuperAdmin()
            && ! $this->otherActiveSuperAdminExists($user)) {
            return back()->with('error', 'Tidak bisa menonaktifkan super_admin terakhir.');
        }

        $user->update(['is_active' => ! $user->is_active]);

        return back()->with('success', $user->is_active
            ? "Akun {$user->name} diaktifkan."
            : "Akun {$user->name} dinonaktifkan.");
    }

    public function destroy(User $user)
    {
        if ($user->id === Auth::id()) {
            return back()->with('error', 'Anda tidak bisa menghapus akun sendiri.');
        }

        if ($user->isSuperAdmin() && ! $this->otherActiveSuperAdminExists($user)) {
            return back()->with('error', 'Tidak bisa menghapus super_admin terakhir.');
        }

        $name = $user->name;
        $user->delete();

        return redirect()->route('users.index', ['tab' => 'users'])
            ->with('success', "Akun {$name} berhasil dihapus.");
    }

    public function storeGroup(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:roles,name'],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $group = Role::create([
            'name' => $data['name'],
            'guard_name' => 'web',
            'description' => $data['description'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('users.index', ['tab' => 'groups'])
            ->with('success', "Group {$group->name} berhasil dibuat.");
    }

    public function updateGroup(Request $request, Role $role)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $active = $request->boolean('is_active');

        if ($role->name === 'super_admin' && (! $active || $data['name'] !== 'super_admin')) {
            return back()->with('error', 'Group super_admin adalah group sistem dan tidak bisa diubah namanya atau dinonaktifkan.');
        }

        $role->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => $active,
        ]);

        return redirect()->route('users.index', ['tab' => 'groups'])
            ->with('success', "Group {$role->name} berhasil diperbarui.");
    }

    public function toggleGroup(Role $role)
    {
        if ($role->name === 'super_admin') {
            return back()->with('error', 'Group super_admin tidak bisa dinonaktifkan.');
        }

        $role->update(['is_active' => ! $role->is_active]);

        return back()->with('success', $role->is_active
            ? "Group {$role->name} diaktifkan."
            : "Group {$role->name} dinonaktifkan. User di group ini tidak bisa login.");
    }

    public function destroyGroup(Role $role)
    {
        if ($role->name === 'super_admin') {
            return back()->with('error', 'Group super_admin tidak bisa dihapus.');
        }

        if ($role->users()->exists()) {
            return back()->with('error', "Group {$role->name} masih dipakai oleh user. Pindahkan atau nonaktifkan user terlebih dahulu.");
        }

        $name = $role->name;
        $role->delete();

        return redirect()->route('users.index', ['tab' => 'groups'])
            ->with('success', "Group {$name} berhasil dihapus.");
    }

    public function updateAccess(Request $request, Role $role)
    {
        if ($role->name === 'super_admin') {
            return back()->with('error', 'Group super_admin selalu memiliki akses penuh dan tidak bisa diubah.');
        }

        $data = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ]);

        $permissions = array_values(array_intersect(
            $data['permissions'] ?? [],
            PageRegistry::permissions()
        ));

        $role->syncPermissions($permissions);

        return redirect()->route('users.index', ['tab' => 'access', 'group' => $role->id])
            ->with('success', "Akses group {$role->name} disimpan (" . count($permissions) . ' halaman).');
    }

    private function otherActiveSuperAdminExists(User $user): bool
    {
        return User::whereKeyNot($user->id)
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->where('name', 'super_admin'))
            ->exists();
    }
}
