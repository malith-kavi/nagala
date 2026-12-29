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
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class FolioController extends Controller
{
    use ValidatesPos;

    public function show(Booking $booking): Response|RedirectResponse
    {
        // A cottage booked with others shares the group's bill, held on the first booking.
        $booking = $booking->folioBooking();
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
        $booking = $booking->folioBooking();
        if (! $booking->folio) {
            return redirect()->route('admin.bookings.show', $booking);
        }

        return Inertia::render('Admin/Pos/Invoice', $this->folioData($booking));
    }

    /** The room bill as an 80 mm thermal slip. */
    public function print(Booking $booking): View
    {
        $booking = $booking->folioBooking();
        abort_unless($booking->folio, 404);

        return view('pos.print.folio', $this->folioData($booking));
    }

    /** The room bill as an A4 PDF, downloaded: for sending to the guest or printing elsewhere. */
    public function pdf(Booking $booking): HttpResponse
    {
        $booking = $booking->folioBooking();
        abort_unless($booking->folio, 404);
        $data = $this->folioData($booking);

        return Pdf::loadView('pos.pdf.folio', $data)
            ->setPaper('a4')
            // Only the characters used go into the file, which keeps it small to download.
            ->setOption('isFontSubsettingEnabled', true)
            ->download($data['folio']->number.'.pdf');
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

    public function updateItem(Request $request, Booking $booking, BillItem $line, BillingService $billing): RedirectResponse
    {
        $billing->updateFolioLine($this->folio($booking), $line, $request->validate($this->lineRules()));

        return back()->with('success', 'Line updated.');
    }

    /** A breakfast or dinner item on a restaurant bill charged to this stay. */
    public function updateMeal(Request $request, Booking $booking, BillItem $line, BillingService $billing): RedirectResponse
    {
        $billing->updateMealLine($this->folio($booking), $line, $request->validate($this->lineRules()));

        return back()->with('success', 'Item updated.');
    }

    public function removeMeal(Request $request, Booking $booking, BillItem $line, BillingService $billing): RedirectResponse
    {
        $billing->removeMealLine($this->folio($booking), $line, $request->user());

        return back()->with('success', 'Item removed.');
    }

    public function addPayments(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate([...$this->paymentRules(), 'advance' => ['boolean']]);
        $advance = $request->boolean('advance');

        $billing->addFolioPayments($this->folio($booking), $request->user(), $data['payments'], $advance);

        return back()->with('success', $advance ? 'Advance received.' : 'Payment received.');
    }

    public function updatePayment(Request $request, Booking $booking, Payment $payment, BillingService $billing): RedirectResponse
    {
        $billing->updateFolioPayment($this->folio($booking), $payment, $request->validate($this->paymentEditRules()));

        return back()->with('success', 'Payment updated.');
    }

    public function removePayment(Booking $booking, Payment $payment, BillingService $billing): RedirectResponse
    {
        $billing->removeFolioPayment($this->folio($booking), $payment);

        return back()->with('success', 'Payment removed.');
    }

    public function discount(Request $request, Booking $booking, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->discountRules());

        $billing->setDiscount($this->folio($booking), $data['discount_type'] ?? null, (int) ($data['discount_value'] ?? 0));

        return back()->with('success', 'Discount updated.');
    }

    private function folio(Booking $booking): Bill
    {
        return $booking->billingFolio() ?? abort(404);
    }

    private function folioData(Booking $booking): array
    {
        $booking->load('cottage:id,name', 'package:id,name');
        $folio = $booking->folio;
        // Only an open bill is totalled again: a closed invoice keeps the totals it was paid on.
        if ($folio->status === Bill::STATUS_OPEN) {
            $folio->recalculate();
        }
        $folio->load('items', 'payments.user:id,name', 'user:id,name');
        $group = $booking->groupBookings()->load('cottage:id,name');
        $chargedBills = Bill::whereIn('booking_id', $group->modelKeys())
            ->where('type', Bill::TYPE_RESTAURANT)
            ->whereIn('status', [Bill::STATUS_CHARGED, Bill::STATUS_SETTLED])
            ->with('items:id,bill_id,pos_item_id,description,quantity,unit_price,list_price,line_total')
            ->oldest('id')
            ->get(['id', 'number', 'status', 'subtotal', 'discount_amount', 'service_charge_rate', 'service_charge_amount', 'total', 'created_at']);

        return [
            'booking' => $booking,
            'folio' => $folio,
            // Every cottage on this bill: more than one when the guest booked several together.
            'stays' => $group->map(fn (Booking $b) => [
                'id' => $b->id,
                'reference' => $b->reference,
                'cottage' => $b->cottage?->name,
                'guests' => $b->guests,
                'total_price' => $b->total_price,
                'discount_amount' => $b->discount_amount,
            ])->values(),
            // Before arrival only an advance can be taken: up to the room price, less what was paid.
            'advanceDue' => $booking->status === Booking::STATUS_CHECKED_IN
                ? null
                : max(0, (int) $group->sum('total_price') - $folio->paid_amount),
            // Breakfasts and dinners charged to the room: shown item by item on the room bill.
            'chargedBills' => $chargedBills,
            // Totals with those bills' discounts and service charges joined to the room bill's own.
            'summary' => $folio->folioSummary($chargedBills),
            'methods' => Payment::METHODS,
        ];
    }
}
