<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreEntry;
use App\Models\StoreItem;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Raw stock purchases, added only (never deducted), and what they cost month by month. */
class StoreController extends Controller
{
    public function index(Request $request): Response
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        $start = CarbonImmutable::createFromFormat('!Y-m', $request->query('month', now()->format('Y-m')));
        $yearStart = $start->startOfYear();

        // substr() reads "YYYY-MM" from the date on both MySQL and SQLite.
        $byMonth = $this->between($yearStart, $yearStart->addYear())
            ->selectRaw('substr(purchased_on, 1, 7) as ym, count(*) as entries, sum(cost) as cost')
            ->groupBy('ym')
            ->get()
            ->keyBy('ym');

        $months = collect(range(0, 11))->map(function (int $i) use ($yearStart, $byMonth) {
            $key = $yearStart->addMonths($i)->format('Y-m');

            return [
                'month' => $key,
                'entries' => (int) ($byMonth[$key]->entries ?? 0),
                'cost' => (int) ($byMonth[$key]->cost ?? 0),
            ];
        });

        $byItem = $this->between($start, $start->addMonth())
            ->join('store_items', 'store_items.id', '=', 'store_entries.store_item_id')
            ->select(
                'store_items.id', 'store_items.name', 'store_items.unit',
                DB::raw('count(*) as entries'), DB::raw('sum(store_entries.quantity) as quantity'), DB::raw('sum(store_entries.cost) as cost'),
            )
            ->groupBy('store_items.id', 'store_items.name', 'store_items.unit')
            ->orderByDesc('cost')
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'name' => $row->name,
                'unit' => $row->unit,
                'entries' => (int) $row->entries,
                'quantity' => round((float) $row->quantity, 2),
                'cost' => (int) $row->cost,
            ]);

        $entries = $this->between($start, $start->addMonth())
            ->with('item:id,name,unit', 'user:id,name')
            ->orderByDesc('purchased_on')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        $current = $months->firstWhere('month', $start->format('Y-m'));

        return Inertia::render('Admin/Store/Index', [
            'filters' => ['month' => $start->format('Y-m')],
            'months' => $months,
            'summary' => [
                'cost' => $current['cost'],
                'entries' => $current['entries'],
                'previous_cost' => (int) $this->between($start->subMonth(), $start)->sum('cost'),
                'year_cost' => $months->sum('cost'),
            ],
            'byItem' => $byItem,
            'entries' => $entries,
            'items' => StoreItem::active()->ordered()->get(['id', 'name', 'unit']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_item_id' => ['required', 'integer', Rule::exists('store_items', 'id')->where('is_active', true)],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999', 'decimal:0,2'],
            'cost' => ['required', 'integer', 'min:0', 'max:100000000'],
            'purchased_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'supplier' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'store_item_id.exists' => 'Choose an active store item.',
            'purchased_on.before_or_equal' => 'The purchase date can\'t be in the future.',
        ]);

        StoreEntry::create([...$data, 'user_id' => $request->user()->id]);

        return redirect()
            ->route('admin.store.index', ['month' => substr($data['purchased_on'], 0, 7)])
            ->with('success', 'Stock added.');
    }

    /** Entries purchased on or after $from and before $to (dates compared as strings, which suits both databases). */
    private function between(CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return StoreEntry::query()
            ->where('purchased_on', '>=', $from->toDateString())
            ->where('purchased_on', '<', $to->toDateString());
    }
}
