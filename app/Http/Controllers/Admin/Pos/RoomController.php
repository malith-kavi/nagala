<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Admin\Pos\Concerns\ValidatesPos;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\Payment;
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
    use ValidatesPos;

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

        $guest = ['id', 'reference', 'cottage_id', 'group_id', 'name', 'phone', 'guests', 'check_in', 'check_out', 'status', 'source', 'total_price'];
        $staying = Booking::blocking()->overlapping($day, $next)->orderBy('check_in')->get($guest);
        $this->addGroupDetails($staying);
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
            'methods' => fn () => Payment::METHODS,
        ]);
    }

    /**
     * For each stay not yet checked in, what the check-in box needs: the cottages it checks in
     * (all of a group's), their room price and the advance already paid. Checked-in stays get
     * the size of their group only.
     *
     * @param  \Illuminate\Support\Collection<int, Booking>  $stays
     */
    private function addGroupDetails($stays): void
    {
        $groupIds = $stays->pluck('group_id')->filter()->unique()->values();
        $members = Booking::with('cottage:id,name')->whereIn('group_id', $groupIds)->orderBy('id')
            ->get(['id', 'group_id', 'cottage_id', 'total_price'])->groupBy('group_id');
        $leadIds = $stays->map(fn (Booking $b) => $b->group_id ?: $b->id)->unique()->values();
        $paid = Bill::where('type', Bill::TYPE_ROOM)->where('status', Bill::STATUS_OPEN)
            ->whereIn('booking_id', $leadIds)->pluck('paid_amount', 'booking_id');
        $names = Cottage::pluck('name', 'id');

        foreach ($stays as $b) {
            $group = $b->group_id ? $members->get($b->group_id, collect()) : collect([$b]);
            $b->setAttribute('group_size', $b->group_id ? $group->count() : 1);
            if ($b->status === Booking::STATUS_CHECKED_IN) {
                continue;
            }
            $b->setAttribute('checkin', [
                'cottages' => $group->map(fn ($m) => $names[$m->cottage_id] ?? 'Cottage')->values(),
                'total' => (int) $group->sum('total_price'),
                'paid' => (int) ($paid[$b->group_id ?: $b->id] ?? 0),
            ]);
        }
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

    /**
     * A booking made at the front desk, optionally checked in straight away. Several cottages
     * (one row each) can be booked at once for one guest: they become a group sharing one room
     * bill. A discount on the room price and an advance can be taken with it.
     */
    public function walkIn(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            'rooms' => ['required', 'array', 'min:1', 'max:10'],
            'rooms.*.cottage_id' => ['required', 'integer', 'exists:cottages,id'],
            'rooms.*.guests' => ['required', 'integer', 'min:1', 'max:20'],
            ...$this->stayDateRules(),
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'check_in_now' => ['boolean'],
            'source' => ['nullable', Rule::in(Booking::SOURCES)],
            // Only a Booking.com booking takes a rate from the form; a local one always uses the cottage's price.
            'rooms.*.rate_per_night' => ['exclude_unless:source,'.Booking::SOURCE_BOOKING_COM, 'required', 'integer', 'min:0', 'max:10000000'],
            'external_reference' => ['exclude_unless:source,'.Booking::SOURCE_BOOKING_COM, 'nullable', 'string', 'max:60'],
            ...$this->discountRules(),
            ...$this->paymentRules(required: false),
            // Ticked "Show in USD": the rate the room bill shows the price in dollars at.
            ...$this->usdRateRules(),
        ]);
        $source = $data['source'] ?? Booking::SOURCE_LOCAL;
        $usdRate = isset($data['usd_rate']) && (float) $data['usd_rate'] > 0 ? (float) $data['usd_rate'] : null;
        $rooms = array_values($data['rooms']);

        $cottages = Cottage::whereIn('id', array_column($rooms, 'cottage_id'))->get()->keyBy('id');
        foreach ($rooms as $i => $room) {
            $cottage = $cottages[$room['cottage_id']];
            if ($room['guests'] > $cottage->max_guests) {
                throw ValidationException::withMessages(["rooms.$i.guests" => "The {$cottage->name} sleeps up to {$cottage->max_guests} guests."]);
            }
        }

        $checkInNow = $request->boolean('check_in_now') && $data['check_in'] === today()->toDateString();

        $lead = DB::transaction(function () use ($data, $rooms, $cottages, $source, $usdRate, $billing, $request, $checkInNow) {
            // Locked in id order, so two tills booking the same cottages can't deadlock.
            Cottage::whereIn('id', $cottages->keys()->sort()->values())->orderBy('id')->lockForUpdate()->get();

            foreach (array_count_values(array_column($rooms, 'cottage_id')) as $cottageId => $wanted) {
                $cottage = $cottages[$cottageId];
                $free = $this->availability->unitsAvailable($cottage, $data['check_in'], $data['check_out']);
                if ($free < $wanted) {
                    throw ValidationException::withMessages(['check_in' => $free === 0
                        ? "The {$cottage->name} is fully booked for those dates."
                        : "Only {$free} of the {$cottage->name} ".($free === 1 ? 'is' : 'are').' free for those dates.']);
                }
            }

            $nights = (int) CarbonImmutable::parse($data['check_in'])->diffInDays(CarbonImmutable::parse($data['check_out']));
            $priced = array_map(function ($room) use ($cottages, $source, $nights, $data) {
                $cottage = $cottages[$room['cottage_id']];
                [$rate, $gross] = $source === Booking::SOURCE_BOOKING_COM
                    ? [(int) $room['rate_per_night'], $nights * (int) $room['rate_per_night']]
                    : [$cottage->price_per_night, $this->availability->quote($cottage, null, $data['check_in'], $data['check_out'])];

                return [...$room, 'rate' => $rate, 'gross' => $gross];
            }, $rooms);

            // One discount on the whole booking, shared out over the cottages by their price.
            $discountValue = (int) ($data['discount_value'] ?? 0);
            $discountType = $discountValue > 0 ? ($data['discount_type'] ?? 'amount') : null;
            $grossTotal = array_sum(array_column($priced, 'gross'));
            $discountLeft = Bill::discountFor($grossTotal, $discountType, $discountValue);
            $grossLeft = $grossTotal;

            $lead = null;
            foreach ($priced as $room) {
                $share = $grossLeft > 0 ? (int) round($discountLeft * $room['gross'] / $grossLeft) : 0;
                $discountLeft -= $share;
                $grossLeft -= $room['gross'];

                $booking = Booking::create([
                    'cottage_id' => $room['cottage_id'],
                    'group_id' => $lead?->id,
                    'check_in' => $data['check_in'],
                    'check_out' => $data['check_out'],
                    'guests' => $room['guests'],
                    'name' => $data['name'],
                    'phone' => $data['phone'],
                    'email' => $data['email'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'total_price' => $room['gross'] - $share,
                    'rate_per_night' => $room['rate'],
                    'discount_type' => $share > 0 ? $discountType : null,
                    'discount_value' => $share > 0 ? $discountValue : 0,
                    'discount_amount' => $share,
                    'source' => $source,
                    'external_reference' => $data['external_reference'] ?? null,
                    'usd_rate' => $usdRate,
                    'status' => Booking::STATUS_CONFIRMED,
                ]);
                $lead ??= $booking;
            }

            if (count($priced) > 1) {
                $lead->update(['group_id' => $lead->id]);
            }

            $payments = $data['payments'] ?? [];
            if ($checkInNow) {
                $billing->checkIn($lead, $request->user(), $payments);
            } elseif (collect($payments)->sum(fn ($p) => (int) ($p['amount'] ?? 0)) > 0) {
                $billing->takeAdvance($lead, $request->user(), $payments);
            }

            return $lead;
        });

        $what = count($rooms) > 1 ? count($rooms).' cottages' : 'booking';
        if ($checkInNow) {
            return redirect()->route('admin.pos.folio.show', $lead)->with('success', "{$lead->name} is checked in ({$lead->reference}, {$what}).");
        }

        // Back to wherever it was made from: the Rooms page or the New sale page's Booking tab.
        return redirect()->back(fallback: route('admin.pos.rooms.index'))->with('success', "Walk-in booking {$lead->reference} saved ({$what}).");
    }

    /** Check a guest in (their whole group, if they booked several cottages), taking any advance paid on arrival. */
    public function checkIn(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->paymentRules(required: false));

        $billing->checkIn($booking, $request->user(), $data['payments'] ?? []);

        return redirect()->route('admin.pos.folio.show', $booking->folioBooking())->with('success', "{$booking->name} is checked in.");
    }

    /** An advance on a booking, before arrival or during the stay. */
    public function advance(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->paymentRules());

        $billing->takeAdvance($booking, $request->user(), $data['payments']);

        return back()->with('success', 'Advance received.');
    }

    public function checkOut(Booking $booking, BillingService $billing): RedirectResponse
    {
        $billing->checkOut($booking);

        // The till prints the closed room bill for the guest straight away.
        return redirect()->route('admin.pos.folio.show', [$booking->folioBooking(), 'print' => 1])->with('success', "{$booking->name} is checked out.");
    }
}
