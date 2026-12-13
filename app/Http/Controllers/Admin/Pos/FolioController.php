<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Admin\Pos\Concerns\ValidatesPos;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Booking;
use App\Models\Payment;
use App\Models\PosCategory;
use App\Services\BillingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class FolioController extends Controller
{
    use ValidatesPos;

    public function show(Booking $booking): Response|RedirectResponse
    {
        if (! $booking->folio) {
            return redirect()->route('admin.bookings.show', $booking)
                ->with('error', 'This stay has no room bill yet. Check the guest in to open one.');
        }

        return Inertia::render('Admin/Pos/Folio', [
            ...$this->folioData($booking),
            // A closure, so saving items or payments (which reload only the bill) skips the menu query.
            'categories' => fn () => PosCategory::ordered()->where('is_active', true)
                ->with(['items' => fn ($q) => $q->where('is_active', true)->ordered()->select('id', 'pos_category_id', 'name', 'price', 'track_stock', 'stock', 'cover_image')])
                ->get(['id', 'name']),
        ]);
    }

    public function invoice(Booking $booking): Response|RedirectResponse
    {
        if (! $booking->folio) {
            return redirect()->route('admin.bookings.show', $booking);
        }

        return Inertia::render('Admin/Pos/Invoice', $this->folioData($booking));
    }

    /** The room bill as an 80 mm thermal slip. */
    public function print(Booking $booking): View
    {
        abort_unless($booking->folio, 404);

        return view('pos.print.folio', $this->folioData($booking));
    }

    public function addItems(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->cartRules());

        $billing->addFolioItems($this->folio($booking), $data['cart']);

        return back()->with('success', 'Added to the room bill.');
    }

    public function removeItem(Booking $booking, BillItem $line, BillingService $billing): RedirectResponse
    {
        $billing->removeFolioItem($this->folio($booking), $line);

        return back()->with('success', 'Line removed.');
    }

    public function addPayments(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->paymentRules());

        $billing->addFolioPayments($this->folio($booking), $request->user(), $data['payments']);

        return back()->with('success', 'Payment received.');
    }

    public function discount(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->discountRules());

        $billing->setDiscount($this->folio($booking), $data['discount_type'] ?? null, (int) ($data['discount_value'] ?? 0));

        return back()->with('success', 'Discount updated.');
    }

    private function folio(Booking $booking): Bill
    {
        return $booking->folio ?? abort(404);
    }

    private function folioData(Booking $booking): array
    {
        $booking->load('cottage:id,name', 'package:id,name');
        $folio = $booking->folio->recalculate()->load('items', 'payments.user:id,name', 'user:id,name');

        return [
            'booking' => $booking,
            'folio' => $folio,
            'chargedBills' => Bill::where('booking_id', $booking->id)
                ->where('type', Bill::TYPE_RESTAURANT)
                ->whereIn('status', [Bill::STATUS_CHARGED, Bill::STATUS_SETTLED])
                ->with('items:id,bill_id,description,quantity,unit_price,line_total')
                ->oldest('id')
                ->get(['id', 'number', 'status', 'subtotal', 'discount_amount', 'service_charge_amount', 'total', 'created_at']),
            'methods' => Payment::METHODS,
        ];
    }
}
