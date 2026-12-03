<?php

namespace Tests\Feature;

use App\Livewire\Payments;
use App\Models\FinancialAccount;
use App\Models\PaymentAgreement;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Models\User;
use App\Services\CreatePaymentAgreement;
use App\Support\FinancialBalance;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class PaymentAgreementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_debts_can_be_consolidated_with_charges_and_paid_in_installments_once(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
        $user = User::factory()->create();
        $bank = FinancialAccount::create([
            'user_id' => $user->id, 'name' => 'Banco', 'type' => 'corrente',
            'initial_balance' => '2000.00', 'active' => true,
        ]);
        $a = ScheduledBill::create([
            'user_id' => $user->id, 'description' => 'Energia',
            'category' => 'moradia', 'due_on' => '2026-12-01', 'amount' => '400.00',
        ]);
        $b = ScheduledBill::create([
            'user_id' => $user->id, 'description' => 'Água',
            'category' => 'moradia', 'due_on' => '2026-12-02', 'amount' => '100.00',
        ]);

        Livewire::actingAs($user)->test(Payments::class)
            ->set('agreementKeys', ['bill:'.$a->id, 'bill:'.$b->id])
            ->call('startAgreement')
            ->set('agreementDescription', 'Acordo contas da casa')
            ->set('agreementInstallments', 3)
            ->set('agreementInstallmentAmount', 'R$ 180,00')
            ->set('agreementFirstDue', '2026-12-10')
            ->call('createAgreement')
            ->assertHasNoErrors();

        $agreement = PaymentAgreement::firstOrFail();
        $this->assertSame('540.00', $agreement->total);
        $this->assertSame('40.00', $agreement->interest);
        $this->assertSame('500.00', $agreement->principal);
        $this->assertDatabaseCount('payment_agreement_sources', 2);
        $this->assertDatabaseCount('scheduled_bills', 5);
        $this->assertSame(['180.00', '180.00', '180.00'], $agreement->installments->pluck('amount')->all());
        $this->assertSame(200000, app(FinancialBalance::class)->currentCents($bank));

        $december = app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending'];
        $this->assertNull($december->firstWhere('key', 'bill:'.$a->id));
        $this->assertNull($december->firstWhere('key', 'bill:'.$b->id));
        $first = $agreement->installments->first();
        $this->assertNotNull($december->firstWhere('key', 'bill:'.$first->id));

        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00'));
        Livewire::actingAs($user)->test(Payments::class)
            ->call('openPayment', 'bill:'.$first->id)
            ->set('paymentAccountId', (string) $bank->id)
            ->set('paidOn', '2026-12-10')
            ->call('confirmPayment')
            ->assertHasNoErrors();

        $this->assertSame(182000, app(FinancialBalance::class)->currentCents($bank));
        $this->assertDatabaseCount('daily_expenses', 1);
        $this->assertSame(0, $first->fresh()->remainingCents());
    }

    public function test_agreement_cannot_use_the_same_original_debt_twice(): void
    {
        $user = User::factory()->create();
        $bill = ScheduledBill::create([
            'user_id' => $user->id, 'description' => 'Internet',
            'category' => 'moradia', 'due_on' => '2026-12-05', 'amount' => '90.00',
        ]);
        $service = app(CreatePaymentAgreement::class);
        $service->execute($user->id, ['bill:'.$bill->id], '2026-12', 'Acordo Internet',
            2, 4500, '2026-12-08');

        $this->expectException(ValidationException::class);
        $service->execute($user->id, ['bill:'.$bill->id], '2026-12', 'Acordo repetido',
            2, 4500, '2026-12-08');
    }

    public function test_agreement_rejects_total_less_than_original_debt(): void
    {
        $user = User::factory()->create();
        $bill = ScheduledBill::create([
            'user_id' => $user->id, 'description' => 'Condomínio',
            'category' => 'moradia', 'due_on' => '2026-12-01', 'amount' => '705.51',
        ]);

        $this->expectException(ValidationException::class);
        app(CreatePaymentAgreement::class)->execute(
            $user->id, ['bill:'.$bill->id], '2026-12', 'Acordo',
            3, 20000, '2026-12-10'
        );
    }

    public function test_other_user_cannot_negotiate_or_view_foreign_accounts(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $bill = ScheduledBill::create([
            'user_id' => $owner->id, 'description' => 'Condomínio',
            'category' => 'moradia', 'due_on' => '2026-12-01', 'amount' => '100.00',
        ]);
        $this->expectException(ValidationException::class);
        app(CreatePaymentAgreement::class)->execute(
            $other->id, ['bill:'.$bill->id], '2026-12',
            'Acordo não autorizado', 2, 5000, '2026-12-10'
        );
    }
}
