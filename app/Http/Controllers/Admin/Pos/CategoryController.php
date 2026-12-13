<?php

namespace App\Http\Controllers\Admin\Pos;

use App\Http\Controllers\Controller;
use App\Models\PosCategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        PosCategory::create([...$data, 'sort_order' => (int) PosCategory::max('sort_order') + 1]);

        return back()->with('success', 'Category added.');
    }

    public function update(Request $request, PosCategory $category): RedirectResponse
    {
        $category->update($request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:60'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ]));

        return back()->with('success', 'Category updated.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'exists:pos_categories,id']]);

        foreach ($data['ids'] as $i => $id) {
            PosCategory::whereKey($id)->update(['sort_order' => $i]);
        }

        return back();
    }

    public function destroy(PosCategory $category): RedirectResponse
    {
        if ($category->items()->exists()) {
            return back()->with('error', 'Move or delete the items in this category first, or hide the category instead.');
        }

        $category->delete();

        return back()->with('success', 'Category deleted.');
    }
}
