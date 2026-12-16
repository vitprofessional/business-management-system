<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/**
 * Admin → users. Access is decided by the 'admin' route middleware
 * (super admin, or anyone with the admin.users permission).
 */
class UserController extends Controller
{
    public const ROLES = [
        'cashier' => 'Cashier',
        'general admin' => 'General Admin',
        'superAdmin' => 'Super Admin',
    ];

    /** A non-super admin may only manage users they created, never a super admin. */
    protected function canManage(User $user): bool
    {
        $me = auth()->user();
        if ($me->isSuperAdmin()) {
            return true;
        }
        return !$user->isSuperAdmin() && (int) $user->created_by === (int) $me->id;
    }

    protected function assignableRoles(): array
    {
        return auth()->user()->isSuperAdmin() ? self::ROLES : array_diff_key(self::ROLES, ['superAdmin' => 1]);
    }

    /** Businesses the current admin can give access to. */
    protected function myBusinesses()
    {
        return auth()->user()->businesses()->orderBy('name')->get();
    }

    public function index(Request $request)
    {
        $me = auth()->user();
        $query = User::query()->with('businesses')->orderBy('name');
        if (!$me->isSuperAdmin() && Schema::hasColumn('users', 'created_by')) {
            $query->where(function ($q) use ($me) {
                $q->where('created_by', $me->id)->orWhere('id', $me->id);
            });
        }
        $users = $query->get();

        return view('admin.users.index', ['users' => $users, 'roles' => self::ROLES]);
    }

    public function create()
    {
        return view('admin.users.form', [
            'user' => null,
            'roles' => $this->assignableRoles(),
            'businesses' => $this->myBusinesses(),
            'userBusinessIds' => [session('business_id')],
        ]);
    }

    protected function rules(?User $user): array
    {
        return [
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => $user ? 'nullable|confirmed|min:8' : 'required|confirmed|min:8',
            'role' => ['required', Rule::in(array_keys($this->assignableRoles() + ($user && $user->isSuperAdmin() ? ['superAdmin' => 1] : [])))],
            'permissions' => 'array',
            'permissions.*' => ['string', Rule::in(array_keys(config('permissions')))],
            'businesses' => 'array',
            'businesses.*' => 'integer',
        ];
    }

    /** Permissions the current admin may hand out. */
    protected function checkPermissionBounds($requested): ?string
    {
        $me = auth()->user();
        if ($me->isSuperAdmin()) {
            return null;
        }
        $diff = collect($requested)->diff(collect($me->permissions ?? []));
        return $diff->isNotEmpty() ? 'You cannot grant permissions you do not have.' : null;
    }

    /** Give access to the chosen businesses (only among the admin's own); leave others alone. */
    protected function syncBusinesses(User $user, array $chosen): void
    {
        $mine = $this->myBusinesses()->pluck('id')->map(fn ($v) => (int) $v)->all();
        $chosen = array_values(array_intersect(array_map('intval', $chosen), $mine));
        $current = DB::table('business_user')->where('user_id', $user->id)->whereIn('business_id', $mine)->get()->keyBy('business_id');

        foreach ($chosen as $bid) {
            if (!$current->has($bid)) {
                DB::table('business_user')->insert(['business_id' => $bid, 'user_id' => $user->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        foreach ($current as $bid => $row) {
            // never take away an owner's own business
            if (!in_array((int) $bid, $chosen, true) && $row->role !== 'owner') {
                DB::table('business_user')->where('id', $row->id)->delete();
            }
        }
    }

    public function store(Request $r)
    {
        $data = $r->validate($this->rules(null));
        $perms = collect($data['permissions'] ?? [])->filter()->values()->all();
        if ($msg = $this->checkPermissionBounds($perms)) {
            return back()->with('error', $msg)->withInput();
        }

        $user = DB::transaction(function () use ($data, $perms, $r) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => Hash::make($data['password']),
                'role' => $data['role'],
                'permissions' => $perms,
                'created_by' => auth()->id(),
                'need_new_business' => $r->boolean('need_new_business'),
            ]);
            $this->syncBusinesses($user, $data['businesses'] ?? []);
            return $user;
        });

        return redirect()->route('admin.users.index')->with('success', 'User '.$user->name.' created.');
    }

    public function edit(User $user)
    {
        abort_unless($this->canManage($user), 403);

        return view('admin.users.form', [
            'user' => $user,
            'roles' => $this->assignableRoles() + ($user->isSuperAdmin() ? ['superAdmin' => 'Super Admin'] : []),
            'businesses' => $this->myBusinesses(),
            'userBusinessIds' => DB::table('business_user')->where('user_id', $user->id)->pluck('business_id')->all(),
        ]);
    }

    public function update(Request $r, User $user)
    {
        abort_unless($this->canManage($user), 403);
        $data = $r->validate($this->rules($user));
        $perms = collect($data['permissions'] ?? [])->filter()->values()->all();
        if ($msg = $this->checkPermissionBounds($perms)) {
            return back()->with('error', $msg)->withInput();
        }
        if ($user->id === auth()->id() && $user->isSuperAdmin() && $data['role'] !== 'superAdmin') {
            return back()->with('error', 'You cannot remove your own Super Admin role.')->withInput();
        }

        DB::transaction(function () use ($user, $data, $perms, $r) {
            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->role = $data['role'];
            $user->need_new_business = $r->boolean('need_new_business');
            $user->permissions = $perms;
            if (!empty($data['password'])) {
                $user->password = Hash::make($data['password']);
            }
            $user->save();
            $this->syncBusinesses($user, $data['businesses'] ?? []);
        });

        return redirect()->route('admin.users.index')->with('success', 'User '.$user->name.' updated.');
    }

    public function destroy(User $user)
    {
        abort_unless($this->canManage($user), 403);
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }
        if ($user->isSuperAdmin() && User::where('role', 'superAdmin')->count() <= 1) {
            return back()->with('error', 'This is the last Super Admin, so it cannot be deleted.');
        }
        $name = $user->name;
        $user->delete();

        return redirect()->route('admin.users.index')->with('success', 'User '.$name.' deleted.');
    }

    // Old separate permissions page: permissions are now on the edit form.
    public function permissions(User $user)
    {
        return redirect()->route('admin.users.edit', $user);
    }

    public function updatePermissions(Request $r, User $user)
    {
        abort_unless($this->canManage($user), 403);
        $requested = collect($r->input('permissions', []))->filter()->intersect(array_keys(config('permissions')))->values()->all();
        if ($msg = $this->checkPermissionBounds($requested)) {
            return back()->with('error', $msg);
        }
        $user->permissions = $requested;
        $user->save();

        return redirect()->route('admin.users.index')->with('success', 'Permissions updated.');
    }
}
