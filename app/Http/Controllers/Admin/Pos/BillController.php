<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Admin\Pos\Concerns\ValidatesPos;
use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Payment;
use App\Services\BillingService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response;

class BillController extends Controller
{
    use ValidatesPos;

    public function index(Request $request): Response
    {
        $filters = $request->only('type', 'status', 'from', 'to', 'search');

        $bills = Bill::with('customer:id,name', 'booking:id,name,reference', 'user:id,name')
            ->when($filters['type'] ?? null, fn ($q, $type) => $q->where('type', $type))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->where('created_at', '>=', $from.' 00:00:00'))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->where('created_at', '<=', $to.' 23:59:59'))
            ->when($filters['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('customer', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                ->orWhereHas('booking', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('reference', 'like', "%{$search}%"))))
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('Admin/Pos/Bills/Index', [
            'bills' => $bills,
            'filters' => $filters,
            'statuses' => Bill::STATUSES,
        ]);
    }

    public function show(Bill $bill): Response|RedirectResponse
    {
        if ($bill->type === Bill::TYPE_ROOM && $bill->booking_id) {
            return redirect()->route('admin.pos.folio.show', $bill->booking_id);
        }

        return Inertia::render('Admin/Pos/Bills/Show', [
            'bill' => $this->loadBill($bill),
            'methods' => Payment::METHODS,
        ]);
    }

    public function receipt(Bill $bill): Response|RedirectResponse
    {
        if ($bill->type === Bill::TYPE_ROOM && $bill->booking_id) {
            return redirect()->route('admin.pos.folio.invoice', $bill->booking_id);
        }

        return Inertia::render('Admin/Pos/Receipt', [
            'bill' => $this->loadBill($bill),
            'methods' => Payment::METHODS,
        ]);
    }

    /** The bill as an 80 mm thermal slip, printed from a hidden frame (or shown as the receipt preview). */
    public function print(Bill $bill): View|RedirectResponse
    {
        if ($bill->type === Bill::TYPE_ROOM && $bill->booking_id) {
            return redirect()->route('admin.pos.folio.print', $bill->booking_id);
        }

        return view('pos.print.bill', [
            'bill' => $this->loadBill($bill),
            'methods' => Payment::METHODS,
        ]);
    }

    /** The bill as an A4 PDF, downloaded. A room bill downloads its whole invoice. */
    public function pdf(Bill $bill): HttpResponse|RedirectResponse
    {
        if ($bill->type === Bill::TYPE_ROOM && $bill->booking_id) {
            return redirect()->route('admin.pos.folio.pdf', $bill->booking_id);
        }

        return Pdf::loadView('pos.pdf.bill', ['bill' => $this->loadBill($bill), 'methods' => Payment::METHODS])
            ->setPaper('a4')
            // Only the characters used go into the file, which keeps it small to download.
            ->setOption('isFontSubsettingEnabled', true)
            ->download($bill->number.'.pdf');
    }

    /** The LKR to USD rate, so the bill also shows its total in dollars. */
    public function usdRate(Request $request, Bill $bill, BillingService $billing): RedirectResponse
    {
        $data = $request->validate($this->usdRateRules());

        $billing->setUsdRate($bill, isset($data['usd_rate']) ? (float) $data['usd_rate'] : null);

        return back()->with('success', isset($data['usd_rate']) && $data['usd_rate'] > 0 ? 'Dollar rate saved.' : 'Dollar rate removed.');
    }

    public function void(Request $request, Bill $bill, BillingService $billing): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        $billing->void($bill, $request->user(), $data['reason']);

        return back()->with('success', "Bill {$bill->number} voided.");
    }

    private function loadBill(Bill $bill): Bill
    {
        return $bill->load([
            'items',
            'payments.user:id,name',
            'customer',
            'booking:id,reference,name,cottage_id,status',
            'booking.cottage:id,name',
            'user:id,name',
            'voidedBy:id,name',
        ]);
    }
}
