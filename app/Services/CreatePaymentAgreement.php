<?php

namespace App\Services;

use App\Models\PaymentAgreement;
use App\Models\CreditCard;
use App\Models\CreditCardInvoice;
use App\Models\CreditCardInvoiceCharge;
use App\Models\CreditCardAgreementOffset;
use App\Support\CreditCardCycle;
use App\Models\PaymentAgreementSource;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Support\FinancialBalance;
use App\Support\PaymentAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CreatePaymentAgreement
{
    public function execute(
        int $userId, array $keys, string $month, string $description,
        int $installments, int $installmentAmount,
        string $firstDue, ?string $notes = null
    ): PaymentAgreement {
        $keys = array_values(array_unique($keys));

        if (count($keys) < 1 || count($keys) > 30 || $installments < 1 || $installments > 60
            || $installmentAmount <= 0 || $installmentAmount > 99999999999
            || trim($description) === '' || mb_strlen($description) > 160
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $firstDue)
            || !preg_match('/^\d{4}-\d{2}$/D', $month)) {
            throw ValidationException::withMessages(['agreementSelection' => 'Confira as contas, o valor das parcelas e as datas do acordo.']);
        }

        if (collect($keys)->contains(fn ($key) => str_starts_with($key, 'card:'))) {
            if (count($keys) !== 1 || !str_starts_with($keys[0], 'card:')) {
                throw ValidationException::withMessages([
                    'agreementSelection' => 'Acordos de cartão devem conter uma única fatura. Negocie outras contas separadamente.',
                ]);
            }

            return $this->executeCard($userId, $keys[0], $month, $description,
                $installments, $installmentAmount, $firstDue, $notes);
        }

        return DB::transaction(function () use ($userId, $keys, $month, $description, $installments, $installmentAmount, $firstDue, $notes): PaymentAgreement {
            // Impede acordos concorrentes de usarem a mesma fonte recorrente.
            $recurringIds = collect($keys)->filter(fn ($key) => str_starts_with($key, 'recurring:'))
                ->map(fn ($key) => (int) explode(':', $key)[1])->unique()->sort()->values()->all();
            $billIds = collect($keys)->filter(fn ($key) => str_starts_with($key, 'bill:'))
                ->map(fn ($key) => (int) explode(':', $key)[1])->unique()->sort()->values()->all();

            RecurringBill::query()->where('user_id', $userId)->whereIn('id', $recurringIds)
                ->orderBy('id')->lockForUpdate()->get();
            ScheduledBill::query()->where('user_id', $userId)->whereIn('id', $billIds)
                ->orderBy('id')->lockForUpdate()->get();

            $already = PaymentAgreementSource::query()->where('user_id', $userId)
                ->whereIn('payable_key', $keys)->exists();
            if ($already) {
                throw ValidationException::withMessages(['agreementSelection' => 'Uma das contas já foi incluída em outro acordo.']);
            }

            $agenda = app(PaymentAgenda::class)->forMonth($userId, $month)['pending'];
            $rows = collect($keys)->map(fn ($key) => $agenda->firstWhere('key', $key));
            if ($rows->contains(null) || $rows->contains(fn ($row) => !in_array($row['kind'], ['bill', 'recurring'], true))) {
                throw ValidationException::withMessages([
                    'agreementSelection' => 'Selecione apenas contas mensais ou avulsas ainda pendentes. Faturas nativas de cartão permanecem no módulo Cartões.',
                ]);
            }

            $principal = $rows->sum('amount_cents');
            $total = $installments * $installmentAmount;
            if ($principal <= 0 || $total > 99999999999) {
                throw ValidationException::withMessages(['agreementInstallmentAmount' => 'O valor total do acordo é inválido ou excede o máximo permitido.']);
            }
            if ($total < $principal) {
                throw ValidationException::withMessages([
                    'agreementInstallmentAmount' => 'O total das parcelas é menor que a dívida original. Informe um valor que cubra a dívida.',
                ]);
            }
            // O excedente representa conjuntamente juros, mora e encargos,
            // sem exigir que o usuário os discrimine.
            $charges = $total - $principal;

            $decimal = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
            $agreement = PaymentAgreement::create([
                'user_id' => $userId, 'description' => trim($description),
                'agreed_on' => now()->toDateString(),
                'principal' => $decimal($principal), 'interest' => $decimal($charges),
                'penalty' => $decimal(0), 'other_charges' => $decimal(0),
                'total' => $decimal($total), 'installments_count' => $installments,
                'first_due_on' => $firstDue, 'notes' => trim($notes ?? '') ?: null,
            ]);

            foreach ($rows as $row) {
                PaymentAgreementSource::create([
                    'user_id' => $userId, 'payment_agreement_id' => $agreement->id,
                    'payable_key' => $row['key'], 'description' => $row['description'],
                    'original_due_on' => $row['due_on']->toDateString(),
                    'outstanding_amount' => $decimal($row['amount_cents']),
                ]);
            }

            $firstDate = CarbonImmutable::parse($firstDue);
             for ($i = 0; $i < $installments; $i++) {
                ScheduledBill::create([
                    'user_id' => $userId, 'payment_agreement_id' => $agreement->id,
                    'agreement_installment_number' => $i + 1,
                    'description' => trim($description).' · Acordo '.($i + 1).'/'.$installments,
                    'category' => 'outros',
                    'due_on' => $firstDate->addMonthsNoOverflow($i)->toDateString(),
                    'amount' => $decimal($installmentAmount),
                    'notes' => 'Parcela do acordo #'.$agreement->id,
                ]);
            }

            return $agreement;
        }, 3);
    }
    /**
     * Renegocia somente a parcela ainda pendente de uma fatura.
     * Mantém o histórico das compras e dos pagamentos realizados.
     * O offset retira o valor renegociado da cobrança original; novas
     * parcelas entram como encargos identificados nas faturas seguintes.
     */
    private function executeCard(
        int $userId, string $key, string $month, string $description,
        int $installments, int $installmentAmount, string $firstDue, ?string $notes
    ): PaymentAgreement {
        $invoiceId = (int) substr($key, 5);
        if ($invoiceId <= 0) {
            throw ValidationException::withMessages(['agreementSelection' => 'Fatura inválida.']);
        }

        return DB::transaction(function () use ($userId, $key, $month, $description, $installments, $installmentAmount, $firstDue, $notes, $invoiceId): PaymentAgreement {
            $invoiceRef = CreditCardInvoice::query()->where('user_id', $userId)->findOrFail($invoiceId);
            $card = CreditCard::query()->where('user_id', $userId)->lockForUpdate()->findOrFail($invoiceRef->credit_card_id);
            $invoice = CreditCardInvoice::query()->where('user_id', $userId)
                ->where('credit_card_id', $card->id)->lockForUpdate()->findOrFail($invoiceId);

            if (CreditCardAgreementOffset::query()->where('credit_card_invoice_id', $invoice->id)->exists()
                || PaymentAgreementSource::query()->where('user_id', $userId)->where('payable_key', $key)->exists()) {
                throw ValidationException::withMessages(['agreementSelection' => 'Esta fatura já foi renegociada.']);
            }

            $row = app(PaymentAgenda::class)->forMonth($userId, $month)['pending']->firstWhere('key', $key);
            if ($row === null || $row['kind'] !== 'card') {
                throw ValidationException::withMessages(['agreementSelection' => 'A fatura não está mais pendente para negociação.']);
            }

            $principal = (int) $row['amount_cents'];
            $total = $installments * $installmentAmount;
            if ($principal <= 0 || $total > 99999999999 || $total < $principal) {
                throw ValidationException::withMessages(['agreementInstallmentAmount' => 'O total negociado deve cobrir o saldo original da fatura.']);
            }

            $cycle = app(CreditCardCycle::class);
            $next = $cycle->nextAgreementDue($card, $invoice->due_on->toDateString());
            if ($firstDue !== $next->toDateString()) {
                throw ValidationException::withMessages([
                    'agreementFirstDue' => 'O primeiro vencimento do acordo deve ser a próxima fatura do cartão: '.$next->format('d/m/Y').'.',
                ]);
            }

            $money = static fn (int $cents): string => number_format($cents / 100, 2, '.', '');
            $agreement = PaymentAgreement::create([
                'user_id' => $userId, 'credit_card_id' => $card->id,
                'description' => trim($description), 'agreed_on' => now()->toDateString(),
                'principal' => $money($principal), 'interest' => $money($total - $principal),
                'penalty' => $money(0), 'other_charges' => $money(0),
                'total' => $money($total), 'installments_count' => $installments,
                'first_due_on' => $firstDue, 'notes' => trim($notes ?? '') ?: null,
            ]);

            PaymentAgreementSource::create([
                'user_id' => $userId, 'payment_agreement_id' => $agreement->id,
                'payable_key' => $key, 'description' => $card->name.' · Fatura',
                'original_due_on' => $invoice->due_on->toDateString(),
                'outstanding_amount' => $money($principal),
            ]);

            CreditCardAgreementOffset::create([
                'user_id' => $userId, 'credit_card_invoice_id' => $invoice->id,
                'payment_agreement_id' => $agreement->id, 'amount' => $money($principal),
            ]);

            for ($i = 0; $i < $installments; $i++) {
                $due = $cycle->dueForInstallment($card, $next, $i);
                $destination = CreditCardInvoice::forDue($card, $due->toDateString());
                CreditCardInvoiceCharge::create([
                    'user_id' => $userId, 'credit_card_invoice_id' => $destination->id,
                    'payment_agreement_id' => $agreement->id,
                    'agreement_installment_number' => $i + 1,
                    'description' => 'Acordo · '.$card->name.' · '.($i + 1).'/'.$installments,
                    'amount' => $money($installmentAmount),
                ]);
            }

            return $agreement;
        }, 3);
    }

}
