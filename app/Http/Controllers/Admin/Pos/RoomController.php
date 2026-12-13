<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCustomer;
use App\Services\AvailabilityService;
use App\Services\BillingService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RoomController extends Controller
{
    public function __construct(private AvailabilityService $availability) {}

    /** Days in the date strip above the room cards. */
    private const STRIP_DAYS = 14;

    /**
     * The cottages on one night (today unless ?date= is given): who is staying, arriving and leaving,
     * and each cottage's free, reserved (booked, not yet checked in) and booked (checked in) units.
     */
    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today();
        $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::parse($request->query('date', $today->toDateString()));
        // Kept within reach of the calendar: a year back for history, a year ahead for bookings.
        $date = $date->startOfDay()->max($today->subYear())->min($today->addYear());
        $day = $date->toDateString();
        $next = $date->addDay()->toDateString();
        $isToday = $day === $today->toDateString();

        $guest = ['id', 'reference', 'cottage_id', 'name', 'phone', 'guests', 'check_in', 'check_out', 'status', 'source'];
        $staying = Booking::blocking()->overlapping($day, $next)->orderBy('check_in')->get($guest);
        // On today's page, guests who should have left already are still listed until they check out.
        $leaving = Booking::query()
            ->when($isToday,
                fn ($q) => $q->where('status', Booking::STATUS_CHECKED_IN)->where('check_out', '<=', $day),
                fn ($q) => $q->whereIn('status', [Booking::STATUS_CHECKED_IN, Booking::STATUS_CHECKED_OUT])->where('check_out', $day))
            ->orderBy('check_out')->get($guest);

        $available = $date->greaterThanOrEqualTo($today->toDateString())
            ? collect($this->cottageAvailability($day, $next))->keyBy('id')
            : collect();

        $cottages = Cottage::orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'units', 'max_guests', 'is_active', 'price_per_night', 'booking_com_price_per_night'])
            ->map(function (Cottage $c) use ($staying, $leaving, $available) {
                $stays = $staying->where('cottage_id', $c->id)->values();
                $booked = $stays->where('status', Booking::STATUS_CHECKED_IN)->count();
                $reserved = $stays->where('status', '!=', Booking::STATUS_CHECKED_IN)->count();

                return [
                    // The walk-in form also needs the prices and quotes for the night.
                    ...($available->get($c->id) ?? [
                        'id' => $c->id, 'name' => $c->name, 'units' => $c->units, 'max_guests' => $c->max_guests,
                        'is_active' => $c->is_active, 'price_per_night' => $c->price_per_night,
                        'booking_com_price' => $c->bookingComRate(), 'quote' => 0, 'booking_com_quote' => 0,
                    ]),
                    'booked' => min($booked, $c->units),
                    'reserved' => min($reserved, max(0, $c->units - $booked)),
                    'free' => max(0, $c->units - $booked - $reserved),
                    'stays' => $stays,
                    'leaving' => $leaving->where('cottage_id', $c->id)->values(),
                ];
            });

        return Inertia::render('Admin/Pos/Rooms', [
            'cottages' => $cottages,
            'date' => $day,
            'today' => $today->toDateString(),
            'days' => $this->dayStrip($date->subDays(3), $cottages->sum('units')),
            // A closure, so changing the date (which reloads only the room data) skips it.
            'customers' => fn () => PosCustomer::orderBy('name')->get(['id', 'name', 'phone', 'email']),
        ]);
    }

    /**
     * Free, reserved and booked units across all cottages for each night of the strip,
     * so the calendar shows at a glance which days are filling up.
     *
     * @return list<array{date: string, free: int, reserved: int, booked: int}>
     */
    private function dayStrip(CarbonImmutable $from, int $units): array
    {
        $to = $from->addDays(self::STRIP_DAYS);
        $bookings = Booking::blocking()->overlapping($from->toDateString(), $to->toDateString())
            ->get(['cottage_id', 'check_in', 'check_out', 'status']);
        $capacity = Cottage::pluck('units', 'id');

        $days = [];
        for ($d = $from; $d->lessThan($to); $d = $d->addDay()) {
            $night = $d->toDateString();
            $booked = $reserved = 0;
            foreach ($bookings->filter(fn ($b) => $b->check_in->toDateString() <= $night && $b->check_out->toDateString() > $night)->groupBy('cottage_id') as $cottageId => $list) {
                $cap = (int) ($capacity[$cottageId] ?? 0);
                $in = min($cap, $list->where('status', Booking::STATUS_CHECKED_IN)->count());
                $booked += $in;
                $reserved += min($cap - $in, $list->where('status', '!=', Booking::STATUS_CHECKED_IN)->count());
            }
            $days[] = ['date' => $night, 'free' => max(0, $units - $booked - $reserved), 'reserved' => $reserved, 'booked' => $booked];
        }

        return $days;
    }

    /** Free units and both prices for a stay, for the room grid on the New sale page. */
    public function availability(Request $request): JsonResponse
    {
        $data = $request->validate($this->stayDateRules());

        return response()->json(['cottages' => $this->cottageAvailability($data['check_in'], $data['check_out'])]);
    }

    /**
     * Every cottage (hidden ones flagged) with its free units and both quotes for the stay.
     *
     * @return array<int, array<string, mixed>>
     */
    public function cottageAvailability(string $checkIn, string $checkOut): array
    {
        $nights = (int) CarbonImmutable::parse($checkIn)->diffInDays(CarbonImmutable::parse($checkOut));
        // Bookings in the way, by cottage: checked-in guests (booked) and bookings not yet arrived (reserved).
        $taken = Booking::blocking()->overlapping($checkIn, $checkOut)->get(['cottage_id', 'status'])->groupBy('cottage_id');

        return Cottage::orderBy('sort_order')->orderBy('id')
            ->get(['id', 'name', 'units', 'price_per_night', 'booking_com_price_per_night', 'max_guests', 'is_active'])
            ->map(fn (Cottage $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'units' => $c->units,
                'max_guests' => $c->max_guests,
                'is_active' => $c->is_active,
                'price_per_night' => $c->price_per_night,
                'booking_com_price' => $c->bookingComRate(),
                'free' => $this->availability->unitsAvailable($c, $checkIn, $checkOut),
                'booked' => min($c->units, $taken->get($c->id, collect())->where('status', Booking::STATUS_CHECKED_IN)->count()),
                'reserved' => min($c->units, $taken->get($c->id, collect())->where('status', '!=', Booking::STATUS_CHECKED_IN)->count()),
                'quote' => $this->availability->quote($c, null, $checkIn, $checkOut),
                'booking_com_quote' => $nights * $c->bookingComRate(),
            ])
            ->all();
    }

    /** @return array<string, array<int, string>> */
    private function stayDateRules(): array
    {
        return [
            'check_in' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->toDateString(), 'before:'.today()->addYear()->toDateString()],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in', 'before:'.today()->addYear()->addDays(30)->toDateString()],
        ];
    }

    /** A booking made at the front desk, optionally checked in straight away. */
    public function walkIn(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'cottage_id' => ['required', 'exists:cottages,id'],
            ...$this->stayDateRules(),
            'guests' => ['required', 'integer', 'min:1', 'max:20'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'check_in_now' => ['boolean'],
            'source' => ['nullable', Rule::in(Booking::SOURCES)],
            // Only a Booking.com booking takes a rate from the form; a local one always uses the cottage's price.
            'rate_per_night' => ['exclude_unless:source,'.Booking::SOURCE_BOOKING_COM, 'required', 'integer', 'min:0', 'max:10000000'],
            'external_reference' => ['exclude_unless:source,'.Booking::SOURCE_BOOKING_COM, 'nullable', 'string', 'max:60'],
        ]);
        $source = $data['source'] ?? Booking::SOURCE_LOCAL;

        $cottage = Cottage::findOrFail($data['cottage_id']);
        if ($data['guests'] > $cottage->max_guests) {
            throw ValidationException::withMessages(['guests' => "The {$cottage->name} sleeps up to {$cottage->max_guests} guests."]);
        }

        $booking = DB::transaction(function () use ($data, $cottage, $source) {
            Cottage::whereKey($cottage->id)->lockForUpdate()->first();

            if (! $this->availability->isAvailable($cottage, $data['check_in'], $data['check_out'])) {
                throw ValidationException::withMessages(['check_in' => "The {$cottage->name} is fully booked for those dates."]);
            }

            $nights = (int) CarbonImmutable::parse($data['check_in'])->diffInDays(CarbonImmutable::parse($data['check_out']));
            [$rate, $total] = $source === Booking::SOURCE_BOOKING_COM
                ? [(int) $data['rate_per_night'], $nights * (int) $data['rate_per_night']]
                : [$cottage->price_per_night, $this->availability->quote($cottage, null, $data['check_in'], $data['check_out'])];

            return Booking::create([
                'cottage_id' => $cottage->id,
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'guests' => $data['guests'],
                'name' => $data['name'],
                'phone' => $data['phone'],
                'email' => $data['email'] ?? null,
                'notes' => $data['notes'] ?? null,
                'total_price' => $total,
                'rate_per_night' => $rate,
                'source' => $source,
                'external_reference' => $data['external_reference'] ?? null,
                'status' => Booking::STATUS_CONFIRMED,
            ]);
        });

        if ($request->boolean('check_in_now') && $data['check_in'] === today()->toDateString()) {
            $billing->checkIn($booking, $request->user());

            return redirect()->route('admin.pos.folio.show', $booking)->with('success', "{$booking->name} is checked in ({$booking->reference}).");
        }

        // Back to wherever it was made from: the Rooms page or the New sale page's Booking tab.
        return redirect()->back(fallback: route('admin.pos.rooms.index'))->with('success', "Walk-in booking {$booking->reference} saved.");
    }

    public function checkIn(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $billing->checkIn($booking, $request->user());

        return redirect()->route('admin.pos.folio.show', $booking)->with('success', "{$booking->name} is checked in.");
    }

    public function checkOut(Booking $booking, BillingService $billing): RedirectResponse
    {
        $billing->checkOut($booking);

        // The till prints the closed room bill for the guest straight away.
        return redirect()->route('admin.pos.folio.show', [$booking, 'print' => 1])->with('success', "{$booking->name} is checked out.");
    }
}
