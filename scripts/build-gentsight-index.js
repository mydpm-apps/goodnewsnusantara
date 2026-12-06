import fs from 'fs';

const adminCode = fs.readFileSync('public/gentsight/admin/index.php', 'utf8');

// 1. Ambil bagian logika PHP di bagian atas
// Dari baris awal sampai sebelum $pageTitle = 'Admin Portal - gentsight';
const logicEnd = adminCode.indexOf("$pageTitle = 'Admin Portal - gentsight';");
let phpLogic = adminCode.substring(0, logicEnd);

// Sesuaikan path require_once di logika PHP
phpLogic = phpLogic.replace("__DIR__ . '/../includes/auth.php'", "__DIR__ . '/includes/auth.php'");
phpLogic = phpLogic.replace('header("Location: index.php?tab=withdrawals")', 'header("Location: /gentsight/index.php?tab=withdrawals")');

// 2. Ambil bagian tab content (dari TAB 1: PROYEK sampai akhir)
const tabContentStart = adminCode.indexOf('<!-- TAB 1: PROYEK -->');
let tabContent = adminCode.substring(tabContentStart);

// Hapus tag penutup </main> atau yang di-footer lama jika ada di akhir
tabContent = tabContent.replace(/<\/div>\s*<\/main>\s*<\?php\s*require_once\s*__DIR__\s*\.\s*['"]\/..\/includes\/footer\.php['"];\s*\?>/g, '');
tabContent = tabContent.replace(/<\?php\s*require_once\s*__DIR__\s*\.\s*['"]\/..\/includes\/footer\.php['"];\s*\?>/g, '');

// Ganti tautan admin internal agar mengarah langsung ke /gentsight/...
tabContent = tabContent.replace(/href="proyek-baru\.php"/g, 'href="/gentsight/proyek-baru.php"');
tabContent = tabContent.replace(/href="proyek-detail\.php\?id=/g, 'href="/gentsight/proyek-detail.php?id=');
tabContent = tabContent.replace(/href="keuangan-dompet-baru\.php"/g, 'href="/gentsight/keuangan-dompet-baru.php"');
tabContent = tabContent.replace(/href="keuangan-transaksi-baru\.php"/g, 'href="/gentsight/keuangan-transaksi-baru.php"');
tabContent = tabContent.replace(/href="users-edit\.php\?id=/g, 'href="/gentsight/users-edit.php?id=');

// 3. Susun Tampilan Baru 2 Kolom (Sidebar Kiri + Konten Kanan)
const newIndexCode = `${phpLogic}
$pageTitle = 'Gentsight - KOL & Creator Management';
require_once __DIR__ . '/includes/header.php';
?>

<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
    <!-- ============================================== -->
    <!-- KOLOM 1 (KIRI): SIDEBAR MENU GENTSIGHT (3 / 12) -->
    <!-- ============================================== -->
    <aside class="lg:col-span-3 space-y-4">
        <!-- Card Profil & Status -->
        <div class="p-4 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-2xs">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-full bg-red-100 text-[#CC0000] font-black text-sm flex items-center justify-center border border-red-200 shrink-0">
                    G
                </div>
                <div class="min-w-0 flex-1">
                    <h3 class="text-xs font-bold text-zinc-900 dark:text-zinc-100 truncate">Portal Gentsight</h3>
                    <p class="text-[10px] text-zinc-500 font-mono truncate">KOL Management</p>
                </div>
            </div>
        </div>

        <!-- Navigasi Menu Sidebar 2 Kolom -->
        <nav class="p-2 rounded-2xl bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 shadow-2xs space-y-1">
            <div class="px-3 py-2 text-[10px] font-black uppercase tracking-wider text-zinc-400">
                Menu Utama
            </div>

            <!-- 1. Proyek -->
            <a href="?tab=projects" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition <?= $tab === 'projects' ? 'bg-red-50 text-[#CC0000] border border-red-100 dark:bg-red-950/40 dark:border-red-900/50 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-50 dark:hover:bg-zinc-800' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="briefcase" class="w-4 h-4"></i>
                    <span>Proyek & Tugas</span>
                </div>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-60"></i>
            </a>

            <!-- 2. Saldo & Penarikan -->
            <a href="?tab=withdrawals" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition <?= $tab === 'withdrawals' ? 'bg-red-50 text-[#CC0000] border border-red-100 dark:bg-red-950/40 dark:border-red-900/50 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-50 dark:hover:bg-zinc-800' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="credit-card" class="w-4 h-4"></i>
                    <span>Saldo & Penarikan</span>
                </div>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-60"></i>
            </a>

            <!-- 3. Kelola Keuangan -->
            <a href="?tab=finance" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition <?= $tab === 'finance' ? 'bg-red-50 text-[#CC0000] border border-red-100 dark:bg-red-950/40 dark:border-red-900/50 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-50 dark:hover:bg-zinc-800' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="wallet" class="w-4 h-4"></i>
                    <span>Kelola Keuangan</span>
                </div>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-60"></i>
            </a>

            <!-- 4. Data User (KOL) -->
            <a href="?tab=users" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition <?= $tab === 'users' ? 'bg-red-50 text-[#CC0000] border border-red-100 dark:bg-red-950/40 dark:border-red-900/50 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-50 dark:hover:bg-zinc-800' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="users" class="w-4 h-4"></i>
                    <span>Data User KOL</span>
                </div>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-60"></i>
            </a>

            <!-- 5. Settings -->
            <a href="?tab=settings" class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition <?= $tab === 'settings' ? 'bg-red-50 text-[#CC0000] border border-red-100 dark:bg-red-950/40 dark:border-red-900/50 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400 hover:text-zinc-900 dark:hover:text-white hover:bg-zinc-50 dark:hover:bg-zinc-800' ?>">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="settings" class="w-4 h-4"></i>
                    <span>Pengaturan</span>
                </div>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-60"></i>
            </a>
        </nav>

        <!-- Quick Info Box -->
        <div class="p-4 rounded-2xl bg-zinc-100 dark:bg-zinc-900/50 border border-zinc-200 dark:border-zinc-800 text-xs text-zinc-500 space-y-2">
            <div class="font-bold text-zinc-700 dark:text-zinc-300">💡 Referral & Campaign</div>
            <p class="text-[11px] leading-relaxed">Komisi referral 5% otomatis tercatat pada penarikan dana kampanye KOL.</p>
        </div>
    </aside>

    <!-- ============================================== -->
    <!-- KOLOM 2 (KANAN): KONTEN LAMAN MENU (9 / 12)    -->
    <!-- ============================================== -->
    <main class="lg:col-span-9 min-w-0">
        ${tabContent}
    </main>
</div>

<?php
require_once __DIR__ . '/includes/footer.php';
`;

fs.writeFileSync('public/gentsight/index.php', newIndexCode, 'utf8');
console.log('✅ public/gentsight/index.php berhasil dibuat dengan layout 2 kolom!');
