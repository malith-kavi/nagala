<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Several cottages for one guest on one bill, discounts on the room price, and advances. */
class RoomGroupAdvanceDiscountTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private Cottage $garden;

    private Cottage $river;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['service_charge_percent' => '0']);
        $this->cashier = User::factory()->create(['role' => User::ROLE_CASHIER]);
        $this->garden = Cottage::factory()->create(['name' => 'Garden', 'price_per_night' => 8000, 'units' => 2, 'max_guests' => 3]);
        $this->river = Cottage::factory()->create(['name' => 'River', 'price_per_night' => 12000, 'units' => 1, 'max_guests' => 4]);
    }

    /** Two nights from today. */
    private function walkIn(array $rooms, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->cashier)->post(route('admin.pos.rooms.walk-in'), [
            'rooms' => $rooms,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'name' => 'Kamal Perera',
            'phone' => '0771234567',
            'check_in_now' => false,
            ...$overrides,
        ]);
    }

    private function bothCottages(array $overrides = []): TestResponse
    {
        return $this->walkIn([
            ['cottage_id' => $this->garden->id, 'guests' => 2],
            ['cottage_id' => $this->river->id, 'guests' => 3],
        ], $overrides);
    }

    public function test_several_cottages_are_booked_as_one_group_on_one_bill(): void
    {
        $this->bothCottages()->assertSessionHasNoErrors();

        [$lead, $other] = Booking::orderBy('id')->get()->all();
        $this->assertSame($lead->id, $lead->group_id);
        $this->assertSame($lead->id, $other->group_id);
        $this->assertSame(16000, $lead->total_price);
        $this->assertSame(24000, $other->total_price);

        // Checking in either cottage checks in both, onto one bill with a room line each.
        $this->post(route('admin.pos.stays.check-in', $other))->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.pos.folio.show', $lead));
        $this->assertSame([Booking::STATUS_CHECKED_IN], Booking::pluck('status')->unique()->values()->all());
        $this->assertSame(1, Bill::where('type', Bill::TYPE_ROOM)->count());
        $folio = $lead->fresh()->folio;
        $this->assertSame(2, $folio->items()->where('kind', BillItem::KIND_ROOM)->count());
        $this->assertSame(40000, $folio->total);
        $this->assertNull($other->fresh()->folio);

        // Food charged to the second cottage lands on the group's bill.
        $tea = PosItem::create(['pos_category_id' => PosCategory::firstOrCreate(['name' => 'Food'])->id, 'name' => 'Tea', 'price' => 500]);
        $this->post(route('admin.pos.sale.store'), ['mode' => 'room', 'booking_id' => $other->id, 'cart' => [['id' => $tea->id, 'quantity' => 2]]])
            ->assertSessionHasNoErrors();
        $this->assertSame(41000, $folio->fresh()->total);

        // The second cottage's bill page is the group's bill.
        $this->get(route('admin.pos.folio.show', $other))
            ->assertInertia(fn ($page) => $page->where('booking.id', $lead->id)->has('stays', 2)->has('chargedBills', 1));
        $this->get(route('admin.pos.folio.print', $other))->assertOk()->assertSee('Garden, River');

        // Paying and checking out closes both.
        $this->post(route('admin.pos.folio.payments.store', $other), ['payments' => [['method' => 'cash', 'amount' => 41000]]])->assertSessionHasNoErrors();
        $this->post(route('admin.pos.stays.check-out', $other))->assertSessionHasNoErrors();
        $this->assertSame([Booking::STATUS_CHECKED_OUT], Booking::pluck('status')->unique()->values()->all());
        $this->assertSame(Bill::STATUS_SETTLED, Bill::where('type', Bill::TYPE_RESTAURANT)->first()->status);
    }

    public function test_two_units_of_one_cottage_can_be_booked_but_not_more_than_are_free(): void
    {
        $this->walkIn([
            ['cottage_id' => $this->river->id, 'guests' => 2],
            ['cottage_id' => $this->river->id, 'guests' => 2],
        ])->assertSessionHasErrors('check_in');
        $this->assertSame(0, Booking::count());

        $this->walkIn([
            ['cottage_id' => $this->garden->id, 'guests' => 2],
            ['cottage_id' => $this->garden->id, 'guests' => 2],
        ])->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::where('cottage_id', $this->garden->id)->count());
    }

    public function test_guests_are_checked_against_each_cottage(): void
    {
        $this->walkIn([
            ['cottage_id' => $this->garden->id, 'guests' => 2],
            ['cottage_id' => $this->garden->id, 'guests' => 4],
        ])->assertSessionHasErrors('rooms.1.guests');
    }

    public function test_a_percent_discount_lowers_each_cottage_and_shows_on_the_room_lines(): void
    {
        $this->bothCottages(['discount_type' => 'percent', 'discount_value' => 10, 'check_in_now' => true])->assertSessionHasNoErrors();

        [$lead, $other] = Booking::orderBy('id')->get()->all();
        $this->assertSame(14400, $lead->total_price);
        $this->assertSame(1600, $lead->discount_amount);
        $this->assertSame(21600, $other->total_price);
        $this->assertSame(2400, $other->discount_amount);

        $lines = $lead->folio->items()->where('kind', BillItem::KIND_ROOM)->orderBy('id')->get();
        $this->assertSame([14400, 21600], $lines->pluck('unit_price')->all());
        $this->assertSame([16000, 24000], $lines->pluck('list_price')->all());
        $this->assertSame(36000, $lead->folio->total);
    }

    public function test_an_amount_discount_is_shared_across_the_cottages_and_adds_up(): void
    {
        $this->bothCottages(['discount_type' => 'amount', 'discount_value' => 1001])->assertSessionHasNoErrors();

        $this->assertSame(1001, (int) Booking::sum('discount_amount'));
        $this->assertSame(40000 - 1001, (int) Booking::sum('total_price'));
    }

    public function test_an_advance_with_the_booking_is_kept_until_check_in(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], [
            'check_in' => today()->addDays(3)->toDateString(),
            'check_out' => today()->addDays(5)->toDateString(),
            'payments' => [['method' => 'bank_transfer', 'amount' => 5000, 'reference' => 'TRX9']],
        ])->assertSessionHasNoErrors();

        $booking = Booking::first();
        $folio = $booking->folio;
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->status);
        $this->assertSame(Bill::STATUS_OPEN, $folio->status);
        $this->assertSame(0, $folio->items()->count());
        $this->assertSame(5000, $folio->paid_amount);

        // More advance can be taken, but never more than the room price.
        $this->post(route('admin.pos.stays.advance', $booking), ['payments' => [['method' => 'cash', 'amount' => 12000]]])->assertSessionHasErrors('payments');
        $this->post(route('admin.pos.stays.advance', $booking), ['payments' => [['method' => 'cash', 'amount' => 3000]]])->assertSessionHasNoErrors();
        $this->assertSame(8000, $folio->fresh()->paid_amount);

        // Its room bill page shows what is left to take as advance.
        $this->get(route('admin.pos.folio.show', $booking))->assertInertia(fn ($page) => $page->where('advanceDue', 8000));
    }

    public function test_an_advance_at_check_in_goes_on_the_room_bill(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], ['payments' => [['method' => 'cash', 'amount' => 4000]]])->assertSessionHasNoErrors();
        $booking = Booking::first();
        $this->assertSame(4000, $booking->folio->paid_amount);

        // Over the balance is refused, and nothing is checked in.
        $this->post(route('admin.pos.stays.check-in', $booking), ['payments' => [['method' => 'cash', 'amount' => 20000]]])->assertSessionHasErrors('payments');
        $this->assertSame(Booking::STATUS_CONFIRMED, $booking->fresh()->status);

        $this->post(route('admin.pos.stays.check-in', $booking), ['payments' => [['method' => 'card', 'amount' => 2000]]])->assertSessionHasNoErrors();

        $folio = $booking->fresh()->folio;
        $this->assertSame(Booking::STATUS_CHECKED_IN, $booking->fresh()->status);
        $this->assertSame(16000, $folio->total);
        $this->assertSame(6000, $folio->paid_amount);
        $this->assertSame(10000, $folio->balance);
    }

    public function test_walk_in_checked_in_now_takes_the_advance_on_arrival(): void
    {
        $this->bothCottages(['check_in_now' => true, 'payments' => [['method' => 'cash', 'amount' => 10000]]])->assertSessionHasNoErrors();

        $folio = Booking::orderBy('id')->first()->folio;
        $this->assertSame(40000, $folio->total);
        $this->assertSame(30000, $folio->balance);
    }

    public function test_an_advance_cannot_be_more_than_the_booking(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], ['payments' => [['method' => 'cash', 'amount' => 16001]]])
            ->assertSessionHasErrors('payments');
        $this->assertSame(0, Booking::count());
    }

    public function test_cancelling_keeps_the_advance_and_restoring_gives_it_back(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->bothCottages([
            'check_in' => today()->addDay()->toDateString(),
            'check_out' => today()->addDays(3)->toDateString(),
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertSessionHasNoErrors();
        [$lead, $other] = Booking::orderBy('id')->get()->all();

        $this->actingAs($admin)->patch(route('admin.bookings.status', $other), ['status' => 'cancelled', 'notify' => false])->assertSessionHasNoErrors();
        $this->assertSame([Booking::STATUS_CANCELLED], Booking::pluck('status')->unique()->values()->all());
        $folio = $lead->fresh()->folio;
        $this->assertSame(Bill::STATUS_PAID, $folio->status);
        $this->assertSame(5000, $folio->total);
        $this->assertSame(0, $folio->balance);
        $this->assertStringContainsString('Advance kept', $folio->items()->first()->description);

        $this->patch(route('admin.bookings.status', $lead), ['status' => 'confirmed', 'notify' => false])->assertSessionHasNoErrors();
        $folio->refresh();
        $this->assertSame([Booking::STATUS_CONFIRMED], Booking::pluck('status')->unique()->values()->all());
        $this->assertSame(Bill::STATUS_OPEN, $folio->status);
        $this->assertSame(0, $folio->items()->count());
        $this->assertSame(5000, $folio->paid_amount);
    }

    public function test_a_dollar_rate_taken_with_the_booking_goes_on_its_room_bill(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], ['usd_rate' => '300.50'])->assertSessionHasNoErrors();
        $booking = Booking::sole();
        $this->assertSame(300.5, $booking->usd_rate);

        // No bill yet: it opens at check-in, with the booking's rate.
        $this->assertSame(0, Bill::where('type', Bill::TYPE_ROOM)->count());
        $this->post(route('admin.pos.stays.check-in', $booking))->assertSessionHasNoErrors();
        $this->assertSame(300.5, $booking->fresh()->folio->usd_rate);
    }

    public function test_a_booking_without_a_dollar_rate_opens_its_bill_without_one(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], [
            'check_in_now' => true,
            'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertSessionHasNoErrors();

        $this->assertNull(Booking::sole()->usd_rate);
        $this->assertNull(Booking::sole()->folio->usd_rate);
    }

    public function test_a_dollar_rate_must_be_a_number(): void
    {
        $this->walkIn([['cottage_id' => $this->garden->id, 'guests' => 2]], ['usd_rate' => 'abc'])->assertSessionHasErrors('usd_rate');
        $this->assertSame(0, Booking::count());
    }

    public function test_rooms_board_gives_the_check_in_box_the_whole_group(): void
    {
        $this->bothCottages(['payments' => [['method' => 'cash', 'amount' => 7000]]])->assertSessionHasNoErrors();

        $this->get(route('admin.pos.rooms.index'))
            ->assertInertia(fn ($page) => $page
                ->has('methods')
                ->where('cottages.0.stays.0.group_size', 2)
                ->where('cottages.0.stays.0.checkin.cottages', ['Garden', 'River'])
                ->where('cottages.0.stays.0.checkin.total', 40000)
                ->where('cottages.0.stays.0.checkin.paid', 7000));
    }
}
