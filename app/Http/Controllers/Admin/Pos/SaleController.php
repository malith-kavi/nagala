<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Admin\Pos\Concerns\ValidatesPos;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PosCategory;
use App\Models\PosCustomer;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    use ValidatesPos;

    public function create(RoomController $rooms): Response
    {
        $today = today()->toDateString();

        return Inertia::render('Admin/Pos/Sale', [
            'categories' => PosCategory::ordered()->where('is_active', true)
                ->with(['items' => fn ($q) => $q->where('is_active', true)->ordered()->select('id', 'pos_category_id', 'name', 'price', 'track_stock', 'stock', 'cover_image')])
                ->get(['id', 'name']),
            'stays' => self::inHouseStays(),
            'customers' => PosCustomer::orderBy('name')->get(['id', 'name', 'phone', 'email']),
            'methods' => Payment::METHODS,
            // For the Booking tab: tonight's availability, so the room grid shows without waiting on a request.
            'today' => $today,
            'cottages' => $rooms->cottageAvailability($today, today()->addDay()->toDateString()),
        ]);
    }

    public function store(Request $request, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([
            ...$this->cartRules(),
            ...$this->discountRules(),
            'mode' => ['required', Rule::in(['pay', 'room'])],
            'booking_id' => ['required_if:mode,room', 'nullable', 'exists:bookings,id'],
            'pos_customer_id' => ['nullable', 'exists:pos_customers,id'],
            'notes' => ['nullable', 'string', 'max:500'],
            ...$this->usdRateRules(),
            ...$this->paymentRules(required: $request->input('mode') === 'pay'),
        ]);

        $bill = $billing->createRestaurantBill(
            user: $request->user(),
            cart: $data['cart'],
            customerId: $data['pos_customer_id'] ?? null,
            discountType: $data['discount_type'] ?? null,
            discountValue: (int) ($data['discount_value'] ?? 0),
            payments: $data['mode'] === 'pay' ? $data['payments'] : [],
            chargeTo: $data['mode'] === 'room' ? Booking::find($data['booking_id']) : null,
            notes: $data['notes'] ?? null,
            usdRate: isset($data['usd_rate']) ? (float) $data['usd_rate'] : null,
        );

        // Charged to a room: nothing to hand the guest now, so no receipt is printed; the till
        // stays on New sale for the next order. The bill shows on the room bill and in Recent bills.
        if ($data['mode'] === 'room') {
            $cottage = $bill->booking->cottage?->name;

            return redirect()->route('admin.pos.sale')
                ->with('success', "Bill {$bill->number} charged to {$bill->booking->name}'s room".($cottage ? " ({$cottage})" : '').'.');
        }

        // print=1 has the receipt page send the slip to the printer once, as soon as it opens.
        return redirect()->route('admin.pos.bills.receipt', [$bill, 'print' => 1])->with('success', "Bill {$bill->number} paid.");
    }

    /** Guests staying now, for "charge to room". */
    public static function inHouseStays(): array
    {
        return Booking::with('cottage:id,name')
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->orderBy('name')
            ->get(['id', 'reference', 'name', 'cottage_id', 'check_in', 'check_out'])
            ->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference' => $b->reference,
                'name' => $b->name,
                'cottage' => $b->cottage?->name,
                'check_out' => $b->check_out->toDateString(),
            ])
            ->all();
    }
}
