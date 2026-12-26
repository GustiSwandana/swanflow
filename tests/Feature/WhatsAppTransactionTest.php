<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppTransactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_webhook_verify_endpoint_returns_active_status(): void
    {
        $response = $this->getJson('/api/webhook/whatsapp');
        $response->assertStatus(200)
            ->assertJson([
                'status' => 'active',
                'service' => 'SwanFlow WhatsApp Gateway Webhook',
            ]);
    }

    public function test_meta_webhook_challenge_verification(): void
    {
        putenv('WHATSAPP_VERIFY_TOKEN=secret_token_123');
        $_ENV['WHATSAPP_VERIFY_TOKEN'] = 'secret_token_123';

        $response = $this->get('/api/webhook/whatsapp?hub_mode=subscribe&hub_verify_token=secret_token_123&hub_challenge=1158201444');
        $response->assertStatus(200);
        $this->assertEquals('1158201444', $response->getContent());

        // Invalid token returns 403
        $invalid = $this->get('/api/webhook/whatsapp?hub_mode=subscribe&hub_verify_token=wrong&hub_challenge=1158201444');
        $invalid->assertStatus(403);

        putenv('WHATSAPP_VERIFY_TOKEN');
        unset($_ENV['WHATSAPP_VERIFY_TOKEN']);
    }

    public function test_expense_transaction_via_whatsapp_text(): void
    {
        $user = User::factory()->create([
            'whatsapp_number' => '6281234567890',
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'BCA',
            'type' => 'bank',
            'balance' => 100000,
        ]);

        Category::create([
            'user_id' => $user->id,
            'name' => 'Makanan & Minuman',
            'type' => 'expense',
            'icon' => 'utensils',
            'color' => '#EF4444',
        ]);

        $payload = [
            'sender' => '6281234567890',
            'message' => 'kopi kenangan 25rb bca',
        ];

        $response = $this->postJson('/api/webhook/whatsapp', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        $data = $response->json();
        $this->assertStringContainsString('Pengeluaran Berhasil Dicatat', $data['reply']);
        $this->assertStringContainsString('Rp 25.000', $data['reply']);
        $this->assertStringContainsString('Rp 75.000', $data['reply']);

        // Check database
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'amount' => 25000,
            'type' => 'expense',
        ]);

        // Check wallet balance
        $this->assertEquals(75000, (float) $wallet->fresh()->balance);
    }

    public function test_income_transaction_via_whatsapp_text(): void
    {
        $user = User::factory()->create([
            'whatsapp_number' => '6281234567890',
        ]);

        $wallet = Wallet::create([
            'user_id' => $user->id,
            'name' => 'Mandiri',
            'type' => 'bank',
            'balance' => 500000,
        ]);

        Category::create([
            'user_id' => $user->id,
            'name' => 'Freelance & Bonus',
            'type' => 'income',
            'icon' => 'briefcase',
            'color' => '#10B981',
        ]);

        $payload = [
            'sender' => '6281234567890',
            'message' => 'gaji freelance 1.5jt mandiri',
        ];

        $response = $this->postJson('/api/webhook/whatsapp', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
            ]);

        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'wallet_id' => $wallet->id,
            'amount' => 1500000,
            'type' => 'income',
        ]);

        $this->assertEquals(2000000, (float) $wallet->fresh()->balance);
    }

    public function test_balance_query_command(): void
    {
        $user = User::factory()->create([
            'whatsapp_number' => '6281234567890',
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'name' => 'BCA',
            'type' => 'bank',
            'balance' => 1500000,
        ]);

        Wallet::create([
            'user_id' => $user->id,
            'name' => 'GoPay',
            'type' => 'ewallet',
            'balance' => 250000,
        ]);

        $payload = [
            'sender' => '6281234567890',
            'message' => 'saldo',
        ];

        $response = $this->postJson('/api/webhook/whatsapp', $payload);

        $response->assertStatus(200);
        $reply = $response->json('reply');

        $this->assertStringContainsString('Ringkasan Saldo Dompet SwanFlow', $reply);
        $this->assertStringContainsString('*BCA:* Rp 1.500.000', $reply);
        $this->assertStringContainsString('*GoPay:* Rp 250.000', $reply);
        $this->assertStringContainsString('Total Net Worth:* Rp 1.750.000', $reply);

        // Ensure no transaction was recorded
        $this->assertEquals(0, Transaction::count());
    }

    public function test_help_command(): void
    {
        $user = User::factory()->create([
            'whatsapp_number' => '6281234567890',
        ]);

        $payload = [
            'sender' => '6281234567890',
            'message' => 'bantuan',
        ];

        $response = $this->postJson('/api/webhook/whatsapp', $payload);

        $response->assertStatus(200);
        $reply = $response->json('reply');
        $this->assertStringContainsString('Panduan Chat SwanFlow Tracker', $reply);
    }

    public function test_unregistered_sender_rejection(): void
    {
        Http::fake();

        // Two users in DB so auto-bind doesn't trigger
        User::factory()->create(['whatsapp_number' => '62811111111', 'fonnte_token' => 'device-token-123']);
        User::factory()->create(['whatsapp_number' => '62822222222']);

        $payload = [
            'sender' => '6289999999999',
            'device' => '62811111111',
            'message' => 'kopi 20rb',
        ];

        $response = $this->postJson('/api/webhook/whatsapp', $payload);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'ignored',
            ])
            ->assertJsonMissingPath('reply');

        $this->assertEquals(0, Transaction::count());
        // Never send Fonnte auto-reply messages to unregistered contacts
        Http::assertNothingSent();
    }

    public function test_exclusive_single_number_ignores_secondary_comma_numbers(): void
    {
        Http::fake();

        $user = User::factory()->create([
            'whatsapp_number' => '62811111111, 62822222222',
            'fonnte_token' => 'device-token-123',
        ]);

        // Secondary number is ignored; only the first exclusive number is allowed
        $resSecondary = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '62822222222',
            'message' => 'kopi 20rb',
        ]);
        $resSecondary->assertOk()->assertJson(['status' => 'ignored'])->assertJsonMissingPath('reply');
        $this->assertEquals(0, Transaction::count());
        Http::assertNothingSent();

        // Profile update rejects entering more than 1 WhatsApp number
        $profileRes = $this->actingAs($user)->put(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'whatsapp_number' => '08111111111, 08222222222',
        ]);
        $profileRes->assertSessionHasErrors('whatsapp_number');
    }

    public function test_wallet_to_wallet_transfer_with_admin_fee_and_topup_via_whatsapp(): void
    {
        $user = User::factory()->create(['whatsapp_number' => '6281234567890']);

        $bca = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => 1000000]);
        $gopay = Wallet::create(['user_id' => $user->id, 'name' => 'GoPay', 'type' => 'ewallet', 'balance' => 50000]);

        // 1. Transfer with admin fee
        $res1 = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'transfer 500rb bca ke gopay admin 2500',
        ]);

        $res1->assertOk()->assertJson([
            'status' => 'success',
            'action' => 'transfer',
        ]);
        $this->assertStringContainsString('Transfer Berhasil Dicatat', $res1->json('reply'));
        $this->assertStringContainsString('Rp 2.500', $res1->json('reply'));
        $this->assertEquals(497500, (float) $bca->fresh()->balance);
        $this->assertEquals(550000, (float) $gopay->fresh()->balance);

        // 2. Topup syntax: "topup gopay 100rb dari bca"
        $res2 = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'topup gopay 100rb dari bca',
        ]);

        $res2->assertOk()->assertJson([
            'status' => 'success',
            'action' => 'transfer',
        ]);
        $this->assertEquals(397500, (float) $bca->fresh()->balance);
        $this->assertEquals(650000, (float) $gopay->fresh()->balance);

        // 3. Transfer to external person (only 1 wallet matched) records as normal expense
        $res3 = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'transfer 50rb ke budi bca',
        ]);

        $res3->assertOk()->assertJson([
            'status' => 'success',
            'action' => 'create',
        ]);
        $this->assertEquals(347500, (float) $bca->fresh()->balance);
        $this->assertDatabaseHas('transactions', [
            'user_id' => $user->id,
            'wallet_id' => $bca->id,
            'type' => 'expense',
            'amount' => 50000,
        ]);
    }

    public function test_read_commands_list_filter_search_detail_and_summary(): void
    {
        $user = User::factory()->create(['whatsapp_number' => '6281234567890']);
        $bca = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => 1000000]);
        $gopay = Wallet::create(['user_id' => $user->id, 'name' => 'GoPay', 'type' => 'ewallet', 'balance' => 200000]);
        $food = Category::create(['user_id' => $user->id, 'name' => 'Makanan & Minuman', 'type' => 'expense', 'icon' => 'utensils', 'color' => '#EF4444']);
        $salary = Category::create(['user_id' => $user->id, 'name' => 'Gaji Pokok', 'type' => 'income', 'icon' => 'briefcase', 'color' => '#10B981']);

        $t1 = Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $bca->id,
            'category_id' => $food->id,
            'amount' => 25000,
            'type' => 'expense',
            'date' => now()->toDateString(),
            'description' => 'Kopi Kenangan',
        ]);

        $t2 = Transaction::create([
            'user_id' => $user->id,
            'wallet_id' => $gopay->id,
            'category_id' => $salary->id,
            'amount' => 500000,
            'type' => 'income',
            'date' => now()->toDateString(),
            'description' => 'Bonus Proyek',
        ]);

        // List all
        $listRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'list',
        ]);
        $listRes->assertOk()->assertJson(['status' => 'success', 'action' => 'list']);
        $this->assertStringContainsString("#{$t1->id}", $listRes->json('reply'));
        $this->assertStringContainsString("#{$t2->id}", $listRes->json('reply'));

        // List filtered by wallet + type
        $filteredRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'list pengeluaran bca',
        ]);
        $filteredRes->assertOk();
        $this->assertStringContainsString('Kopi Kenangan', $filteredRes->json('reply'));
        $this->assertStringNotContainsString('Bonus Proyek', $filteredRes->json('reply'));

        // Search
        $searchRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'cari kopi',
        ]);
        $searchRes->assertOk()->assertJson(['status' => 'success', 'action' => 'search']);
        $this->assertStringContainsString('Kopi Kenangan', $searchRes->json('reply'));
        $this->assertStringNotContainsString('Bonus Proyek', $searchRes->json('reply'));

        // Detail by #ID
        $detailRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "#{$t1->id}",
        ]);
        $detailRes->assertOk()->assertJson(['status' => 'success', 'action' => 'detail', 'transaction_id' => $t1->id]);
        $this->assertStringContainsString("Detail Transaksi #{$t1->id}", $detailRes->json('reply'));
        $this->assertStringContainsString('Kopi Kenangan', $detailRes->json('reply'));

        // Summary for this month
        $summaryRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'rekap bulan ini',
        ]);
        $summaryRes->assertOk()->assertJson(['status' => 'success', 'action' => 'summary']);
        $this->assertStringContainsString('Rekap Transaksi Bulan Ini', $summaryRes->json('reply'));
        $this->assertStringContainsString('Rp 500.000', $summaryRes->json('reply'));
        $this->assertStringContainsString('Rp 25.000', $summaryRes->json('reply'));
    }

    public function test_update_transaction_recalculates_wallet_balances_atomically(): void
    {
        $user = User::factory()->create(['whatsapp_number' => '6281234567890']);
        $bca = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => 100000]);
        $gopay = Wallet::create(['user_id' => $user->id, 'name' => 'GoPay', 'type' => 'ewallet', 'balance' => 100000]);
        $food = Category::create(['user_id' => $user->id, 'name' => 'Makanan & Minuman', 'type' => 'expense', 'icon' => 'utensils', 'color' => '#EF4444']);
        $transport = Category::create(['user_id' => $user->id, 'name' => 'Transportasi', 'type' => 'expense', 'icon' => 'car', 'color' => '#F59E0B']);
        $incomeCat = Category::create(['user_id' => $user->id, 'name' => 'Freelance & Bonus', 'type' => 'income', 'icon' => 'briefcase', 'color' => '#10B981']);

        // Create initial expense: 25rb from BCA (BCA = 75rb)
        $createRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'kopi 25rb bca',
        ]);
        $txnId = $createRes->json('transaction_id');
        $this->assertEquals(75000, (float) $bca->fresh()->balance);

        // 1. Edit ONLY amount by #ID -> 40rb (BCA should become 60rb, description unchanged)
        $editAmount = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "edit #{$txnId} jadi 40rb",
        ]);
        $editAmount->assertOk()->assertJson(['status' => 'success', 'action' => 'update']);
        $this->assertEquals(60000, (float) $bca->fresh()->balance);
        $this->assertEquals(40000, (float) Transaction::find($txnId)->amount);
        $this->assertStringContainsString('Kopi', Transaction::find($txnId)->description);

        // 2. Edit wallet using "terakhir" -> GoPay (BCA refunded to 100rb, GoPay deducted to 60rb)
        $editWallet = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'edit terakhir dompet gopay',
        ]);
        $editWallet->assertOk()->assertJson(['status' => 'success', 'action' => 'update']);
        $this->assertEquals(100000, (float) $bca->fresh()->balance);
        $this->assertEquals(60000, (float) $gopay->fresh()->balance);

        // 3. Edit ONLY description explicitly
        $editDesc = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "edit #{$txnId} keterangan Kopi Susu Oat",
        ]);
        $editDesc->assertOk();
        $this->assertSame('Kopi Susu Oat', Transaction::find($txnId)->description);
        $this->assertEquals(40000, (float) Transaction::find($txnId)->amount);

        // 4. Edit category + amount together ("kategori transportasi 50rb")
        $editCatAmount = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "edit #{$txnId} kategori transportasi 50rb",
        ]);
        $editCatAmount->assertOk();
        $txnFresh = Transaction::find($txnId);
        $this->assertEquals($transport->id, $txnFresh->category_id);
        $this->assertEquals(50000, (float) $txnFresh->amount);
        $this->assertEquals(50000, (float) $gopay->fresh()->balance);

        // 5. Flip type from expense -> income (GoPay should go from 50rb -> 100rb + 50rb = 150rb)
        $editType = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "edit #{$txnId} jadi pemasukan",
        ]);
        $editType->assertOk();
        $this->assertEquals(150000, (float) $gopay->fresh()->balance);
        $this->assertSame('income', Transaction::find($txnId)->type->value);
        $this->assertEquals($incomeCat->id, Transaction::find($txnId)->category_id);

        // 6. Edit date to yesterday
        $editDate = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "edit #{$txnId} tanggal kemarin",
        ]);
        $editDate->assertOk();
        $this->assertSame(now()->subDay()->toDateString(), Transaction::find($txnId)->date->toDateString());
    }

    public function test_delete_and_undo_commands_revert_expense_and_transfer_balances(): void
    {
        $user = User::factory()->create(['whatsapp_number' => '6281234567890']);
        $bca = Wallet::create(['user_id' => $user->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => 500000]);
        $gopay = Wallet::create(['user_id' => $user->id, 'name' => 'GoPay', 'type' => 'ewallet', 'balance' => 100000]);
        Category::create(['user_id' => $user->id, 'name' => 'Makanan & Minuman', 'type' => 'expense', 'icon' => 'utensils', 'color' => '#EF4444']);

        // Create expense 30rb -> BCA 470rb
        $expRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'kopi 30rb bca',
        ]);
        $expId = $expRes->json('transaction_id');
        $this->assertEquals(470000, (float) $bca->fresh()->balance);

        // Create transfer 100rb BCA -> GoPay admin 2500 -> BCA 367.500, GoPay 200rb
        $tfRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'transfer 100rb bca ke gopay admin 2500',
        ]);
        $tfId = $tfRes->json('transaction_id');
        $this->assertEquals(367500, (float) $bca->fresh()->balance);
        $this->assertEquals(200000, (float) $gopay->fresh()->balance);

        // Safe search instead of blind delete when passing a word
        $ambiguousDel = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'hapus kopi',
        ]);
        $ambiguousDel->assertOk()->assertJson(['status' => 'failed', 'action' => 'delete']);
        $this->assertStringContainsString("#{$expId}", $ambiguousDel->json('reply'));
        $this->assertDatabaseHas('transactions', ['id' => $expId]);

        // Undo deletes latest (the transfer) and restores BOTH wallets including admin fee!
        $undoRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => 'undo',
        ]);
        $undoRes->assertOk()->assertJson(['status' => 'success', 'action' => 'delete']);
        $this->assertDatabaseMissing('transactions', ['id' => $tfId]);
        $this->assertEquals(470000, (float) $bca->fresh()->balance);
        $this->assertEquals(100000, (float) $gopay->fresh()->balance);

        // Delete remaining expense by #ID restores BCA to 500rb
        $delRes = $this->postJson('/api/webhook/whatsapp', [
            'sender' => '6281234567890',
            'message' => "hapus #{$expId}",
        ]);
        $delRes->assertOk()->assertJson(['status' => 'success', 'action' => 'delete']);
        $this->assertDatabaseMissing('transactions', ['id' => $expId]);
        $this->assertEquals(500000, (float) $bca->fresh()->balance);
    }

    public function test_user_cannot_view_edit_or_delete_another_users_transaction_via_whatsapp(): void
    {
        $owner = User::factory()->create(['whatsapp_number' => '6281111111111']);
        $other = User::factory()->create(['whatsapp_number' => '6282222222222']);

        $ownerWallet = Wallet::create(['user_id' => $owner->id, 'name' => 'BCA', 'type' => 'bank', 'balance' => 500000]);
        $txn = Transaction::create([
            'user_id' => $owner->id,
            'wallet_id' => $ownerWallet->id,
            'amount' => 100000,
            'type' => 'expense',
            'date' => now()->toDateString(),
            'description' => 'Rahasia Owner',
        ]);

        // Detail blocked
        $detail = $this->postJson('/api/webhook/whatsapp', ['sender' => '6282222222222', 'message' => "#{$txn->id}"]);
        $detail->assertOk()->assertJson(['status' => 'failed']);
        $this->assertStringContainsString('Tidak Ditemukan', $detail->json('reply'));

        // Edit blocked
        $edit = $this->postJson('/api/webhook/whatsapp', ['sender' => '6282222222222', 'message' => "edit #{$txn->id} 10rb"]);
        $edit->assertOk()->assertJson(['status' => 'failed']);
        $this->assertEquals(100000, (float) $txn->fresh()->amount);

        // Delete blocked
        $delete = $this->postJson('/api/webhook/whatsapp', ['sender' => '6282222222222', 'message' => "hapus #{$txn->id}"]);
        $delete->assertOk()->assertJson(['status' => 'failed']);
        $this->assertDatabaseHas('transactions', ['id' => $txn->id]);
    }

    public function test_loop_prevention_ignores_crud_bot_replies(): void
    {
        User::factory()->create(['whatsapp_number' => '6281234567890']);

        $botEchoes = [
            "✏️ *Transaksi #12 Berhasil Diperbarui!*\n\nSwanFlow Tracker ✨",
            '🗑️ *Transaksi #12 Berhasil Dihapus!*',
            "📋 *Daftar Transaksi*\n\n...",
            '🔁 *Transfer Berhasil Dicatat!*',
        ];

        foreach ($botEchoes as $echo) {
            $res = $this->postJson('/api/webhook/whatsapp', [
                'sender' => '6281234567890',
                'message' => $echo,
            ]);
            $res->assertOk()->assertJson(['status' => 'ignored']);
        }
    }
}
