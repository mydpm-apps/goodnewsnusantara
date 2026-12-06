import fs from 'fs';

let content = fs.readFileSync('public/api/config.php', 'utf8');

// 1. Tambahkan pengecekan kolom baru di tabel feeds dan topics
const feedAlterTarget = `        // 8. Topics`;
const feedAlterCode = `        // Alter feeds untuk Kolaborator dan Mentions jika belum ada
        try {
            $colFeeds = $pdo->query("SHOW COLUMNS FROM \`feeds\`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('collaborator_id', $colFeeds)) {
                $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`collaborator_id\` VARCHAR(100) DEFAULT NULL");
            }
            if (!in_array('collaborator_username', $colFeeds)) {
                $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`collaborator_username\` VARCHAR(100) DEFAULT NULL");
            }
            if (!in_array('collaborator_name', $colFeeds)) {
                $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`collaborator_name\` VARCHAR(150) DEFAULT NULL");
            }
            if (!in_array('collaborator_avatar', $colFeeds)) {
                $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`collaborator_avatar\` TEXT DEFAULT NULL");
            }
            if (!in_array('mentions', $colFeeds)) {
                $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`mentions\` LONGTEXT DEFAULT NULL");
            }
        } catch (Exception $exFCols) {}

        // 8. Topics`;

content = content.replace(feedAlterTarget, feedAlterCode);

// 2. Tambahkan kolom article_count di topics jika belum ada
const topicAlterTarget = `        // 9. Follows`;
const topicAlterCode = `        try {
            $colTopics = $pdo->query("SHOW COLUMNS FROM \`topics\`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('article_count', $colTopics)) {
                $pdo->exec("ALTER TABLE \`topics\` ADD COLUMN \`article_count\` INT DEFAULT 0");
            }
        } catch (Exception $exTCols) {}

        // 9. Follows`;

content = content.replace(topicAlterTarget, topicAlterCode);

// 3. Tambahkan tabel reports setelah tabel direct_messages
const dmTarget = `        // 12. Direct Messages (Pesan Privat antar Pengguna)
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`direct_messages\` (
            \`id\` VARCHAR(100) PRIMARY KEY,
            \`sender_id\` VARCHAR(100) NOT NULL,
            \`receiver_id\` VARCHAR(100) NOT NULL,
            \`message\` TEXT NOT NULL,
            \`media_url\` VARCHAR(255) DEFAULT NULL,
            \`is_read\` TINYINT(1) DEFAULT 0,
            \`created_at\` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX \`idx_dm_sender_recv\` (\`sender_id\`, \`receiver_id\`, \`created_at\`),
            INDEX \`idx_dm_receiver_read\` (\`receiver_id\`, \`is_read\`),
            INDEX \`idx_dm_created\` (\`created_at\`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");`;

const dmAndReportsCode = `        // 12. Direct Messages (Pesan Privat antar Pengguna)
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`direct_messages\` (
            \`id\` VARCHAR(100) PRIMARY KEY,
            \`sender_id\` VARCHAR(100) NOT NULL,
            \`receiver_id\` VARCHAR(100) NOT NULL,
            \`message\` TEXT NOT NULL,
            \`media_url\` VARCHAR(255) DEFAULT NULL,
            \`is_read\` TINYINT(1) DEFAULT 0,
            \`created_at\` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX \`idx_dm_sender_recv\` (\`sender_id\`, \`receiver_id\`, \`created_at\`),
            INDEX \`idx_dm_receiver_read\` (\`receiver_id\`, \`is_read\`),
            INDEX \`idx_dm_created\` (\`created_at\`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // 13. Reports (Pelaporan Akun, Artikel, Postingan, Balasan, Pesan, Loker)
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`reports\` (
            \`id\` VARCHAR(100) PRIMARY KEY,
            \`target_type\` VARCHAR(50) NOT NULL, -- 'account', 'article', 'post', 'reply', 'message', 'loker'
            \`target_id\` VARCHAR(100) NOT NULL,
            \`target_title\` VARCHAR(255) DEFAULT NULL,
            \`target_url\` VARCHAR(255) DEFAULT NULL,
            \`reporter_id\` VARCHAR(100) DEFAULT NULL,
            \`reporter_username\` VARCHAR(100) DEFAULT NULL,
            \`reporter_ip\` VARCHAR(50) NOT NULL,
            \`reason\` VARCHAR(100) NOT NULL,
            \`notes\` TEXT DEFAULT NULL,
            \`status\` VARCHAR(50) DEFAULT 'pending', -- 'pending', 'reviewed', 'resolved', 'dismissed'
            \`action_taken\` TEXT DEFAULT NULL,
            \`created_at\` DATETIME DEFAULT CURRENT_TIMESTAMP,
            INDEX \`idx_report_target\` (\`target_type\`, \`target_id\`),
            INDEX \`idx_report_status\` (\`status\`, \`created_at\`),
            INDEX \`idx_report_reporter\` (\`reporter_id\`, \`reporter_ip\`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");`;

content = content.replace(dmTarget, dmAndReportsCode);

fs.writeFileSync('public/api/config.php', content, 'utf8');
console.log('Successfully updated config.php schema definitions!');
