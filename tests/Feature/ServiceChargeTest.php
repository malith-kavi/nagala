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

    public function test_till_sale_adds_service_charge_after_the_discount(): void
    {
        // 3000 - 500 discount = 2500, + 10% = 2750
        $this->sale(['discount_type' => 'amount', 'discount_value' => 500, 'payments' => [['method' => 'cash', 'amount' => 2500]]])
            ->assertSessionHasErrors('payments');

        $this->sale(['discount_type' => 'amount', 'discount_value' => 500, 'payments' => [['method' => 'cash', 'amount' => 2750]]])
            ->assertSessionHasNoErrors();

        $bill = Bill::first();
        $this->assertSame(10, $bill->service_charge_rate);
        $this->assertSame(250, $bill->service_charge_amount);
        $this->assertSame(2750, $bill->total);

        $this->get(route('admin.pos.bills.print', $bill))->assertOk()->assertSee('Service charge (10%)')->assertSee('2,750');
    }

    public function test_folio_charges_service_on_its_own_lines_only(): void
    {
        $booking = $this->checkedInBooking();
        $folio = $booking->folio;
        $this->assertSame(10, $folio->service_charge_rate);
        $this->assertSame(1600, $folio->service_charge_amount);
        $this->assertSame(17600, $folio->total);

        // A restaurant bill charged to the room carries its own 10%: 3000 + 300.
        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])->assertSessionHasNoErrors();
        $this->assertSame(3300, Bill::where('type', Bill::TYPE_RESTAURANT)->first()->total);

        $folio->refresh();
        $this->assertSame(16000 + 3300, $folio->subtotal);
        $this->assertSame(1600, $folio->service_charge_amount);
        $this->assertSame(16000 + 3300 + 1600, $folio->total);
    }

    public function test_folio_discount_reduces_the_service_charge_in_proportion(): void
    {
        $booking = $this->checkedInBooking();
        $this->sale(['mode' => 'room', 'booking_id' => $booking->id, 'payments' => []])->assertSessionHasNoErrors();

        $this->actingAs($this->admin)
            ->patch(route('admin.pos.folio.discount', $booking), ['discount_type' => 'percent', 'discount_value' => 10])
            ->assertSessionHasNoErrors();

        $folio = $booking->folio->refresh();
        // 10% off 19300 = 1930; the room's share of it is 1600, so service is 10% of 14400.
        $this->assertSame(1930, $folio->discount_amount);
        $this->assertSame(1440, $folio->service_charge_amount);
        $this->assertSame(19300 - 1930 + 1440, $folio->total);
    }

    public function test_changing_the_setting_does_not_change_bills_already_opened(): void
    {
        $booking = $this->checkedInBooking();
        Setting::put(['service_charge_percent' => '5']);

        $folio = $booking->folio->recalculate();
        $this->assertSame(10, $folio->service_charge_rate);
        $this->assertSame(1600, $folio->service_charge_amount);
    }

    public function test_room_invoice_and_slip_show_bank_details_and_no_booking_reference(): void
    {
        $booking = $this->checkedInBooking();

        $this->actingAs($this->admin)->get(route('admin.pos.folio.print', $booking))
            ->assertOk()
            ->assertSee('nagala-logo.webp', false)
            ->assertSee('074 064 7191 | 076 747 4166')
            ->assertSee('Service charge (10%)')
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
