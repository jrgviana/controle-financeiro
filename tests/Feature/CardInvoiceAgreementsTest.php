<?php

namespace Tests\Feature;

use App\Livewire\Payments;
use App\Models\CreditCard;
use App\Models\CreditCardInstallment;
use App\Models\CreditCardInvoice;
use App\Models\CreditCardPurchase;
use App\Models\PaymentAgreement;
use App\Models\User;
use App\Services\CreatePaymentAgreement;
use App\Support\CreditCardLedger;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CardInvoiceAgreementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_card_invoice_agreement_replaces_only_its_balance_preserves_other_future_purchases_and_can_exceed_limit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00'));
        $user = User::factory()->create();
        $card = CreditCard::create([
            'user_id' => $user->id, 'name' => 'Cartão Neon',
            'credit_limit' => '800.00', 'closing_day' => 1, 'due_day' => 5, 'active' => true,
        ]);
        $invoice = CreditCardInvoice::forDue($card, '2026-12-05');
        $later = CreditCardInvoice::forDue($card, '2027-01-05');
        $purchase = CreditCardPurchase::create([
            'user_id' => $user->id, 'credit_card_id' => $card->id,
            'purchased_on' => '2026-11-20', 'description' => 'Compra anterior',
            'category' => 'compras', 'amount' => '700.00', 'installments_count' => 1,
        ]);
        CreditCardInstallment::create([
            'user_id' => $user->id, 'credit_card_purchase_id' => $purchase->id,
            'credit_card_invoice_id' => $invoice->id, 'installment_number' => 1, 'amount' => '700.00',
        ]);
        $futurePurchase = CreditCardPurchase::create([
            'user_id' => $user->id, 'credit_card_id' => $card->id,
            'purchased_on' => '2026-11-21', 'description' => 'Parcela já programada',
            'category' => 'compras', 'amount' => '100.00', 'installments_count' => 1,
        ]);
        CreditCardInstallment::create([
            'user_id' => $user->id, 'credit_card_purchase_id' => $futurePurchase->id,
            'credit_card_invoice_id' => $later->id, 'installment_number' => 1, 'amount' => '100.00',
        ]);

        $this->assertSame(80000, app(CreditCardLedger::class)->totalDebt($card));

        Livewire::actingAs($user)->test(Payments::class)
            ->call('startAgreement', 'card:'.$invoice->id)
            ->assertSet('agreementFirstDue', '2027-01-05')
            ->set('agreementInstallments', 2)
            ->set('agreementInstallmentAmount', 'R$ 500,00')
            ->call('createAgreement')
            ->assertHasNoErrors();

        $agreement = PaymentAgreement::firstOrFail();
        $this->assertSame($card->id, $agreement->credit_card_id);
        $this->assertSame('700.00', $agreement->principal);
        $this->assertSame('1000.00', $agreement->total);
        $this->assertSame('300.00', $agreement->interest);
        $this->assertSame(2, $agreement->cardCharges()->count());
        $this->assertDatabaseCount('credit_card_installments', 2);
        $this->assertDatabaseCount('credit_card_invoice_payments', 0);
        $this->assertSame(110000, app(CreditCardLedger::class)->totalDebt($card));
        $this->assertSame(-30000, $card->effectiveLimitCents() - app(CreditCardLedger::class)->totalDebt($card));

        $dec = app(PaymentAgenda::class)->forMonth($user->id, '2026-12')['pending'];
        $this->assertNull($dec->firstWhere('key', 'card:'.$invoice->id));

        $jan = app(PaymentAgenda::class)->forMonth($user->id, '2027-01')['pending'];
        $this->assertSame(60000, $jan->firstWhere('key', 'card:'.$later->id)['amount_cents']);
        $feb = app(PaymentAgenda::class)->forMonth($user->id, '2027-02')['pending'];
        $this->assertNotNull($feb->firstWhere('kind', 'card'));
    }

    public function test_cannot_negotiate_the_same_card_invoice_twice(): void
    {
        $user = User::factory()->create();
        $card = CreditCard::create([
            'user_id' => $user->id, 'name' => 'Cartão Neon',
            'credit_limit' => '800.00', 'closing_day' => 1, 'due_day' => 5, 'active' => true,
        ]);
        $invoice = CreditCardInvoice::forDue($card, '2026-12-05');
        $purchase = CreditCardPurchase::create([
            'user_id' => $user->id, 'credit_card_id' => $card->id,
            'purchased_on' => '2026-11-20', 'description' => 'Mercado',
            'category' => 'compras', 'amount' => '200.00', 'installments_count' => 1,
        ]);
        CreditCardInstallment::create([
            'user_id' => $user->id, 'credit_card_purchase_id' => $purchase->id,
            'credit_card_invoice_id' => $invoice->id, 'installment_number' => 1, 'amount' => '200.00',
        ]);
        $service = app(CreatePaymentAgreement::class);
        $service->execute($user->id, ['card:'.$invoice->id], '2026-12', 'Acordo cartão', 2, 11000, '2027-01-05');

        $this->expectException(ValidationException::class);
        $service->execute($user->id, ['card:'.$invoice->id], '2026-12', 'Repetido', 2, 11000, '2027-01-05');
    }
}
