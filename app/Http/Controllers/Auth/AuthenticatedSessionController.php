<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): Response
    {
        return Inertia::render('Auth/Login', [
            'canResetPassword' => Route::has('password.request'),
            'status' => session('status'),
        ]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = $request->user();

        if (! $user->is_admin) {
            $this->forgetIntendedAdminPage($request);
        }

        return match (true) {
            $user->is_admin => redirect()->intended(route('admin.dashboard', absolute: false)),
            $user->canUsePos() => redirect()->intended(route('admin.pos.sale', absolute: false)),
            default => redirect()->intended(route('home', absolute: false)),
        };
    }

    /**
     * Drop the page saved before login when only admins may open it, such as /admin typed in to
     * reach the login form, so a cashier lands on the POS instead of a 403 page.
     */
    private function forgetIntendedAdminPage(Request $request): void
    {
        $intended = $request->session()->get('url.intended');
        if (! $intended) {
            return;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($intended));
        } catch (\Throwable) {
            return; // Not one of our pages: the usual redirect deals with it.
        }

        if (in_array('admin', $route->gatherMiddleware(), true)) {
            $request->session()->forget('url.intended');
        }
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
