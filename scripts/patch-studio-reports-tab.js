import fs from 'fs';

let content = fs.readFileSync('public/studio/index.php', 'utf8');

// 1. Tambah menu Moderasi Laporan di sidebar Studio
const targetSidebarMenu = `<!-- 5. Pengaturan (Admin only) -->
            <?php $isActive = ($tab === 'settings'); ?>
            <a href="?tab=settings" class="group flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
              <div class="flex items-center gap-3">
                <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                </svg>
                <span class="sidebar-text">Pengaturan</span>
              </div>
              <?php if ($isActive): ?>
                <svg class="sidebar-text w-3.5 h-3.5 text-[#CC0000] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
              <?php endif; ?>
            </a>`;

const replacementSidebarMenu = `<!-- 5. Pengaturan (Admin only) -->
            <?php $isActive = ($tab === 'settings'); ?>
            <a href="?tab=settings" class="group flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-xs font-bold transition <?= $isActive ? 'bg-red-50 text-[#CC0000] border border-red-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
              <div class="flex items-center gap-3">
                <svg class="w-4 h-4 <?= $isActive ? 'text-[#CC0000]' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4"/>
                </svg>
                <span class="sidebar-text">Pengaturan</span>
              </div>
              <?php if ($isActive): ?>
                <svg class="sidebar-text w-3.5 h-3.5 text-[#CC0000] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
              <?php endif; ?>
            </a>

            <!-- 5.b Laporan Konten (Admin & Moderator) -->
            <?php $isActive = ($tab === 'reports'); ?>
            <a href="?tab=reports" class="group flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-xs font-bold transition <?= $isActive ? 'bg-rose-50 text-rose-600 border border-rose-100' : 'text-zinc-600 hover:text-zinc-900 hover:bg-zinc-50' ?>">
              <div class="flex items-center gap-3">
                <svg class="w-4 h-4 <?= $isActive ? 'text-rose-600' : 'text-zinc-400 group-hover:text-zinc-600' ?> shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                </svg>
                <span class="sidebar-text">Laporan Konten</span>
              </div>
              <?php if ($isActive): ?>
                <svg class="sidebar-text w-3.5 h-3.5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
              <?php endif; ?>
            </a>`;

if (content.includes(targetSidebarMenu)) {
  content = content.replace(targetSidebarMenu, replacementSidebarMenu);
  console.log('Added Laporan Konten to Studio sidebar!');
}

// 2. Tambah konten tab reports
const targetBeforeProfile = `<?php elseif ($tab === 'profile'): ?>`;

const reportTabHtml = `<?php elseif ($tab === 'reports'): ?>
          <!-- ============================================== -->
          <!-- TAB LAPORAN KONTEN & MODERASI (GNN STUDIO)    -->
          <!-- ============================================== -->
          <?php
            // Action resolve / dismiss report
            if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['resolve_report', 'dismiss_report'])) {
                $repId = $_POST['report_id'] ?? '';
                $repStatus = ($_POST['action'] === 'resolve_report') ? 'resolved' : 'dismissed';
                try {
                    $stU = $db->prepare("UPDATE reports SET status = ?, resolved_by = ?, resolved_at = CURRENT_TIMESTAMP WHERE id = ?");
                    $stU->execute([$repStatus, $currentUser['username'] ?? 'admin', $repId]);
                    $msg = "Status laporan berhasil diperbarui menjadi " . strtoupper($repStatus);
                } catch (Exception $e) {
                    $err = "Gagal memperbarui laporan: " . $e->getMessage();
                }
            }

            $filterRepStatus = $_GET['status'] ?? 'pending';
            $reportsList = [];
            try {
                if ($filterRepStatus === 'all') {
                    $stReps = $db->query("SELECT * FROM reports ORDER BY created_at DESC LIMIT 100");
                } else {
                    $stReps = $db->prepare("SELECT * FROM reports WHERE status = ? ORDER BY created_at DESC LIMIT 100");
                    $stReps->execute([$filterRepStatus]);
                }
                $reportsList = $stReps->fetchAll();
            } catch (Exception $e) {}
          ?>
          <div class="space-y-6">
            <div class="flex items-center justify-between flex-wrap gap-4">
              <div>
                <h1 class="text-xl sm:text-2xl font-black text-zinc-900">Moderasi Laporan Konten</h1>
                <p class="text-xs text-zinc-500 mt-1">Daftar laporan pengaduan pelanggaran dari pengguna (Akun, Artikel, Postingan, Balasan, Pesan, Loker)</p>
              </div>

              <!-- Filter Tabs -->
              <div class="flex items-center gap-2 bg-zinc-100 p-1 rounded-2xl text-xs font-bold">
                <a href="?tab=reports&status=pending" class="px-3 py-1.5 rounded-xl transition <?= ($filterRepStatus === 'pending') ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Menunggu</a>
                <a href="?tab=reports&status=resolved" class="px-3 py-1.5 rounded-xl transition <?= ($filterRepStatus === 'resolved') ? 'bg-white text-emerald-700 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Selesai</a>
                <a href="?tab=reports&status=dismissed" class="px-3 py-1.5 rounded-xl transition <?= ($filterRepStatus === 'dismissed') ? 'bg-white text-zinc-700 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Ditolak</a>
                <a href="?tab=reports&status=all" class="px-3 py-1.5 rounded-xl transition <?= ($filterRepStatus === 'all') ? 'bg-white text-zinc-900 shadow-2xs' : 'text-zinc-500 hover:text-zinc-900' ?>">Semua</a>
              </div>
            </div>

            <?php if (!empty($msg)): ?>
              <div class="p-4 rounded-2xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold"><?= htmlspecialchars($msg) ?></div>
            <?php endif; ?>
            <?php if (!empty($err)): ?>
              <div class="p-4 rounded-2xl bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold"><?= htmlspecialchars($err) ?></div>
            <?php endif; ?>

            <!-- Table of Reports -->
            <div class="bg-white rounded-3xl border border-zinc-200/80 overflow-hidden shadow-2xs">
              <?php if (empty($reportsList)): ?>
                <div class="p-12 text-center text-zinc-400">
                  <svg class="w-10 h-10 mx-auto mb-2 text-zinc-300" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                  <p class="text-sm font-bold text-zinc-700">Tidak ada laporan dengan status ini.</p>
                  <p class="text-xs text-zinc-400 mt-1">Komunitas aman dan bersih dari pelanggaran!</p>
                </div>
              <?php else: ?>
                <div class="overflow-x-auto">
                  <table class="w-full text-left text-xs">
                    <thead class="bg-zinc-50 border-b border-zinc-100 text-zinc-500 uppercase font-black tracking-wider text-[10px]">
                      <tr>
                        <th class="py-3 px-4">Tipe & Entitas</th>
                        <th class="py-3 px-4">Alasan & Catatan</th>
                        <th class="py-3 px-4">Pelapor</th>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                      </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-100">
                      <?php foreach ($reportsList as $rp): ?>
                        <tr class="hover:bg-zinc-50/60 transition">
                          <td class="py-3.5 px-4">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-black uppercase bg-zinc-100 text-zinc-700 mb-1">
                              <?= htmlspecialchars($rp['target_type'] ?? '') ?>
                            </span>
                            <div class="font-bold text-zinc-900 line-clamp-1"><?= htmlspecialchars($rp['target_title'] ?: ('ID: ' . $rp['target_id'])) ?></div>
                            <?php if (!empty($rp['target_url'])): ?>
                              <a href="<?= htmlspecialchars($rp['target_url']) ?>" target="_blank" class="text-[11px] text-blue-500 hover:underline flex items-center gap-1 mt-0.5">
                                <span>Buka Tautan</span>
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                              </a>
                            <?php endif; ?>
                          </td>
                          <td class="py-3.5 px-4 max-w-xs">
                            <div class="font-bold text-rose-600 uppercase text-[11px]"><?= htmlspecialchars($rp['reason'] ?? '') ?></div>
                            <p class="text-zinc-600 text-xs mt-0.5 line-clamp-2"><?= htmlspecialchars($rp['notes'] ?: 'Tidak ada catatan.') ?></p>
                          </td>
                          <td class="py-3.5 px-4">
                            <div class="font-bold text-zinc-800"><?= htmlspecialchars($rp['reporter_name'] ?: 'Anonim') ?></div>
                            <div class="text-[10px] text-zinc-400">@<?= htmlspecialchars($rp['reporter_username'] ?: 'tamu') ?></div>
                          </td>
                          <td class="py-3.5 px-4 whitespace-nowrap text-zinc-500 text-[11px]">
                            <?= htmlspecialchars($rp['created_at'] ?? '') ?>
                          </td>
                          <td class="py-3.5 px-4 whitespace-nowrap">
                            <?php if ($rp['status'] === 'pending'): ?>
                              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Menunggu</span>
                            <?php elseif ($rp['status'] === 'resolved'): ?>
                              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">Selesai</span>
                            <?php else: ?>
                              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-zinc-100 text-zinc-600">Ditolak</span>
                            <?php endif; ?>
                          </td>
                          <td class="py-3.5 px-4 text-right whitespace-nowrap">
                            <?php if ($rp['status'] === 'pending'): ?>
                              <div class="inline-flex items-center gap-1.5">
                                <form method="POST" onsubmit="return confirm('Tandai laporan ini selesai ditindaklanjuti?');">
                                  <input type="hidden" name="action" value="resolve_report">
                                  <input type="hidden" name="report_id" value="<?= htmlspecialchars($rp['id']) ?>">
                                  <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] transition">
                                    Tindak Lanjuti
                                  </button>
                                </form>
                                <form method="POST" onsubmit="return confirm('Tolak laporan ini karena tidak melanggar?');">
                                  <input type="hidden" name="action" value="dismiss_report">
                                  <input type="hidden" name="report_id" value="<?= htmlspecialchars($rp['id']) ?>">
                                  <button type="submit" class="px-2.5 py-1 rounded-lg bg-zinc-100 hover:bg-zinc-200 text-zinc-600 font-bold text-[10px] transition">
                                    Abaikan
                                  </button>
                                </form>
                              </div>
                            <?php else: ?>
                              <span class="text-[10px] text-zinc-400">Oleh @<?= htmlspecialchars($rp['resolved_by'] ?? 'admin') ?></span>
                            <?php endif; ?>
                          </td>
                        </tr>
                      <?php endforeach; ?>
                    </tbody>
                  </table>
                </div>
              <?php endif; ?>
            </div>
          </div>

        ` + targetBeforeProfile;

if (content.includes(targetBeforeProfile)) {
  content = content.replace(targetBeforeProfile, reportTabHtml);
  console.log('Inserted Tab Reports view in public/studio/index.php!');
}

fs.writeFileSync('public/studio/index.php', content, 'utf8');
