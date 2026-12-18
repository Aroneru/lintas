<?php

namespace App\Http\Controllers;

use App\Actions\KeepOneSuperAdmin;
use App\ChangeLog\ChangeLog;
use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Notifications\AccountCreated;
use Illuminate\Contracts\Auth\PasswordBroker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        $users = User::query()
            ->with('roles:id,name')
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'email'], 'ilike', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('name')
            ->paginate(50)
            ->withQueryString()
            ->through(fn (User $user): array => [
                ...$user->only(['id', 'name', 'email']),
                'verified' => $user->hasVerifiedEmail(),
                'roles' => $user->roles->pluck('name')->sort()->values()->all(),
            ]);

        // The last account of the last page was just deleted.
        if ($users->isEmpty() && $users->currentPage() > 1) {
            return redirect($users->url($users->lastPage()));
        }

        return Inertia::render('users/index', [
            'users' => $users,
            'search' => $search,
            'roles' => array_column(Role::cases(), 'value'),
        ]);
    }

    public function store(UserRequest $request, PasswordBroker $passwords): RedirectResponse
    {
        $user = new User([
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            // Nobody knows this one. The person sets their own through the email.
            'password' => Str::password(40),
        ]);

        ChangeLog::record($user, function () use ($user, $request): void {
            $user->save();
            $user->syncRoles($request->roles());
        });

        $user->notify(new AccountCreated($passwords->createToken($user)));
        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.created', ['email' => $user->email])]);

        return to_route('users.index');
    }

    public function update(UserRequest $request, User $user, KeepOneSuperAdmin $superAdmins): RedirectResponse
    {
        $superAdmins->handle('roles', fn () => ChangeLog::record($user, function () use ($user, $request): void {
            $user->fill($request->safe()->only(['name', 'email']));

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();
            $user->syncRoles($request->roles());
        }));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.updated')]);

        // Whoever gave up their own rights can't come back to this page.
        return $user->is($request->user()) && ! $user->can(Permission::ManageUsers)
            ? to_route('dashboard')
            : back();
    }

    public function destroy(Request $request, User $user, KeepOneSuperAdmin $superAdmins): RedirectResponse
    {
        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['user' => __('users.delete_self')]);
        }

        $superAdmins->handle('user', fn () => ChangeLog::record($user, fn () => $user->delete()));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('users.deleted')]);

        return back();
    }
}
