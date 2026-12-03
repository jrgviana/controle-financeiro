<?php

namespace Tests\Feature;

use App\Livewire\Payments;
use App\Models\FinancialAccount;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Models\User;
use App\Support\FinancialBalance;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AutomaticRecurringPaymentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_bill_appears_without_reentering_registered_amount_and_is_only_debited_when_paid(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
        $user = User::factory()->create();
        $account = FinancialAccount::create([
            'user_id' => $user->id,
            'name' => 'Banco do Brasil',
            'type' => 'corrente',
            'initial_balance' => '2000.00',
            'active' => true,
        ]);
        $plan = RecurringBill::create([
            'user_id' => $user->id,
            'description' => 'Consórcio da Moto',
            'category' => 'transporte',
            'due_day' => 3,
            'planned_amount' => '970.34',
            'starts_on' => '2026-12-01',
            'repeat_monthly' => true,
            'active' => true,
        ]);

        $agenda = app(PaymentAgenda::class)->forMonth($user->id, '2026-12');
        $row = $agenda['pending']->firstWhere('key', 'recurring:'.$plan->id.':2026-12');
        $this->assertNotNull($row);
        $this->assertSame(97034, $row['amount_cents']);
        $this->assertSame('2026-12-03', $row['due_on']->toDateString());
        $this->assertDatabaseCount('scheduled_bills', 0);
        $this->assertSame(200000, app(FinancialBalance::class)->currentCents($account));

        Livewire::actingAs($user)->test(Payments::class)
            ->call('openPayment', $row['key'])
            ->set('paymentAccountId', (string) $account->id)
            ->set('paidOn', '2026-12-03')
            ->call('confirmPayment')
            ->assertHasNoErrors();

        $this->assertSame(102966, app(FinancialBalance::class)->currentCents($account));
        $this->assertDatabaseCount('scheduled_bills', 1);
        $this->assertNotNull(ScheduledBill::firstOrFail()->daily_expense_id);
        $this->assertNull(app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending']->firstWhere('key', $row['key']));

        // O mês seguinte reaparece como compromisso, mas jamais como pagamento já realizado.
        $january = app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending'];
        $this->assertSame(97034, $january->firstWhere('key', 'recurring:'.$plan->id.':2027-01')['amount_cents']);
        $this->assertDatabaseCount('daily_expenses', 1);
    }

    public function test_paused_bill_does_not_generate_new_months_but_existing_unpaid_bill_remains(): void
    {
        $user = User::factory()->create();
        $plan = RecurringBill::create([
            'user_id' => $user->id,
            'description' => 'Internet',
            'category' => 'moradia',
            'due_day' => 10,
            'planned_amount' => '109.90',
            'starts_on' => '2026-12-01',
            'active' => true,
        ]);
        $this->assertSame(1, app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending']->count());
        $plan->update(['active' => false]);
        $this->assertSame(0, app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending']->count());
    }
}
