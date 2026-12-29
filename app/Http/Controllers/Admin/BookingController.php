<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\BookingStatusChanged;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\AvailabilityService;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BookingController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = $request->only('status', 'search', 'when', 'source');

        $bookings = Booking::with('cottage:id,name', 'package:id,name')
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['source'] ?? null, fn ($q, $source) => $q->where('source', $source))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('reference', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('email', 'like', "%{$search}%")
                ->orWhere('phone', 'like', "%{$search}%")
                ->orWhere('external_reference', 'like', "%{$search}%")))
            ->when(($filters['when'] ?? null) === 'upcoming', fn ($q) => $q->where('check_out', '>=', now()->toDateString())->orderBy('check_in'))
            ->when(($filters['when'] ?? null) === 'past', fn ($q) => $q->where('check_out', '<', now()->toDateString())->orderByDesc('check_in'))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Admin/Bookings/Index', [
            'bookings' => $bookings,
            'filters' => $filters,
            'statuses' => Booking::STATUSES,
            'sources' => Booking::SOURCES,
        ]);
    }

    public function show(Booking $booking): Response
    {
        $group = $booking->groupBookings()->load('cottage:id,name');
        $folio = $booking->billingFolio();

        return Inertia::render('Admin/Bookings/Show', [
            'booking' => $booking->load('cottage', 'package'),
            'statuses' => Booking::STATUSES,
            'hasFolio' => (bool) $folio,
            'canCheckIn' => $booking->status === Booking::STATUS_CONFIRMED && ! $booking->check_in->isAfter(today()),
            // The other cottages booked with this one, if any.
            'group' => $group->count() > 1
                ? $group->map(fn (Booking $b) => ['id' => $b->id, 'reference' => $b->reference, 'cottage' => $b->cottage?->name, 'guests' => $b->guests, 'total_price' => $b->total_price])->values()
                : [],
            'groupTotal' => (int) $group->sum('total_price'),
            'advancePaid' => (int) ($folio?->paid_amount ?? 0),
            'methods' => Payment::METHODS,
        ]);
    }

    /** Changes the whole group when the booking was made together with others. */
    public function updateStatus(Request $request, Booking $booking, AvailabilityService $availability, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Booking::MANUAL_STATUSES)],
            'notify' => ['boolean'],
        ]);

        if ($data['status'] === $booking->status) {
            return back();
        }

        // A stay in progress or finished has a room bill; it is changed from the POS, not here.
        if (in_array($booking->status, [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT], true)) {
            return back()->with('error', 'This guest has checked in, so the booking can no longer be changed here. Use the room bill in the POS.');
        }

        $group = $booking->groupBookings()->load('cottage');
        $restoring = $booking->status === Booking::STATUS_CANCELLED;

        // Re-activating a cancelled booking must not overbook the cottage.
        if ($restoring) {
            foreach ($group as $member) {
                if (! $availability->isAvailable($member->cottage, $member->check_in->toDateString(), $member->check_out->toDateString(), $member->id)) {
                    return back()->with('error', "Cannot restore this booking: the {$member->cottage->name} is fully booked for those dates.");
                }
            }
        }

        Booking::whereIn('id', $group->modelKeys())->update(['status' => $data['status']]);
        $booking->refresh();

        // An advance is kept when the booking is cancelled, and is an advance again if it is restored.
        if ($data['status'] === Booking::STATUS_CANCELLED) {
            $billing->keepAdvanceOnCancel($booking);
        } elseif ($restoring) {
            $billing->restoreAdvance($booking);
        }

        if ($request->boolean('notify', true) && $booking->email) {
            Mail::to($booking->email)->queue(new BookingStatusChanged($booking));
        }

        return back()->with('success', "Booking {$booking->reference} marked as {$booking->status}.");
    }

    public function destroy(Booking $booking): RedirectResponse
    {
        $booking->delete();

        return redirect()->route('admin.bookings.index')->with('success', 'Booking deleted.');
    }
}
