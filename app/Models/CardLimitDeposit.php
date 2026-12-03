<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CardLimitDeposit extends Model
{
    protected $fillable = ['user_id', 'credit_card_id', 'financial_account_id', 'deposited_on', 'amount', 'notes'];

    protected function casts(): array
    {
        return ['deposited_on' => 'date', 'amount' => 'decimal:2'];
    }

    public function card(): BelongsTo
    {
        return $this->belongsTo(CreditCard::class, 'credit_card_id');
    }

    public function financialAccount(): BelongsTo
    {
        return $this->belongsTo(FinancialAccount::class);
    }
}
