<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 60);
            $table->string('name', 100);
            $table->timestamps();
            $table->unique(['user_id', 'slug']);
        });

        $defaults = [
            'alimentacao' => 'Alimentação', 'transporte' => 'Transporte',
            'moradia' => 'Moradia', 'saude' => 'Saúde', 'compras' => 'Compras',
            'lazer' => 'Lazer', 'educacao' => 'Educação', 'outros' => 'Outros',
        ];
        foreach (DB::table('users')->pluck('id') as $userId) {
            foreach ($defaults as $slug => $name) {
                DB::table('expense_categories')->insert([
                    'user_id' => $userId, 'slug' => $slug, 'name' => $name,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
