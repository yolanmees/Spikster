<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\AuditService;
use App\Services\UserInviteService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;
use Spatie\Permission\Models\Role;

class UserManagement extends Component
{
    use WithPagination;

    private const SUPER_ADMIN_ROLE = 'Super Admin';

    public string $search = '';

    public bool $showCreateModal = false;

    public bool $showEditModal = false;

    public bool $showDeleteModal = false;

    public ?int $userId = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    public ?string $inviteLink = null;

    /** @var list<int|string> */
    public $selectedRoles = [];

    /** @var array<int, string> */
    protected $queryString = ['search'];

    private function ensureCan(string $permission): void
    {
        abort_unless(Auth::user()?->can($permission) ?? false, 403);
    }

    private function isSuperAdmin(?User $user = null): bool
    {
        return (bool) ($user && $user->hasRole(self::SUPER_ADMIN_ROLE));
    }

    public function render(): View
    {
        $this->ensureCan('user.view');

        $users = User::query()
            ->when($this->search, function ($query) {
                $query->where('name', 'like', '%'.$this->search.'%')
                    ->orWhere('email', 'like', '%'.$this->search.'%');
            })
            ->with('roles')
            ->paginate(10);

        $roles = Role::all();

        return view('livewire.settings.user-management', [
            'users' => $users,
            'roles' => $roles,
            'inviteLink' => $this->inviteLink,
        ]);
    }

    public function openCreateModal(): void
    {
        $this->ensureCan('user.create');

        $this->resetForm();
        $this->showCreateModal = true;
    }

    public function openEditModal(int $userId): void
    {
        $this->ensureCan('user.edit');

        /** @var User $user */
        $user = User::findOrFail($userId);

        if ($this->isSuperAdmin($user) && ! $this->isSuperAdmin(Auth::user())) {
            abort(403);
        }

        $this->userId = (int) $user->id;
        $this->name = $user->name;
        $this->email = $user->email;
        $this->selectedRoles = array_values($user->roles->pluck('id')->toArray());
        $this->showEditModal = true;
    }

    public function openDeleteModal(int $userId): void
    {
        $this->ensureCan('user.delete');

        /** @var User $user */
        $user = User::findOrFail($userId);
        if ($this->isSuperAdmin($user) && ! $this->isSuperAdmin(Auth::user())) {
            abort(403);
        }

        $this->userId = $userId;
        $this->showDeleteModal = true;
    }

    public function createUser(): void
    {
        $this->ensureCan('user.create');

        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|min:8|confirmed',
            'selectedRoles' => 'array',
        ]);

        /** @var User $user */
        $user = User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => bcrypt($this->password),
        ]);

        if (! empty($this->selectedRoles)) {
            $roles = Role::whereIn('id', $this->selectedRoles)->pluck('name')->toArray();

            if (in_array(self::SUPER_ADMIN_ROLE, $roles, true) && ! $this->isSuperAdmin(Auth::user())) {
                abort(403);
            }

            $user->syncRoles($roles);
        }

        AuditService::logCreate($user, "User created: {$user->email}");
        session()->flash('success', 'User created successfully!');
        $this->showCreateModal = false;
        $this->resetForm();
    }

    public function inviteUser(UserInviteService $invites): void
    {
        $this->ensureCan('user.create');

        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'selectedRoles' => 'array',
        ]);

        $roles = Role::whereIn('id', $this->selectedRoles)->pluck('name')->toArray();

        if (in_array(self::SUPER_ADMIN_ROLE, $roles, true) && ! $this->isSuperAdmin(Auth::user())) {
            abort(403);
        }

        /** @var User $user */
        $user = User::create([
            'name' => $this->name,
            'email' => $this->email,
            'password' => bcrypt(Str::random(64)),
        ]);

        if ($roles !== []) {
            $user->syncRoles($roles);
        }

        $invite = $invites->invite($user, Auth::user());

        AuditService::logCreate($user, "User invited: {$user->email}");
        $link = route('invite.show', $invite->token);
        session()->flash('success', 'Invite link created. Copy it now, it will not be shown again.');
        $this->resetForm();
        $this->inviteLink = $link;
    }

    public function updateUser(): void
    {
        $this->ensureCan('user.edit');

        $this->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,'.$this->userId,
            'password' => 'nullable|min:8|confirmed',
            'selectedRoles' => 'array',
        ]);

        /** @var User $user */
        $user = User::findOrFail($this->userId);
        $actor = Auth::user();

        if ($this->isSuperAdmin($user) && ! $this->isSuperAdmin($actor)) {
            abort(403);
        }

        $user->update([
            'name' => $this->name,
            'email' => $this->email,
            'password' => $this->password ? bcrypt($this->password) : $user->password,
        ]);

        $roles = Role::whereIn('id', $this->selectedRoles)->pluck('name')->toArray();

        if (in_array(self::SUPER_ADMIN_ROLE, $roles, true) && ! $this->isSuperAdmin($actor)) {
            abort(403);
        }

        // A super admin cannot remove their own super-admin role from the UI.
        if ($actor && $actor->id === $user->id
            && $this->isSuperAdmin($actor)
            && ! in_array(self::SUPER_ADMIN_ROLE, $roles, true)) {
            session()->flash('error', 'You cannot remove your own Super Admin role.');

            return;
        }

        $user->syncRoles($roles);

        AuditService::logUpdate($user, ['name' => $user->getOriginal('name'), 'email' => $user->getOriginal('email')], "User updated: {$user->email}");
        session()->flash('success', 'User updated successfully!');
        $this->showEditModal = false;
        $this->resetForm();
    }

    public function deleteUser(): void
    {
        $this->ensureCan('user.delete');

        $user = User::findOrFail($this->userId);

        if ($this->isSuperAdmin($user) && ! $this->isSuperAdmin(Auth::user())) {
            abort(403);
        }

        // Prevent deleting yourself
        if ($user->id === Auth::id()) {
            session()->flash('error', 'You cannot delete your own account!');
            $this->showDeleteModal = false;

            return;
        }

        AuditService::logDelete($user, "User deleted: {$user->email}");
        $user->delete();

        session()->flash('success', 'User deleted successfully!');
        $this->showDeleteModal = false;
        $this->resetForm();
    }

    public function resetForm(): void
    {
        $this->userId = null;
        $this->name = '';
        $this->email = '';
        $this->password = '';
        $this->password_confirmation = '';
        $this->selectedRoles = [];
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
