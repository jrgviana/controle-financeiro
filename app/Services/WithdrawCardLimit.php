<?php

namespace App\Services;

use App\Models\CardLimitWithdrawal;
use App\Models\CreditCard;
use App\Models\FinancialAccount;
use App\Support\CreditCardLedger;
use App\Support\FinancialBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WithdrawCardLimit
{
    /**
     * Registra o resgate de uma garantia do cartão como transferência para a conta.
     * Não modifica o histórico de depósitos nem cria receita.
     */
    public function execute(int $userId, int $cardId, int $accountId, int $amountCents, string $date, ?string $notes = null): CardLimitWithdrawal
    {
        if ($amountCents <= 0 || $amountCents > 99999999999) {
            throw ValidationException::withMessages(['withdrawAmount' => 'Informe um valor válido.']);
        }

        return DB::transaction(function () use ($userId, $cardId, $accountId, $amountCents, $date, $notes): CardLimitWithdrawal {
            // A mesma ordem de bloqueio dos depósitos: conta antes do cartão.
            $account = FinancialAccount::query()
                ->where('user_id', $userId)->where('active', true)
                ->lockForUpdate()->findOrFail($accountId);

            $card = CreditCard::query()
                ->where('user_id', $userId)
                ->lockForUpdate()->findOrFail($cardId);

            $guaranteed = $card->guaranteedCents();
            if ($amountCents > $guaranteed) {
                throw ValidationException::withMessages([
                    'withdrawAmount' => 'Valor acima do investimento disponível. Investido: R$ '.FinancialBalance::formatted($guaranteed).'.',
                ]);
            }

            $base = $card->credit_limit === null ? 0 : FinancialBalance::cents($card->credit_limit);
            $debt = app(CreditCardLedger::class)->totalDebt($card);
            $remainingLimit = $base + $guaranteed - $amountCents;

            if ($debt > $remainingLimit) {
                $maxRescue = max(0, $base + $guaranteed - $debt);
                throw ValidationException::withMessages([
                    'withdrawAmount' => 'Parte do limite está comprometida com faturas e parcelas. Resgate máximo agora: R$ '
                        .FinancialBalance::formatted(min($guaranteed, $maxRescue)).'.',
                ]);
            }

            return CardLimitWithdrawal::create([
                'user_id' => $userId,
                'credit_card_id' => $card->id,
                'financial_account_id' => $account->id,
                'withdrawn_on' => $date,
                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'notes' => trim($notes ?? '') ?: null,
            ]);
        }, 3);
    }
}
