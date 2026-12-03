<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditCardInvoiceCharge extends Model
{
    protected $fillable = ['user_id', 'credit_card_invoice_id', 'description', 'amount', 'payment_agreement_id', 'agreement_installment_number'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(PaymentAgreement::class, 'payment_agreement_id');
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(CreditCardInvoice::class, 'credit_card_invoice_id');
    }
}
