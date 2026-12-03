<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentAgreement extends Model
{
    protected $fillable = [
        'user_id', 'description', 'agreed_on', 'principal', 'interest',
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

    public function sources(): HasMany
    {
        return $this->hasMany(PaymentAgreementSource::class);
    }

    public function installments(): HasMany
    {
        return $this->hasMany(ScheduledBill::class)->orderBy('agreement_installment_number');
    }
}
