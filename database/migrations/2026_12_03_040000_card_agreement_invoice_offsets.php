<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('payment_agreements', function (Blueprint $table): void {
            $table->foreignId('credit_card_id')->nullable()->constrained('credit_cards')->restrictOnDelete();
        });

        Schema::create('credit_card_agreement_offsets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('credit_card_invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('payment_agreement_id')->unique()->constrained('payment_agreements')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique('credit_card_invoice_id');
        });

        Schema::table('credit_card_invoice_charges', function (Blueprint $table): void {
            $table->foreignId('payment_agreement_id')->nullable()->constrained('payment_agreements')->restrictOnDelete();
            $table->unsignedSmallInteger('agreement_installment_number')->nullable();
            $table->unique(['payment_agreement_id', 'agreement_installment_number'], 'card_agreement_charge_unique');
        });
    }

    public function down(): void
    {
        Schema::table('credit_card_invoice_charges', function (Blueprint $table): void {
            $table->dropUnique('card_agreement_charge_unique');
            $table->dropConstrainedForeignId('payment_agreement_id');
            $table->dropColumn('agreement_installment_number');
        });
        Schema::dropIfExists('credit_card_agreement_offsets');
        Schema::table('payment_agreements', fn (Blueprint $table) => $table->dropConstrainedForeignId('credit_card_id'));
    }
};
