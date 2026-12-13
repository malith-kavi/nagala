<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cottage;
use App\Models\PosCustomer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PosRoomsAndCustomersTest extends TestCase
{
    use RefreshDatabase;

    private function booking(Cottage $cottage, string $status, int $from, int $to, array $extra = []): Booking
    {
        return Booking::create([
            'cottage_id' => $cottage->id,
            'check_in' => today()->addDays($from)->toDateString(),
            'check_out' => today()->addDays($to)->toDateString(),
            'guests' => 2, 'name' => 'Guest', 'phone' => '0770000000',
            'total_price' => 8000, 'status' => $status,
            ...$extra,
        ]);
    }

    public function test_rooms_show_available_reserved_and_booked_units_for_the_chosen_night(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Cottage::query()->delete();
        $cottage = Cottage::factory()->create(['units' => 3]);
        $this->booking($cottage, Booking::STATUS_CHECKED_IN, 0, 2);
        $this->booking($cottage, Booking::STATUS_CONFIRMED, 1, 3);
        $this->booking($cottage, Booking::STATUS_CANCELLED, 1, 2);

        $night = today()->addDay()->toDateString();
        $this->get(route('admin.pos.rooms.index', ['date' => $night]))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Pos/Rooms')
            ->where('date', $night)
            ->where('cottages.0.booked', 1)
            ->where('cottages.0.reserved', 1)
            ->where('cottages.0.free', 1)
            ->has('cottages.0.stays', 2)
            ->has('days', 14)
            ->where('days', fn ($days) => collect($days)->firstWhere('date', $night) == ['date' => $night, 'free' => 1, 'reserved' => 1, 'booked' => 1]));

        // Tonight only the checked-in guest is there.
        $this->get(route('admin.pos.rooms.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('date', today()->toDateString())
            ->where('cottages.0.booked', 1)
            ->where('cottages.0.reserved', 0)
            ->where('cottages.0.free', 2));
    }

    public function test_availability_reports_reserved_and_booked_counts(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        Cottage::query()->delete();
        $cottage = Cottage::factory()->create(['units' => 1]);
        $this->booking($cottage, Booking::STATUS_PENDING, 1, 2);

        $this->getJson(route('admin.pos.rooms.availability', [
            'check_in' => today()->addDay()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
        ]))->assertJsonPath('cottages.0.free', 0)->assertJsonPath('cottages.0.reserved', 1)->assertJsonPath('cottages.0.booked', 0);
    }

    public function test_customer_page_lists_their_bookings_matched_on_phone_or_email(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $cottage = Cottage::factory()->create();
        $customer = PosCustomer::create(['name' => 'Kamal Perera', 'phone' => '+94 77 123 4567', 'email' => 'Kamal@Example.com']);
        $byPhone = $this->booking($cottage, Booking::STATUS_CHECKED_OUT, -10, -8, ['phone' => '077-1234567']);
        $byEmail = $this->booking($cottage, Booking::STATUS_CONFIRMED, 5, 7, ['phone' => '0711111111', 'email' => 'kamal@example.com']);
        $this->booking($cottage, Booking::STATUS_CONFIRMED, 5, 7, ['phone' => '0719999999', 'email' => 'other@example.com']);

        $this->get(route('admin.pos.customers.show', $customer))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Pos/Customers/Show')
            ->has('bookings', 2)
            ->where('bookings.0.id', $byEmail->id)
            ->where('bookings.1.id', $byPhone->id)
            ->where('stats.stays', 1)
            ->where('stats.nights', 2)
            ->where('stats.upcoming', 1));

        $this->get(route('admin.pos.customers.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('customers.data.0.stays_count', 2));
    }

    public function test_customer_create_and_edit_pages_are_gone_in_favour_of_the_modal(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        $this->get('/admin/pos/customers/create')->assertNotFound();
        $this->post(route('admin.pos.customers.store'), ['name' => 'Sunil'])
            ->assertRedirect(route('admin.pos.customers.show', PosCustomer::firstWhere('name', 'Sunil')));
    }
}
