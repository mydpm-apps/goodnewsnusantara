import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Replace di renderProfileFeedCard & feed stream
const oldContentP = '<?= nl2br(htmlspecialchars($fContent)) ?>';
const newContentP = '<?= autolinkMentionsHashtags($fContent) ?>';

if (content.includes(oldContentP)) {
  content = content.replaceAll(oldContentP, newContentP);
  console.log('Replaced nl2br with autolinkMentionsHashtags!');
}

fs.writeFileSync('public/index.php', content, 'utf8');
