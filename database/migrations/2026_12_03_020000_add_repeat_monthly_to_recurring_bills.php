<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('recurring_bills', function (Blueprint $table): void {
            // Opt-in: lançamentos anteriores NÃO devem virar cobrança automática futura.
            $table->boolean('repeat_monthly')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('recurring_bills', function (Blueprint $table): void {
            $table->dropColumn('repeat_monthly');
        });
    }
};
