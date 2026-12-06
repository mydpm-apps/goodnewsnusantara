<?php
require_once __DIR__ . '/config.php';

header('Content-Type: application/json; charset=UTF-8');

const MAX_REFERRALS_PER_USER = 10;

try {
    $db = getDBConnection();

    $db->exec("
        CREATE TABLE IF NOT EXISTS `referrals` (
            `id` VARCHAR(100) PRIMARY KEY,
            `referrer_user_id` VARCHAR(100) NOT NULL,
            `referral_code` VARCHAR(50) NOT NULL,
            `referred_user_id` VARCHAR(100) NOT NULL,
            `referred_name` VARCHAR(150) DEFAULT '',
            `referred_username` VARCHAR(100) DEFAULT '',
            `reward_amount` INT DEFAULT 0,
            `status` VARCHAR(30) DEFAULT 'registered',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_ref_referrer` (`referrer_user_id`),
            INDEX `idx_ref_code` (`referral_code`),
            UNIQUE KEY `uniq_referred_user` (`referred_user_id`)
        )
    ");

    $method = $_SERVER['REQUEST_METHOD'];

    if ($method === 'GET') {
        $userId = trim($_GET['user_id'] ?? '');
        if ($userId === '') {
            http_response_code(400);
            echo json_encode(['error' => 'user_id is required']);
            exit;
        }

        $stmt = $db->prepare("
            SELECT id, referrer_user_id, referral_code, referred_user_id, referred_name, referred_username, reward_amount, status, created_at
            FROM `referrals`
            WHERE `referrer_user_id` = ?
            ORDER BY `created_at` DESC
            LIMIT " . MAX_REFERRALS_PER_USER
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $totalReward = 0;
        foreach ($rows as &$r) {
            $r['reward_amount'] = (int)$r['reward_amount'];
            $totalReward += $r['reward_amount'];
        }

        echo json_encode([
            'total_invited' => count($rows),
            'max_invited' => MAX_REFERRALS_PER_USER,
            'total_reward' => $totalReward,
            'referrals' => $rows,
        ]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?: [];
        $referrerUserId = trim($input['referrer_user_id'] ?? '');
        $referralCode = strtoupper(trim($input['referral_code'] ?? ''));
        $referredUserId = trim($input['referred_user_id'] ?? '');
        $referredName = trim($input['referred_name'] ?? '');
        $referredUsername = trim($input['referred_username'] ?? '');
        $rewardAmount = (int)($input['reward_amount'] ?? 0);

        if ($referrerUserId === '' || $referredUserId === '' || $referralCode === '') {
            http_response_code(400);
            echo json_encode(['error' => 'referrer_user_id, referral_code, and referred_user_id are required']);
            exit;
        }

        if ($referrerUserId === $referredUserId) {
            http_response_code(400);
            echo json_encode(['error' => 'Self-referral is not allowed']);
            exit;
        }

        $cntStmt = $db->prepare("SELECT COUNT(*) FROM `referrals` WHERE `referrer_user_id` = ?");
        $cntStmt->execute([$referrerUserId]);
        $currentCount = (int)$cntStmt->fetchColumn();

        if ($currentCount >= MAX_REFERRALS_PER_USER) {
            echo json_encode([
                'success' => false,
                'limit_reached' => true,
                'message' => 'Batas maksimal ' . MAX_REFERRALS_PER_USER . ' pengguna referral telah tercapai.',
            ]);
            exit;
        }

        $id = 'ref-' . uniqid();
        $stmt = $db->prepare("
            INSERT IGNORE INTO `referrals`
            (`id`, `referrer_user_id`, `referral_code`, `referred_user_id`, `referred_name`, `referred_username`, `reward_amount`, `status`)
            VALUES (?, ?, ?, ?, ?, ?, ?, 'registered')
        ");
        $stmt->execute([$id, $referrerUserId, $referralCode, $referredUserId, $referredName, $referredUsername, $rewardAmount]);

        echo json_encode([
            'success' => true,
            'total_invited' => $currentCount + 1,
            'max_invited' => MAX_REFERRALS_PER_USER,
        ]);
        exit;
    }

    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => $e->getMessage()]);
}
