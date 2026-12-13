<?php

namespace Tests\Feature;

use App\Models\StoreEntry;
use App\Models\StoreItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_admin_can_add_store_items_and_edit_them(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.store.items.store'), ['name' => 'Rice', 'unit' => 'kg', 'is_active' => true])->assertSessionHasNoErrors();
        $item = StoreItem::where('name', 'Rice')->firstOrFail();

        $this->post(route('admin.store.items.store'), ['name' => 'Rice', 'unit' => 'kg'])->assertSessionHasErrors('name');

        $this->put(route('admin.store.items.update', $item), ['name' => 'Red rice', 'unit' => 'kg', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('store_items', ['id' => $item->id, 'name' => 'Red rice', 'is_active' => false]);
    }

    public function test_admin_can_add_stock(): void
    {
        $admin = $this->admin();
        $item = StoreItem::create(['name' => 'Rice', 'unit' => 'kg']);

        $this->actingAs($admin)->post(route('admin.store.entries.store'), [
            'store_item_id' => $item->id,
            'quantity' => '25.5',
            'cost' => 6375,
            'purchased_on' => today()->toDateString(),
            'supplier' => 'Town market',
        ])->assertRedirect(route('admin.store.index', ['month' => today()->format('Y-m')]));

        $entry = StoreEntry::firstOrFail();
        $this->assertSame(25.5, $entry->quantity);
        $this->assertSame(6375, $entry->cost);
        $this->assertSame($admin->id, $entry->user_id);
    }

    public function test_stock_entry_is_validated(): void
    {
        $this->actingAs($this->admin());
        $item = StoreItem::create(['name' => 'Rice', 'unit' => 'kg']);
        $retired = StoreItem::create(['name' => 'Old flour', 'unit' => 'kg', 'is_active' => false]);
        $valid = ['store_item_id' => $item->id, 'quantity' => 1, 'cost' => 100, 'purchased_on' => today()->toDateString()];

        $this->post(route('admin.store.entries.store'), [...$valid, 'quantity' => 0])->assertSessionHasErrors('quantity');
        $this->post(route('admin.store.entries.store'), [...$valid, 'quantity' => -2])->assertSessionHasErrors('quantity');
        $this->post(route('admin.store.entries.store'), [...$valid, 'cost' => -1])->assertSessionHasErrors('cost');
        $this->post(route('admin.store.entries.store'), [...$valid, 'purchased_on' => today()->addDay()->toDateString()])->assertSessionHasErrors('purchased_on');
        $this->post(route('admin.store.entries.store'), [...$valid, 'store_item_id' => $retired->id])->assertSessionHasErrors('store_item_id');

        $this->assertDatabaseCount('store_entries', 0);
    }

    public function test_index_totals_cost_month_by_month(): void
    {
        $this->actingAs($this->admin());
        $rice = StoreItem::create(['name' => 'Rice', 'unit' => 'kg']);
        $gas = StoreItem::create(['name' => 'Gas', 'unit' => 'cylinder']);

        foreach ([
            [$rice, 10, 2500, '2026-11-03'],
            [$rice, 5, 1300, '2026-11-30'],
            [$gas, 1, 4200, '2026-11-15'],
            [$rice, 20, 5000, '2026-12-01'],
            [$gas, 2, 8400, '2026-12-31'],
            [$rice, 3, 900, '2025-12-10'], // last year: not in 2026's months
        ] as [$item, $qty, $cost, $date]) {
            StoreEntry::create(['store_item_id' => $item->id, 'quantity' => $qty, 'cost' => $cost, 'purchased_on' => $date]);
        }

        $this->get(route('admin.store.index', ['month' => '2026-11']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Store/Index')
                ->where('filters.month', '2026-11')
                ->has('months', 12)
                ->where('months.10', ['month' => '2026-11', 'entries' => 3, 'cost' => 8000])
                ->where('months.11', ['month' => '2026-12', 'entries' => 2, 'cost' => 13400])
                ->where('months.0.cost', 0)
                ->where('summary.cost', 8000)
                ->where('summary.entries', 3)
                ->where('summary.previous_cost', 0)
                ->where('summary.year_cost', 21400)
                ->has('byItem', 2)
                ->where('byItem.0.name', 'Gas')
                ->where('byItem.0.cost', 4200)
                ->where('byItem.1.name', 'Rice')
                ->where('byItem.1.quantity', 15.0)
                ->where('byItem.1.cost', 3800)
                ->has('entries.data', 3));

        $this->get(route('admin.store.index', ['month' => '2026-12']))
            ->assertInertia(fn (Assert $page) => $page
                ->where('summary.cost', 13400)
                ->where('summary.previous_cost', 8000)
                ->has('entries.data', 2));

        $this->get(route('admin.store.index', ['month' => 'nope']))->assertSessionHasErrors('month');
    }

    public function test_stock_entries_cannot_be_changed_or_removed(): void
    {
        foreach (['PUT', 'PATCH', 'DELETE'] as $method) {
            $this->assertFalse(
                collect(Route::getRoutes()->get($method))->contains(fn ($r) => str_starts_with($r->uri(), 'admin/store/entries')),
                "There should be no {$method} route for store entries.",
            );
        }
    }
}
