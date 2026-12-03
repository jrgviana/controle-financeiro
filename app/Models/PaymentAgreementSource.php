<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAgreementSource extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id', 'payment_agreement_id', 'payable_key', 'description',
        'original_due_on', 'outstanding_amount',
    ];

    protected function casts(): array
    {
        return ['original_due_on' => 'date', 'outstanding_amount' => 'decimal:2'];
    }

    public function agreement(): BelongsTo
    {
        return $this->belongsTo(PaymentAgreement::class, 'payment_agreement_id');
    }
}
