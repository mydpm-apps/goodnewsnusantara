import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Cek apakah autolinkMentionsHashtags sudah ada
if (!content.includes('function autolinkMentionsHashtags')) {
  // Sisipkan di bawah baris <?php pertama
  const helperCode = `
if (!function_exists('autolinkMentionsHashtags')) {
    function autolinkMentionsHashtags($text) {
        if (empty($text)) return '';
        $escaped = htmlspecialchars($text);
        // Autolink #tagar
        $escaped = preg_replace('/#([a-zA-Z0-9_]+)/', '<a href="/feeds?topic=$1" class="font-bold text-[#E64A19] hover:underline" onclick="event.stopPropagation();">#$1</a>', $escaped);
        // Autolink @username
        $escaped = preg_replace('/@([a-zA-Z0-9_.-]+)/', '<a href="/profil/$1" class="font-bold text-blue-500 dark:text-blue-400 hover:underline" onclick="event.stopPropagation();">@$1</a>', $escaped);
        return nl2br($escaped);
    }
}
`;
  content = content.replace('<?php', '<?php' + helperCode);
  console.log('Added autolinkMentionsHashtags helper function');
}

fs.writeFileSync('public/index.php', content, 'utf8');
