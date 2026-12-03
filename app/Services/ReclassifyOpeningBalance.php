<?php

namespace App\Services;

use App\Models\FinancialAccount;
use App\Models\ReceivedIncome;
use App\Support\FinancialBalance;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReclassifyOpeningBalance
{
    /**
     * Reclassifica o saldo inicial como entrada no período, sem alterar o
     * saldo financeiro líquido nem qualquer movimentação anteriormente lançada.
     */
    public function execute(int $userId, int $accountId, string $receivedOn): ReceivedIncome
    {
        return DB::transaction(function () use ($userId, $accountId, $receivedOn): ReceivedIncome {
            $account = FinancialAccount::query()
                ->where('user_id', $userId)
                ->lockForUpdate()
                ->findOrFail($accountId);

            if (! $account->active) {
                throw ValidationException::withMessages(['openingConversion' => 'Reative a conta antes de reclassificar o saldo inicial.']);
            }

            $openingCents = FinancialBalance::cents($account->initial_balance);
            if ($openingCents <= 0) {
                throw ValidationException::withMessages(['openingConversion' => 'Esta conta já não possui saldo inicial positivo para reclassificar.']);
            }

            $before = app(FinancialBalance::class)->currentCents($account);
            $money = number_format($openingCents / 100, 2, '.', '');

            $income = ReceivedIncome::create([
                'user_id' => $userId,
                'financial_account_id' => $account->id,
                'received_on' => $receivedOn,
                'description' => 'Reclassificação de saldo inicial · '.$account->name,
                'category' => 'outros',
                'amount' => $money,
                'notes' => 'Reclassificação contábil de saldo previamente existente. Não representa novo depósito bancário; saldo inicial reduzido no mesmo valor, sem alteração de pagamentos, transferências e outros lançamentos.',
            ]);

            $account->update(['initial_balance' => '0.00']);

            if (app(FinancialBalance::class)->currentCents($account->fresh()) !== $before) {
                throw new \LogicException('A reclassificação alterou indevidamente o saldo da conta.');
            }

            return $income;
        }, 3);
    }
}
