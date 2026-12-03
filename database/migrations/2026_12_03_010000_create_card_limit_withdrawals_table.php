<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('card_limit_withdrawals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_card_id')->constrained()->restrictOnDelete();
            $table->foreignId('financial_account_id')->constrained()->restrictOnDelete();
            $table->date('withdrawn_on');
            $table->decimal('amount', 14, 2);
            $table->string('notes', 450)->nullable();
            $table->timestamps();
            $table->index(['user_id', 'withdrawn_on']);
            $table->index(['credit_card_id', 'withdrawn_on']);
            $table->index(['financial_account_id', 'withdrawn_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('card_limit_withdrawals');
    }
};
