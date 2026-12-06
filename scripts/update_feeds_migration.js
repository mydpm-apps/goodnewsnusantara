import fs from 'fs';

let code = fs.readFileSync('public/api/feeds.php', 'utf8');

const target = `        if (!in_array('article_url', $existingCols)) {
            $db->exec("ALTER TABLE \`feeds\` ADD COLUMN \`article_url\` VARCHAR(255) DEFAULT NULL");
        }`;

const rep = `        if (!in_array('article_url', $existingCols)) {
            $db->exec("ALTER TABLE \`feeds\` ADD COLUMN \`article_url\` VARCHAR(255) DEFAULT NULL");
        }
        if (!in_array('share_count', $existingCols)) {
            $db->exec("ALTER TABLE \`feeds\` ADD COLUMN \`share_count\` INT DEFAULT 0");
        }`;

if (code.includes(target)) {
    code = code.replace(target, rep);
    fs.writeFileSync('public/api/feeds.php', code, 'utf8');
    console.log('SUCCESS: Updated feeds.php column migration with share_count!');
} else {
    console.error('Target not found in feeds.php');
}
