<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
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
        $this->sale([
            // A price sent by the till is ignored.
            'cart' => [['id' => $this->rice->id, 'quantity' => 2, 'price' => 1], ['id' => $this->tea->id, 'quantity' => 2]],
        ])->assertRedirect();

        $bill = Bill::first();
        $this->assertSame(Bill::STATUS_PAID, $bill->status);
        $this->assertSame(3500, $bill->total);
        $this->assertSame(3500, $bill->paid_amount);
        $this->assertStringStartsWith('B-', $bill->number);
        $this->assertSame(1500, $bill->payments->first()->change);

        $this->get(route('admin.pos.bills.receipt', $bill))->assertOk();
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
}
