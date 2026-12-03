<?php

namespace Tests\Feature;

use App\Livewire\FinancialAccounts;
use App\Models\AccountTransfer;
use App\Models\DailyExpense;
use App\Models\FinancialAccount;
use App\Models\ReceivedIncome;
use App\Models\User;
use App\Services\ReclassifyOpeningBalance;
use App\Support\FinancialBalance;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReclassifyOpeningBalanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reclassifying_opening_balance_adds_monthly_income_without_changing_previous_movements_or_balance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 11:43:00'));
        $user = User::factory()->create();
        $account = FinancialAccount::create([
            'user_id' => $user->id,
            'name' => 'Banco do Brasil',
            'type' => 'corrente',
            'initial_balance' => '7251.53',
            'active' => true,
        ]);
        $expense = DailyExpense::create([
            'user_id' => $user->id, 'financial_account_id' => $account->id,
            'description' => 'Consórcio', 'category' => 'transporte',
            'paid_on' => '2026-12-03', 'amount' => '970.34',
        ]);
        $originalIncome = ReceivedIncome::create([
            'user_id' => $user->id, 'financial_account_id' => $account->id,
            'description' => 'Salário', 'category' => 'salario',
            'received_on' => '2026-12-02', 'amount' => '1000.00',
        ]);
        $beforeBalance = app(FinancialBalance::class)->currentCents($account);
        $beforeExpense = $expense->fresh()->toArray();
        $beforeIncome = $originalIncome->fresh()->toArray();

        Livewire::actingAs($user)->test(FinancialAccounts::class)
            ->call('reclassifyOpeningBalance', $account->id)
            ->assertHasNoErrors();

        $this->assertSame('0.00', $account->fresh()->initial_balance);
        $this->assertSame($beforeBalance, app(FinancialBalance::class)->currentCents($account->fresh()));
        $this->assertSame($beforeExpense, $expense->fresh()->toArray());
        $this->assertSame($beforeIncome, $originalIncome->fresh()->toArray());
        $this->assertSame(2, ReceivedIncome::query()->where('user_id', $user->id)->count());
        $conversion = ReceivedIncome::query()->where('user_id', $user->id)
            ->where('description', 'like', 'Reclassificação%')->firstOrFail();
        $this->assertSame('7251.53', $conversion->amount);
        $this->assertSame('2026-12-03', $conversion->received_on->toDateString());
        $this->assertSame(825153, FinancialBalance::cents(
            ReceivedIncome::query()->where('user_id', $user->id)
                ->whereBetween('received_on', ['2026-12-01', '2026-12-31'])->sum('amount')
        ));
    }

    public function test_conversion_cannot_be_applied_twice(): void
    {
        $user = User::factory()->create();
        $account = FinancialAccount::create([
            'user_id' => $user->id, 'name' => 'Banco do Brasil', 'type' => 'corrente',
            'initial_balance' => '100.00', 'active' => true,
        ]);
        $service = app(ReclassifyOpeningBalance::class);
        $service->execute($user->id, $account->id, '2026-12-03');

        $this->expectException(ValidationException::class);
        $service->execute($user->id, $account->id, '2026-12-03');
    }

    public function test_another_users_account_cannot_be_reclassified(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $account = FinancialAccount::create([
            'user_id' => $owner->id, 'name' => 'Banco do Brasil',
            'type' => 'corrente', 'initial_balance' => '100.00', 'active' => true,
        ]);

        Livewire::actingAs($other)->test(FinancialAccounts::class)
            ->call('reclassifyOpeningBalance', $account->id)
            ->assertNotFound();
        $this->assertSame('100.00', $account->fresh()->initial_balance);
        $this->assertDatabaseCount('received_incomes', 0);
    }
}
