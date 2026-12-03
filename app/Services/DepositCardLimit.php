<?php

namespace App\Services;

use App\Models\CardLimitDeposit;
use App\Models\CreditCard;
use App\Models\FinancialAccount;
use App\Support\FinancialBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DepositCardLimit
{
    /**
     * Transfere dinheiro da conta para uma garantia vinculada ao cartão.
     * Não é despesa nem pagamento de fatura. Não presume rendimento.
     */
    public function execute(int $userId, int $cardId, int $accountId, int $amountCents, string $date, ?string $notes = null): CardLimitDeposit
    {
        if ($amountCents <= 0 || $amountCents > 99999999999) {
            throw ValidationException::withMessages(['depositAmount' => 'Informe um valor válido.']);
        }

        return DB::transaction(function () use ($userId, $cardId, $accountId, $amountCents, $date, $notes): CardLimitDeposit {
            // Ordem consistente: conta primeiro, cartão depois. Evita saldo gasto duas vezes.
            $account = FinancialAccount::query()
                ->where('user_id', $userId)->where('active', true)
                ->lockForUpdate()->findOrFail($accountId);

            $card = CreditCard::query()
                ->where('user_id', $userId)->where('active', true)
                ->lockForUpdate()->findOrFail($cardId);

            $available = (new FinancialBalance())->currentCents($account);

            if ($available < $amountCents) {
                throw ValidationException::withMessages([
                    'depositAmount' => 'Saldo insuficiente. Disponível: R$ '.FinancialBalance::formatted(max(0, $available)).'.',
                ]);
            }

            return CardLimitDeposit::create([
                'user_id' => $userId,
                'credit_card_id' => $card->id,
                'financial_account_id' => $account->id,
                'deposited_on' => $date,
                'amount' => number_format($amountCents / 100, 2, '.', ''),
                'notes' => trim($notes ?? '') ?: null,
            ]);
        }, 3);
    }
}
