import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

const mainTag = `<main class="flex-1 max-w-7xl mx-auto px-4 py-6 w-full">`;
if (!content.includes(mainTag)) {
  console.error('mainTag NOT found!');
  process.exit(1);
}

const herGateVar = `<?php
  $isFemaleUser = false;
  if (!empty($currentUser['id'])) {
      $uGender = strtolower(trim($currentUser['gender'] ?? ''));
      if ($uGender === '' && isset($db)) {
          try {
              $stGen = $db->prepare("SELECT gender FROM users WHERE id = ? LIMIT 1");
              $stGen->execute([$currentUser['id']]);
              $uGender = strtolower(trim($stGen->fetchColumn() ?: ''));
          } catch (Exception $e) {}
      }
      if (in_array($uGender, ['perempuan', 'female', 'wanita', 'p'], true)) {
          $isFemaleUser = true;
      }
  }
  $isHerLocked = (!$isFemaleUser && (
    strcasecmp($categoryParam ?? '', 'HER') === 0 ||
    (!empty($article) && strcasecmp($article['category'] ?? '', 'HER') === 0)
  ));
?>`;

const lockOverlayHtml = `<?php if (!empty($isHerLocked)): ?>
  <div class="relative my-6 rounded-3xl border border-rose-200 dark:border-rose-900/50 bg-white/95 dark:bg-zinc-900/95 p-6 sm:p-10 text-center shadow-lg max-w-xl mx-auto z-30">
    <div class="w-14 h-14 mx-auto mb-4 rounded-2xl bg-rose-50 dark:bg-rose-950/50 text-rose-600 flex items-center justify-center">
      <svg class="w-7 h-7" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
    </div>
    <h2 class="text-lg sm:text-xl font-black text-zinc-900 dark:text-zinc-100 mb-2">Konten Khusus Perempuan (Her)</h2>
    <p class="text-xs sm:text-sm text-zinc-600 dark:text-zinc-400 leading-relaxed mb-5">
      Halaman dan artikel di kategori <strong>Her</strong> terkunci dan disensor dari akses umum. Konten hanya dapat dibuka tanpa sensor oleh akun dengan data profil <strong>Perempuan</strong>.
    </p>
    <?php if (!$currentUser): ?>
      <a href="/studio/?tab=login&redirect=<?= urlencode($_SERVER['REQUEST_URI'] ?? '/news?category=HER') ?>" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-full bg-[#CC0000] hover:bg-[#b00000] text-white text-xs sm:text-sm font-bold shadow-sm transition">
        Masuk untuk Membuka
      </a>
    <?php else: ?>
      <a href="/studio/?tab=profile" class="inline-flex items-center gap-2 px-6 py-2.5 rounded-full bg-zinc-900 dark:bg-white text-white dark:text-zinc-900 text-xs sm:text-sm font-bold shadow-sm transition">
        Perbarui Profil (Jenis Kelamin)
      </a>
    <?php endif; ?>
  </div>
  <div class="blur-md select-none pointer-events-none opacity-45" aria-hidden="true">
<?php endif; ?>`;

content = content.replace(mainTag, `${herGateVar}\n${mainTag}\n${lockOverlayHtml}`);

const closeMain = `</main>`;
const lastMainIdx = content.indexOf(closeMain, content.indexOf(mainTag));
if (lastMainIdx !== -1) {
  content = content.slice(0, lastMainIdx) + `<?php if (!empty($isHerLocked)): ?></div><?php endif; ?>\n` + content.slice(lastMainIdx);
}

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Successfully added Her censor/lock gate to public/index.php');
