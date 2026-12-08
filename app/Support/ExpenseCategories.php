<?php

namespace App\Support;

use App\Models\ExpenseCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExpenseCategories
{
    public const DEFAULTS = [
        'alimentacao' => 'Alimentação',
        'transporte' => 'Transporte',
        'moradia' => 'Moradia',
        'saude' => 'Saúde',
        'compras' => 'Compras',
        'lazer' => 'Lazer',
        'educacao' => 'Educação',
        'outros' => 'Outros',
    ];

    /** Usa chaves estáveis nos lançamentos; renomear muda somente a apresentação. */
    public function all(int $userId): array
    {
        $this->initialize($userId);

        return ExpenseCategory::query()->where('user_id', $userId)
            ->orderBy('name')->get()->pluck('name', 'slug')->all();
    }

    public function initialize(int $userId): void
    {
        if (ExpenseCategory::query()->where('user_id', $userId)->exists()) {
            return;
        }

        // A última categoria não pode ser excluída: zero registros só ocorre
        // para usuários recém-criados e ainda não inicializados.
        foreach (self::DEFAULTS as $slug => $name) {
            ExpenseCategory::query()->firstOrCreate(
                ['user_id' => $userId, 'slug' => $slug],
                ['name' => $name]
            );
        }
    }

    public function create(int $userId, string $name): ExpenseCategory
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['categoryName' => 'Informe um nome entre 2 e 100 caracteres.']);
        }
        $this->initialize($userId);
        $slug = Str::slug($name, '_');
        if ($slug === '' || strlen($slug) > 60) {
            throw ValidationException::withMessages(['categoryName' => 'Informe um nome válido para a categoria.']);
        }

        if (ExpenseCategory::query()->where('user_id', $userId)
            ->where(function ($query) use ($slug, $name) {
                $query->where('slug', $slug)->orWhereRaw('LOWER(name) = ?', [mb_strtolower($name)]);
            })->exists()) {
            throw ValidationException::withMessages(['categoryName' => 'Esta categoria já existe.']);
        }

        return ExpenseCategory::create(['user_id' => $userId, 'slug' => $slug, 'name' => $name]);
    }

    public function rename(int $userId, string $slug, string $name): void
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['categoryName' => 'Informe um nome entre 2 e 100 caracteres.']);
        }

        $category = ExpenseCategory::query()->where('user_id', $userId)->where('slug', $slug)->firstOrFail();
        if (ExpenseCategory::query()->where('user_id', $userId)->where('id', '!=', $category->id)
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            throw ValidationException::withMessages(['categoryName' => 'Já existe outra categoria com esse nome.']);
        }
        $category->update(['name' => $name]);
    }

    public function usage(int $userId, string $slug): int
    {
        return (int) DB::table('daily_expenses')->where('user_id', $userId)->where('category', $slug)->count()
            + (int) DB::table('credit_card_purchases')->where('user_id', $userId)->where('category', $slug)->count()
            + (int) DB::table('recurring_bills')->where('user_id', $userId)->where('category', $slug)->count()
            + (int) DB::table('scheduled_bills')->where('user_id', $userId)->where('category', $slug)->count();
    }

    /** Reclassifica também registros inativos/soft-deleted sem excluir nem alterar valores. */
    public function remove(int $userId, string $slug, string $replacement): void
    {
        DB::transaction(function () use ($userId, $slug, $replacement): void {
            $categories = ExpenseCategory::query()->where('user_id', $userId)
                ->orderBy('id')->lockForUpdate()->get();
            $source = $categories->firstWhere('slug', $slug);
            $target = $categories->firstWhere('slug', $replacement);
            if (!$source || !$target || $slug === $replacement || $categories->count() <= 1) {
                throw ValidationException::withMessages(['replacementCategory' => 'Selecione outra categoria válida para substituir a excluída.']);
            }

            foreach (['daily_expenses', 'credit_card_purchases', 'recurring_bills', 'scheduled_bills'] as $table) {
                DB::table($table)->where('user_id', $userId)->where('category', $slug)
                    ->update(['category' => $replacement]);
            }

            $source->delete();
        }, 3);
    }
}
