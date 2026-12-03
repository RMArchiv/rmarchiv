<?php

/*
 * rmarchiv.de
 * (c) 2016-2017 by Marcel 'ryg' Hering
 */

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Http\Request;
use App\Models\UserPermission;

class UserPermissionController extends Controller
{
    public function __construct()
    {
        $this->middleware('can:managePermissions,App\\Models\\User');
    }

    private function canEditRole(UserRole $role): bool
    {
        return \Auth::user()->hasRole('owner')
            || (!in_array($role->name, ['owner', 'admin'], true) && !\Auth::user()->hasRole($role->name)
                && !$role->permissions()->where('name', 'admin-user')->exists());
    }

    private function authorizeRole(UserRole $role): void
    {
        abort_unless($this->canEditRole($role), 403);
    }

    private function authorizePermission(UserPermission $permission): void
    {
        abort_if($permission->name === 'admin-user' && !\Auth::user()->hasRole('owner'), 403);
    }

    public function createRole()
    {
        $roles = UserRole::orderBy('name')->get();

        return view('users.entrust.addrole', [
            'roles' => $roles,
        ]);
    }

    public function storeRole(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255|regex:/\\A[a-zA-Z0-9_-]+\\z/|unique:user_roles,name', 'dname' => 'required|string|max:255', 'desc' => 'nullable|string|max:255']);
        abort_if(in_array(strtolower($request->input('name')), ['owner', 'admin'], true) && !\Auth::user()->hasRole('owner'), 403);
        $r = new UserRole();
        $r->name = $request->get('name');
        $r->display_name = $request->get('dname');
        $r->description = $request->input('desc') ?? '';
        $r->save();

        return redirect()->action('UserPermissionController@createRole');
    }

    public function createPermission()
    {
        $perms = UserPermission::orderBy('name')->get();

        return view('users.entrust.addperm', [
            'perms' => $perms,
        ]);
    }

    public function storePermission(Request $request)
    {
        $request->validate(['name' => 'required|string|max:255|regex:/\\A[a-zA-Z0-9_-]+\\z/|unique:user_permissions,name', 'dname' => 'required|string|max:255', 'desc' => 'nullable|string|max:255']);
        abort_if(strtolower($request->input('name')) === 'admin-user' && !\Auth::user()->hasRole('owner'), 403);
        $p = new UserPermission();
        $p->name = $request->get('name');
        $p->display_name = $request->get('dname');
        $p->description = $request->input('desc') ?? '';
        $p->save();

        return redirect()->action('UserPermissionController@createPermission');
    }

    public function showRole($id)
    {
        $role = UserRole::findOrFail($id);
        $p = \DB::table('user_permission_role as pr')
            ->leftJoin('user_permissions as p', 'pr.permission_id', '=', 'p.id')
            ->where('pr.role_id', '=', $id)
            ->get();

        $canEditRole = $this->canEditRole($role);
        $isOwner = \Auth::user()->hasRole('owner');
        $ptoadd = UserPermission::whereNotIn('id', $p->pluck('id')->filter()->all())
            ->when(!$isOwner, fn ($query) => $query->where('name', '!=', 'admin-user'))
            ->orderBy('name')->get();

        return view('users.entrust.showrole', [
            'perms'      => $p,
            'roleid'     => $id,
            'permstoadd' => $ptoadd,
            'role' => $role,
            'canEditRole' => $canEditRole,
            'isOwner' => $isOwner,
        ]);
    }

    public function addPermToRole(Request $request, $roleid)
    {
        $role = UserRole::findOrFail($roleid);
        $this->authorizeRole($role);
        $data = $request->validate(['perm' => 'required|integer|exists:user_permissions,id']);
        $perm = UserPermission::findOrFail($data['perm']);
        $this->authorizePermission($perm);

        $role->givePermission($perm);

        return redirect()->action('UserPermissionController@showRole', $roleid);
    }

    public function removePermFromRole($roleid, $permid)
    {
        $role = UserRole::findOrFail($roleid);
        $this->authorizeRole($role);
        $perm = UserPermission::findOrFail($permid);
        $this->authorizePermission($perm);

        $role->removePermission($perm);

        return redirect()->action('UserPermissionController@showRole', $roleid);
    }

    public function showPermission($id)
    {
        UserPermission::findOrFail($id);
        return redirect()->action('UserPermissionController@createPermission');
    }

    public function indexUserAssignments(Request $request)
    {
        $data = $request->validate(['q' => 'nullable|string|max:255']);
        $search = trim($data['q'] ?? '');
        $users = User::with(['roles', 'permissions'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->paginate(25)
            ->appends(['q' => $search]);

        return view('users.entrust.userindex', [
            'users' => $users,
            'search' => $search,
        ]);
    }

    public function editUserAssignments(User $user)
    {
        $this->authorize('assign', $user);
        $user->load(['roles', 'permissions']);

        return view('users.entrust.userassignments', [
            'user' => $user,
            'roles' => UserRole::orderBy('name')->get(),
            'permissions' => UserPermission::orderBy('name')->get(),
            'protectedRoleIds' => \Auth::user()->hasRole('owner') ? [] : UserRole::query()
                ->where(fn ($query) => $query->whereIn('name', ['admin', 'owner'])
                    ->orWhereHas('permissions', fn ($permissions) => $permissions->where('name', 'admin-user')))
                ->pluck('id')->all(),
            'isOwner' => \Auth::user()->hasRole('owner'),
            'assignedRoleIds' => $user->roles->pluck('id')->all(),
            'assignedPermissionIds' => $user->permissions->pluck('id')->all(),
        ]);
    }

    public function updateUserAssignments(Request $request, User $user)
    {
        $this->authorize('assign', $user);
        $data = $request->validate([
            'roles' => ['array', 'max:100'],
            'roles.*' => ['integer', 'distinct', 'exists:user_roles,id'],
            'permissions' => ['array', 'max:200'],
            'permissions.*' => ['integer', 'distinct', 'exists:user_permissions,id'],
        ]);

        if (!\Auth::user()->hasRole('owner')) {
            foreach (UserRole::whereIn('id', $data['roles'] ?? [])->get() as $role) {
                // Assigning ordinary roles already held by the actor is allowed;
                // editing such a role's permissions is not.
                abort_if(in_array($role->name, ['admin', 'owner'], true)
                    || $role->permissions()->where('name', 'admin-user')->exists(), 403);
            }
            foreach (UserPermission::whereIn('id', $data['permissions'] ?? [])->get() as $permission) {
                $this->authorizePermission($permission);
            }
        }
        \DB::transaction(function () use ($user, $data) {
            $user->syncRoles($data['roles'] ?? []);
            $user->syncPermissions($data['permissions'] ?? []);
        });

        return redirect()
            ->route('user.perm.user.edit', $user)
            ->with('status', __('permissions_ui.saved'));
    }
}
