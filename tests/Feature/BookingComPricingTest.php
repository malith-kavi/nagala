<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Cottage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class BookingComPricingTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private Cottage $cottage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cashier = User::factory()->create(['role' => User::ROLE_CASHIER]);
        $this->cottage = Cottage::factory()->create([
            'price_per_night' => 8000,
            'booking_com_price_per_night' => 11000,
            'units' => 1,
            'max_guests' => 3,
        ]);
    }

    private function walkIn(array $overrides = [], array $headers = []): TestResponse
    {
        // The rate is given per cottage row.
        $room = ['cottage_id' => $this->cottage->id, 'guests' => 2];
        if (array_key_exists('rate_per_night', $overrides)) {
            $room['rate_per_night'] = $overrides['rate_per_night'];
            unset($overrides['rate_per_night']);
        }

        return $this->actingAs($this->cashier)->withHeaders($headers)->post(route('admin.pos.rooms.walk-in'), [
            'rooms' => [$room],
            'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(),
            'name' => 'Walk In',
            'phone' => '0771234567',
            'check_in_now' => false,
            ...$overrides,
        ]);
    }

    public function test_booking_com_booking_uses_the_rate_staff_entered(): void
    {
        $this->walkIn(['source' => 'booking_com', 'rate_per_night' => 12000, 'external_reference' => '4127893562'])
            ->assertSessionHasNoErrors();

        $booking = Booking::first();
        $this->assertSame(Booking::SOURCE_BOOKING_COM, $booking->source);
        $this->assertSame(12000, $booking->rate_per_night);
        $this->assertSame(24000, $booking->total_price);
        $this->assertSame('4127893562', $booking->external_reference);
    }

    public function test_booking_com_booking_needs_a_rate(): void
    {
        $this->walkIn(['source' => 'booking_com'])->assertSessionHasErrors('rooms.0.rate_per_night');
        $this->assertSame(0, Booking::count());
    }

    public function test_local_booking_ignores_a_submitted_rate(): void
    {
        $this->walkIn(['source' => 'local', 'rate_per_night' => 1, 'external_reference' => 'X'])->assertSessionHasNoErrors();

        $booking = Booking::first();
        $this->assertSame(Booking::SOURCE_LOCAL, $booking->source);
        $this->assertSame(8000, $booking->rate_per_night);
        $this->assertSame(16000, $booking->total_price);
        $this->assertNull($booking->external_reference);
    }

    public function test_walk_in_without_check_in_returns_to_the_page_it_came_from(): void
    {
        $this->walkIn([], ['Referer' => route('admin.pos.sale', ['tab' => 'booking'])])
            ->assertRedirect(route('admin.pos.sale', ['tab' => 'booking']));
    }

    public function test_availability_lists_free_units_and_both_quotes(): void
    {
        $dates = ['check_in' => today()->toDateString(), 'check_out' => today()->addDays(2)->toDateString()];

        $this->actingAs($this->cashier)->getJson(route('admin.pos.rooms.availability', $dates))
            ->assertOk()
            ->assertJsonPath('cottages.0.free', 1)
            ->assertJsonPath('cottages.0.quote', 16000)
            ->assertJsonPath('cottages.0.booking_com_quote', 22000);

        $this->walkIn();

        $this->getJson(route('admin.pos.rooms.availability', $dates))->assertJsonPath('cottages.0.free', 0);
    }

    public function test_booking_com_rate_falls_back_to_the_local_price(): void
    {
        $this->cottage->update(['booking_com_price_per_night' => null]);
        $dates = ['check_in' => today()->toDateString(), 'check_out' => today()->addDay()->toDateString()];

        $this->actingAs($this->cashier)->getJson(route('admin.pos.rooms.availability', $dates))
            ->assertJsonPath('cottages.0.booking_com_price', 8000);
    }

    public function test_availability_needs_a_pos_login(): void
    {
        $this->getJson(route('admin.pos.rooms.availability', ['check_in' => today()->toDateString(), 'check_out' => today()->addDay()->toDateString()]))
            ->assertUnauthorized();
    }

    public function test_booking_com_price_is_never_sent_to_public_pages(): void
    {
        $this->get(route('home'))->assertOk()->assertDontSee('booking_com_price_per_night');
        $this->get(route('cottages.show', $this->cottage->slug))->assertOk()->assertDontSee('booking_com_price_per_night');
    }

    public function test_bookings_can_be_filtered_by_source(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $this->walkIn(['source' => 'booking_com', 'rate_per_night' => 9000]);

        $this->actingAs($admin)->get(route('admin.bookings.index', ['source' => 'local']))
            ->assertInertia(fn ($page) => $page->has('bookings.data', 0));
        $this->actingAs($admin)->get(route('admin.bookings.index', ['source' => 'booking_com']))
            ->assertInertia(fn ($page) => $page->has('bookings.data', 1));
    }
}
