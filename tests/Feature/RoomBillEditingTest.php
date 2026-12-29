<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\BillItem;
use App\Models\Booking;
use App\Models\Cottage;
use App\Models\Payment;
use App\Models\PosCategory;
use App\Models\PosItem;
use App\Models\Setting;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Correcting a room bill, advances, the dollar rate and PDF downloads. */
class RoomBillEditingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private PosItem $rice;
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        Setting::put(['service_charge_percent' => '10']);
        $this->admin = User::factory()->create(['is_admin' => true]);
        $this->rice = PosItem::create([
            'pos_category_id' => PosCategory::firstOrCreate(['name' => 'Food'])->id,
            'name' => 'Rice & Curry', 'price' => 1500, 'track_stock' => true,
        ]);
        $this->rice->moveStock(20, 'adjust');

        $this->booking = Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'guests' => 2, 'name' => 'Nimal', 'phone' => '0770000000',
            'total_price' => 16000, 'status' => Booking::STATUS_CONFIRMED,
        ]);
        app(BillingService::class)->checkIn($this->booking, $this->admin);
        $this->actingAs($this->admin);
    }

    private function folio(): Bill
    {
        return $this->booking->fresh()->folio;
    }

    private function dinnerToRoom(int $quantity = 2): Bill
    {
        $this->post(route('admin.pos.sale.store'), [
            'mode' => 'room', 'booking_id' => $this->booking->id,
            'cart' => [['id' => $this->rice->id, 'quantity' => $quantity]],
        ])->assertSessionHasNoErrors();

        return Bill::where('type', Bill::TYPE_RESTAURANT)->latest('id')->first();
    }

    public function test_room_charge_can_be_changed(): void
    {
        $line = $this->folio()->items()->where('kind', BillItem::KIND_ROOM)->first();

        $this->patch(route('admin.pos.folio.items.update', [$this->booking, $line]), [
            'description' => 'Garden cottage · 2 nights', 'unit_price' => 14000,
        ])->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame('Garden cottage · 2 nights', $line->description);
        $this->assertSame(14000, $line->line_total);
        $this->assertSame(1, $line->quantity);
        // The room charge carries no service charge.
        $this->assertSame(14000, $this->folio()->total);
    }

    public function test_an_extra_follows_its_new_quantity_in_stock(): void
    {
        $this->post(route('admin.pos.folio.items.store', $this->booking), ['cart' => [['id' => $this->rice->id, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(18, $this->rice->fresh()->stock);
        $line = $this->folio()->items()->where('kind', BillItem::KIND_ITEM)->first();

        $this->patch(route('admin.pos.folio.items.update', [$this->booking, $line]), [
            'description' => 'Rice & Curry', 'unit_price' => 1200, 'quantity' => 3,
        ])->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(3600, $line->line_total);
        $this->assertSame(1500, $line->list_price);
        $this->assertSame(17, $this->rice->fresh()->stock);
        $this->assertSame(16000 + 3600 + 360, $this->folio()->total);

        // Removing it puts all three back.
        $this->delete(route('admin.pos.folio.items.destroy', [$this->booking, $line]))->assertSessionHasNoErrors();
        $this->assertSame(20, $this->rice->fresh()->stock);
    }

    public function test_meals_charged_to_the_room_show_and_edit_item_by_item(): void
    {
        $dinner = $this->dinnerToRoom();
        $line = $dinner->items()->first();

        $this->get(route('admin.pos.folio.show', $this->booking))->assertOk()->assertInertia(fn ($page) => $page
            ->where('chargedBills.0.items.0.description', 'Rice & Curry')
            ->where('summary.subtotal', 16000 + 3000)
            ->where('summary.service_charge_amount', 300)
            ->where('summary.total', 16000 + 3300));

        $this->patch(route('admin.pos.folio.meals.update', [$this->booking, $line]), [
            'description' => 'Rice & Curry', 'unit_price' => 1500, 'quantity' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(1650, $dinner->fresh()->total);
        $this->assertSame(16000 + 1650, $this->folio()->total);
        $this->assertSame(19, $this->rice->fresh()->stock);

        // Taking off the last item voids the restaurant bill and returns its stock.
        $this->delete(route('admin.pos.folio.meals.destroy', [$this->booking, $line]))->assertSessionHasNoErrors();
        $this->assertSame(Bill::STATUS_VOID, $dinner->fresh()->status);
        $this->assertSame(16000, $this->folio()->total);
        $this->assertSame(20, $this->rice->fresh()->stock);
    }

    public function test_another_stays_meal_cannot_be_edited_from_this_bill(): void
    {
        $other = Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(), 'check_out' => today()->addDay()->toDateString(),
            'guests' => 1, 'name' => 'Other', 'phone' => '0771111111', 'total_price' => 8000, 'status' => Booking::STATUS_CONFIRMED,
        ]);
        app(BillingService::class)->checkIn($other, $this->admin);
        $this->post(route('admin.pos.sale.store'), ['mode' => 'room', 'booking_id' => $other->id, 'cart' => [['id' => $this->rice->id, 'quantity' => 1]]]);
        $line = Bill::where('booking_id', $other->id)->where('type', Bill::TYPE_RESTAURANT)->first()->items()->first();

        $this->patch(route('admin.pos.folio.meals.update', [$this->booking, $line]), ['description' => 'X', 'unit_price' => 0, 'quantity' => 1])->assertNotFound();
    }

    public function test_advance_is_labelled_and_payments_can_be_corrected(): void
    {
        $this->post(route('admin.pos.folio.payments.store', $this->booking), [
            'advance' => true, 'payments' => [['method' => 'cash', 'amount' => 5000]],
        ])->assertSessionHasNoErrors();
        $payment = Payment::first();
        $this->assertTrue($payment->is_advance);

        $this->patch(route('admin.pos.folio.payments.update', [$this->booking, $payment]), ['method' => 'card', 'amount' => 6000, 'reference' => 'A1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(6000, $payment->fresh()->amount);
        $this->assertSame('A1', $payment->fresh()->reference);
        $this->assertSame(10000, $this->folio()->balance);

        // More than the bill is refused.
        $this->patch(route('admin.pos.folio.payments.update', [$this->booking, $payment]), ['method' => 'cash', 'amount' => 20000])
            ->assertSessionHasErrors('amount');

        // A line change that would leave the bill below what was paid is refused.
        $room = $this->folio()->items()->where('kind', BillItem::KIND_ROOM)->first();
        $this->patch(route('admin.pos.folio.items.update', [$this->booking, $room]), ['description' => 'Room', 'unit_price' => 1000])
            ->assertSessionHasErrors('line');

        $this->delete(route('admin.pos.folio.payments.destroy', [$this->booking, $payment]))->assertSessionHasNoErrors();
        $this->assertSame(16000, $this->folio()->balance);

        // A plain payment is not an advance.
        $this->post(route('admin.pos.folio.payments.store', $this->booking), ['payments' => [['method' => 'cash', 'amount' => 1000]]]);
        $this->assertFalse(Payment::latest('id')->first()->is_advance);
    }

    public function test_advance_at_check_in_is_labelled(): void
    {
        $booking = Booking::create([
            'cottage_id' => Cottage::factory()->create()->id,
            'check_in' => today()->toDateString(), 'check_out' => today()->addDay()->toDateString(),
            'guests' => 1, 'name' => 'Kamal', 'phone' => '0772222222', 'total_price' => 8000, 'status' => Booking::STATUS_CONFIRMED,
        ]);
        $this->post(route('admin.pos.stays.check-in', $booking), ['payments' => [['method' => 'cash', 'amount' => 2000]]])->assertSessionHasNoErrors();

        $this->assertTrue($booking->fresh()->folio->payments()->first()->is_advance);
        $this->get(route('admin.pos.folio.print', $booking))->assertOk()->assertSee('Advance · Cash');
    }

    public function test_a_closed_invoice_keeps_its_totals_when_viewed(): void
    {
        $folio = $this->folio();
        $this->post(route('admin.pos.folio.payments.store', $this->booking), ['payments' => [['method' => 'cash', 'amount' => 16000]]]);
        $this->post(route('admin.pos.stays.check-out', $this->booking))->assertSessionHasNoErrors();

        // As if it was closed under the old rule, with service charge on the room.
        $folio->refresh()->forceFill(['service_charge_amount' => 1600, 'total' => 17600])->save();

        $this->get(route('admin.pos.folio.show', $this->booking))->assertOk();
        $this->assertSame(17600, $folio->fresh()->total);
    }

    public function test_usd_rate_is_saved_and_shown(): void
    {
        $folio = $this->folio();

        $this->patch(route('admin.pos.bills.usd-rate', $folio), ['usd_rate' => 'abc'])->assertSessionHasErrors('usd_rate');
        $this->patch(route('admin.pos.bills.usd-rate', $folio), ['usd_rate' => 320])->assertSessionHasNoErrors();
        $this->assertSame(320.0, $folio->fresh()->usd_rate);

        // 16000 / 320 = 50.00
        $this->get(route('admin.pos.folio.print', $this->booking))->assertOk()->assertSee('USD 50.00');

        $this->patch(route('admin.pos.bills.usd-rate', $folio), ['usd_rate' => null])->assertSessionHasNoErrors();
        $this->assertNull($folio->fresh()->usd_rate);
    }

    public function test_a_sale_can_carry_a_usd_rate(): void
    {
        $this->post(route('admin.pos.sale.store'), [
            'mode' => 'pay', 'usd_rate' => 300,
            'cart' => [['id' => $this->rice->id, 'quantity' => 2]],
            'payments' => [['method' => 'cash', 'amount' => 3300]],
        ])->assertSessionHasNoErrors();

        $bill = Bill::where('type', Bill::TYPE_RESTAURANT)->first();
        $this->assertSame(300.0, $bill->usd_rate);
        $this->get(route('admin.pos.bills.print', $bill))->assertSee('USD 11.00');
    }

    public function test_bills_download_as_pdf(): void
    {
        $this->dinnerToRoom();

        $response = $this->get(route('admin.pos.folio.pdf', $this->booking))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename='.$this->folio()->number.'.pdf', $response->headers->get('Content-Disposition'));

        $bill = Bill::where('type', Bill::TYPE_RESTAURANT)->first();
        $response = $this->get(route('admin.pos.bills.pdf', $bill))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString($bill->number.'.pdf', $response->headers->get('Content-Disposition'));
    }

    public function test_printing_is_off_unless_turned_on(): void
    {
        $this->get(route('admin.pos.folio.show', $this->booking))->assertInertia(fn ($page) => $page->where('posPrinting', false));

        config(['pos.printing' => true]);
        $this->get(route('admin.pos.folio.show', $this->booking))->assertInertia(fn ($page) => $page->where('posPrinting', true));
    }
}
