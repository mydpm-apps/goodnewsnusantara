import fs from 'fs';

let c = fs.readFileSync('public/index.php', 'utf8');

// 1. Add floating gents CS button on /gentsPay right before </body>
const bodyClose = '</body>';
const gentsCsFloatingHtml = `
  <?php if (stripos($_SERVER['REQUEST_URI'] ?? '', 'gentspay') !== false || ($viewParam ?? '') === 'gentspay'): ?>
    <?php
      // Pastikan akun resmi terverifikasi gents CS tersedia di tabel users
      if (isset($db)) {
          try {
              $stChkCs = $db->prepare("SELECT id FROM users WHERE LOWER(username) = 'gentscs' LIMIT 1");
              $stChkCs->execute();
              if (!$stChkCs->fetchColumn()) {
                  $csId = 'user-gentscs-official';
                  $db->prepare("INSERT IGNORE INTO users (id, name, username, email, password_hash, role, status, verified_badge, bio, created_at) VALUES (?, 'gents CS', 'gentscs', 'cs@gents.my.id', '', 'admin', 'active', 'blue', 'Layanan Aduan & Bantuan Resmi gentsPay', NOW())")->execute([$csId]);
              }
          } catch (Exception $eCs) {}
      }
      $gentsCsUrl = $currentUser ? '/pesan?to=gentscs' : ('/studio/?tab=login&redirect=' . urlencode('/pesan?to=gentscs'));
    ?>
    <a href="<?= htmlspecialchars($gentsCsUrl) ?>"
       class="fixed bottom-20 md:bottom-6 right-4 sm:right-6 z-40 inline-flex items-center gap-2 px-4 py-2.5 rounded-full bg-zinc-900 dark:bg-white text-white dark:text-zinc-900 hover:bg-[#CC0000] dark:hover:bg-[#CC0000] dark:hover:text-white text-xs sm:text-sm font-extrabold shadow-xl border border-zinc-700/40 dark:border-zinc-200 transition-all hover:scale-105 active:scale-95"
       title="Aduan Layanan gentsPay (gents CS)">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 10h.01M12 10h.01M16 10h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
      <span>gents CS</span>
      <svg class="w-3.5 h-3.5 text-sky-400 shrink-0" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l2.9 2.2 3.6-.3.9 3.5 3.1 1.9-1.1 3.4 1.1 3.4-3.1 1.9-.9 3.5-3.6-.3L12 22l-2.9-2.2-3.6.3-.9-3.5-3.1-1.9 1.1-3.4-1.1-3.4 3.1-1.9.9-3.5 3.6.3L12 2zm-1.2 13.2l5.2-5.2-1.4-1.4-3.8 3.8-1.8-1.8-1.4 1.4 3.2 3.2z"/></svg>
    </a>
  <?php endif; ?>
</body>`;

if (!c.includes('gents CS')) {
  c = c.replace(bodyClose, gentsCsFloatingHtml);
  fs.writeFileSync('public/index.php', c, 'utf8');
  console.log('Added floating gents CS button for /gentsPay in public/index.php');
} else {
  console.log('gents CS already present in public/index.php');
}
