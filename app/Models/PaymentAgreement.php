<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAgreement extends Model
{
    protected $fillable = [
        'user_id', 'credit_card_id', 'description', 'agreed_on', 'principal', 'interest',
        'penalty', 'other_charges', 'total', 'installments_count', 'first_due_on', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'agreed_on' => 'date', 'first_due_on' => 'date', 'installments_count' => 'integer',
            'principal' => 'decimal:2', 'interest' => 'decimal:2', 'penalty' => 'decimal:2',
            'other_charges' => 'decimal:2', 'total' => 'decimal:2',
        ];
    }

    public function creditCard(): BelongsTo
    {
        return $this->belongsTo(CreditCard::class);
    }

    public function cardCharges(): HasMany
    {
        return $this->hasMany(CreditCardInvoiceCharge::class)->orderBy('agreement_installment_number');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(PaymentAgreementSource::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(ScheduledBill::class)->orderBy('agreement_installment_number');
    }
}
