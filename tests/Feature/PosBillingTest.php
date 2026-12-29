<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosBillingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PosItem $rice;
    private PosItem $tea;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests check the bill arithmetic without service charge; ServiceChargeTest covers it.
        Setting::put(['service_charge_percent' => '0']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $food = PosCategory::firstOrCreate(['name' => 'Food']);
        $this->rice = PosItem::create(['pos_category_id' => $food->id, 'name' => 'Rice & Curry', 'price' => 1500]);
        $this->tea = PosItem::create(['pos_category_id' => $food->id, 'name' => 'Tea', 'price' => 250]);
    }

    private function sale(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.pos.sale.store'), [
            'mode' => 'pay',
            'cart' => [['id' => $this->rice->id, 'quantity' => 2], ['id' => $this->tea->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 3500, 'tendered' => 5000]],
            ...$overrides,
        ]);
    }

    private function checkedInBooking(): Booking
    {
        return Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'guests' => 2, 'name' => 'Nimal', 'phone' => '0770000000',
            'total_price' => 16000, 'status' => Booking::STATUS_CHECKED_IN,
        ]);
    }

    public function test_cash_sale_uses_catalog_prices_and_records_change(): void
    {
        $this->sale()->assertRedirect();

        $bill = Bill::first();
        $this->assertSame(Bill::STATUS_PAID, $bill->status);
        $this->assertSame(3500, $bill->total);
        $this->assertSame(3500, $bill->paid_amount);
        $this->assertStringStartsWith('B-', $bill->number);
        $this->assertSame(1500, $bill->payments->first()->change);

        $this->get(route('admin.pos.bills.receipt', $bill))->assertOk();
    }

    public function test_cashier_can_change_a_line_price_and_the_menu_price_is_kept(): void
    {
        $this->sale([
            'cart' => [
                ['id' => $this->rice->id, 'quantity' => 2, 'price' => 1200],
                ['id' => $this->tea->id, 'quantity' => 1, 'price' => null],
                ['id' => $this->tea->id, 'quantity' => 1, 'price' => 0],
            ],
            'payments' => [['method' => 'cash', 'amount' => 2650]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $bill = Bill::with('items')->first();
        $this->assertSame(2650, $bill->total);

        $rice = $bill->items->firstWhere('pos_item_id', $this->rice->id);
        $this->assertSame([1200, 1500, 2400], [$rice->unit_price, $rice->list_price, $rice->line_total]);

        // The same item at two prices stays two lines; the one at the menu price has no list price.
        $tea = $bill->items->where('pos_item_id', $this->tea->id)->sortBy('unit_price')->values();
        $this->assertSame([[0, 250], [250, null]], $tea->map(fn ($l) => [$l->unit_price, $l->list_price])->all());

        // The menu itself is unchanged.
        $this->assertSame(1500, $this->rice->fresh()->price);
    }

    public function test_line_price_must_be_a_whole_positive_amount(): void
    {
        $this->sale(['cart' => [['id' => $this->rice->id, 'quantity' => 1, 'price' => -5]]])->assertSessionHasErrors('cart.0.price');
        $this->sale(['cart' => [['id' => $this->rice->id, 'quantity' => 1, 'price' => 'free']]])->assertSessionHasErrors('cart.0.price');
        $this->assertSame(0, Bill::count());
    }

    public function test_sale_opens_the_receipt_to_print_and_the_slip_renders(): void
    {
        $this->sale()->assertRedirect(route('admin.pos.bills.receipt', [Bill::first(), 'print' => 1]));
        $bill = Bill::first();

        $this->get(route('admin.pos.bills.print', $bill))
            ->assertOk()
            ->assertSee('class="slip"', false)
            ->assertSee($bill->number)
            ->assertSee('Rice &amp; Curry', false)
            ->assertSee('3,500');
    }

    public function test_print_slips_are_for_pos_users_only(): void
    {
        $this->sale();
        $bill = Bill::first();
        auth()->logout();

        $this->get(route('admin.pos.bills.print', $bill))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.pos.bills.print', $bill))->assertForbidden();
    }

    public function test_split_payments_must_add_up_to_the_total(): void
    {
        $this->sale(['payments' => [['method' => 'cash', 'amount' => 1000], ['method' => 'card', 'amount' => 1000]]])
            ->assertSessionHasErrors('payments');
        $this->assertSame(0, Bill::count());

        $this->sale(['payments' => [['method' => 'cash', 'amount' => 1500], ['method' => 'card', 'amount' => 2000, 'reference' => 'A123']]])
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Bill::first()->payments()->count());
    }

    public function test_discounts(): void
    {
        $this->sale(['discount_type' => 'percent', 'discount_value' => 10, 'payments' => [['method' => 'cash', 'amount' => 3150]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(350, Bill::latest('id')->first()->discount_amount);

        $this->sale(['discount_type' => 'amount', 'discount_value' => 500, 'payments' => [['method' => 'card', 'amount' => 3000]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(3000, Bill::latest('id')->first()->total);

        $this->sale(['discount_type' => 'percent', 'discount_value' => 150])->assertSessionHasErrors('discount_value');
    }

    public function test_charge_to_room_needs_a_checked_in_guest(): void
    {
        $booking = $this->checkedInBooking();
        $booking->update(['status' => Booking::STATUS_CONFIRMED]);

        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])->assertSessionHasErrors('booking_id');
        $this->assertSame(0, Bill::count());
    }

    public function test_void_is_kept_and_excluded_from_reports(): void
    {
        $this->sale()->assertSessionHasNoErrors();
        $bill = Bill::first();

        $this->patch(route('admin.pos.bills.void', $bill), ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $bill->refresh();
        $this->assertSame(Bill::STATUS_VOID, $bill->status);
        $this->assertSame('Wrong order', $bill->void_reason);
        $this->assertSame($this->admin->id, $bill->voided_by);

        $this->get(route('admin.pos.reports'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('summary.restaurant_sales', 0)
                ->where('summary.collected', 0)
                ->where('summary.void_count', 1));
    }

    public function test_report_totals(): void
    {
        $this->sale()->assertSessionHasNoErrors();

        $this->get(route('admin.pos.reports'))
            ->assertInertia(fn ($page) => $page
                ->where('summary.restaurant_sales', 3500)
                ->where('summary.collected', 3500)
                ->where('byItem.0.description', 'Rice & Curry')
                ->where('byCategory.0.category', 'Food'));
    }

    public function test_a_manual_item_is_billed_as_typed_and_keeps_no_stock(): void
    {
        $this->sale([
            'cart' => [['id' => $this->tea->id, 'quantity' => 1], ['name' => 'Birthday cake', 'price' => 4000, 'quantity' => 1]],
            'payments' => [['method' => 'cash', 'amount' => 4250]],
        ])->assertSessionHasNoErrors();

        $line = Bill::first()->items()->where('description', 'Birthday cake')->first();
        $this->assertNull($line->pos_item_id);
        $this->assertSame(4000, $line->line_total);
        $this->assertSame(4250, Bill::first()->total);
        $this->assertDatabaseCount('pos_stock_movements', 0);

        // Reports list it by its name, under no category.
        $this->get(route('admin.pos.reports'))
            ->assertInertia(fn ($page) => $page
                ->where('byItem.0.description', 'Birthday cake')
                ->where('byCategory.0.category', 'Uncategorised'));
    }

    public function test_a_manual_item_needs_a_name_and_a_price(): void
    {
        $this->sale(['cart' => [['quantity' => 1, 'price' => 100]]])->assertSessionHasErrors('cart.0.id');
        $this->sale(['cart' => [['name' => 'Taxi', 'quantity' => 1]]])->assertSessionHasErrors('cart.0.price');
        $this->assertSame(0, Bill::count());
    }

    public function test_charging_to_a_room_stays_on_the_till_without_printing(): void
    {
        $booking = $this->checkedInBooking();

        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pos.sale'));

        $this->assertSame(Bill::STATUS_CHARGED, Bill::first()->status);
    }

    public function test_room_bill_items_can_take_another_price_and_manual_items(): void
    {
        $this->actingAs($this->admin)->post(route('admin.pos.rooms.walk-in'), [
            'rooms' => [['cottage_id' => Cottage::factory()->create(['price_per_night' => 8000])->id, 'guests' => 2]],
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDay()->toDateString(),
            'name' => 'Nimal', 'phone' => '0770000000', 'check_in_now' => true,
        ])->assertSessionHasNoErrors();
        $booking = Booking::first();

        $this->post(route('admin.pos.folio.items.store', $booking), ['cart' => [
            ['id' => $this->rice->id, 'quantity' => 2, 'price' => 1200],
            ['name' => 'Airport taxi', 'price' => 6000, 'quantity' => 1],
        ]])->assertSessionHasNoErrors();

        $folio = $booking->fresh()->folio;
        $rice = $folio->items()->where('pos_item_id', $this->rice->id)->first();
        $this->assertSame(1200, $rice->unit_price);
        $this->assertSame(1500, $rice->list_price);
        $this->assertNull($folio->items()->where('description', 'Airport taxi')->first()->pos_item_id);
        $this->assertSame(8000 + 2400 + 6000, $folio->total);
    }
}
