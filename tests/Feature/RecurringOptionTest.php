<?php

namespace Tests\Feature;

use App\Livewire\FixedBills;
use App\Models\FinancialAccount;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Models\User;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RecurringOptionTest extends TestCase
{
    use RefreshDatabase;

    private function plan(User $user, bool $repeat): RecurringBill
    {
        return RecurringBill::create([
            'user_id' => $user->id,
            'description' => 'Energia',
            'category' => 'moradia',
            'due_day' => 11,
            'planned_amount' => '318.09',
            'starts_on' => '2026-11-01',
            'repeat_monthly' => $repeat,
            'active' => true,
        ]);
    }

    public function test_older_monthly_bill_does_not_reappear_without_opt_in_and_no_future_data_is_created(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
        $user = User::factory()->create();
        $plan = $this->plan($user, false);

        $november = app(PaymentAgenda::class)->forMonth($user->id, '2026-11')['pending'];
        $december = app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending'];
        $this->assertNotNull($november->firstWhere('key', 'recurring:'.$plan->id.':2026-11'));
        $this->assertNull($december->firstWhere('key', 'recurring:'.$plan->id.':2026-12'));
        $this->assertDatabaseCount('scheduled_bills', 0);

        $plan->update(['repeat_monthly' => true]);
        $december = app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending'];
        $this->assertSame(31809, $december->firstWhere('key', 'recurring:'.$plan->id.':2026-12')['amount_cents']);
    }

    public function test_explicitly_saved_future_month_remains_after_disabling_recurrence(): void
    {
        $user = User::factory()->create();
        $plan = $this->plan($user, false);
        ScheduledBill::create([
            'user_id' => $user->id, 'recurring_bill_id' => $plan->id,
            'period_month' => '2026-12-01', 'description' => 'Energia',
            'category' => 'moradia', 'due_on' => '2026-12-11', 'amount' => '447.83',
        ]);
        $december = app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending'];
        $this->assertSame(44783, $december->firstWhere('key', 'recurring:'.$plan->id.':2026-12')['amount_cents']);
    }

    public function test_oneoff_checkbox_creates_single_initial_charge_and_projects_only_when_selected(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(FixedBills::class)
            ->set('oneOffDescription', 'Internet')
            ->set('oneOffCategory', 'moradia')
            ->set('oneOffAmount', 'R$ 89,00')
            ->set('oneOffDueOn', '2026-12-05')
            ->set('oneOffRepeatMonthly', true)
            ->call('saveOneOff')
            ->assertHasNoErrors();

        $plan = RecurringBill::firstOrFail();
        $this->assertTrue($plan->repeat_monthly);
        $this->assertDatabaseCount('scheduled_bills', 1);
        $this->assertSame(8900, app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending']
            ->firstWhere('key', 'recurring:'.$plan->id.':2027-01')['amount_cents']);
    }

    public function test_oneoff_without_checkbox_is_not_repeated(): void
    {
        $user = User::factory()->create();
        Livewire::actingAs($user)->test(FixedBills::class)
            ->set('oneOffDescription', 'Fatura paga manualmente')
            ->set('oneOffCategory', 'compras')
            ->set('oneOffAmount', 'R$ 310,00')
            ->set('oneOffDueOn', '2026-12-07')
            ->call('saveOneOff')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('recurring_bills', 0);
        $this->assertDatabaseCount('scheduled_bills', 1);
        $january = app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending'];
        $this->assertNull($january->firstWhere('key', 'recurring:1:2027-01'));
    }
}
