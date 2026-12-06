import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Modifikasi query Tab Gents ($stPF) agar mencakup collaborator
const targetQuery = 'SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (f.author_id = ? OR LOWER(f.author_username) = ?) AND (f.reply_to_id IS NULL OR f.reply_to_id = \'\') AND (f.status = \'active\' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100';

const replacementQuery = 'SELECT f.*, u.verified_badge FROM feeds f LEFT JOIN users u ON LOWER(u.username) = LOWER(f.author_username) WHERE (f.author_id = ? OR LOWER(f.author_username) = ? OR f.collaborator_id = ? OR LOWER(f.collaborator_username) = ?) AND (f.reply_to_id IS NULL OR f.reply_to_id = \'\') AND (f.status = \'active\' OR f.status IS NULL) ORDER BY f.created_at DESC LIMIT 100';

if (content.includes(targetQuery)) {
  content = content.replace(targetQuery, replacementQuery);
  // Also update execute parameters
  content = content.replace('$stPF->execute([$uIdClean, $uNameClean]);', '$stPF->execute([$uIdClean, $uNameClean, $uIdClean, $uNameClean]);');
  console.log('Successfully updated stPF query for collaborator!');
} else {
  console.log('Warning: targetQuery stPF not found or already patched.');
}

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Saved index.php stPF patch');
