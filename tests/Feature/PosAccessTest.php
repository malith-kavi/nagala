<?php

namespace Tests\Feature;

use App\Models\Bill;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosAccessTest extends TestCase
{
    use RefreshDatabase;

    private function cashier(): User
    {
        return User::factory()->create(['role' => User::ROLE_CASHIER]);
    }

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('admin.pos.sale'))->assertRedirect(route('login'));
    }

    public function test_plain_users_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.pos.sale'))->assertForbidden();
    }

    public function test_cashier_can_use_the_pos_pages(): void
    {
        $this->actingAs($this->cashier());

        foreach (['admin.pos.sale', 'admin.pos.bills.index', 'admin.pos.rooms.index', 'admin.pos.customers.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_cashier_cannot_reach_admin_only_pages(): void
    {
        $this->actingAs($this->cashier());

        foreach (['admin.dashboard', 'admin.cottages.index', 'admin.settings.edit', 'admin.bookings.index', 'admin.pos.items.index', 'admin.pos.reports', 'admin.staff.index', 'admin.store.index', 'admin.store.items.index'] as $name) {
            $this->get(route($name))->assertForbidden();
        }

        $bill = Bill::create(['type' => Bill::TYPE_RESTAURANT, 'status' => Bill::STATUS_PAID]);
        $this->patch(route('admin.pos.bills.void', $bill), ['reason' => 'x'])->assertForbidden();
    }

    public function test_admin_can_open_every_pos_page(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach (['admin.pos.sale', 'admin.pos.items.index', 'admin.pos.items.create', 'admin.pos.reports', 'admin.staff.index', 'admin.staff.create'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_cashier_lands_on_the_pos_after_login(): void
    {
        $user = $this->cashier();

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.pos.sale', absolute: false));
    }

    public function test_cashier_is_not_sent_back_to_an_admin_only_page_after_login(): void
    {
        $user = $this->cashier();

        // Typing /admin to reach the login form saves it as the page to return to.
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.pos.sale', absolute: false));
    }

    public function test_cashier_is_sent_back_to_a_pos_page_after_login(): void
    {
        $user = $this->cashier();

        $this->get(route('admin.pos.bills.index'))->assertRedirect(route('login'));

        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('admin.pos.bills.index'));
    }

    public function test_admin_can_create_a_cashier_account(): void
    {
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('admin.staff.store'), [
                'name' => 'Kamal',
                'email' => 'kamal@example.com',
                'password' => 'secret-pass-123',
                'password_confirmation' => 'secret-pass-123',
                'role' => 'cashier',
            ])
            ->assertRedirect(route('admin.staff.index'));

        $kamal = User::where('email', 'kamal@example.com')->first();
        $this->assertFalse($kamal->is_admin);
        $this->assertTrue($kamal->canUsePos());
    }

    public function test_admin_cannot_demote_themselves(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->actingAs($admin)->put(route('admin.staff.update', $admin), [
            'name' => $admin->name, 'email' => $admin->email, 'role' => 'cashier',
        ])->assertSessionHas('error');

        $this->assertTrue($admin->fresh()->is_admin);
    }
}
