<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Admin\Concerns\ManagesUploads;
use App\Http\Controllers\Controller;
use App\Models\PosCategory;
use App\Models\PosItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    use ManagesUploads;

    public function index(): Response
    {
        return Inertia::render('Admin/Pos/Items/Index', [
            'categories' => PosCategory::ordered()->with(['items' => fn ($q) => $q->ordered()])->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Admin/Pos/Items/Form', [
            'item' => null,
            'categories' => PosCategory::ordered()->get(['id', 'name']),
            'defaultCategory' => (int) $request->query('category') ?: null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->save($request, new PosItem);

        return redirect()->route('admin.pos.items.index')->with('success', 'Item added.');
    }

    public function edit(PosItem $item): Response
    {
        return Inertia::render('Admin/Pos/Items/Form', [
            'item' => $item,
            'categories' => PosCategory::ordered()->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, PosItem $item): RedirectResponse
    {
        // Bills keep the name and price they were made with.
        $this->save($request, $item);

        return redirect()->route('admin.pos.items.index')->with('success', 'Item updated.');
    }

    public function destroy(PosItem $item): RedirectResponse
    {
        $this->deleteStored($item->cover_image);
        $item->delete();

        return back()->with('success', 'Item deleted.');
    }

    private function save(Request $request, PosItem $item): void
    {
        $data = $request->validate([
            'pos_category_id' => ['required', 'exists:pos_categories,id'],
            'name' => ['required', 'string', 'max:120'],
            'price' => ['required', 'integer', 'min:0', 'max:10000000'],
            'is_active' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'cover_image' => ['nullable', ...$this->imageRule()],
        ], $this->imageMessages());

        $this->savingPhotos(function () use ($request, $item, $data) {
            $item->fill([
                ...collect($data)->except('cover_image')->all(),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ]);

            // Stored in public/uploads/pos-items with smaller copies for the till cards.
            $this->syncCoverImage($request, $item, 'pos-items');

            $item->save();
        });
    }
}
