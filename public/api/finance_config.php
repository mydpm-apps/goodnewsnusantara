<?php
/**
 * Konfigurasi Database Keuangan Terpisah (gentsPay)
 * Menggunakan SQLite terisolasi dari database utama Gents,
 * namun tetap ikut dalam 1 file backup Studio.
 */

define('GENTSPAY_MAX_BALANCE', 500000);

function getFinanceDBConnection(): PDO {
    // Simpan SQLite di luar folder public/ agar tidak bisa diakses via HTTP
    $dbDir = dirname(__DIR__, 2) . '/finance_db';
    if (!is_dir($dbDir)) {
        @mkdir($dbDir, 0755, true);
    }
    $dbPath = $dbDir . '/gentspay.sqlite';
    $legacyPath = __DIR__ . '/finance_db/gentspay.sqlite';
    if (!file_exists($dbPath) && file_exists($legacyPath)) {
        @rename($legacyPath, $dbPath);
    }
    $pdo = new PDO('sqlite:' . $dbPath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10
    ]);
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA busy_timeout = 5000;');

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS gentspay_wallets (
            user_id TEXT PRIMARY KEY,
            balance INTEGER NOT NULL DEFAULT 0,
            pin_hash TEXT NOT NULL DEFAULT '',
            bank_name TEXT NOT NULL DEFAULT '',
            account_number TEXT NOT NULL DEFAULT '',
            updated_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_transactions (
            id TEXT PRIMARY KEY,
            sender_id TEXT NOT NULL,
            receiver_id TEXT NOT NULL,
            type TEXT NOT NULL,
            amount INTEGER NOT NULL,
            note TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'success',
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_withdrawals (
            id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL,
            amount INTEGER NOT NULL,
            bank_name TEXT NOT NULL,
            account_number TEXT NOT NULL,
            account_name TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT 'pending',
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_topups (
            id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL,
            amount INTEGER NOT NULL,
            method TEXT NOT NULL DEFAULT 'transfer_manual',
            proof_note TEXT DEFAULT '',
            status TEXT NOT NULL DEFAULT 'pending',
            created_at TEXT NOT NULL,
            verified_at TEXT DEFAULT ''
        );
        CREATE TABLE IF NOT EXISTS gentspay_gifts (
            id TEXT PRIMARY KEY,
            sender_id TEXT NOT NULL,
            receiver_id TEXT NOT NULL,
            target_type TEXT NOT NULL DEFAULT 'profile',
            target_id TEXT DEFAULT '',
            amount INTEGER NOT NULL,
            platform_fee INTEGER NOT NULL DEFAULT 0,
            net_amount INTEGER NOT NULL DEFAULT 0,
            message TEXT DEFAULT '',
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_plans (
            id TEXT PRIMARY KEY,
            creator_id TEXT NOT NULL,
            target_type TEXT NOT NULL DEFAULT 'creator',
            target_id TEXT DEFAULT '',
            title TEXT NOT NULL,
            price INTEGER NOT NULL,
            duration_days INTEGER NOT NULL DEFAULT 30,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_subscriptions (
            id TEXT PRIMARY KEY,
            subscriber_id TEXT NOT NULL,
            creator_id TEXT NOT NULL,
            plan_id TEXT NOT NULL,
            target_type TEXT NOT NULL DEFAULT 'creator',
            target_id TEXT DEFAULT '',
            amount_paid INTEGER NOT NULL,
            platform_fee INTEGER NOT NULL DEFAULT 0,
            status TEXT NOT NULL DEFAULT 'active',
            started_at TEXT NOT NULL,
            expires_at TEXT NOT NULL
        );
    ");

    // Migrasi aman untuk database yang sudah ada
    foreach ([
        "ALTER TABLE gentspay_wallets ADD COLUMN is_enabled INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE gentspay_wallets ADD COLUMN failed_pin_attempts INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE gentspay_wallets ADD COLUMN is_blocked INTEGER NOT NULL DEFAULT 0",
        "ALTER TABLE gentspay_wallets ADD COLUMN pay_number TEXT DEFAULT ''",
        "ALTER TABLE gentspay_wallets ADD COLUMN pay_number_updated_at TEXT DEFAULT ''",
        "ALTER TABLE gentspay_wallets ADD COLUMN pending_payout_balance INTEGER NOT NULL DEFAULT 0"
    ] as $alterSql) {
        try {
            $pdo->exec($alterSql);
        } catch (PDOException $e) {
            // Kolom sudah ada
        }
    }

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS gentspay_audit_logs (
            id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL,
            action TEXT NOT NULL,
            ip_address TEXT DEFAULT '',
            details TEXT DEFAULT '',
            created_at TEXT NOT NULL
        );
        CREATE TABLE IF NOT EXISTS gentspay_bank_accounts (
            id TEXT PRIMARY KEY,
            user_id TEXT NOT NULL,
            account_role TEXT NOT NULL DEFAULT 'customer',
            label TEXT NOT NULL,
            bank_name TEXT NOT NULL,
            account_number TEXT NOT NULL,
            account_name TEXT NOT NULL,
            is_active INTEGER NOT NULL DEFAULT 1,
            created_at TEXT NOT NULL
        );
    ");
    $cntVault = (int)$pdo->query("SELECT COUNT(*) FROM gentspay_bank_accounts WHERE account_role = 'vault'")->fetchColumn();
    if ($cntVault === 0) {
        $nowVault = date('Y-m-d H:i:s');
        $pdo->exec("
            INSERT INTO gentspay_bank_accounts (id, user_id, account_role, label, bank_name, account_number, account_name, is_active, created_at) VALUES
            ('vault_bca', 'SYSTEM_VAULT', 'vault', 'BCA - Admin gentsPay', 'BCA', 'Admin gentsPay', 'Admin gentsPay', 1, '{$nowVault}'),
            ('vault_bri', 'SYSTEM_VAULT', 'vault', 'BRI - Admin gentsPay', 'BRI', 'Admin gentsPay', 'Admin gentsPay', 1, '{$nowVault}'),
            ('vault_mandiri', 'SYSTEM_VAULT', 'vault', 'Mandiri - Admin gentsPay', 'Mandiri', 'Admin gentsPay', 'Admin gentsPay', 1, '{$nowVault}'),
            ('vault_ewallet', 'SYSTEM_VAULT', 'vault', 'DANA / E-Wallet - 085852488293', 'DANA / E-Wallet', '085852488293', 'Admin gentsPay', 1, '{$nowVault}');
        ");
    }

    return $pdo;
}

function logFinanceAudit(PDO $fdb, string $userId, string $action, string $details = ''): void {
    $ip = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '';
    $st = $fdb->prepare("INSERT INTO gentspay_audit_logs (id, user_id, action, ip_address, details, created_at) VALUES (?, ?, ?, ?, ?, ?)");
    $st->execute([uniqid('gp_log_', true), $userId, $action, (string)$ip, $details, date('Y-m-d H:i:s')]);
}

function generateUniquePayNumber(PDO $fdb): string {
    for ($i = 0; $i < 10; $i++) {
        $num = (string)random_int(1000000000, 9999999999);
        $chk = $fdb->prepare("SELECT 1 FROM gentspay_wallets WHERE pay_number = ? LIMIT 1");
        $chk->execute([$num]);
        if (!$chk->fetchColumn()) return $num;
    }
    return (string)random_int(1000000000, 9999999999);
}

function ensureFinanceWallet(PDO $fdb, string $userId): array {
    $st = $fdb->prepare("SELECT * FROM gentspay_wallets WHERE user_id = ? LIMIT 1");
    $st->execute([$userId]);
    $row = $st->fetch();
    if (!$row) {
        $now = date('Y-m-d H:i:s');
        $payNum = generateUniquePayNumber($fdb);
        $ins = $fdb->prepare("INSERT OR IGNORE INTO gentspay_wallets (user_id, balance, pin_hash, is_enabled, failed_pin_attempts, is_blocked, pay_number, updated_at) VALUES (?, 0, '', 0, 0, 0, ?, ?)");
        $ins->execute([$userId, $payNum, $now]);
        $row = [
            'user_id' => $userId,
            'balance' => 0,
            'pin_hash' => '',
            'is_enabled' => 0,
            'failed_pin_attempts' => 0,
            'is_blocked' => 0,
            'pay_number' => $payNum,
            'pay_number_updated_at' => '',
            'updated_at' => $now
        ];
    } elseif (empty($row['pay_number'])) {
        $payNum = generateUniquePayNumber($fdb);
        $fdb->prepare("UPDATE gentspay_wallets SET pay_number = ? WHERE user_id = ?")->execute([$payNum, $userId]);
        $row['pay_number'] = $payNum;
    }
    return $row;
}
