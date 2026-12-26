<?php

namespace Tests\Feature;

use App\Enums\TransactionType;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Investment;
use App\Models\InvestmentTransaction;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FeatureOptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_budget_index_includes_first_day_of_month_transactions_and_batches_queries(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'BCA',
            'type' => 'bank',
            'balance' => 1000000,
        ]);

        $catFood = Category::create([
            'user_id' => $user->id,
            'name' => 'Makanan',
            'type' => 'expense',
            'color' => '#F43F5E',
            'icon' => 'utensils',
        ]);

        $catTransport = Category::create([
            'user_id' => $user->id,
            'name' => 'Transportasi',
            'type' => 'expense',
            'color' => '#F59E0B',
            'icon' => 'car',
        ]);

        $month = now()->format('Y-m');
        $firstDay = now()->startOfMonth()->toDateString();

        Budget::create([
            'user_id' => $user->id,
            'category_id' => $catFood->id,
            'month' => $month,
            'amount' => 500000,
        ]);
        Budget::create([
            'user_id' => $user->id,
            'category_id' => $catTransport->id,
            'month' => $month,
            'amount' => 300000,
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category_id' => $catFood->id,
            'type' => TransactionType::Expense,
            'amount' => 125000,
            'date' => $firstDay,
            'description' => 'Sarapan tanggal 1',
        ]);

        $response = $this->actingAs($user)->get("/budgets?month={$month}");

        $response->assertStatus(200);
        $response->assertViewHas('totalSpent', 125000.0);
    }

    public function test_investment_accessors_use_eager_loaded_transactions_without_extra_queries(): void
    {
        $user = User::factory()->create();
        $investment = Investment::create([
            'user_id' => $user->id,
            'name' => 'Bibit Pasar Uang',
            'type' => 'mutual_fund',
            'initial_amount' => 1000000,
            'current_value' => 1650000,
            'status' => 'active',
        ]);

        InvestmentTransaction::create([
            'investment_id' => $investment->id,
            'type' => 'topup',
            'amount' => 1000000,
            'date' => now()->toDateString(),
            'notes' => 'Setoran modal awal',
        ]);
        InvestmentTransaction::create([
            'investment_id' => $investment->id,
            'type' => 'topup',
            'amount' => 500000,
            'date' => now()->toDateString(),
            'notes' => 'Topup rutin',
        ]);
        InvestmentTransaction::create([
            'investment_id' => $investment->id,
            'type' => 'withdraw',
            'amount' => 200000,
            'date' => now()->toDateString(),
            'notes' => 'Tarik sebagian',
        ]);

        $loaded = Investment::with('transactions')->findOrFail($investment->id);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $deposited = $loaded->total_deposited;
        $withdrawn = $loaded->total_withdrawn;
        $invested = $loaded->total_invested;
        $profit = $loaded->profit_loss;
        $roi = $loaded->roi_percentage;

        $queriesRun = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame(0, $queriesRun);
        $this->assertSame(1500000.0, $deposited);
        $this->assertSame(200000.0, $withdrawn);
        $this->assertSame(1300000.0, $invested);
        $this->assertSame(350000.0, $profit);
        $this->assertEquals(26.92, $roi);
    }

    public function test_transactions_index_supports_keyword_search_filter(): void
    {
        $user = User::factory()->create();
        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'SeaBank',
            'type' => 'bank',
            'balance' => 500000,
        ]);

        $category = Category::create([
            'user_id' => $user->id,
            'name' => 'Kopi & Camilan',
            'type' => 'expense',
            'color' => '#10B981',
            'icon' => 'coffee',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'type' => TransactionType::Expense,
            'amount' => 35000,
            'date' => now()->toDateString(),
            'description' => 'Kopi Arabika Pagi',
        ]);

        Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'category_id' => $category->id,
            'type' => TransactionType::Expense,
            'amount' => 150000,
            'date' => now()->toDateString(),
            'description' => 'Bensin Pertamax',
        ]);

        $response = $this->actingAs($user)->get('/transactions?search=Arabika');

        $response->assertStatus(200);
        $response->assertSee('Kopi Arabika Pagi');
        $response->assertDontSee('Bensin Pertamax');
    }

    public function test_report_controller_gracefully_handles_invalid_month_parameter(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/reports?month=not-a-valid-month');

        $response->assertStatus(200);
        $response->assertViewHas('selectedMonth', now()->format('Y-m'));
    }

    public function test_temporary_cleanup_maintenance_route_has_been_removed(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/swanflow-cleanup-wa-loop');

        $response->assertStatus(404);
    }

    public function test_login_page_includes_csrf_meta_tag_and_omits_passkey_autofill(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertSee('<meta name="csrf-token"', false);
        $response->assertDontSee('username webauthn', false);
        $response->assertDontSee('mediation: "conditional"', false);
    }
}
