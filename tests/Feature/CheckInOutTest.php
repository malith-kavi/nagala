<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\AvailabilityService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInOutTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;
    private Cottage $cottage;
    private PosItem $laundry;

    protected function setUp(): void
    {
        parent::setUp();

        // These tests check the bill arithmetic without service charge; ServiceChargeTest covers it.
        Setting::put(['service_charge_percent' => '0']);
        $this->cashier = User::factory()->create(['role' => User::ROLE_CASHIER]);
        $this->cottage = Cottage::factory()->create(['price_per_night' => 8000, 'units' => 1, 'max_guests' => 3]);
        $this->laundry = PosItem::create(['pos_category_id' => PosCategory::firstOrCreate(['name' => 'Extras'])->id, 'name' => 'Laundry', 'price' => 1000]);
    }

    private function walkIn(array $overrides = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->cashier)->post(route('admin.pos.rooms.walk-in'), [
            'rooms' => [['cottage_id' => $this->cottage->id, 'guests' => 2]],
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'name' => 'Walk In',
            'phone' => '0771234567',
            'check_in_now' => true,
            ...$overrides,
        ]);
    }

    public function test_walk_in_check_in_opens_a_folio_with_the_room_charge(): void
    {
        $this->walkIn()->assertSessionHasNoErrors();

        $booking = Booking::first();
        $this->assertNull($booking->email);
        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->status);
        $this->assertSame(16000, $booking->folio->total);
        $this->assertSame('room', $booking->folio->items->first()->kind);
        $this->assertStringStartsWith('INV-', $booking->folio->number);

        $this->get(route('admin.pos.folio.show', $booking))->assertOk();
        $this->get(route('admin.pos.folio.invoice', $booking))->assertOk();
    }

    public function test_walk_in_respects_availability(): void
    {
        $this->walkIn()->assertSessionHasNoErrors();
        $this->walkIn(['name' => 'Second'])->assertSessionHasErrors('check_in');
        $this->assertSame(1, Booking::count());
    }

    public function test_folio_collects_charges_and_checkout_needs_full_payment(): void
    {
        $this->walkIn();
        $booking = Booking::first();

        // A restaurant bill charged to the room
        $this->post(route('admin.pos.sale.store'), [
            'mode' => 'room', 'booking_id' => $booking->id,
            'cart' => [['id' => $this->laundry->id, 'quantity' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(Bill::STATUS_CHARGED, Bill::where('type', 'restaurant')->first()->status);

        // An extra on the folio, and an advance
        $this->post(route('admin.pos.folio.items.store', $booking), ['cart' => [['id' => $this->laundry->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->post(route('admin.pos.folio.payments.store', $booking), ['payments' => [['method' => 'bank_transfer', 'amount' => 5000, 'reference' => 'TRX1']]])->assertSessionHasNoErrors();

        $folio = $booking->fresh()->folio;
        $this->assertSame(16000 + 1000 + 2000, $folio->total);
        $this->assertSame(14000, $folio->balance);

        // Paying more than the balance is refused
        $this->post(route('admin.pos.folio.payments.store', $booking), ['payments' => [['method' => 'cash', 'amount' => 20000]]])->assertSessionHasErrors('payments');

        $this->post(route('admin.pos.stays.check-out', $booking))->assertSessionHasErrors('booking');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->fresh()->status);

        // The 80 mm room bill lists the charged restaurant bill's items by name (not its number) and what is still owed.
        $this->get(route('admin.pos.folio.print', $booking))
            ->assertOk()
            ->assertSee('ROOM BILL')
            ->assertSee($this->laundry->name)
            ->assertDontSee(Bill::where('type', 'restaurant')->first()->number)
            ->assertSee('BALANCE DUE')
            ->assertSee('14,000');

        $this->post(route('admin.pos.folio.payments.store', $booking), ['payments' => [['method' => 'cash', 'amount' => 14000]]])->assertSessionHasNoErrors();
        // Checkout lands on the room bill, asking the till to print it.
        $this->post(route('admin.pos.stays.check-out', $booking))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pos.folio.show', [$booking, 'print' => 1]));
        $this->get(route('admin.pos.folio.print', $booking))->assertOk()->assertSee('INVOICE')->assertSee('PAID IN FULL');
        // A room invoice's bill print goes to the room bill slip.
        $this->get(route('admin.pos.bills.print', $folio))->assertRedirect(route('admin.pos.folio.print', $booking));

        $this->assertSame(Booking::STATUS_CHECKED_OUT, $booking->fresh()->status);
        $this->assertSame(Bill::STATUS_PAID, $folio->fresh()->status);
        $this->assertSame(Bill::STATUS_SETTLED, Bill::where('type', 'restaurant')->first()->status);

        // The cottage is free again
        $this->assertTrue(app(AvailabilityService::class)->isAvailable($this->cottage, today()->toDateString(), today()->addDay()->toDateString()));
    }

    public function test_cannot_check_in_a_future_booking(): void
    {
        $this->walkIn(['check_in' => today()->addDays(3)->toDateString(), 'check_out' => today()->addDays(5)->toDateString()])->assertSessionHasNoErrors();
        $booking = Booking::first();
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);

        $this->post(route('admin.pos.stays.check-in', $booking))->assertSessionHasErrors('booking');
    }

    public function test_room_invoices_cannot_be_voided_and_checked_in_bookings_are_locked(): void
    {
        $this->walkIn();
        $booking = Booking::first();
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->patch(route('admin.pos.bills.void', $booking->folio), ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->patch(route('admin.bookings.status', $booking), ['status' => 'cancelled', 'notify' => false])->assertSessionHas('error');
        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->fresh()->status);
    }

    public function test_rooms_board_lists_guests(): void
    {
        $this->walkIn();

        $this->get(route('admin.pos.rooms.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('cottages.0.free', 0)
                ->where('cottages.0.booked', 1)
                ->where('cottages.0.stays.0.name', 'Walk In')
                ->where('cottages.0.stays.0.status', 'checked_in'));
    }

    /** Saving on the room bill reloads only the bill, not the menu, so it stays quick on a slow connection. */
    public function test_folio_and_rooms_partial_reloads_skip_the_heavy_lists(): void
    {
        $this->walkIn();
        $booking = Booking::first();

        $this->get(route('admin.pos.folio.show', $booking))
            ->assertInertia(fn ($page) => $page
                ->has('categories')
                ->reloadOnly(['folio', 'chargedBills', 'flash', 'errors'], fn ($reload) => $reload
                    ->missing('categories')
                    ->missing('settings')
                    ->where('folio.total', 16000)));

        $this->get(route('admin.pos.rooms.index'))
            ->assertInertia(fn ($page) => $page
                ->has('customers')
                ->reloadOnly(['cottages', 'date', 'days'], fn ($reload) => $reload
                    ->missing('customers')
                    ->has('cottages', 1)));
    }
}
