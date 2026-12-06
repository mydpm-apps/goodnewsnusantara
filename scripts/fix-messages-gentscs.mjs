import fs from 'fs';

let m = fs.readFileSync('public/api/messages.php', 'utf8');

const re = /if\s*\(\!\$otherUser\)\s*\{\s*http_response_code\(404\);\s*echo json_encode\(\["success" => false, "message" => "Pengguna tujuan tidak ditemukan\."\]\);\s*exit\(\);\s*\}/;

const replacement = `if (!$otherUser && strtolower($otherUsernameParam ?? '') === 'gentscs') {
            try {
                $csId = 'user-gentscs-official';
                $db->prepare("INSERT IGNORE INTO users (id, name, username, email, role, status, verified_badge, bio, created_at) VALUES (?, 'gents CS', 'gentscs', 'cs@gents.my.id', 'admin', 'active', 'blue', 'Layanan Aduan & Bantuan Resmi gentsPay', NOW())")->execute([$csId]);
                $uSt->execute([$otherUsernameParam]);
                $otherUser = $uSt->fetch();
            } catch (Exception $eCs) {}
        }

        if (!$otherUser) {
            http_response_code(404);
            echo json_encode(["success" => false, "message" => "Pengguna tujuan tidak ditemukan."]);
            exit();
        }`;

if (!re.test(m)) {
  console.error('Regex NOT matched in messages.php!');
  process.exit(1);
}
m = m.replace(re, replacement);
fs.writeFileSync('public/api/messages.php', m, 'utf8');
console.log('Updated public/api/messages.php to auto-create gentscs.');
