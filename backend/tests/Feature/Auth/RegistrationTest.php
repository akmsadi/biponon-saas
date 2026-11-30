<?php

namespace Tests\Feature\Auth;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Fortify\Features;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->skipUnlessFortifyHas(Features::registration());
    }

    /**
     * @return array<string, string>
     */
    private function form(array $overrides = []): array
    {
        return [
            'name' => 'Nadia Rahman',
            'organization_name' => 'Rahman Textiles',
            'email' => 'nadia@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'website' => '',
            ...$overrides,
        ];
    }

    public function test_registration_screen_shows_the_monthly_price()
    {
        config(['billing.monthly_amount' => 5000, 'billing.currency' => 'usd']);

        $this->get(route('register'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/register')
                ->where('price', ['amount' => '50.00', 'currency' => 'USD']));
    }

    public function test_registering_creates_the_user_and_their_organization_awaiting_payment()
    {
        $response = $this->post(route('register.store'), $this->form());

        $this->assertAuthenticated();
        $response->assertRedirect(route('dashboard', absolute: false));

        $user = User::firstWhere('email', 'nadia@example.com');
        $organization = Organization::firstWhere('name', 'Rahman Textiles');

        $this->assertSame('rahman-textiles', $organization->slug);
        $this->assertSame('active', $organization->status);
        $this->assertSame($user->id, $organization->created_by);
        $this->assertTrue($organization->isAwaitingFirstPayment());
        $this->assertFalse($organization->hasPaidAccess());
        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $organization->id,
            'user_id' => $user->id,
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    public function test_a_taken_slug_gets_a_number_added()
    {
        Organization::factory()->create(['slug' => 'rahman-textiles']);

        $this->post(route('register.store'), $this->form());

        $this->assertSame('rahman-textiles-2', Organization::firstWhere('name', 'Rahman Textiles')->slug);
    }

    public function test_the_organization_name_is_required()
    {
        $this->post(route('register.store'), $this->form(['organization_name' => '']))
            ->assertSessionHasErrors('organization_name');

        $this->assertGuest();
        $this->assertDatabaseCount('organizations', 0);
    }

    public function test_bots_that_fill_the_hidden_field_are_refused()
    {
        $this->post(route('register.store'), $this->form(['website' => 'https://spam.example']))
            ->assertSessionHasErrors('website');

        $this->assertDatabaseCount('users', 0);
    }

    public function test_sign_ups_are_limited_per_visitor()
    {
        foreach (range(1, 5) as $attempt) {
            $this->post(route('register.store'), $this->form(['email' => "taken-{$attempt}"]));
        }

        $this->post(route('register.store'), $this->form())
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 0);
    }
}
