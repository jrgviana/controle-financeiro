<?php

namespace Tests\Feature;

use App\Livewire\FixedBills;
use App\Models\FinancialAccount;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Models\User;
use App\Services\PayScheduledBill;
use App\Support\PaymentAgenda;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteMonthlyBillTest extends TestCase
{
    use RefreshDatabase;

    private function recurring(User $user): RecurringBill
    {
        return RecurringBill::create([
            'user_id' => $user->id,
            'description' => 'Energia',
            'category' => 'moradia',
            'due_day' => 11,
            'planned_amount' => '318.09',
            'starts_on' => '2026-11-01',
            'repeat_monthly' => true,
            'active' => true,
        ]);
    }

    public function test_delete_removes_unpaid_months_and_future_projections_without_deleting_paid_history(): void
    {
        $user = User::factory()->create();
        $plan = $this->recurring($user);
        $unpaid = ScheduledBill::create([
            'user_id' => $user->id, 'recurring_bill_id' => $plan->id,
            'period_month' => '2026-12-01', 'description' => 'Energia',
            'category' => 'moradia', 'due_on' => '2026-12-11', 'amount' => '447.83',
        ]);

        Livewire::actingAs($user)->test(FixedBills::class)
            ->call('deleteFixed', $plan->id)->assertHasNoErrors();

        $this->assertSoftDeleted('recurring_bills', ['id' => $plan->id]);
        $this->assertSoftDeleted('scheduled_bills', ['id' => $unpaid->id]);
        $this->assertCount(0, app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending']);
    }

    public function test_delete_preserves_paid_occurrence_and_bank_debit(): void
    {
        $user = User::factory()->create();
        $plan = $this->recurring($user);
        $account = FinancialAccount::create([
            'user_id' => $user->id, 'name' => 'Banco',
            'type' => 'corrente', 'initial_balance' => '1000.00', 'active' => true,
        ]);
        $bill = ScheduledBill::create([
            'user_id' => $user->id, 'recurring_bill_id' => $plan->id,
            'period_month' => '2026-11-01', 'description' => 'Energia',
            'category' => 'moradia', 'due_on' => '2026-11-11', 'amount' => '318.09',
        ]);
        app(PayScheduledBill::class)->execute($user->id, $bill->id, $account->id, '2026-11-11');

        Livewire::actingAs($user)->test(FixedBills::class)
            ->call('deleteFixed', $plan->id)->assertHasNoErrors();

        $this->assertSoftDeleted('recurring_bills', ['id' => $plan->id]);
        $this->assertDatabaseHas('scheduled_bills', ['id' => $bill->id, 'deleted_at' => null]);
        $this->assertDatabaseCount('daily_expenses', 1);
    }

    public function test_user_cannot_delete_another_users_monthly_account(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $plan = $this->recurring($owner);
        Livewire::actingAs($other)->test(FixedBills::class)
            ->call('deleteFixed', $plan->id)->assertNotFound();
        $this->assertDatabaseHas('recurring_bills', ['id' => $plan->id, 'deleted_at' => null]);
    }
}
