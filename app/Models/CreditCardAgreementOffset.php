<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditCardAgreementOffset extends Model
{
    protected $fillable = ['user_id', 'credit_card_invoice_id', 'payment_agreement_id', 'amount'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(PaymentAgreement::class, 'payment_agreement_id');
    }
}
