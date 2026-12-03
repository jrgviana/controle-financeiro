<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditCard extends Model
{
    protected $fillable = ['user_id', 'name', 'issuer', 'brand', 'credit_limit', 'closing_day', 'due_day', 'active'];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'closing_day' => 'integer',
            'due_day' => 'integer',
            'active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(CreditCardPurchase::class);
    }

    public function limitDeposits(): HasMany
    {
        return $this->hasMany(CardLimitDeposit::class);
    }

    public function limitWithdrawals(): HasMany
    {
        return $this->hasMany(CardLimitWithdrawal::class);
    }

    public function guaranteedCents(): int
    {
        return max(0, \App\Support\FinancialBalance::cents($this->limitDeposits()->sum('amount'))
            - \App\Support\FinancialBalance::cents($this->limitWithdrawals()->sum('amount')));
    }

    public function effectiveLimitCents(): ?int
    {
        $base = $this->credit_limit === null ? null : \App\Support\FinancialBalance::cents($this->credit_limit);
        $guaranteed = $this->guaranteedCents();

        return $base === null && $guaranteed === 0 ? null : ($base ?? 0) + $guaranteed;
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(CreditCardInvoice::class);
    }
}
