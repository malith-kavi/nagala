<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\StoreItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The list of raw stock items. Items aren't deleted, because their purchases refer to them: deactivate one instead. */
class StoreItemController extends Controller
{
    public function index(): Response
    {
        $items = StoreItem::ordered()
            ->withCount('entries')
            ->withSum('entries', 'quantity')
            ->withSum('entries', 'cost')
            ->get()
            ->map(fn (StoreItem $item) => [
                'id' => $item->id,
                'name' => $item->name,
                'unit' => $item->unit,
                'is_active' => $item->is_active,
                'entries' => (int) $item->entries_count,
                'quantity' => round((float) $item->entries_sum_quantity, 2),
                'cost' => (int) $item->entries_sum_cost,
            ]);

        return Inertia::render('Admin/Store/Items', ['items' => $items]);
    }

    public function store(Request $request): RedirectResponse
    {
        StoreItem::create($this->validated($request));

        return back()->with('success', 'Store item added.');
    }

    public function update(Request $request, StoreItem $item): RedirectResponse
    {
        $item->update($this->validated($request, $item));

        return back()->with('success', 'Store item updated.');
    }

    private function validated(Request $request, ?StoreItem $item = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120', Rule::unique('store_items', 'name')->ignore($item)],
            'unit' => ['required', 'string', 'max:30'],
            'is_active' => ['boolean'],
        ]);
    }
}
