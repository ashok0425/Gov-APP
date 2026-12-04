<?php

namespace Tests\Feature;

use App\Models\Advance;
use App\Models\Attendance;
use App\Models\Invoice;
use App\Models\InvoiceSetting;
use App\Models\Minute;
use App\Models\Office;
use App\Models\Party;
use App\Models\RegisterEntry;
use App\Models\StockProduct;
use App\Models\User;
use App\Models\Worker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistersTest extends TestCase
{
    use RefreshDatabase;

    protected Office $office;

    protected function setUp(): void
    {
        parent::setUp();

        InvoiceSetting::forget();

        $admin = User::create([
            'name' => 'Admin', 'email' => 'admin@example.com', 'phone' => '9800000000',
            'password' => bcrypt('secret'), 'role' => 1, 'status' => 1,
        ]);

        // A community forest group with every module on.
        $this->office = Office::create(['name' => 'Forest Group']);
        $this->actingAs($admin)->withSession(['office_id' => $this->office->id]);
    }

    protected function today()
    {
        return today()->toDateString();
    }

    public function test_the_minute_book_links_to_entries(): void
    {
        $this->post(route('accounts.minutes.store'), [
            'number' => '4', 'date' => $this->today(), 'title' => 'Fire line budget approved',
        ])->assertSessionHasNoErrors();
        $minute = Minute::firstOrFail();

        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => $this->today(), 'minute_id' => $minute->id,
            'lines' => [['description' => 'Timber sale', 'quantity' => 1, 'rate' => 45000]],
        ])->assertSessionHasNoErrors();

        $invoice = Invoice::firstOrFail();
        $this->assertSame($minute->id, $invoice->minute_id);
        $this->get(route('accounts.invoices.show', $invoice))->assertSee('Fire line budget approved');
        $this->get(route('accounts.minutes.index'))->assertOk()->assertSee('Fire line budget approved');
    }

    public function test_attendance_is_marked_daily_and_paid_by_payroll(): void
    {
        // Day workers are taken on under a minute-book decision.
        $decision = Minute::create(['number' => '3', 'date' => today(), 'title' => 'Hire for bush clearing'])->id;
        $from = today()->subDays(5)->toDateString();
        $this->post(route('accounts.labour.workers.store'), [
            'name' => 'Ram Bahadur Thapa', 'work' => 'Bush clearing', 'rate' => 800, 'minute_id' => $decision, 'joined_on' => $from,
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.labour.workers.store'), ['name' => 'Sita Shrestha', 'rate' => 700, 'minute_id' => $decision, 'joined_on' => $from]);
        [$ram, $sita] = Worker::orderBy('id')->get()->all();

        // Three days: Ram full, full, half; Sita one day.
        foreach ([[2, '1', '1'], [1, '1', '0'], [0, '0.5', '0']] as [$ago, $ramMark, $sitaMark]) {
            $this->post(route('accounts.labour.mark'), [
                'date' => today()->subDays($ago)->toDateString(),
                'marks' => [$ram->id => $ramMark, $sita->id => $sitaMark],
            ])->assertSessionHasNoErrors();
        }
        $this->get(route('accounts.labour.index'))->assertOk()->assertSee('Ram Bahadur Thapa')->assertSee('½');

        // A payroll for the days: 2.5 days × 800, left owed on a salary bill.
        $this->post(route('accounts.labour.act', $ram), [
            'action' => 'payroll', 'start_date' => $from, 'end_date' => $this->today(), 'date' => $this->today(), 'description' => 'Bush clearing wages',
        ])->assertSessionHasNoErrors();
        $bill = Invoice::ofType('expense')->firstOrFail();
        $this->assertSame([2000.0, 0.0, 'salary'], [$bill->total, $bill->paid, $bill->kind]);
        $this->assertSame(2000.0, Worker::unpaidTotals()[$ram->id]['amount']);
        $this->get(route('accounts.labour.voucher', ['status' => 'due']))->assertOk()->assertSee('Ram Bahadur Thapa')->assertSee('2,000.00');

        // A day in the payroll cannot be re-marked.
        $this->post(route('accounts.labour.act', $ram), ['action' => 'attendance-update', 'date' => $this->today(), 'attendance' => 'present', 'reason' => 'Full day'])
            ->assertSessionHasErrors('attendance');
        $this->assertSame(0.5, Attendance::where('worker_id', $ram->id)->whereDate('date', today())->value('days') + 0.0);

        // Deleting the bill frees the days again.
        $this->delete(route('accounts.invoices.destroy', $bill));
        $this->assertArrayNotHasKey($ram->id, Worker::unpaidTotals()->all());
        $this->assertNull(\App\Models\Payroll::active()->first());
    }

    public function test_attendance_cannot_be_marked_for_another_office_or_the_future(): void
    {
        $other = Office::create(['name' => 'Other']);
        $stranger = (new Worker)->forceFill(['office_id' => $other->id, 'name' => 'Stranger', 'rate' => 500]);
        $stranger->save();

        $this->post(route('accounts.labour.mark'), ['date' => $this->today(), 'marks' => [$stranger->id => '1']]);
        $this->assertSame(0, Attendance::withoutGlobalScope('office')->count());

        $this->post(route('accounts.labour.mark'), ['date' => today()->addDay()->toDateString(), 'marks' => []])
            ->assertSessionHasErrors('date');
    }

    public function test_member_dues_are_received_into_income(): void
    {
        $this->post(route('accounts.dues.store'), ['name' => 'Shyam Krishna', 'amount' => 1200])->assertSessionHasNoErrors();
        $this->post(route('accounts.dues.store'), ['name' => 'Shyam Krishna', 'amount' => 300, 'description' => 'Renewal'])->assertSessionHasNoErrors();

        $member = Party::where('name', 'Shyam Krishna')->firstOrFail();
        $this->assertSame(1500.0, $member->balance);
        $this->get(route('accounts.dues.index'))->assertOk()->assertSee('Shyam Krishna');

        $this->post(route('accounts.dues.receive', $member))->assertSessionHasNoErrors();
        $this->assertSame(0.0, $member->fresh()->balance);
        $this->assertSame(1500.0, (float) Invoice::ofType('income')->sum('paid'));
    }

    public function test_advances_and_deposits_stay_open_until_settled(): void
    {
        // A party is required (the reference's party*).
        $hari = Party::create(['type' => 'supplier', 'name' => 'Hari Thapa', 'status' => 1]);
        $kc = Party::create(['type' => 'customer', 'name' => 'KC Builders', 'status' => 1]);
        $this->post(route('accounts.advances.store'), [
            'kind' => 'advance', 'date' => $this->today(), 'name' => 'Hari Thapa', 'party_id' => $hari->id, 'amount' => 12000,
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.advances.store'), [
            'kind' => 'deposit', 'date' => $this->today(), 'name' => 'KC Builders', 'party_id' => $kc->id, 'amount' => 25000,
        ])->assertSessionHasNoErrors();

        $this->get(route('dashboard'))->assertOk()->assertSee('12,000.00')->assertSee('25,000.00');

        $advance = Advance::where('kind', 'given')->firstOrFail();
        $this->post(route('accounts.advances.settle', $advance), ['settle_note' => 'Tools bought'])->assertSessionHasNoErrors();
        $this->assertNotNull($advance->fresh()->settled_on);
        $this->assertSame(0.0, (float) Advance::open()->where('kind', 'given')->sum('amount'));
    }

    public function test_irregularities_are_recovered_and_assets_held(): void
    {
        // Without the assets & supplies module, assets are kept in this register.
        $this->office->update(['modules' => array_values(array_diff($this->office->modules ?? array_keys(Office::MODULES), ['assets']))]);
        $this->post(route('accounts.registers.store'), [
            'kind' => 'irregularity', 'date' => $this->today(), 'title' => 'Unreceipted tea bill', 'amount' => 4500, 'note' => 'No receipt',
        ])->assertSessionHasNoErrors();
        $this->post(route('accounts.registers.store'), [
            'kind' => 'asset', 'date' => $this->today(), 'title' => 'Group building', 'amount' => 185000,
        ])->assertSessionHasNoErrors();

        $irregularity = RegisterEntry::where('kind', 'irregularity')->firstOrFail();
        $this->post(route('accounts.registers.clear', $irregularity))->assertSessionHasNoErrors();

        $this->assertSame(0.0, (float) RegisterEntry::open()->where('kind', 'irregularity')->sum('amount'));
        $this->assertSame(185000.0, (float) RegisterEntry::open()->where('kind', 'asset')->sum('amount'));
        $this->get(route('accounts.registers.index'))->assertOk()->assertSee('Group building');
    }

    public function test_stock_moves_in_and_out_but_never_below_zero(): void
    {
        $this->post(route('accounts.stock.store'), ['name' => 'Timber logs', 'unit' => 'cft', 'opening' => 1420])->assertSessionHasNoErrors();
        $logs = StockProduct::firstOrFail();
        $this->assertSame(1420.0, $logs->quantity);

        $this->post(route('accounts.stock.move', $logs), ['direction' => 'in', 'quantity' => 100, 'date' => $this->today()]);
        $this->post(route('accounts.stock.move', $logs), ['direction' => 'out', 'quantity' => 50, 'date' => $this->today()]);
        $this->assertSame(1470.0, $logs->fresh()->quantity);

        $this->post(route('accounts.stock.move', $logs), ['direction' => 'out', 'quantity' => 5000, 'date' => $this->today()])
            ->assertSessionHasErrors('quantity');
        $this->assertSame(1470.0, $logs->fresh()->quantity);

        $this->get(route('accounts.stock.index'))->assertOk()->assertSee('Timber logs');
    }

    public function test_income_received_is_split_into_funds(): void
    {
        $this->put(route('accounts.funds.update'), ['funds' => [
            ['name' => 'Forest development', 'percent' => 25],
            ['name' => 'Social development', 'percent' => 35],
        ]])->assertSessionHasNoErrors();

        $this->post(route('accounts.invoices.store'), [
            'type' => 'income', 'date' => $this->today(), 'paid_now' => 10000, 'payment_method' => 'cash',
            'lines' => [['description' => 'Timber sale', 'quantity' => 1, 'rate' => 10000]],
        ])->assertSessionHasNoErrors();

        $this->get(route('accounts.funds.index', ['period' => 'this_month']))->assertOk()
            ->assertSee('2,500.00')->assertSee('3,500.00')->assertSee('4,000.00');

        $this->put(route('accounts.funds.update'), ['funds' => [
            ['name' => 'A', 'percent' => 70], ['name' => 'B', 'percent' => 40],
        ]])->assertSessionHasErrors('funds');
    }

    public function test_registers_are_hidden_where_switched_off(): void
    {
        $this->office->update(['modules' => ['income', 'expense']]);

        foreach (['minutes', 'dues', 'labour', 'advances', 'registers', 'stock', 'funds'] as $path) {
            $this->get(route("accounts.{$path}.index"))->assertNotFound();
        }

        $this->get(route('dashboard'))->assertOk()->assertDontSee(__('Watch list'));
        $this->get(route('accounts.invoices.create', ['type' => 'income']))->assertOk()->assertDontSee('name="minute_id"', false);
    }
}
