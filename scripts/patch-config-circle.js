import fs from 'fs';

let config = fs.readFileSync('public/api/config.php', 'utf8');

const circleSchema = `
        // 13. Circles (Komunitas)
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`circles\` (
            \`id\` VARCHAR(100) PRIMARY KEY,
            \`username\` VARCHAR(100) NOT NULL UNIQUE,
            \`name\` VARCHAR(150) NOT NULL,
            \`category\` VARCHAR(100) DEFAULT 'Umum',
            \`description\` TEXT DEFAULT NULL,
            \`avatar\` TEXT DEFAULT NULL,
            \`banner\` TEXT DEFAULT NULL,
            \`creator_id\` VARCHAR(100) NOT NULL,
            \`member_count\` INT DEFAULT 1,
            \`created_at\` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // 14. Circle Members
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`circle_members\` (
            \`circle_id\` VARCHAR(100) NOT NULL,
            \`user_id\` VARCHAR(100) NOT NULL,
            \`role\` VARCHAR(50) DEFAULT 'member',
            \`joined_at\` DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (\`circle_id\`, \`user_id\`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // 15. Circle Schedules
        $pdo->exec("CREATE TABLE IF NOT EXISTS \`circle_schedules\` (
            \`id\` VARCHAR(100) PRIMARY KEY,
            \`circle_id\` VARCHAR(100) NOT NULL,
            \`title\` VARCHAR(200) NOT NULL,
            \`description\` TEXT DEFAULT NULL,
            \`event_date\` DATETIME NOT NULL,
            \`location\` VARCHAR(200) DEFAULT 'Online / Gents',
            \`created_by\` VARCHAR(100) NOT NULL,
            \`created_at\` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
`;

if (!config.includes('CREATE TABLE IF NOT EXISTS `circles`')) {
  // Sisipkan sebelum penutup initDatabase atau setelah tabel reports
  const target = 'CREATE TABLE IF NOT EXISTS `reports`';
  if (config.includes(target)) {
    const idx = config.indexOf('ENGINE=InnoDB', config.indexOf(target));
    const endOfTable = config.indexOf(';");', idx) + 3;
    config = config.slice(0, endOfTable) + '\n' + circleSchema + config.slice(endOfTable);
    console.log('✅ Added circles, circle_members, circle_schedules tables to config.php');
  } else {
    console.log('⚠️ Target reports table not found');
  }
}

// Tambah kolom circle_id & circle_username di feeds
const alterFeedsCircle = `
        try { $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`circle_id\` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
        try { $pdo->exec("ALTER TABLE \`feeds\` ADD COLUMN \`circle_username\` VARCHAR(100) DEFAULT NULL"); } catch (Exception $e) {}
`;
if (!config.includes('ADD COLUMN `circle_id`')) {
  const altTarget = 'collaborator_id';
  if (config.includes(altTarget)) {
    const lineEnd = config.indexOf('\n', config.indexOf(altTarget));
    config = config.slice(0, lineEnd + 1) + alterFeedsCircle + config.slice(lineEnd + 1);
    console.log('✅ Added circle_id & circle_username alter statements for feeds');
  }
}

fs.writeFileSync('public/api/config.php', config, 'utf8');
