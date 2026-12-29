<?php

namespace App\Http\Middleware;

use App\Models\ContactMessage;
use App\Models\Booking;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user(),
                'canUsePos' => (bool) $request->user()?->canUsePos(),
            ],
            'settings' => fn () => Setting::forFrontend(),
            // Printing on the POS; while it is off, bills are downloaded as PDFs instead.
            'posPrinting' => (bool) config('pos.printing'),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'adminCounts' => fn () => match (true) {
                (bool) $request->user()?->is_admin => [
                    'pendingBookings' => Booking::where('status', Booking::STATUS_PENDING)->count(),
                    'unreadMessages' => ContactMessage::whereNull('read_at')->count(),
                    'inHouse' => Booking::where('status', Booking::STATUS_CHECKED_IN)->count(),
                ],
                (bool) $request->user()?->canUsePos() => [
                    'inHouse' => Booking::where('status', Booking::STATUS_CHECKED_IN)->count(),
                ],
                default => null,
            },
        ];
    }
}
