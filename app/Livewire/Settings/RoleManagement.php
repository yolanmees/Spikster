<?php

namespace App\Livewire\Settings;

use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleManagement extends Component
{
    use WithPagination;

    private const SUPER_ADMIN_ROLE = 'Super Admin';

    private const PROTECTED_ROLES = ['Super Admin', 'Admin', 'Reseller', 'Customer', 'User'];

    public string $search = '';

    public bool $showCreateModal = false;

    public bool $showEditModal = false;

    public bool $showDeleteModal = false;

    public ?int $roleId = null;

    public string $roleName = '';

    /** @var list<int|string> */
    public $selectedPermissions = [];

    /** @var array<int, string> */
    protected $queryString = ['search'];

    private function ensureCan(string $permission): void
    {
        abort_unless(Auth::user()?->can($permission) ?? false, 403);
    }

    private function isSuperAdmin(): bool
    {
        $user = Auth::user();

        return (bool) ($user && $user->hasRole(self::SUPER_ADMIN_ROLE));
    }

    public function render(): View
    {
        $this->ensureCan('role.view');

        $roles = Role::query()
            ->when($this->search, function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%');
            })
            ->withCount('users')
            ->get();

        // Manually paginate for better control
        $currentPage = request()->get('page', 1);
        $perPage = 10;
        $paginatedRoles = new LengthAwarePaginator(
            $roles->forPage($currentPage, $perPage),
            $roles->count(),
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()]
        );

        $permissions = Permission::all()->groupBy(function ($permission) {
            $parts = explode('.', $permission->name);

            return $parts[0];
        });

        return view('livewire.settings.role-management', [
            'roles' => $paginatedRoles,
            'permissions' => $permissions,
        ]);
    }

    public function openCreateModal(): void
    {
        $this->ensureCan('role.create');

        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function openEditModal(int $roleId): void
    {
        $this->ensureCan('role.edit');

        /** @var Role $role */
        $role = Role::findOrFail($roleId);
        if (in_array($role->name, self::PROTECTED_ROLES, true) && ! $this->isSuperAdmin()) {
            abort(403);
        }

        $this->roleId = (int) $role->id;
        $this->roleName = $role->name;
        $this->selectedPermissions = array_values($role->permissions->pluck('id')->toArray());
        $this->showEditModal = true;
    }

    public function openDeleteModal(int $roleId): void
    {
        $this->ensureCan('role.delete');

        $role = Role::findOrFail($roleId);
        if (in_array($role->name, self::PROTECTED_ROLES, true) && ! $this->isSuperAdmin()) {
            abort(403);
        }

        $this->roleId = $roleId;
        $this->showDeleteModal = true;
    }

    public function createRole(): void
    {
        $this->ensureCan('role.create');
        $this->ensureCan('permission.assign');

        $this->validate([
            'roleName' => 'required|string|max:255|unique:roles,name',
            'selectedPermissions' => 'array',
        ]);

        /** @var Role $role */
        $role = Role::create(['name' => $this->roleName]);

        if (! empty($this->selectedPermissions)) {
            $role->syncPermissions($this->selectedPermissions);
        }

        session()->flash('success', 'Role created successfully!');
        $this->showCreateModal = false;
        $this->resetForm();
    }

    public function updateRole(): void
    {
        $this->ensureCan('role.edit');
        $this->ensureCan('permission.assign');

        $this->validate([
            'roleName' => 'required|string|max:255|unique:roles,name,'.$this->roleId,
            'selectedPermissions' => 'array',
        ]);

        /** @var Role $role */
        $role = Role::findOrFail($this->roleId);

        if (in_array($role->name, self::PROTECTED_ROLES, true) && ! $this->isSuperAdmin()) {
            abort(403);
        }

        $role->update(['name' => $this->roleName]);
        $role->syncPermissions($this->selectedPermissions);

        session()->flash('success', 'Role updated successfully!');
        $this->showEditModal = false;
        $this->resetForm();
    }

    public function deleteRole(): void
    {
        $this->ensureCan('role.delete');

        /** @var Role $role */
        $role = Role::findOrFail($this->roleId);

        if (in_array($role->name, self::PROTECTED_ROLES, true)) {
            session()->flash('error', 'Core roles cannot be deleted.');
            $this->showDeleteModal = false;

            return;
        }

        // Prevent deleting if role has users
        if ($role->users()->count() > 0) {
            session()->flash('error', 'Cannot delete role that has users assigned!');
            $this->showDeleteModal = false;

            return;
        }

        $role->delete();

        session()->flash('success', 'Role deleted successfully!');
        $this->showDeleteModal = false;
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->roleId = null;
        $this->roleName = '';
        $this->selectedPermissions = [];
        $this->showCreateModal = false;
        $this->showEditModal = false;
        $this->showDeleteModal = false;
        $this->resetValidation();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }
}
