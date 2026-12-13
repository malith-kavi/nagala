<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

/** Accounts that can log in to the admin panel: admins, and cashiers who only see the POS. */
class StaffController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Admin/Staff/Index', [
            'users' => User::where('is_admin', true)->orWhere('role', User::ROLE_CASHIER)
                ->orderByDesc('is_admin')->orderBy('name')
                ->get(['id', 'name', 'email', 'is_admin', 'role', 'created_at']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Staff/Form', ['user' => null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            ...$this->roleColumns($data['role']),
        ])->markEmailAsVerified();

        return redirect()->route('admin.staff.index')->with('success', 'Account created.');
    }

    public function edit(User $user): Response
    {
        abort_unless($user->canUsePos(), 404);

        return Inertia::render('Admin/Staff/Form', ['user' => $user->only('id', 'name', 'email', 'is_admin', 'role')]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->canUsePos(), 404);
        $data = $this->validated($request, $user);

        if ($user->is($request->user()) && $data['role'] !== 'admin') {
            return back()->with('error', 'You cannot take admin access away from your own account.');
        }

        $user->fill(['name' => $data['name'], 'email' => $data['email'], ...$this->roleColumns($data['role'])]);
        if (! empty($data['password'])) {
            $user->password = $data['password'];
        }
        $user->save();

        return redirect()->route('admin.staff.index')->with('success', 'Account updated.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->canUsePos(), 404);

        if ($user->is($request->user())) {
            return back()->with('error', 'You cannot delete your own account here.');
        }
        if ($user->is_admin && User::where('is_admin', true)->count() <= 1) {
            return back()->with('error', 'Keep at least one admin account.');
        }

        // Bills keep their history; the cashier's name is dropped from them.
        $user->delete();

        return back()->with('success', 'Account deleted.');
    }

    private function validated(Request $request, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id)],
            'password' => [$user ? 'nullable' : 'required', 'confirmed', Password::defaults()],
            'role' => ['required', Rule::in(['admin', 'cashier'])],
        ]);
    }

    private function roleColumns(string $role): array
    {
        return $role === 'admin'
            ? ['is_admin' => true, 'role' => null]
            : ['is_admin' => false, 'role' => User::ROLE_CASHIER];
    }
}
