<?php

namespace Tests\Feature;

use App\Models\InvoiceSetting;
use App\Models\Office;
use App\Models\Party;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Anything saved while the browser was offline, sent in later
 * (App\Http\Middleware\OfflineReplay): booked once, dated when it was made,
 * answered in JSON with the reason when it is not accepted, and the flash
 * messages meant for a page taken back.
 */
class OfflineReplayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        InvoiceSetting::forget();
        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000', 'password' => bcrypt('secret'), 'role' => 1, 'status' => 1]);
        $office = Office::create(['name' => 'Shop']);
        $this->actingAs($admin)->withSession(['office_id' => $office->id]);
    }

    protected function replay($ref, array $data, $at = null)
    {
        return $this->withHeaders(array_filter(['X-Offline-Ref' => $ref, 'X-Offline-At' => $at, 'Accept' => 'text/html']))
            ->post(route('accounts.parties.store'), $data + ['type' => 'customer', 'from' => 'list', 'name' => 'Sita Thapa', 'phone' => '9811111111', 'status' => 1]);
    }

    public function test_an_entry_sent_twice_is_booked_once(): void
    {
        $this->replay('ref-00000001', [])->assertOk()->assertJsonPath('ok', true)->assertHeader('X-Offline-Replay', '1');
        $this->replay('ref-00000001', [])->assertOk()->assertJsonPath('ok', true)->assertJsonPath('duplicate', true);

        $this->assertSame(1, Party::count());
        // The page's flash was taken back: it does not pop up on the next page.
        $this->assertNull(session('message'));
    }

    public function test_an_entry_is_dated_when_it_was_made(): void
    {
        $made = now()->subDays(2)->startOfMinute();
        $this->replay('ref-00000002', [], (string) $made->getTimestampMs())->assertOk()->assertJsonPath('ok', true);

        $this->assertSame($made->toDateTimeString(), Party::first()->created_at->toDateTimeString());
        // Time is back to normal after the request.
        $this->assertTrue(now()->diffInMinutes($made, true) > 60);
    }

    public function test_a_refused_entry_says_why_and_is_not_remembered(): void
    {
        $this->replay('ref-00000003', ['name' => ''])->assertStatus(422)->assertJsonPath('ok', false)
            ->assertJsonStructure(['message', 'errors']);
        $this->assertSame(0, Party::count());
        $this->assertFalse(session()->has('errors'));

        // Fixed and sent again under the same id, it is booked.
        $this->replay('ref-00000003', [])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(1, Party::count());
    }

    public function test_too_old_or_unreadable_entries_are_refused(): void
    {
        $this->replay('ref-00000004', [], (string) now()->subDays(45)->getTimestampMs())->assertStatus(422);
        $this->replay('bad ref!', [])->assertStatus(422);
        $this->assertSame(0, Party::count());
    }

    public function test_pages_name_the_login_and_office_and_load_the_offline_script(): void
    {
        $this->get(route('accounts.parties.index', ['type' => 'customer']))->assertOk()
            ->assertSee('<meta name="nc-user"', false)->assertSee('<meta name="nc-office"', false)
            ->assertSee('admin/js/nc-offline.js', false);
    }
}
