<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('payment_agreements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('description', 160);
            $table->date('agreed_on');
            $table->decimal('principal', 14, 2);
            $table->decimal('interest', 14, 2)->default(0);
            $table->decimal('penalty', 14, 2)->default(0);
            $table->decimal('other_charges', 14, 2)->default(0);
            $table->decimal('total', 14, 2);
            $table->unsignedSmallInteger('installments_count');
            $table->date('first_due_on');
            $table->string('notes', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('payment_agreement_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_agreement_id')->constrained()->restrictOnDelete();
            $table->string('payable_key', 160);
            $table->string('description', 160);
            $table->date('original_due_on');
            $table->decimal('outstanding_amount', 14, 2);
            $table->unique(['user_id', 'payable_key']);
        });

        Schema::table('scheduled_bills', function (Blueprint $table): void {
            $table->foreignId('payment_agreement_id')->nullable()->constrained('payment_agreements')->restrictOnDelete();
            $table->unsignedSmallInteger('agreement_installment_number')->nullable();
            $table->unique(['payment_agreement_id', 'agreement_installment_number'], 'agreement_installment_unique');
        });
    }

    public function down(): void
    {
        Schema::table('scheduled_bills', function (Blueprint $table): void {
            $table->dropUnique('agreement_installment_unique');
            $table->dropConstrainedForeignId('payment_agreement_id');
            $table->dropColumn('agreement_installment_number');
        });
        Schema::dropIfExists('payment_agreement_sources');
        Schema::dropIfExists('payment_agreements');
    }
};
