<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\PosStockMovement;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosStockTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PosCategory $drinks;
    private PosItem $coke;
    private PosItem $rice;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['service_charge_percent' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->drinks = PosCategory::firstOrCreate(['name' => 'Beverages']);
        $this->coke = PosItem::create(['pos_category_id' => $this->drinks->id, 'name' => 'Coke', 'price' => 300, 'track_stock' => true]);
        $this->coke->moveStock(10, PosStockMovement::TYPE_ADJUST);
        $this->rice = PosItem::create(['pos_category_id' => $this->drinks->id, 'name' => 'Rice & Curry', 'price' => 1500]);
    }

    private function sell(array $cart, int $amount): void
    {
        $this->actingAs($this->admin)->post(route('admin.pos.sale.store'), [
            'mode' => 'pay',
            'cart' => $cart,
            'payments' => [['method' => 'cash', 'amount' => $amount]],
        ])->assertSessionHasNoErrors();
    }

    private function itemForm(array $overrides = []): array
    {
        return [
            'pos_category_id' => $this->drinks->id,
            'name' => 'Sprite',
            'price' => 300,
            'is_active' => true,
            ...$overrides,
        ];
    }

    public function test_ticking_track_stock_needs_a_count_and_records_it(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.pos.items.store'), $this->itemForm(['track_stock' => true]))->assertSessionHasErrors('stock');

        $this->post(route('admin.pos.items.store'), $this->itemForm(['track_stock' => true, 'stock' => 24]))->assertSessionHasNoErrors();
        $sprite = PosItem::where('name', 'Sprite')->first();
        $this->assertTrue($sprite->track_stock);
        $this->assertSame(24, $sprite->stock);
        $this->assertSame(24, (int) $sprite->stockMovements()->where('type', PosStockMovement::TYPE_ADJUST)->sum('quantity'));
    }

    public function test_items_without_the_tick_are_not_counted(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pos.items.store'), $this->itemForm(['stock' => 5]))->assertSessionHasNoErrors();
        $this->assertSame(0, PosItem::where('name', 'Sprite')->first()->stock);

        $this->sell([['id' => $this->rice->id, 'quantity' => 2]], 3000);
        $this->assertSame(0, $this->rice->fresh()->stock);
        $this->assertSame(0, $this->rice->stockMovements()->count());
    }

    public function test_a_sale_takes_stock_and_a_void_puts_it_back(): void
    {
        $this->sell([['id' => $this->coke->id, 'quantity' => 3], ['id' => $this->rice->id, 'quantity' => 1]], 2400);
        $this->assertSame(7, $this->coke->fresh()->stock);

        $this->patch(route('admin.pos.bills.void', Bill::first()), ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $this->assertSame(10, $this->coke->fresh()->stock);
    }

    public function test_a_sale_past_zero_is_allowed(): void
    {
        $this->sell([['id' => $this->coke->id, 'quantity' => 12]], 3600);
        $this->assertSame(-2, $this->coke->fresh()->stock);
    }

    public function test_folio_extras_take_stock_and_removing_the_line_puts_it_back(): void
    {
        $booking = Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'guests' => 2, 'name' => 'Nimal', 'phone' => '0770000000',
            'total_price' => 16000, 'status' => Booking::STATUS_CONFIRMED,
        ]);
        app(BillingService::class)->checkIn($booking, $this->admin);

        $this->actingAs($this->admin)
            ->post(route('admin.pos.folio.items.store', $booking), ['cart' => [['id' => $this->coke->id, 'quantity' => 4]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(6, $this->coke->fresh()->stock);

        $line = $booking->fresh()->folio->items()->where('pos_item_id', $this->coke->id)->first();
        $this->delete(route('admin.pos.folio.items.destroy', [$booking, $line]))->assertSessionHasNoErrors();
        $this->assertSame(10, $this->coke->fresh()->stock);
    }

    public function test_saving_the_form_keeps_sales_made_while_it_was_open(): void
    {
        // The form opened showing 10, then two were sold.
        $this->sell([['id' => $this->coke->id, 'quantity' => 2]], 600);

        // Saved with the count untouched (only the price changed): the sale stands.
        $this->put(route('admin.pos.items.update', $this->coke), $this->itemForm([
            'name' => 'Coke', 'price' => 350, 'track_stock' => true, 'stock' => 10, 'stock_seen' => 10,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(8, $this->coke->fresh()->stock);

        // After a delivery the count is typed over the 8 shown: it becomes 20.
        $this->put(route('admin.pos.items.update', $this->coke), $this->itemForm([
            'name' => 'Coke', 'price' => 350, 'track_stock' => true, 'stock' => 20, 'stock_seen' => 8,
        ]))->assertSessionHasNoErrors();
        $this->assertSame(20, $this->coke->fresh()->stock);
    }

    public function test_report_shows_stock_for_the_chosen_dates(): void
    {
        // The 10 from setUp were counted three days ago.
        $this->coke->stockMovements()->update(['created_at' => today()->subDays(3)->setTime(9, 0)]);

        $this->travelTo(today()->subDays(2)->setTime(10, 0));
        $this->sell([['id' => $this->coke->id, 'quantity' => 1]], 300);

        $this->travelBack();
        $this->sell([['id' => $this->coke->id, 'quantity' => 3]], 900);
        $this->coke->moveStock(6, PosStockMovement::TYPE_ADJUST, ['user_id' => $this->admin->id]);

        // Today: 10 at the start, less 1 sold two days ago; then 3 sold and 6 added.
        $this->get(route('admin.pos.reports'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('stock', 1)
                ->where('stock.0.name', 'Coke')
                ->where('stock.0.opening', 9)
                ->where('stock.0.adjusted', 6)
                ->where('stock.0.sold', 3)
                ->where('stock.0.closing', 12)
                ->where('stock.0.now', 12));

        // Two days ago only.
        $day = today()->subDays(2)->toDateString();
        $this->get(route('admin.pos.reports', ['from' => $day, 'to' => $day]))
            ->assertInertia(fn ($page) => $page
                ->where('stock.0.opening', 10)
                ->where('stock.0.adjusted', 0)
                ->where('stock.0.sold', 1)
                ->where('stock.0.closing', 9));
    }
}
