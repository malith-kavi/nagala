<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Payment;
use App\Models\PosItem;
use App\Models\PosStockMovement;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::parse($request->query('from', today()->toDateString()))->startOfDay();
        $to = CarbonImmutable::parse($request->query('to', $from->toDateString()))->endOfDay();
        $range = [$from->toDateTimeString(), $to->toDateTimeString()];

        $bills = Bill::notVoid()->whereBetween('created_at', $range);

        $byType = (clone $bills)
            ->select('type', DB::raw('count(*) as count'), DB::raw('sum(subtotal) as subtotal'), DB::raw('sum(discount_amount) as discounts'), DB::raw('sum(total) as total'))
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        // A folio's subtotal includes the restaurant bills charged to it; count those once, as restaurant sales.
        $restaurant = $byType->get(Bill::TYPE_RESTAURANT);
        $room = $byType->get(Bill::TYPE_ROOM);
        // By when each line was added: a room bill opened early for an advance gets its room charge at check-in.
        $folioLines = BillItem::whereHas('bill', fn ($q) => $q->notVoid()->where('type', Bill::TYPE_ROOM))->whereBetween('created_at', $range);
        $roomCharges = (int) (clone $folioLines)->where('kind', BillItem::KIND_ROOM)->sum('line_total');
        $folioExtras = (int) (clone $folioLines)->where('kind', BillItem::KIND_ITEM)->sum('line_total');

        $itemLines = BillItem::query()
            ->join('bills', 'bills.id', '=', 'bill_items.bill_id')
            ->leftJoin('pos_items', 'pos_items.id', '=', 'bill_items.pos_item_id')
            ->leftJoin('pos_categories', 'pos_categories.id', '=', 'pos_items.pos_category_id')
            ->where('bills.status', '!=', Bill::STATUS_VOID)
            ->where('bill_items.kind', BillItem::KIND_ITEM)
            ->whereBetween('bills.created_at', $range);

        $byItem = (clone $itemLines)
            ->select('bill_items.description', DB::raw('sum(bill_items.quantity) as quantity'), DB::raw('sum(bill_items.line_total) as total'))
            ->groupBy('bill_items.description')
            ->orderByDesc('total')
            ->get();

        $byCategory = (clone $itemLines)
            ->select(DB::raw("coalesce(pos_categories.name, 'Uncategorised') as category"), DB::raw('sum(bill_items.quantity) as quantity'), DB::raw('sum(bill_items.line_total) as total'))
            ->groupBy('category')
            ->orderByDesc('total')
            ->get();

        $payments = Payment::query()
            ->whereHas('bill', fn ($q) => $q->notVoid())
            ->whereBetween('created_at', $range)
            ->select('method', DB::raw('count(*) as count'), DB::raw('sum(amount) as total'))
            ->groupBy('method')
            ->get();

        $openFolios = Bill::with('booking:id,reference,name,cottage_id,check_out', 'booking.cottage:id,name')
            ->where('type', Bill::TYPE_ROOM)
            ->where('status', Bill::STATUS_OPEN)
            ->get()
            ->each(fn (Bill $folio) => $folio->recalculate());

        $voided = Bill::with('voidedBy:id,name')
            ->where('status', Bill::STATUS_VOID)
            ->whereBetween('voided_at', $range)
            ->latest('voided_at')
            ->get(['id', 'number', 'type', 'total', 'void_reason', 'voided_by', 'voided_at']);

        return Inertia::render('Admin/Pos/Reports', [
            'stock' => $this->stock($range),
            'filters' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'summary' => [
                'restaurant_bills' => (int) ($restaurant->count ?? 0),
                'restaurant_sales' => (int) ($restaurant->total ?? 0),
                'restaurant_discounts' => (int) ($restaurant->discounts ?? 0),
                'room_invoices' => (int) ($room->count ?? 0),
                'room_charges' => $roomCharges,
                'folio_extras' => $folioExtras,
                'room_discounts' => (int) ($room->discounts ?? 0),
                'collected' => (int) $payments->sum('total'),
                'void_count' => $voided->count(),
                'void_total' => (int) $voided->sum('total'),
            ],
            'payments' => $payments->map(fn ($p) => [
                'method' => Payment::METHODS[$p->method] ?? $p->method,
                'count' => (int) $p->count,
                'total' => (int) $p->total,
            ]),
            'byItem' => $byItem,
            'byCategory' => $byCategory,
            'openFolios' => $openFolios->map(fn (Bill $f) => [
                'id' => $f->id,
                'number' => $f->number,
                'booking_id' => $f->booking_id,
                'guest' => $f->booking?->name,
                'reference' => $f->booking?->reference,
                'cottage' => $f->booking?->cottage?->name,
                'check_out' => $f->booking?->check_out?->toDateString(),
                'total' => $f->total,
                'paid' => $f->paid_amount,
                'balance' => $f->balance,
            ]),
            'voided' => $voided,
        ]);
    }

    /**
     * Each item that keeps a stock count: what it had when the range began, what was added or
     * corrected on the item form, what was sold (less what came back from voids), and what was left.
     *
     * @param  array{0: string, 1: string}  $range
     */
    private function stock(array $range): array
    {
        [$from, $to] = $range;
        $adjust = PosStockMovement::TYPE_ADJUST;

        $moves = PosStockMovement::query()
            ->where('created_at', '<=', $to)
            ->selectRaw('pos_item_id')
            ->selectRaw('sum(case when created_at < ? then quantity else 0 end) as opening', [$from])
            ->selectRaw('sum(case when created_at >= ? and type = ? then quantity else 0 end) as adjusted', [$from, $adjust])
            ->selectRaw('sum(case when created_at >= ? and type <> ? then quantity else 0 end) as sold', [$from, $adjust])
            ->groupBy('pos_item_id')
            ->get()
            ->keyBy('pos_item_id');

        return PosItem::query()
            ->where('track_stock', true)
            ->with('category:id,name,sort_order')
            ->get(['id', 'pos_category_id', 'name', 'stock', 'sort_order'])
            ->sortBy(fn (PosItem $i) => [$i->category?->sort_order ?? 0, $i->category?->name, $i->sort_order, $i->name])
            ->values()
            ->map(function (PosItem $item) use ($moves) {
                $m = $moves->get($item->id);
                $opening = (int) ($m->opening ?? 0);
                $adjusted = (int) ($m->adjusted ?? 0);
                // Sales are stored as negative movements and returns as positive ones.
                $sold = -(int) ($m->sold ?? 0);

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'category' => $item->category?->name,
                    'opening' => $opening,
                    'adjusted' => $adjusted,
                    'sold' => $sold,
                    'closing' => $opening + $adjusted - $sold,
                    'now' => $item->stock,
                ];
            })
            ->all();
    }
}
