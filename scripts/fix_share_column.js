import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

const target = `        // Fetch feeds — JOIN articles untuk mendapatkan views artikel, verified_badge user, dan subquery total views akun author
        $feedsList = [];
        try {`;

const replacement = `        // Ensure share_count columns exist before querying
        try {
            $db->exec("ALTER TABLE feeds ADD COLUMN share_count INT DEFAULT 0");
        } catch (\Exception $e) {}
        try {
            $db->exec("ALTER TABLE articles ADD COLUMN share_count INT DEFAULT 0");
        } catch (\Exception $e) {}

        // Fetch feeds — JOIN articles untuk mendapatkan views artikel, verified_badge user, dan subquery total views akun author
        $feedsList = [];
        try {`;

if (!code.includes(target)) {
    console.error('Target not found');
    process.exit(1);
}

code = code.replace(target, replacement);
fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Added auto-migration for share_count in index.php!');
