<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceChargeTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PosItem $rice;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['service_charge_percent' => '10']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->rice = PosItem::create(['pos_category_id' => PosCategory::firstOrCreate(['name' => 'Food'])->id, 'name' => 'Rice & Curry', 'price' => 1500]);
    }

    private function sale(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->admin)->post(route('admin.pos.sale.store'), [
            'mode' => 'pay',
            'cart' => [['id' => $this->rice->id, 'quantity' => 2]],
            ...$overrides,
        ]);
    }

    private function checkedInBooking(): Booking
    {
        $booking = Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'guests' => 2, 'name' => 'Nimal', 'phone' => '0770000000',
            'total_price' => 16000, 'status' => Booking::STATUS_CONFIRMED,
        ]);
        app(BillingService::class)->checkIn($booking, $this->admin);

        return $booking->refresh();
    }

    public function test_till_sale_takes_the_discount_off_the_total_with_service_charge(): void
    {
        // 3000 + 10% service charge = 3300, - 500 discount = 2800 (not 2750, which is discount first).
        $this->sale(['discount_type' => 'amount', 'discount_value' => 500, 'payments' => [['method' => 'cash', 'amount' => 2750]]])
            ->assertSessionHasErrors('payments');

        $this->sale(['discount_type' => 'amount', 'discount_value' => 500, 'payments' => [['method' => 'cash', 'amount' => 2800]]])
            ->assertSessionHasNoErrors();

        $bill = Bill::first();
        $this->assertSame(10, $bill->service_charge_rate);
        $this->assertSame(300, $bill->service_charge_amount);
        $this->assertSame(500, $bill->discount_amount);
        $this->assertSame(2800, $bill->total);

        // The slip reads in the order it is worked out: service charge, then discount.
        $this->get(route('admin.pos.bills.print', $bill))->assertOk()
            ->assertSeeInOrder(['3,000', 'Service charge (10%)', '300', 'Discount', '500', '2,800']);
    }

    public function test_a_percent_discount_includes_the_service_charge(): void
    {
        // 10% off 3300 = 330, so 2970.
        $this->sale(['discount_type' => 'percent', 'discount_value' => 10, 'payments' => [['method' => 'card', 'amount' => 2970]]])
            ->assertSessionHasNoErrors();

        $bill = Bill::first();
        $this->assertSame(300, $bill->service_charge_amount);
        $this->assertSame(330, $bill->discount_amount);
        $this->assertSame(2970, $bill->total);
    }

    private function addToFolio(Booking $booking, array $cart): void
    {
        $this->actingAs($this->admin)->post(route('admin.pos.folio.items.store', $booking), ['cart' => $cart])->assertSessionHasNoErrors();
    }

    public function test_folio_charges_service_on_food_only(): void
    {
        // The room charge carries no service charge.
        $booking = $this->checkedInBooking();
        $folio = $booking->folio;
        $this->assertSame(10, $folio->service_charge_rate);
        $this->assertSame(0, $folio->service_charge_amount);
        $this->assertSame(16000, $folio->total);

        // A restaurant bill charged to the room carries its own 10%: 3000 + 300.
        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])->assertSessionHasNoErrors();
        $this->assertSame(3300, Bill::where('type', Bill::TYPE_RESTAURANT)->first()->total);

        // A menu item added to the room bill is food and carries 10%; a typed-in extra does not.
        $this->addToFolio($booking, [['id' => $this->rice->id, 'quantity' => 1], ['name' => 'Laundry', 'price' => 1000, 'quantity' => 1]]);

        $folio->refresh();
        $this->assertSame(16000 + 3300 + 1500 + 1000, $folio->subtotal);
        $this->assertSame(150, $folio->service_charge_amount);
        $this->assertSame(16000 + 3300 + 1500 + 1000 + 150, $folio->total);
    }

    public function test_folio_discount_comes_off_the_total_with_service_charge(): void
    {
        $booking = $this->checkedInBooking();
        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])->assertSessionHasNoErrors();
        $this->addToFolio($booking, [['id' => $this->rice->id, 'quantity' => 1]]);

        $this->actingAs($this->admin)
            ->patch(route('admin.pos.folio.discount', $booking), ['discount_type' => 'percent', 'discount_value' => 10])
            ->assertSessionHasNoErrors();

        $folio = $booking->folio->refresh();
        // Room 16000 + meal bill 3300 + rice 1500 = 20800; service charge on the rice stays 150.
        // 10% off 20950 = 2095.
        $this->assertSame(20800, $folio->subtotal);
        $this->assertSame(150, $folio->service_charge_amount);
        $this->assertSame(2095, $folio->discount_amount);
        $this->assertSame(20800 + 150 - 2095, $folio->total);
    }

    public function test_changing_the_setting_does_not_change_bills_already_opened(): void
    {
        $booking = $this->checkedInBooking();
        $this->addToFolio($booking, [['id' => $this->rice->id, 'quantity' => 1]]);
        Setting::put(['service_charge_percent' => '5']);

        $folio = $booking->folio->recalculate();
        $this->assertSame(10, $folio->service_charge_rate);
        $this->assertSame(150, $folio->service_charge_amount);
    }

    public function test_room_invoice_and_slip_show_bank_details_and_no_booking_reference(): void
    {
        $booking = $this->checkedInBooking();
        $this->addToFolio($booking, [['id' => $this->rice->id, 'quantity' => 1]]);

        $this->actingAs($this->admin)->get(route('admin.pos.folio.print', $booking))
            ->assertOk()
            ->assertSee('nagala-logo.webp', false)
            ->assertSee('074 064 7191 | 076 747 4166')
            ->assertSee('Service charge (10%, food)')
            ->assertSee('4630561')
            ->assertSee('Polpithigama Branch')
            ->assertDontSee('Booking '.$booking->reference);

        $this->get(route('admin.pos.folio.invoice', $booking))->assertOk();
    }

    public function test_settings_validate_the_service_charge(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.settings.update'), ['site_name' => 'Nagala', 'service_charge_percent' => 150])
            ->assertSessionHasErrors('service_charge_percent');

        $this->actingAs($this->admin)
            ->post(route('admin.settings.update'), ['site_name' => 'Nagala', 'service_charge_percent' => 5])
            ->assertSessionHasNoErrors();
        $this->assertSame(5, Setting::serviceChargeRate());
    }
}
