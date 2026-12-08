<?php

namespace Tests\Feature;

use App\Livewire\DailyExpenses;
use App\Models\CreditCardPurchase;
use App\Models\DailyExpense;
use App\Models\ExpenseCategory;
use App\Models\RecurringBill;
use App\Models\ScheduledBill;
use App\Models\User;
use App\Support\ExpenseCategories;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ExpenseCategoriesTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_create_and_rename_a_category_without_changing_existing_expense_values(): void
    {
        $user = User::factory()->create();
        $service = app(ExpenseCategories::class);
        $service->all($user->id);
        Livewire::actingAs($user)->test(DailyExpenses::class)
            ->call('openCategoryManager')
            ->set('categoryName', 'Animais de estimação')
            ->call('saveCategory')->assertHasNoErrors();

        $category = ExpenseCategory::query()->where('user_id', $user->id)->where('name', 'Animais de estimação')->firstOrFail();
        $this->assertSame('animais_de_estimacao', $category->slug);

        $expense = DailyExpense::create([
            'user_id' => $user->id, 'financial_account_id' => \App\Models\FinancialAccount::create([
                'user_id' => $user->id, 'name' => 'Banco', 'type' => 'corrente', 'initial_balance' => '500.00',
            ])->id, 'paid_on' => '2026-12-08', 'description' => 'Ração',
            'category' => $category->slug, 'amount' => '45.80',
        ]);

        Livewire::actingAs($user)->test(DailyExpenses::class)
            ->call('openCategoryManager')
            ->call('editCategory', $category->slug)
            ->set('categoryName', 'Pets')
            ->call('saveCategory')->assertHasNoErrors();

        $this->assertSame($category->slug, $expense->fresh()->category);
        $this->assertSame('45.80', $expense->fresh()->amount);
        $this->assertSame('Pets', $category->fresh()->name);
    }

    public function test_delete_requires_reclassification_and_preserves_expenses_card_purchases_and_bills(): void
    {
        $user = User::factory()->create();
        $service = app(ExpenseCategories::class);
        $service->all($user->id);
        $account = \App\Models\FinancialAccount::create([
            'user_id' => $user->id, 'name' => 'Banco', 'type' => 'corrente', 'initial_balance' => '500.00',
        ]);
        $card = \App\Models\CreditCard::create([
            'user_id' => $user->id, 'name' => 'Cartão', 'credit_limit' => '1000.00',
            'closing_day' => 5, 'due_day' => 15, 'active' => true,
        ]);
        $expense = DailyExpense::create([
            'user_id' => $user->id, 'financial_account_id' => $account->id,
            'paid_on' => '2026-12-08', 'description' => 'Mercado',
            'category' => 'compras', 'amount' => '42.00',
        ]);
        $purchase = CreditCardPurchase::create([
            'user_id' => $user->id, 'credit_card_id' => $card->id, 'purchased_on' => '2026-12-08',
            'description' => 'Compra', 'category' => 'compras', 'amount' => '75.00',
            'installments_count' => 1,
        ]);
        $recurring = RecurringBill::create([
            'user_id' => $user->id, 'description' => 'Assinatura',
            'category' => 'compras', 'due_day' => 10, 'planned_amount' => '20.00',
            'starts_on' => '2026-12-01', 'active' => true,
        ]);
        $bill = ScheduledBill::create([
            'user_id' => $user->id, 'description' => 'Pagamento',
            'category' => 'compras', 'due_on' => '2026-12-10', 'amount' => '30.00',
        ]);

        Livewire::actingAs($user)->test(DailyExpenses::class)
            ->call('openCategoryManager')
            ->call('askDeleteCategory', 'compras')
            ->set('replacementCategory', 'moradia')
            ->call('deleteCategory')->assertHasNoErrors();

        foreach ([$expense, $purchase, $recurring, $bill] as $item) {
            $this->assertSame('moradia', $item->fresh()->category);
        }
        $this->assertSame('42.00', $expense->fresh()->amount);
        $this->assertSame('75.00', $purchase->fresh()->amount);
        $this->assertDatabaseMissing('expense_categories', ['user_id' => $user->id, 'slug' => 'compras']);
    }

    public function test_user_cannot_modify_another_users_categories(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        app(ExpenseCategories::class)->all($owner->id);
        Livewire::actingAs($other)->test(DailyExpenses::class)
            ->call('openCategoryManager')
            ->call('editCategory', 'compras')
            ->assertNotFound();
    }
}
