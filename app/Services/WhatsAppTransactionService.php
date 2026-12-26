<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Models\Wallet;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppTransactionService
{
    public const BOT_SIGNATURE = 'SwanFlow Tracker ✨';

    /**
     * Normalize a phone number to standard international format without leading plus or zeros (e.g. 6281234567890).
     */
    public static function normalizePhoneNumber(string $phone): string
    {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        if (str_starts_with($clean, '0')) {
            $clean = '62'.substr($clean, 1);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '62'.$clean;
        }

        return $clean;
    }

    /**
     * Locate the registered User for the given sender phone number (strictly 1 exclusive number per account).
     */
    public function findUserBySender(string $sender): ?User
    {
        $norm = self::normalizePhoneNumber($sender);
        if ($norm === '') {
            return null;
        }

        $users = User::whereNotNull('whatsapp_number')->get();
        foreach ($users as $user) {
            $raw = trim((string) $user->whatsapp_number);
            if ($raw === '') {
                continue;
            }

            // Strictly use only the single primary/exclusive number (ignore any legacy extra comma entries)
            $firstSegment = preg_split('/[\s,;]+/', $raw)[0] ?? '';
            if ($firstSegment !== '' && self::normalizePhoneNumber($firstSegment) === $norm) {
                return $user;
            }
        }

        $authEnv = env('WHATSAPP_AUTHORIZED_NUMBER');
        if (! empty($authEnv) && (self::normalizePhoneNumber($authEnv) === $norm)) {
            return User::first() ?? User::getPrimaryUser();
        }

        // Auto-bind to primary user if there is only 1 user in the system without a registered WhatsApp number
        if (User::count() === 1) {
            $primary = User::first();
            if ($primary && empty($primary->whatsapp_number)) {
                $primary->update(['whatsapp_number' => $norm]);

                return $primary;
            }
        }

        return null;
    }

    /**
     * Handle incoming WhatsApp message payload from webhook (text or image) with full Transaction CRUD.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    public function handleIncoming(string $sender, ?string $message, ?string $imageUrl = null): array
    {
        $user = $this->findUserBySender($sender);

        if (! $user) {
            $norm = self::normalizePhoneNumber($sender);

            return [
                'success' => false,
                'action' => 'unauthorized',
                'reply' => "⚠️ *Akses Ditolak*\n\nNomor WhatsApp Anda (+{$norm}) belum terdaftar di SwanFlow.\n\nSilakan buka menu *Profil* di SwanFlow untuk mendaftarkan nomor ini atau hubungi pemilik akun.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $text = trim((string) $message);
        $lower = strtolower($text);

        // 1. Utility & Balance Commands
        if (in_array($lower, ['bantuan', 'help', 'menu', 'panduan', '?'], true)) {
            return [
                'success' => true,
                'action' => 'help',
                'reply' => $this->formatHelpResponse($user),
                'transaction' => null,
            ];
        }

        if (in_array($lower, ['saldo', 'cek saldo', 'balance', 'dompet'], true)) {
            return [
                'success' => true,
                'action' => 'balance',
                'reply' => $this->formatBalanceResponse($user),
                'transaction' => null,
            ];
        }

        if (preg_match('/^(?:rekap|laporan|pengeluaran hari ini|summary)(?:\s+(.*))?$/i', $text)) {
            return [
                'success' => true,
                'action' => 'summary',
                'reply' => $this->formatSummaryResponse($user, $text),
                'transaction' => null,
            ];
        }

        // 2. READ: Transaction Detail (#ID / detail #ID / lihat #ID / cek #ID)
        if (preg_match('/^(?:detail|lihat|info)\s+#?(\d+)$/i', $text, $m)
            || preg_match('/^cek\s+#(\d+)$/i', $text, $m)
            || preg_match('/^#(\d+)$/', $text, $m)
        ) {
            return $this->handleDetailCommand($user, (int) $m[1]);
        }

        // 3. READ: Search Transactions (cari / search / find)
        if (preg_match('/^(?:cari|search|find)\s+(.+)$/i', $text, $m)) {
            return $this->handleSearchCommand($user, trim($m[1]));
        }

        // 4. READ: List / History Transactions (list / daftar / riwayat / transaksi / mutasi)
        if (preg_match('/^(?:list|daftar|riwayat|transaksi|mutasi|cek\s+transaksi)(?:\s+(.*))?$/i', $text, $m)) {
            return $this->handleListCommand($user, trim((string) ($m[1] ?? '')));
        }

        // 5. UPDATE: Edit Transaction (edit / ubah / update / revisi / ganti)
        if (preg_match('/^(?:edit|ubah|update|revisi|ganti)(?:\s+(.*))?$/i', $text, $m)) {
            return $this->handleUpdateCommand($user, trim((string) ($m[1] ?? '')));
        }

        // 6. DELETE: Delete / Undo Transaction (hapus / delete / del / remove / undo / batal)
        if (preg_match('/^(?:hapus|delete|del|remove|undo|batal|batalkan)(?:\s+(.*))?$/i', $text, $m)) {
            return $this->handleDeleteCommand($user, $lower, trim((string) ($m[1] ?? '')));
        }

        // 7. CREATE via Image / Receipt Scan
        if (! empty($imageUrl)) {
            return $this->handleReceiptImage($user, $imageUrl, $text);
        }

        // 8. CREATE: Wallet-to-Wallet Transfer
        if (! empty($text) && $this->looksLikeTransferCommand($user, $text)) {
            return $this->handleTransferCommand($user, $text);
        }

        // 9. CREATE: Natural Language Text Transaction (Expense / Income)
        if (! empty($text)) {
            return $this->handleTextTransaction($user, $text);
        }

        return [
            'success' => false,
            'action' => 'empty',
            'reply' => "Halo kak! Kirim detail transaksi (contoh: *kopi 25rb bca*), *list* untuk melihat riwayat, *edit #ID ...* untuk mengubah, *hapus #ID* untuk menghapus, atau ketik *bantuan*.\n\n".self::BOT_SIGNATURE,
            'transaction' => null,
        ];
    }

    /**
     * READ: Show detailed information for a single transaction owned by the user.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleDetailCommand(User $user, int $transactionId): array
    {
        $txn = Transaction::with(['wallet', 'targetWallet', 'category'])
            ->where('user_id', $user->id)
            ->find($transactionId);

        if (! $txn) {
            return [
                'success' => false,
                'action' => 'detail',
                'reply' => "⚠️ *Transaksi Tidak Ditemukan*\n\nTransaksi *#{$transactionId}* tidak ditemukan di akun Anda.\nKetik *list* untuk melihat daftar ID transaksi terbaru.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $typeEnum = $txn->type instanceof TransactionType ? $txn->type : TransactionType::from((string) $txn->type);
        $icon = match ($typeEnum) {
            TransactionType::Income => '🟢',
            TransactionType::Transfer => '🔁',
            TransactionType::Expense => '🔴',
        };

        $lines = [
            "{$icon} *Detail Transaksi #{$txn->id}*\n",
            "📌 *Tipe:* {$typeEnum->label()}",
            '📝 *Keterangan:* '.($txn->description ?: '-'),
            '💰 *Nominal:* '.$this->formatRupiah((float) $txn->amount),
        ];

        if ($typeEnum->isTransfer()) {
            $sourceName = $txn->wallet?->name ?? '-';
            $targetName = $txn->targetWallet?->name ?? '-';
            $lines[] = "🏦 *Dari -> Ke:* {$sourceName} -> {$targetName}";
            if ((float) ($txn->admin_fee ?? 0) > 0) {
                $lines[] = '🏷️ *Biaya Admin:* '.$this->formatRupiah((float) $txn->admin_fee);
            }
        } else {
            $lines[] = '🏦 *Dompet:* '.($txn->wallet?->name ?? '-');
            $lines[] = '📁 *Kategori:* '.($txn->category?->name ?? 'Tanpa Kategori');
        }

        $dateStr = $txn->date ? Carbon::parse($txn->date)->translatedFormat('d M Y') : '-';
        $lines[] = "📅 *Tanggal:* {$dateStr}\n";
        $lines[] = "_Edit: ketik *edit #{$txn->id} 50rb* | Hapus: ketik *hapus #{$txn->id}*_\n";
        $lines[] = self::BOT_SIGNATURE;

        return [
            'success' => true,
            'action' => 'detail',
            'reply' => implode("\n", $lines),
            'transaction' => $txn,
        ];
    }

    /**
     * READ: List recent transactions with optional filters (period, type, wallet, limit).
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleListCommand(User $user, string $filterText): array
    {
        $lower = strtolower($filterText);
        $limit = 10;

        if (preg_match('/\b(\d{1,2})\b/', $lower, $m)) {
            $limit = max(1, min(20, (int) $m[1]));
        }

        $query = Transaction::with(['wallet', 'targetWallet', 'category'])
            ->where('user_id', $user->id);

        $filterLabels = [];

        // Type filter
        if (preg_match('/\b(pemasukan|masuk|income)\b/i', $lower)) {
            $query->where('type', TransactionType::Income->value);
            $filterLabels[] = 'Pemasukan';
        } elseif (preg_match('/\b(pengeluaran|keluar|expense)\b/i', $lower)) {
            $query->where('type', TransactionType::Expense->value);
            $filterLabels[] = 'Pengeluaran';
        } elseif (preg_match('/\b(transfer|tf)\b/i', $lower)) {
            $query->where('type', TransactionType::Transfer->value);
            $filterLabels[] = 'Transfer';
        }

        // Date period filter
        if (str_contains($lower, 'hari ini') || str_contains($lower, 'today')) {
            $query->whereDate('date', now()->toDateString());
            $filterLabels[] = 'Hari Ini';
        } elseif (str_contains($lower, 'kemarin') || str_contains($lower, 'yesterday')) {
            $query->whereDate('date', now()->subDay()->toDateString());
            $filterLabels[] = 'Kemarin';
        } elseif (str_contains($lower, 'minggu ini') || str_contains($lower, 'week')) {
            $query->whereBetween('date', [now()->startOfWeek()->toDateString(), now()->endOfWeek()->toDateString()]);
            $filterLabels[] = 'Minggu Ini';
        } elseif (str_contains($lower, 'bulan ini') || str_contains($lower, 'month')) {
            $query->whereBetween('date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
            $filterLabels[] = 'Bulan Ini';
        }

        // Optional wallet filter
        $matchedWallet = $this->findExplicitWallet($user, $filterText);
        if ($matchedWallet) {
            $query->where(function ($q) use ($matchedWallet) {
                $q->where('wallet_id', $matchedWallet->id)
                    ->orWhere('target_wallet_id', $matchedWallet->id);
            });
            $filterLabels[] = $matchedWallet->name;
        }

        $transactions = $query->latest('date')->latest('id')->limit($limit)->get();

        $titleSuffix = ! empty($filterLabels) ? ' ('.implode(', ', $filterLabels).')' : '';

        if ($transactions->isEmpty()) {
            return [
                'success' => true,
                'action' => 'list',
                'reply' => "📋 *Daftar Transaksi{$titleSuffix}*\n\nBelum ada transaksi yang cocok dengan filter tersebut.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        return [
            'success' => true,
            'action' => 'list',
            'reply' => $this->formatTransactionList("📋 *Daftar Transaksi{$titleSuffix}*", $transactions),
            'transaction' => null,
        ];
    }

    /**
     * READ: Search transactions by keyword across description, wallet, and category.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleSearchCommand(User $user, string $keyword): array
    {
        if ($keyword === '') {
            return [
                'success' => false,
                'action' => 'search',
                'reply' => "⚠️ *Kata Kunci Kosong*\n\nContoh penggunaan: *cari kopi* atau *cari bca*.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $transactions = Transaction::with(['wallet', 'targetWallet', 'category'])
            ->where('user_id', $user->id)
            ->where(function ($q) use ($keyword) {
                $q->where('description', 'like', "%{$keyword}%")
                    ->orWhereHas('wallet', fn ($w) => $w->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('targetWallet', fn ($tw) => $tw->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('category', fn ($c) => $c->where('name', 'like', "%{$keyword}%"));
            })
            ->latest('date')
            ->latest('id')
            ->limit(10)
            ->get();

        if ($transactions->isEmpty()) {
            return [
                'success' => true,
                'action' => 'search',
                'reply' => "🔍 *Hasil Pencarian \"{$keyword}\"*\n\nTidak ditemukan transaksi yang cocok.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        return [
            'success' => true,
            'action' => 'search',
            'reply' => $this->formatTransactionList("🔍 *Hasil Pencarian \"{$keyword}\"*", $transactions),
            'transaction' => null,
        ];
    }

    /**
     * UPDATE: Edit an existing transaction by #ID or latest ("terakhir") and recalculate wallet balances atomically.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleUpdateCommand(User $user, string $args): array
    {
        if ($args === '') {
            return [
                'success' => false,
                'action' => 'update',
                'reply' => "⚠️ *Format Edit Transaksi*\n\nContoh:\n• _edit #12 35rb_\n• _edit terakhir jadi 50rb bca_\n• _edit #12 keterangan Kopi Susu_\n• _edit #12 dompet gopay_\n• _edit #12 tipe pemasukan_\n• _edit #12 kategori transportasi_\n• _edit #12 tanggal kemarin_\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $txn = null;
        $payload = '';

        if (preg_match('/^(?:transaksi\s+)?#?(\d+)(?:\s+(.*))?$/i', $args, $m)) {
            $txn = Transaction::with(['wallet', 'targetWallet', 'category'])
                ->where('user_id', $user->id)
                ->find((int) $m[1]);
            $payload = trim((string) ($m[2] ?? ''));

            if (! $txn) {
                return [
                    'success' => false,
                    'action' => 'update',
                    'reply' => "⚠️ *Transaksi Tidak Ditemukan*\n\nTransaksi *#{$m[1]}* tidak ditemukan di akun Anda.\nKetik *list* untuk melihat ID transaksi.\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }
        } elseif (preg_match('/^(?:transaksi\s+)?(?:terakhir|last|barusan)(?:\s+(.*))?$/i', $args, $m)) {
            $txn = Transaction::with(['wallet', 'targetWallet', 'category'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->first();
            $payload = trim((string) ($m[1] ?? ''));

            if (! $txn) {
                return [
                    'success' => false,
                    'action' => 'update',
                    'reply' => "⚠️ *Belum Ada Transaksi*\n\nAnda belum memiliki transaksi untuk diubah.\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }
        } else {
            return [
                'success' => false,
                'action' => 'update',
                'reply' => "⚠️ *ID Transaksi Belum Disebutkan*\n\nSebutkan ID transaksi atau ketik *terakhir*.\nContoh: *edit #12 jadi 40rb* atau *edit terakhir 30rb gopay*.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        if ($payload === '') {
            return [
                'success' => false,
                'action' => 'update',
                'reply' => "⚠️ *Perubahan Belum Disebutkan*\n\nSaat ini transaksi *#{$txn->id}* adalah *{$txn->description}* (".$this->formatRupiah((float) $txn->amount).").\nContoh: *edit #{$txn->id} jadi 45rb* atau *edit #{$txn->id} dompet bca*.\n\n".self::BOT_SIGNATURE,
                'transaction' => $txn,
            ];
        }

        $changes = $this->parseUpdatePayload($user, $txn, $payload);

        if (empty($changes['has_changes'])) {
            return [
                'success' => false,
                'action' => 'update',
                'reply' => "⚠️ *Perubahan Tidak Dikenali*\n\nTidak ada nominal, dompet, kategori, tipe, tanggal, atau keterangan baru yang valid.\nContoh: *edit #{$txn->id} 50rb bca* atau *edit #{$txn->id} keterangan Makan Siang*.\n\n".self::BOT_SIGNATURE,
                'transaction' => $txn,
            ];
        }

        $oldSummary = $this->formatRupiah((float) $txn->amount).' | '.($txn->description ?: '-').' ('.($txn->wallet?->name ?? '-').')';

        $updated = DB::transaction(function () use ($user, $txn, $changes): Transaction {
            // 1. Revert previous transaction effect on old wallet(s)
            $this->revertTransactionBalances($txn);

            $oldType = $txn->type instanceof TransactionType ? $txn->type->value : (string) $txn->type;
            $newType = $changes['type'] ?? $oldType;
            $newAmount = $changes['amount'] ?? (float) $txn->amount;
            $newWalletId = $changes['wallet_id'] ?? $txn->wallet_id;
            $newTargetWalletId = array_key_exists('target_wallet_id', $changes)
                ? $changes['target_wallet_id']
                : $txn->target_wallet_id;
            $newAdminFee = $changes['admin_fee'] ?? (float) ($txn->admin_fee ?? 0);
            $newFeePayer = $txn->fee_payer ?? 'source';
            $newDesc = $changes['description'] ?? $txn->description;
            $newDate = $changes['date'] ?? ($txn->date ? Carbon::parse($txn->date)->toDateString() : now()->toDateString());
            $newCategoryId = $changes['category_id'] ?? $txn->category_id;

            // If switching between income and expense without explicit category, ensure category type matches
            if ($newType !== TransactionType::Transfer->value && $newType !== $oldType && ! isset($changes['category_id'])) {
                $matchedCategory = $this->matchCategory($user, (string) $newDesc, null, $newType);
                $newCategoryId = $matchedCategory->id;
            }

            if ($newType === TransactionType::Transfer->value) {
                $newCategoryId = null;
            } else {
                $newTargetWalletId = null;
                $newAdminFee = 0.0;
                $newFeePayer = 'source';
            }

            $txn->update([
                'wallet_id' => $newWalletId,
                'target_wallet_id' => $newTargetWalletId,
                'category_id' => $newCategoryId,
                'amount' => $newAmount,
                'admin_fee' => $newAdminFee,
                'fee_payer' => $newFeePayer,
                'type' => $newType,
                'date' => $newDate,
                'description' => $newDesc,
            ]);

            // 2. Apply new transaction effect on fresh wallet instance(s)
            $freshTxn = $txn->fresh(['wallet', 'targetWallet', 'category']);
            $this->applyTransactionBalances($freshTxn);

            return $freshTxn->fresh(['wallet', 'targetWallet', 'category']);
        });

        $typeEnum = $updated->type instanceof TransactionType ? $updated->type : TransactionType::from((string) $updated->type);
        $walletLine = $typeEnum->isTransfer()
            ? ($updated->wallet?->name ?? '-').' ('.$this->formatRupiah((float) ($updated->wallet?->balance ?? 0)).') -> '.($updated->targetWallet?->name ?? '-').' ('.$this->formatRupiah((float) ($updated->targetWallet?->balance ?? 0)).')'
            : ($updated->wallet?->name ?? '-').' (Sisa: '.$this->formatRupiah((float) ($updated->wallet?->balance ?? 0)).')';

        $replyLines = [
            "✏️ *Transaksi #{$updated->id} Berhasil Diperbarui!*\n",
            "📌 *Tipe:* {$typeEnum->label()}",
            '📝 *Keterangan:* '.($updated->description ?: '-'),
            '💰 *Nominal:* '.$this->formatRupiah((float) $updated->amount),
            "🏦 *Dompet:* {$walletLine}",
        ];

        if (! $typeEnum->isTransfer()) {
            $replyLines[] = '📁 *Kategori:* '.($updated->category?->name ?? '-');
        } elseif ((float) ($updated->admin_fee ?? 0) > 0) {
            $replyLines[] = '🏷️ *Biaya Admin:* '.$this->formatRupiah((float) $updated->admin_fee);
        }

        $replyLines[] = '📅 *Tanggal:* '.Carbon::parse($updated->date)->translatedFormat('d M Y');
        $replyLines[] = "_Sebelumnya: {$oldSummary}_\n";
        $replyLines[] = self::BOT_SIGNATURE;

        return [
            'success' => true,
            'action' => 'update',
            'reply' => implode("\n", $replyLines),
            'transaction' => $updated,
        ];
    }

    /**
     * DELETE: Delete a transaction by #ID or latest ("terakhir" / "undo") and revert wallet balance atomically.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleDeleteCommand(User $user, string $fullLower, string $args): array
    {
        $txn = null;

        // Instant undo / delete latest
        if (in_array($fullLower, ['undo', 'batal', 'batalkan'], true)
            || preg_match('/^(?:transaksi\s+)?(?:terakhir|last|barusan)$/i', $args)
        ) {
            $txn = Transaction::with(['wallet', 'targetWallet', 'category'])
                ->where('user_id', $user->id)
                ->latest('id')
                ->first();

            if (! $txn) {
                return [
                    'success' => false,
                    'action' => 'delete',
                    'reply' => "⚠️ *Belum Ada Transaksi*\n\nTidak ada transaksi untuk dihapus.\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }
        } elseif (preg_match('/^(?:transaksi\s+)?#?(\d+)$/i', $args, $m)) {
            $txn = Transaction::with(['wallet', 'targetWallet', 'category'])
                ->where('user_id', $user->id)
                ->find((int) $m[1]);

            if (! $txn) {
                return [
                    'success' => false,
                    'action' => 'delete',
                    'reply' => "⚠️ *Transaksi Tidak Ditemukan*\n\nTransaksi *#{$m[1]}* tidak ditemukan di akun Anda.\nKetik *list* untuk melihat ID transaksi.\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }
        } elseif ($args !== '') {
            // User typed e.g. "hapus kopi" -> search candidates safely instead of blindly deleting
            $candidates = Transaction::with(['wallet', 'targetWallet'])
                ->where('user_id', $user->id)
                ->where('description', 'like', "%{$args}%")
                ->latest('date')
                ->latest('id')
                ->limit(5)
                ->get();

            if ($candidates->isNotEmpty()) {
                $lines = ["⚠️ *Pilih ID Transaksi yang Ingin Dihapus*\n", "Ditemukan transaksi cocok dengan \"{$args}\":"];
                foreach ($candidates as $c) {
                    $lines[] = "• *#{$c->id}* | {$c->description} (".$this->formatRupiah((float) $c->amount).')';
                }
                $firstId = $candidates->first()->id;
                $lines[] = "\nKetik *hapus #{$firstId}* untuk menghapus.\n";
                $lines[] = self::BOT_SIGNATURE;

                return [
                    'success' => false,
                    'action' => 'delete',
                    'reply' => implode("\n", $lines),
                    'transaction' => null,
                ];
            }

            return [
                'success' => false,
                'action' => 'delete',
                'reply' => "⚠️ *Format Hapus Transaksi*\n\nContoh:\n• *hapus #12*\n• *hapus terakhir* atau *undo*\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        } else {
            return [
                'success' => false,
                'action' => 'delete',
                'reply' => "⚠️ *Format Hapus Transaksi*\n\nSebutkan ID transaksi atau ketik *terakhir*.\nContoh: *hapus #12* atau *hapus terakhir*.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $deletedId = $txn->id;
        $deletedDesc = $txn->description ?: '-';
        $deletedAmount = (float) $txn->amount;
        $typeEnum = $txn->type instanceof TransactionType ? $txn->type : TransactionType::from((string) $txn->type);
        $sourceWalletId = $txn->wallet_id;
        $targetWalletId = $txn->target_wallet_id;

        DB::transaction(function () use ($txn): void {
            $this->revertTransactionBalances($txn);
            $txn->delete();
        });

        $sourceWallet = $sourceWalletId ? Wallet::find($sourceWalletId) : null;
        $targetWallet = $targetWalletId ? Wallet::find($targetWalletId) : null;

        $walletInfo = $typeEnum->isTransfer() && $sourceWallet && $targetWallet
            ? "{$sourceWallet->name}: ".$this->formatRupiah((float) $sourceWallet->balance)." | {$targetWallet->name}: ".$this->formatRupiah((float) $targetWallet->balance)
            : ($sourceWallet ? "{$sourceWallet->name} (Saldo dikembalikan: ".$this->formatRupiah((float) $sourceWallet->balance).')' : '-');

        $reply = "🗑️ *Transaksi #{$deletedId} Berhasil Dihapus!*\n\n".
            "📌 *Tipe:* {$typeEnum->label()}\n".
            "📝 *Keterangan:* {$deletedDesc}\n".
            '💰 *Nominal:* '.$this->formatRupiah($deletedAmount)."\n".
            "🏦 *Dompet:* {$walletInfo}\n\n".
            self::BOT_SIGNATURE;

        return [
            'success' => true,
            'action' => 'delete',
            'reply' => $reply,
            'transaction' => null,
        ];
    }

    /**
     * CREATE: Handle wallet-to-wallet transfer via natural Indonesian chat.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleTransferCommand(User $user, string $text): array
    {
        $wallets = $user->wallets()->get();
        if ($wallets->count() < 2) {
            return [
                'success' => false,
                'action' => 'transfer',
                'reply' => "⚠️ *Transfer Membutuhkan Minimal 2 Dompet*\n\nAnda baru memiliki {$wallets->count()} dompet. Tambahkan dompet lain terlebih dahulu di aplikasi SwanFlow.\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        // Extract optional admin fee first (e.g. "admin 2500", "biaya 6.5rb", "fee 2500")
        $adminFee = 0.0;
        $cleanText = $text;
        if (preg_match('/\b(?:biaya\s+admin|admin|biaya|fee)\s+((?:rp\.?\s*)?\d+(?:[.,]\d+)?\s*(?:jt|juta|rb|k|ribu)?|\d{1,3}(?:\.\d{3})+|\d+)/i', $cleanText, $feeMatch)) {
            $feeExtracted = $this->extractAmountToken($feeMatch[1]);
            $adminFee = $feeExtracted['amount'];
            $cleanText = trim(str_replace($feeMatch[0], '', $cleanText));
        }

        // Extract main transfer amount
        $amountExtracted = $this->extractAmountToken($cleanText);
        $amount = $amountExtracted['amount'];
        if ($amount <= 0) {
            return [
                'success' => false,
                'action' => 'transfer',
                'reply' => "⚠️ *Nominal Transfer Tidak Ditemukan*\n\nContoh transfer:\n• _transfer 500rb bca ke gopay_\n• _tf 1jt mandiri ke bca admin 2500_\n• _topup gopay 100rb dari bca_\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        // Extract optional date
        $dateExtracted = $this->extractDateFromText($cleanText);
        $date = $dateExtracted['date'] ?? now()->toDateString();
        $workText = $dateExtracted['remaining'];

        // Identify source and target wallets
        $sourceWallet = null;
        $targetWallet = null;

        // Pattern A: "topup <target> ... dari <source>"
        if (preg_match('/^(?:top\s*up)\s+(.+?)\s+dari\s+(.+)$/i', $workText, $m)) {
            $targetWallet = $this->findExplicitWallet($user, $m[1], $wallets);
            $sourceWallet = $this->findExplicitWallet($user, $m[2], $wallets);
        }
        // Pattern B: "<anything> <source> ke <target>" (e.g., "transfer 500rb bca ke gopay" or "tf 1jt dari bca ke mandiri")
        elseif (preg_match('/^(.+?)\s+ke\s+(.+)$/i', $workText, $m)) {
            $sourceWallet = $this->findExplicitWallet($user, $m[1], $wallets);
            $targetWallet = $this->findExplicitWallet($user, $m[2], $wallets);
        }

        if (! $sourceWallet || ! $targetWallet || $sourceWallet->id === $targetWallet->id) {
            $walletNames = $wallets->pluck('name')->implode(', ');

            return [
                'success' => false,
                'action' => 'transfer',
                'reply' => "⚠️ *Dompet Asal/Tujuan Tidak Valid*\n\nSebutkan 2 dompet berbeda.\nDompet Anda: *{$walletNames}*\n\nContoh: _transfer 500rb bca ke gopay_\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $desc = "Transfer {$sourceWallet->name} ke {$targetWallet->name}";

        $transaction = DB::transaction(function () use ($user, $sourceWallet, $targetWallet, $amount, $adminFee, $date, $desc): Transaction {
            $txn = Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $sourceWallet->id,
                'target_wallet_id' => $targetWallet->id,
                'category_id' => null,
                'amount' => $amount,
                'admin_fee' => $adminFee,
                'fee_payer' => 'source',
                'type' => TransactionType::Transfer->value,
                'date' => $date,
                'description' => $desc,
            ]);

            $sourceWallet->decrement('balance', $amount + $adminFee);
            $targetWallet->increment('balance', $amount);

            return $txn;
        });

        $sourceFresh = $sourceWallet->fresh();
        $targetFresh = $targetWallet->fresh();

        $lines = [
            "🔁 *Transfer Berhasil Dicatat!*\n",
            "🆔 *ID:* #{$transaction->id}",
            '💸 *Nominal:* '.$this->formatRupiah($amount),
        ];
        if ($adminFee > 0) {
            $lines[] = '🏷️ *Biaya Admin:* '.$this->formatRupiah($adminFee);
        }
        $lines[] = "📤 *Dari:* {$sourceFresh->name} (Sisa: ".$this->formatRupiah((float) $sourceFresh->balance).')';
        $lines[] = "📥 *Ke:* {$targetFresh->name} (Saldo: ".$this->formatRupiah((float) $targetFresh->balance).')';
        $lines[] = '📅 *Tanggal:* '.Carbon::parse($date)->translatedFormat('d M Y');
        $lines[] = "_Salah catat? Ketik *edit #{$transaction->id} ...* atau *hapus #{$transaction->id}*_\n";
        $lines[] = self::BOT_SIGNATURE;

        return [
            'success' => true,
            'action' => 'transfer',
            'reply' => implode("\n", $lines),
            'transaction' => $transaction,
        ];
    }

    /**
     * Process an image URL via Gemini Vision OCR and record transaction.
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleReceiptImage(User $user, string $imageUrl, string $caption = ''): array
    {
        try {
            $response = Http::timeout(15)->get($imageUrl);
            if (! $response->successful()) {
                return [
                    'success' => false,
                    'action' => 'create',
                    'reply' => "⚠️ Gagal mengunduh foto bukti pembayaran dari WhatsApp. Silakan coba kirim ulang.\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }

            $imageData = base64_encode($response->body());
            $mimeType = $response->header('Content-Type') ?: 'image/jpeg';
            $apiKey = config('services.gemini.key') ?: env('GEMINI_API_KEY');

            $categories = Category::where(function ($q) use ($user) {
                $q->where('user_id', $user->id)->orWhereNull('user_id');
            })->get(['id', 'name', 'type']);
            $categoryNames = $categories->pluck('name')->toArray();

            $parsedData = null;
            if (! empty($apiKey)) {
                $parsedData = $this->callGeminiVision($apiKey, $imageData, $mimeType, $categoryNames);
            }

            if (! $parsedData || empty($parsedData['amount'])) {
                return [
                    'success' => false,
                    'action' => 'create',
                    'reply' => "⚠️ *Foto Belum Jelas*\n\nAI tidak dapat mendeteksi total pembayaran dari foto tersebut. Anda bisa mencatat manual dengan mengetik teks (contoh: *belanja 45rb indomaret bca*).\n\n".self::BOT_SIGNATURE,
                    'transaction' => null,
                ];
            }

            $amount = (float) $parsedData['amount'];
            $type = in_array($parsedData['type'] ?? '', ['income', 'expense'], true) ? $parsedData['type'] : 'expense';
            $desc = $parsedData['description'] ?? ($parsedData['merchant'] ?? 'Pembayaran Struk');
            $date = ! empty($parsedData['date']) ? $parsedData['date'] : now()->toDateString();

            $wallet = $this->matchWallet($user, $caption.' '.($parsedData['notes'] ?? ''));
            $category = $this->matchCategory($user, $parsedData['category_guess'] ?? '', $categories, $type);

            $transaction = $this->saveTransaction($user, $wallet, $category, $amount, $type, $desc, $date);

            $balanceStr = $this->formatRupiah((float) $wallet->fresh()->balance);
            $amountStr = $this->formatRupiah($amount);

            $reply = "🧾 *Struk Berhasil Dicatat!*\n\n".
                "🆔 *ID:* #{$transaction->id}\n".
                "🏪 *Merchant:* {$parsedData['merchant']}\n".
                "💸 *Nominal:* {$amountStr}\n".
                "🏦 *Dompet:* {$wallet->name} (Sisa: {$balanceStr})\n".
                "📁 *Kategori:* {$category->name}\n".
                "📅 *Tanggal:* {$date}\n".
                "_Salah catat? Ketik *edit #{$transaction->id} ...* atau *hapus #{$transaction->id}*_\n\n".
                self::BOT_SIGNATURE;

            return [
                'success' => true,
                'action' => 'create',
                'reply' => $reply,
                'transaction' => $transaction,
            ];
        } catch (\Throwable $e) {
            Log::error('WhatsApp Receipt OCR error: '.$e->getMessage());

            return [
                'success' => false,
                'action' => 'create',
                'reply' => "⚠️ Terjadi kendala saat membaca struk: {$e->getMessage()}\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }
    }

    /**
     * Process a natural language text message into a transaction (expense/income).
     *
     * @return array{success: bool, action: string, reply: string, transaction: ?Transaction}
     */
    protected function handleTextTransaction(User $user, string $text): array
    {
        $dateInfo = $this->extractDateFromText($text);
        $date = $dateInfo['date'] ?? now()->toDateString();
        $parsed = $this->parseTextWithRegex($dateInfo['remaining']);

        // Fallback to Gemini AI if amount could not be extracted with regex
        if ($parsed['amount'] <= 0) {
            $apiKey = config('services.gemini.key') ?: env('GEMINI_API_KEY');
            if (! empty($apiKey)) {
                $geminiParsed = $this->parseTextWithGemini($apiKey, $text, $user);
                if ($geminiParsed && $geminiParsed['amount'] > 0) {
                    $parsed = $geminiParsed;
                }
            }
        }

        if ($parsed['amount'] <= 0) {
            return [
                'success' => false,
                'action' => 'unknown',
                'reply' => "⚠️ *Format Belum Dikenali*\n\nTidak ditemukan nominal atau perintah transaksi pada pesan Anda.\n\n*Contoh cepat:*\n• _kopi 25rb bca_ (Catat)\n• _transfer 200rb bca ke gopay_ (Transfer)\n• _list_ atau _cari kopi_ (Lihat/Cari)\n• _edit terakhir 30rb_ (Ubah)\n• _hapus #12_ atau _undo_ (Hapus)\n• _bantuan_ (Panduan lengkap)\n\n".self::BOT_SIGNATURE,
                'transaction' => null,
            ];
        }

        $amount = $parsed['amount'];
        $type = $parsed['type'];
        $desc = $parsed['description'] ?: 'Transaksi Tanpa Keterangan';

        $wallet = $this->matchWallet($user, $text.' '.($parsed['wallet_hint'] ?? ''));
        $category = $this->matchCategory($user, $parsed['category_hint'] ?? $desc, null, $type);

        $transaction = $this->saveTransaction($user, $wallet, $category, $amount, $type, $desc, $date);

        $typeLabel = $type === 'income' ? 'Pemasukan' : 'Pengeluaran';
        $typeIcon = $type === 'income' ? '🟢' : '🔴';
        $balanceStr = $this->formatRupiah((float) $wallet->fresh()->balance);
        $amountStr = $this->formatRupiah($amount);
        $displayDate = $date === now()->toDateString()
            ? now()->translatedFormat('d M Y, H:i')
            : Carbon::parse($date)->translatedFormat('d M Y');

        $reply = "{$typeIcon} *{$typeLabel} Berhasil Dicatat!*\n\n".
            "🆔 *ID:* #{$transaction->id}\n".
            "📝 *Keterangan:* {$desc}\n".
            "💰 *Nominal:* {$amountStr}\n".
            "🏦 *Dompet:* {$wallet->name} (Sisa: {$balanceStr})\n".
            "📁 *Kategori:* {$category->name}\n".
            "📅 *Tanggal:* {$displayDate}\n".
            "_Salah catat? Ketik *edit #{$transaction->id} ...* atau *hapus #{$transaction->id}*_\n\n".
            self::BOT_SIGNATURE;

        return [
            'success' => true,
            'action' => 'create',
            'reply' => $reply,
            'transaction' => $transaction,
        ];
    }

    /**
     * Fast Heuristic / Regex Parser for Indonesian financial chat messages.
     *
     * @return array{amount: float, type: string, description: string, wallet_hint: ?string, category_hint: ?string}
     */
    public function parseTextWithRegex(string $text): array
    {
        $cleaned = trim($text);
        $lower = strtolower($cleaned);

        // 1. Detect Transaction Type
        $incomeKeywords = ['gaji', 'terima', 'dapat', 'masuk', 'transfer dari', 'penjualan', 'bonus', 'topup', 'top up', 'kembalian', 'dividen', 'cuan'];
        $isIncome = false;
        foreach ($incomeKeywords as $kw) {
            if (str_contains($lower, $kw)) {
                $isIncome = true;
                break;
            }
        }
        $type = $isIncome ? 'income' : 'expense';

        // 2. Extract Amount
        $extracted = $this->extractAmountToken($cleaned);
        $amount = $extracted['amount'];
        $matchedAmountToken = $extracted['token'];

        // 3. Remove amount token from description
        $desc = $cleaned;
        if (! empty($matchedAmountToken)) {
            $desc = preg_replace('/'.preg_quote($matchedAmountToken, '/').'/i', '', $desc, 1);
        }

        // Clean up common prefixes/suffixes
        $desc = preg_replace('/\b(beli|bayar|keluar|buat|untuk|pake|pakai|via|dari|ke)\b/i', '', $desc);
        $desc = trim((string) preg_replace('/\s+/', ' ', $desc));

        // Capitalize description nicely
        $desc = ! empty($desc) ? ucwords(strtolower($desc)) : ($isIncome ? 'Pemasukan' : 'Pengeluaran');

        return [
            'amount' => $amount,
            'type' => $type,
            'description' => $desc,
            'wallet_hint' => null,
            'category_hint' => null,
        ];
    }

    /**
     * Extract an Indonesian monetary token from text.
     *
     * @return array{amount: float, token: string}
     */
    protected function extractAmountToken(string $text): array
    {
        // Patterns like: 1.5jt, 2.5 juta, 100jt
        if (preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d+)?)\s*(?:jt|juta|million)\b/i', $text, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);

            return ['amount' => $num * 1000000, 'token' => $m[0]];
        }

        // Patterns like: 25rb, 50k, 250 ribu
        if (preg_match('/(?:rp\.?\s*)?(\d+(?:[.,]\d+)?)\s*(?:rb|k|ribu|thousand)\b/i', $text, $m)) {
            $num = (float) str_replace(',', '.', $m[1]);

            return ['amount' => $num * 1000, 'token' => $m[0]];
        }

        // Standard Indonesian currency: Rp 25.000 or 25000 (skip dates like 2026-12-25)
        $withoutIsoDates = preg_replace('/\b\d{4}-\d{2}-\d{2}\b/', ' ', $text);
        $withoutSlashDates = preg_replace('/\b\d{1,2}[\/-]\d{1,2}[\/-]\d{2,4}\b/', ' ', (string) $withoutIsoDates);

        if (preg_match('/(?:rp\.?|idr)?\s*(\d{1,3}(?:\.\d{3})+(?:,\d+)?|\d{4,})\b/i', (string) $withoutSlashDates, $m)) {
            $raw = str_replace('.', '', $m[1]);
            $raw = str_replace(',', '.', $raw);

            return ['amount' => (float) $raw, 'token' => $m[0]];
        }

        // Small amount if explicit: Rp 500
        if (preg_match('/(?:rp\.?|idr)\s*(\d+)\b/i', (string) $withoutSlashDates, $m)) {
            return ['amount' => (float) $m[1], 'token' => $m[0]];
        }

        return ['amount' => 0.0, 'token' => ''];
    }

    /**
     * Extract an optional date keyword or formatted date (YYYY-MM-DD, DD/MM/YYYY, kemarin, hari ini).
     *
     * @return array{date: ?string, remaining: string}
     */
    protected function extractDateFromText(string $text): array
    {
        $remaining = $text;
        $date = null;

        if (preg_match('/\b(\d{4}-\d{2}-\d{2})\b/', $remaining, $m)) {
            try {
                $date = Carbon::createFromFormat('Y-m-d', $m[1])->toDateString();
                $remaining = trim(str_replace($m[0], '', $remaining));
            } catch (\Throwable) {
            }
        } elseif (preg_match('/\b(\d{1,2})[\/-](\d{1,2})[\/-](\d{4})\b/', $remaining, $m)) {
            try {
                $date = Carbon::createFromDate((int) $m[3], (int) $m[2], (int) $m[1])->toDateString();
                $remaining = trim(str_replace($m[0], '', $remaining));
            } catch (\Throwable) {
            }
        } elseif (preg_match('/\b(?:tanggal\s+|tgl\s+)?kemarin\b/i', $remaining, $m)) {
            $date = now()->subDay()->toDateString();
            $remaining = trim(preg_replace('/'.preg_quote($m[0], '/').'/i', '', $remaining, 1));
        } elseif (preg_match('/\b(?:tanggal\s+|tgl\s+)?hari\s+ini\b/i', $remaining, $m)) {
            $date = now()->toDateString();
            $remaining = trim(preg_replace('/'.preg_quote($m[0], '/').'/i', '', $remaining, 1));
        }

        return [
            'date' => $date,
            'remaining' => trim((string) preg_replace('/\s+/', ' ', $remaining)),
        ];
    }

    /**
     * Parse natural/structured edit payload without accidentally overwriting untouched fields.
     *
     * @return array<string, mixed>
     */
    protected function parseUpdatePayload(User $user, Transaction $txn, string $payload): array
    {
        $changes = ['has_changes' => false];

        // 1. Explicit description-only command: "keterangan Kopi Susu", "ket Makan Siang", "deskripsi ..."
        if (preg_match('/^(?:jadi\s+)?(?:keterangan|ket|deskripsi|catatan|nama)\s*[:=]?\s*(.+)$/i', $payload, $m)) {
            $newDesc = trim($m[1]);
            if ($newDesc !== '') {
                $changes['description'] = $newDesc;
                $changes['has_changes'] = true;
            }

            return $changes;
        }

        $residual = $payload;
        $oldType = $txn->type instanceof TransactionType ? $txn->type->value : (string) $txn->type;

        // 2. Explicit date extraction
        $dateInfo = $this->extractDateFromText($residual);
        if ($dateInfo['date'] !== null) {
            $changes['date'] = $dateInfo['date'];
            $changes['has_changes'] = true;
            $residual = $dateInfo['remaining'];
        }

        // 3. Explicit admin fee for transfer edits
        if ($oldType === TransactionType::Transfer->value
            && preg_match('/\b(?:biaya\s+admin|admin|biaya|fee)\s+((?:rp\.?\s*)?\d+(?:[.,]\d+)?\s*(?:jt|juta|rb|k|ribu)?|\d{1,3}(?:\.\d{3})+|\d+)/i', $residual, $feeMatch)
        ) {
            $feeExtracted = $this->extractAmountToken($feeMatch[1]);
            $changes['admin_fee'] = $feeExtracted['amount'];
            $changes['has_changes'] = true;
            $residual = trim(str_replace($feeMatch[0], '', $residual));
        }

        // 4. Explicit type switch (income/expense)
        if ($oldType !== TransactionType::Transfer->value) {
            if (preg_match('/\b(?:tipe\s+|jenis\s+)?(pemasukan|income)\b/i', $residual, $m)) {
                $changes['type'] = TransactionType::Income->value;
                $changes['has_changes'] = true;
                $residual = trim(preg_replace('/'.preg_quote($m[0], '/').'/i', '', $residual, 1));
            } elseif (preg_match('/\b(?:tipe\s+|jenis\s+)?(pengeluaran|expense)\b/i', $residual, $m)) {
                $changes['type'] = TransactionType::Expense->value;
                $changes['has_changes'] = true;
                $residual = trim(preg_replace('/'.preg_quote($m[0], '/').'/i', '', $residual, 1));
            }
        }

        // 5. Extract monetary amount BEFORE category/wallet so "kategori transportasi 50rb" captures both
        $amountExtracted = $this->extractAmountToken($residual);
        if ($amountExtracted['amount'] > 0) {
            $changes['amount'] = $amountExtracted['amount'];
            $changes['has_changes'] = true;
            $residual = trim(preg_replace('/'.preg_quote($amountExtracted['token'], '/').'/i', '', $residual, 1));
        }

        // 6. Explicit category keyword: "kategori <name>" (stops before wallet keywords)
        if ($oldType !== TransactionType::Transfer->value
            && preg_match('/\b(?:kategori|cat)\s*[:=]?\s*(.+?)(?=\s+\b(?:dompet|wallet|akun|rekening)\b|$)/i', $residual, $m)
        ) {
            $catHint = trim($m[1]);
            if ($catHint !== '') {
                $targetType = $changes['type'] ?? $oldType;
                $matchedCategory = $this->matchCategory($user, $catHint, null, $targetType);
                $changes['category_id'] = $matchedCategory->id;
                $changes['has_changes'] = true;
                $residual = trim(preg_replace('/'.preg_quote($m[0], '/').'/i', '', $residual, 1));
            }
        }

        // 7. Explicit wallet match (only if user's actual wallet name or known bank alias appears)
        $wallets = $user->wallets()->get();
        if ($oldType === TransactionType::Transfer->value && preg_match('/\b(?:dari\s+)?(.+?)\s+ke\s+(.+)$/i', $residual, $wm)) {
            $src = $this->findExplicitWallet($user, $wm[1], $wallets);
            $dst = $this->findExplicitWallet($user, $wm[2], $wallets);
            if ($src && $dst && $src->id !== $dst->id) {
                $changes['wallet_id'] = $src->id;
                $changes['target_wallet_id'] = $dst->id;
                $changes['has_changes'] = true;
                $residual = trim(str_replace($wm[0], '', $residual));
            }
        } else {
            $walletMatch = $this->findExplicitWalletWithToken($user, $residual, $wallets);
            if ($walletMatch !== null) {
                $changes['wallet_id'] = $walletMatch['wallet']->id;
                $changes['has_changes'] = true;
                $residual = trim(preg_replace('/\b(?:dompet|wallet|akun|rekening)?\s*'.preg_quote($walletMatch['token'], '/').'\b/i', '', $residual, 1));
            }
        }

        // 8. Clean filler words; if meaningful text remains, update description
        $residual = preg_replace('/\b(jadi|menjadi|ke|nominal|jumlah|harga|amount|dompet|wallet|akun|rekening|tipe|jenis|tanggal|tgl|date|sebesar|rp|idr|di|pakai|pake|via|dari|untuk|buat)\b/i', '', $residual);
        $residual = trim((string) preg_replace('/[\s:=,-]+/', ' ', (string) $residual));

        if ($residual !== '') {
            $changes['description'] = ucwords(strtolower($residual));
            $changes['has_changes'] = true;
        }

        return $changes;
    }

    /**
     * Detect whether a message is intended as an internal wallet-to-wallet transfer command.
     */
    protected function looksLikeTransferCommand(User $user, string $text): bool
    {
        $lower = strtolower(trim($text));

        // Explicit internal move verbs always route to transfer handler
        if (preg_match('/^pindah(?:\s+saldo)?\b/i', $lower)) {
            return true;
        }

        $wallets = $user->wallets()->get();

        // "topup <targetWallet> ... dari <sourceWallet>"
        if (preg_match('/^top\s*up\s+(.+?)\s+dari\s+(.+)$/i', $lower, $m)) {
            $target = $this->findExplicitWallet($user, $m[1], $wallets);
            $source = $this->findExplicitWallet($user, $m[2], $wallets);

            return $target !== null && $source !== null;
        }

        // "transfer/tf <sourceWallet> ke <targetWallet>" (only when both sides match user's wallets; external transfers like "transfer 50rb ke budi bca" remain expenses)
        if (preg_match('/^(?:transfer|tf)\b(.+?)\s+ke\s+(.+)$/i', $lower, $m)) {
            $source = $this->findExplicitWallet($user, $m[1], $wallets);
            $target = $this->findExplicitWallet($user, $m[2], $wallets);

            return $source !== null && $target !== null;
        }

        return false;
    }

    /**
     * Revert the wallet balance effect of an existing transaction (must be called inside DB::transaction).
     */
    protected function revertTransactionBalances(Transaction $transaction): void
    {
        $type = $transaction->type instanceof TransactionType ? $transaction->type : TransactionType::from((string) $transaction->type);
        $amount = (float) $transaction->amount;

        if ($type->isTransfer()) {
            $fee = (float) ($transaction->admin_fee ?? 0);
            $feePayer = $transaction->fee_payer ?? 'source';

            if ($feePayer === 'destination') {
                $transaction->wallet?->increment('balance', $amount);
                $transaction->targetWallet?->decrement('balance', max(0, $amount - $fee));
            } else {
                $transaction->wallet?->increment('balance', $amount + $fee);
                $transaction->targetWallet?->decrement('balance', $amount);
            }
        } elseif ($type->isIncome()) {
            $transaction->wallet?->decrement('balance', $amount);
        } else {
            $transaction->wallet?->increment('balance', $amount);
        }
    }

    /**
     * Apply the wallet balance effect of a transaction (must be called inside DB::transaction).
     */
    protected function applyTransactionBalances(Transaction $transaction): void
    {
        $type = $transaction->type instanceof TransactionType ? $transaction->type : TransactionType::from((string) $transaction->type);
        $amount = (float) $transaction->amount;

        if ($type->isTransfer()) {
            $fee = (float) ($transaction->admin_fee ?? 0);
            $feePayer = $transaction->fee_payer ?? 'source';

            if ($feePayer === 'destination') {
                $transaction->wallet?->decrement('balance', $amount);
                $transaction->targetWallet?->increment('balance', max(0, $amount - $fee));
            } else {
                $transaction->wallet?->decrement('balance', $amount + $fee);
                $transaction->targetWallet?->increment('balance', $amount);
            }
        } elseif ($type->isIncome()) {
            $transaction->wallet?->increment('balance', $amount);
        } else {
            $transaction->wallet?->decrement('balance', $amount);
        }
    }

    /**
     * Format a list of transactions cleanly for WhatsApp with #IDs and subtotal.
     *
     * @param  Collection<int, Transaction>  $transactions
     */
    protected function formatTransactionList(string $header, Collection $transactions): string
    {
        $lines = [$header."\n"];
        $totalIncome = 0.0;
        $totalExpense = 0.0;

        foreach ($transactions as $txn) {
            $typeEnum = $txn->type instanceof TransactionType ? $txn->type : TransactionType::from((string) $txn->type);
            $icon = match ($typeEnum) {
                TransactionType::Income => '🟢',
                TransactionType::Transfer => '🔁',
                TransactionType::Expense => '🔴',
            };

            if ($typeEnum->isIncome()) {
                $totalIncome += (float) $txn->amount;
            } elseif ($typeEnum->isExpense()) {
                $totalExpense += (float) $txn->amount;
            }

            $dateStr = $txn->date ? Carbon::parse($txn->date)->translatedFormat('d M') : '-';
            $walletLabel = $typeEnum->isTransfer()
                ? ($txn->wallet?->name ?? '-').' -> '.($txn->targetWallet?->name ?? '-')
                : ($txn->wallet?->name ?? '-');
            $desc = $txn->description ?: '-';

            $lines[] = "{$icon} *#{$txn->id}* | {$dateStr} | *".$this->formatRupiah((float) $txn->amount)."*\n   {$desc} ({$walletLabel})";
        }

        $lines[] = '━━━━━━━━━━━━━━━';
        if ($totalIncome > 0) {
            $lines[] = '🟢 Masuk: '.$this->formatRupiah($totalIncome);
        }
        if ($totalExpense > 0) {
            $lines[] = '🔴 Keluar: '.$this->formatRupiah($totalExpense);
        }
        $lines[] = "\n_Detail: *#ID* | Edit: *edit #ID ...* | Hapus: *hapus #ID*_\n";
        $lines[] = self::BOT_SIGNATURE;

        return implode("\n", $lines);
    }

    /**
     * Fallback to Gemini AI for complex natural conversational Indonesian phrasing.
     *
     * @return array{amount: float, type: string, description: string, wallet_hint: ?string, category_hint: ?string}|null
     */
    protected function parseTextWithGemini(string $apiKey, string $text, User $user): ?array
    {
        $wallets = $user->wallets()->pluck('name')->implode(', ');
        $categories = Category::where(function ($q) use ($user) {
            $q->where('user_id', $user->id)->orWhereNull('user_id');
        })->pluck('name')->implode(', ');

        $prompt = "You are an Indonesian financial NLP parser. Parse this user message: \"{$text}\".
User's wallets: [{$wallets}].
User's categories: [{$categories}].

Return STRICTLY a JSON object with:
1. 'amount': (number, e.g. 25000)
2. 'type': 'expense' or 'income'
3. 'description': concise title in Indonesian
4. 'wallet_hint': best matching wallet from list or null
5. 'category_hint': best matching category from list or null

JSON only, no markdown.";

        try {
            $url = "https://generativelanguage.googleapis.com/v1beta/models/gemini-3.1-flash-lite:generateContent?key={$apiKey}";
            $res = Http::timeout(4)->post($url, [
                'contents' => [
                    ['parts' => [['text' => $prompt]]],
                ],
            ]);

            if ($res->successful()) {
                $raw = $res->json('candidates.0.content.parts.0.text');
                if (preg_match('/\{[\s\S]*\}/', $raw, $matches)) {
                    $json = json_decode($matches[0], true);
                    if (is_array($json) && ! empty($json['amount'])) {
                        return [
                            'amount' => (float) $json['amount'],
                            'type' => in_array($json['type'] ?? '', ['income', 'expense'], true) ? $json['type'] : 'expense',
                            'description' => $json['description'] ?? 'Transaksi',
                            'wallet_hint' => $json['wallet_hint'] ?? null,
                            'category_hint' => $json['category_hint'] ?? null,
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Gemini NLP text parse failed: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Match a Wallet explicitly mentioned in text (returns null if none mentioned).
     *
     * @param  Collection<int, Wallet>|null  $wallets
     */
    protected function findExplicitWallet(User $user, string $text, ?Collection $wallets = null): ?Wallet
    {
        $match = $this->findExplicitWalletWithToken($user, $text, $wallets);

        return $match['wallet'] ?? null;
    }

    /**
     * Match an explicit wallet mentioned in text along with the matched keyword token.
     *
     * @param  Collection<int, Wallet>|null  $wallets
     * @return array{wallet: Wallet, token: string}|null
     */
    protected function findExplicitWalletWithToken(User $user, string $text, ?Collection $wallets = null): ?array
    {
        $wallets = $wallets ?? $user->wallets()->get();
        if ($wallets->isEmpty() || trim($text) === '') {
            return null;
        }

        $lower = strtolower($text);

        $aliases = [
            'bca' => ['bca', 'bank central asia'],
            'mandiri' => ['mandiri', 'livin'],
            'bri' => ['bri', 'brimo'],
            'bni' => ['bni'],
            'gopay' => ['gopay', 'go-pay'],
            'ovo' => ['ovo'],
            'dana' => ['dana'],
            'shopeepay' => ['shopeepay', 'shopee pay'],
            'jago' => ['bank jago', 'jago'],
            'seabank' => ['seabank', 'sea bank'],
            'cash' => ['cash', 'tunai', 'kantong'],
            'tunai' => ['tunai', 'cash'],
        ];

        // 1. Exact/word-boundary match against wallet names first (longest name first)
        $sortedWallets = $wallets->sortByDesc(fn (Wallet $w) => strlen($w->name));
        foreach ($sortedWallets as $wallet) {
            $walletLower = strtolower(trim($wallet->name));
            if ($walletLower !== '' && preg_match('/\b'.preg_quote($walletLower, '/').'\b/i', $lower)) {
                return ['wallet' => $wallet, 'token' => $wallet->name];
            }
        }

        // 2. Alias match
        foreach ($sortedWallets as $wallet) {
            $walletLower = strtolower($wallet->name);
            foreach ($aliases as $key => $keywords) {
                if (str_contains($walletLower, $key)) {
                    foreach ($keywords as $kw) {
                        if (preg_match('/\b'.preg_quote($kw, '/').'\b/i', $lower)) {
                            return ['wallet' => $wallet, 'token' => $kw];
                        }
                    }
                }
            }
        }

        return null;
    }

    /**
     * Match a Wallet from text or return user's default/first wallet.
     */
    public function matchWallet(User $user, string $text): Wallet
    {
        $wallets = $user->wallets()->get();
        if ($wallets->isEmpty()) {
            return Wallet::create([
                'user_id' => $user->id,
                'name' => 'Utama',
                'type' => 'cash',
                'balance' => 0,
            ]);
        }

        $explicit = $this->findExplicitWallet($user, $text, $wallets);
        if ($explicit) {
            return $explicit;
        }

        return $wallets->first();
    }

    /**
     * Match an appropriate Category.
     */
    public function matchCategory(User $user, string $hint, $categories = null, string $type = 'expense'): Category
    {
        if ($categories === null) {
            $categories = Category::where(function ($q) use ($user) {
                $q->where('user_id', $user->id)->orWhereNull('user_id');
            })->get();
        }

        $lowerHint = strtolower($hint);

        $rules = [
            'Makanan & Minuman' => ['kopi', 'ngopi', 'makan', 'sarapan', 'lunch', 'dinner', 'resto', 'warung', 'cafe', 'mie', 'ayam', 'nasi', 'bakso', 'minum', 'snack', 'boba', 'martabak', 'roti', 'geprek', 'burger', 'pizza', 'sate'],
            'Transportasi' => ['bensin', 'pertamax', 'pertalite', 'solar', 'spbu', 'parkir', 'tol', 'ojol', 'grab', 'gojek', 'maxim', 'kereta', 'mrt', 'bus', 'bengkel', 'cuci mobil', 'cuci motor', 'service'],
            'Belanja Harian' => ['belanja', 'supermarket', 'indomaret', 'alfamart', 'hypermart', 'shopee', 'tokopedia', 'baju', 'celana', 'sepatu', 'mall', 'toko'],
            'Tagihan & Utilitas' => ['listrik', 'token', 'pln', 'pdam', 'air', 'wifi', 'indihome', 'biznet', 'pulsa', 'kuota', 'iuran', 'bpjs', 'sewa', 'kos', 'kontrakan'],
            'Gaji Pokok' => ['gaji', 'salary', 'upah', 'payroll'],
            'Freelance & Bonus' => ['freelance', 'project', 'proyek', 'bonus', 'dividen', 'cuan', 'side income'],
            'Kesehatan' => ['obat', 'dokter', 'apotek', 'rs', 'klinik', 'vitamin', 'medis'],
            'Hiburan' => ['nonton', 'bioskop', 'netflix', 'spotify', 'game', 'steam', 'topup game', 'liburan', 'hotel'],
        ];

        $typeCategories = $categories->filter(function ($c) use ($type) {
            $catType = is_string($c->type) ? $c->type : $c->type->value;

            return $catType === $type;
        });

        foreach ($rules as $categoryName => $keywords) {
            foreach ($keywords as $kw) {
                if (str_contains($lowerHint, $kw)) {
                    $found = $typeCategories->firstWhere('name', $categoryName);
                    if ($found) {
                        return $found;
                    }
                }
            }
        }

        // Direct name match within same transaction type
        foreach ($typeCategories as $cat) {
            if (str_contains($lowerHint, strtolower($cat->name))) {
                return $cat;
            }
        }

        // Fallback to first matching type
        $fallback = $typeCategories->first();

        if ($fallback) {
            return $fallback;
        }

        return Category::create([
            'user_id' => $user->id,
            'name' => $type === 'income' ? 'Pendapatan Lainnya' : 'Pengeluaran Lainnya',
            'type' => $type,
            'icon' => 'tag',
            'color' => '#10B981',
        ]);
    }

    /**
     * Atomically create transaction and update wallet balance.
     */
    protected function saveTransaction(User $user, Wallet $wallet, Category $category, float $amount, string $type, string $desc, string $date): Transaction
    {
        return DB::transaction(function () use ($user, $wallet, $category, $amount, $type, $desc, $date) {
            $txn = Transaction::create([
                'user_id' => $user->id,
                'wallet_id' => $wallet->id,
                'category_id' => $category->id,
                'amount' => $amount,
                'type' => $type,
                'date' => $date,
                'description' => $desc,
                'admin_fee' => 0,
                'fee_payer' => 'source',
            ]);

            if ($type === TransactionType::Income->value) {
                $wallet->increment('balance', $amount);
            } else {
                $wallet->decrement('balance', $amount);
            }

            return $txn;
        });
    }

    /**
     * Format current wallet balances.
     */
    public function formatBalanceResponse(User $user): string
    {
        $wallets = $user->wallets()->get();
        if ($wallets->isEmpty()) {
            return "📊 *Saldo Dompet SwanFlow*\n\nAnda belum memiliki dompet aktif. Silakan tambahkan dompet di aplikasi web SwanFlow.\n\n".self::BOT_SIGNATURE;
        }

        $lines = ["📊 *Ringkasan Saldo Dompet SwanFlow*\n"];
        $total = 0.0;

        foreach ($wallets as $w) {
            $bal = (float) $w->balance;
            $total += $bal;
            $lines[] = "• *{$w->name}:* ".$this->formatRupiah($bal);
        }

        $lines[] = '━━━━━━━━━━━━━━━';
        $lines[] = '💰 *Total Net Worth:* '.$this->formatRupiah($total)."\n";
        $lines[] = self::BOT_SIGNATURE;

        return implode("\n", $lines);
    }

    /**
     * Format transaction summary (today, yesterday, this week, or this month).
     */
    public function formatSummaryResponse(User $user, string $text = ''): string
    {
        $lower = strtolower($text);
        $query = Transaction::where('user_id', $user->id);

        if (str_contains($lower, 'kemarin')) {
            $label = 'Kemarin';
            $periodDisplay = now()->subDay()->translatedFormat('l, d F Y');
            $query->whereDate('date', now()->subDay()->toDateString());
        } elseif (str_contains($lower, 'minggu')) {
            $label = 'Minggu Ini';
            $start = now()->startOfWeek();
            $end = now()->endOfWeek();
            $periodDisplay = $start->translatedFormat('d M').' - '.$end->translatedFormat('d M Y');
            $query->whereBetween('date', [$start->toDateString(), $end->toDateString()]);
        } elseif (str_contains($lower, 'bulan')) {
            $label = 'Bulan Ini';
            $start = now()->startOfMonth();
            $end = now()->endOfMonth();
            $periodDisplay = now()->translatedFormat('F Y');
            $query->whereBetween('date', [$start->toDateString(), $end->toDateString()]);
        } else {
            $label = 'Hari Ini';
            $periodDisplay = now()->translatedFormat('l, d F Y');
            $query->whereDate('date', now()->toDateString());
        }

        $txns = $query->get();

        $income = (float) $txns->filter(fn (Transaction $t) => ($t->type instanceof TransactionType ? $t->type->value : $t->type) === 'income')->sum('amount');
        $expense = (float) $txns->filter(fn (Transaction $t) => ($t->type instanceof TransactionType ? $t->type->value : $t->type) === 'expense')->sum('amount');
        $transferCount = $txns->filter(fn (Transaction $t) => ($t->type instanceof TransactionType ? $t->type->value : $t->type) === 'transfer')->count();
        $net = $income - $expense;
        $count = $txns->count();

        $netPrefix = $net >= 0 ? '+' : '-';

        $reply = "📈 *Rekap Transaksi {$label}*\n".
            "📅 {$periodDisplay}\n\n".
            '🟢 *Pemasukan:* '.$this->formatRupiah($income)."\n".
            '🔴 *Pengeluaran:* '.$this->formatRupiah($expense)."\n".
            "⚖️ *Selisih Bersih:* {$netPrefix}".$this->formatRupiah(abs($net))."\n";

        if ($transferCount > 0) {
            $reply .= "🔁 *Transfer:* {$transferCount} kali\n";
        }

        $reply .= "🔢 *Total Transaksi:* {$count} catatan\n\n".
            self::BOT_SIGNATURE;

        return $reply;
    }

    /**
     * Format complete CRUD help and syntax guide.
     */
    public function formatHelpResponse(User $user): string
    {
        return "💡 *Panduan Chat SwanFlow Tracker*\n\n".
            "➕ *1. Catat Transaksi (Create):*\n".
            "• Pengeluaran: _kopi 25rb bca_ / _makan 35rb tunai kemarin_\n".
            "• Pemasukan: _gaji freelance 2.5jt mandiri_\n".
            "• Transfer: _transfer 500rb bca ke gopay_ (+ _admin 2500_)\n".
            "• Struk: kirim foto struk / screenshot QRIS\n\n".
            "📋 *2. Lihat & Cari (Read):*\n".
            "• _list_ / _list hari ini_ / _list bulan ini_\n".
            "• _list pengeluaran bca_ / _list 15_\n".
            "• _cari kopi_ (cari berdasarkan kata kunci)\n".
            "• _#12_ atau _detail #12_ (lihat detail transaksi)\n".
            "• _saldo_ (cek dompet) | _rekap_ / _rekap bulan ini_\n\n".
            "✏️ *3. Ubah Transaksi (Update):*\n".
            "• _edit #12 35rb_ (ubah nominal)\n".
            "• _edit terakhir jadi 40rb gopay_\n".
            "• _edit #12 keterangan Kopi Susu_\n".
            "• _edit #12 dompet mandiri_ / _edit #12 kategori transportasi_\n".
            "• _edit #12 tipe pemasukan_ / _edit #12 tanggal kemarin_\n\n".
            "🗑️ *4. Hapus Transaksi (Delete):*\n".
            "• _hapus #12_ (hapus & kembalikan saldo)\n".
            "• _hapus terakhir_ atau _undo_\n\n".
            self::BOT_SIGNATURE;
    }

    /**
     * Format numeric amount into Rupiah string.
     */
    protected function formatRupiah(float $amount): string
    {
        return 'Rp '.number_format($amount, 0, ',', '.');
    }

    /**
     * Call Google Gemini API with Vision multimodal payload for receipt reading.
     *
     * @param  array<string>  $categoryNames
     * @return array<string, mixed>|null
     */
    protected function callGeminiVision(string $apiKey, string $base64Image, string $mimeType, array $categoryNames): ?array
    {
        $categoriesListStr = implode(', ', $categoryNames);
        $systemPrompt = "You are an expert OCR and financial document analyzer specialized in Indonesian receipts, store bills, QRIS receipts, and mobile banking transfer proofs (BCA, Mandiri, BRI, BNI, GoPay, OVO, Dana, ShopeePay, Indomaret, Alfamart, Pertamina, cafes, restaurants).

Analyze the provided receipt/transfer image and extract the following JSON fields:
1. 'amount': (number) The total final amount paid or transferred (e.g. 45000).
2. 'date': (string, YYYY-MM-DD) Transaction date in strictly YYYY-MM-DD format. Assume year 2026 if missing.
3. 'merchant': (string) Store, merchant, restaurant, biller, or transfer recipient name.
4. 'description': (string) Clean concise description.
5. 'type': Either 'expense' or 'income'.
6. 'category_guess': Pick the best matching category from [{$categoriesListStr}, Makanan & Minuman, Transportasi, Belanja Harian, Tagihan & Utilitas, Hiburan, Kesehatan, Gaji Pokok, Freelance & Bonus].
7. 'notes': Any reference number or payment method (e.g. 'QRIS', 'BCA Mobile').

Return STRICTLY a valid JSON object only. No markdown formatting, no backticks, no preamble.";

        $models = ['gemini-3.1-flash-lite', 'gemini-3.8-flash', 'gemini-flash-latest'];

        foreach ($models as $model) {
            try {
                $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(6)->post($url, [
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [
                                ['text' => $systemPrompt],
                                [
                                    'inline_data' => [
                                        'mime_type' => $mimeType,
                                        'data' => $base64Image,
                                    ],
                                ],
                            ],
                        ],
                    ],
                ]);

                if ($response->successful()) {
                    $text = $response->json('candidates.0.content.parts.0.text');
                    if (preg_match('/\{[\s\S]*\}/', $text, $matches)) {
                        $decoded = json_decode($matches[0], true);
                        if (is_array($decoded) && isset($decoded['amount'])) {
                            return $decoded;
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("Gemini model {$model} failed in WhatsApp Service: ".$e->getMessage());
            }
        }

        return null;
    }
}
