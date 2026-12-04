<?php

namespace Tests\Feature;

use App\Models\Office;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The Nepal Connect sign-in page, and who is signed in on the dashboard. */
class LoginPageTest extends TestCase
{
    use RefreshDatabase;

    protected function user(array $extra = [])
    {
        return User::create($extra + [
            'name' => 'Sita Sharma', 'email' => 'sita@example.com', 'phone' => '9811111111',
            'password' => bcrypt('secret123'), 'role' => 1, 'status' => 1,
        ]);
    }

    public function test_the_page_is_the_nepal_connect_design(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('नेपाल कनेक्ट', false)->assertSee('स्वागत छ !', false)
            ->assertSee('admin/img/login/nepal-connect-logo.png', false)
            ->assertSee('admin/fonts/NotoSansDevanagari-Regular.ttf', false)
            ->assertSee('name="remember"', false);
        $this->assertFileExists(public_path('admin/img/login/nepal-connect-logo.png'));
        $this->assertFileExists(public_path('admin/img/login/nepal-flag.png'));
    }

    public function test_one_box_takes_the_email_or_the_phone(): void
    {
        $this->user();

        $this->post('/login', ['email' => 'sita@example.com', 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
        $this->post(route('logout'));
        auth()->logout();

        $this->post('/login', ['email' => '9811111111', 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->assertAuthenticated();
    }

    public function test_a_wrong_password_says_so_and_keeps_what_was_typed(): void
    {
        $this->user();

        $this->post('/login', ['email' => '9811111111', 'password' => 'nope', 'remember' => 1])->assertRedirect('/login');
        $this->assertGuest();
        $this->get('/login')->assertSee('Invalid username or password')->assertSee('value="9811111111"', false);
    }

    public function test_a_blocked_account_is_turned_away(): void
    {
        $this->user(['status' => 0]);

        $this->post('/login', ['email' => 'sita@example.com', 'password' => 'secret123'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_the_dashboard_shows_who_is_signed_in(): void
    {
        $user = $this->user();
        $office = Office::create(['name' => 'Kirana Pasal']);

        $this->actingAs($user)->withSession(['office_id' => $office->id])->get(route('dashboard'))->assertOk()
            ->assertSee('class="dash-user lg-card"', false)->assertSee('Sita Sharma')
            ->assertSee('header-user-name', false);
    }
}
