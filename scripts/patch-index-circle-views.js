import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Bungkus Kolom 2 & Kolom 3 dengan kondisi: jika buka profil circle (/gents/circle/usernamecircle), tampilkan 2 kolom (lg:col-span-9)
const targetCol2 = '        <!-- KOLOM 2: KONTEN DINAMIS GENTS (TENGAH, 6/12)   -->';
const circleProfile2ColHtml = `        <?php if ($feedSubView === 'circle' && !empty($feedCircleFilter)): ?>
          <!-- ============================================== -->
          <!-- HALAMAN PROFIL CIRCLE (/gents/circle/username) - 2 KOLOM -->
          <!-- ============================================== -->
          <section class="lg:col-span-9 space-y-5 min-w-0">
            <?php if (!$activeCircleDetail): ?>
              <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-12 text-center space-y-3">
                <h2 class="text-lg font-black text-zinc-900 dark:text-white">Circle Tidak Ditemukan</h2>
                <p class="text-xs text-zinc-500">Komunitas @<?= htmlspecialchars($feedCircleFilter) ?> belum tersedia atau telah dihapus.</p>
                <a href="/gents/circle" class="inline-block px-5 py-2.5 rounded-xl bg-[#CC0000] text-white text-xs font-bold">Kembali ke Daftar Circle</a>
              </div>
            <?php else: ?>
              <!-- Kartu Header Profil Circle -->
              <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 overflow-hidden shadow-xs">
                <div class="h-32 sm:h-44 bg-gradient-to-r from-red-600 via-rose-500 to-orange-500 relative">
                  <?php if (!empty($activeCircleDetail['banner'])): ?>
                    <img src="<?= htmlspecialchars($activeCircleDetail['banner']) ?>" class="w-full h-full object-cover">
                  <?php endif; ?>
                </div>
                <div class="px-5 sm:px-7 pb-6">
                  <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4 -mt-10 sm:-mt-12 mb-4">
                    <div class="flex items-end gap-4">
                      <img src="<?= htmlspecialchars(!empty($activeCircleDetail['avatar']) ? $activeCircleDetail['avatar'] : 'data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20100%20100%22%3E%3Crect%20width%3D%22100%22%20height%3D%22100%22%20fill%3D%22%23CC0000%22%2F%3E%3Ctext%20x%3D%2250%22%20y%3D%2262%22%20font-size%3D%2242%22%20font-weight%3D%22bold%22%20fill%3D%22white%22%20text-anchor%3D%22middle%22%3EC%3C%2Ftext%3E%3C%2Fsvg%3E') ?>" class="w-20 h-20 sm:w-24 sm:h-24 rounded-2xl object-cover border-4 border-white dark:border-zinc-900 shadow-md bg-white">
                      <div class="pb-1">
                        <div class="flex items-center gap-2 flex-wrap">
                          <h1 class="text-xl sm:text-2xl font-black text-zinc-900 dark:text-white"><?= htmlspecialchars($activeCircleDetail['name']) ?></h1>
                          <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold bg-red-50 dark:bg-red-950/40 text-[#CC0000] border border-red-200 dark:border-red-900"><?= htmlspecialchars($activeCircleDetail['category'] ?? 'Umum') ?></span>
                        </div>
                        <p class="text-xs text-zinc-500 font-medium">@<?= htmlspecialchars($activeCircleDetail['username']) ?> &bull; <strong class="text-zinc-800 dark:text-zinc-200"><?= number_format($activeCircleDetail['member_count'] ?? 1) ?></strong> Anggota</p>
                      </div>
                    </div>
                    <div class="flex items-center gap-2">
                      <button type="button" onclick="toggleJoinCircle('<?= htmlspecialchars($activeCircleDetail['id']) ?>', this)" class="px-5 py-2.5 rounded-xl text-xs font-bold transition shadow-xs <?= $isJoinedActiveCircle ? 'bg-zinc-100 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 border border-zinc-200 dark:border-zinc-700 hover:bg-rose-50 hover:text-rose-600' : 'bg-[#CC0000] hover:bg-red-700 text-white' ?>">
                        <?= $isJoinedActiveCircle ? 'Mengikuti' : 'Gabung Circle' ?>
                      </button>
                    </div>
                  </div>
                  <?php if (!empty($activeCircleDetail['description'])): ?>
                    <p class="text-xs sm:text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed mb-4"><?= nl2br(htmlspecialchars($activeCircleDetail['description'])) ?></p>
                  <?php endif; ?>

                  <!-- 4 Tabs: Gents, Media, Jadwal, Anggota -->
                  <div class="flex items-center gap-6 border-t border-zinc-100 dark:border-zinc-800 pt-1 overflow-x-auto">
                    <a href="/gents/circle/<?= urlencode($activeCircleDetail['username']) ?>?ctab=gents" class="py-3 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap <?= $circleTab === 'gents' ? 'border-[#CC0000] text-[#CC0000]' : 'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-white' ?>">Gents</a>
                    <a href="/gents/circle/<?= urlencode($activeCircleDetail['username']) ?>?ctab=media" class="py-3 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap <?= $circleTab === 'media' ? 'border-[#CC0000] text-[#CC0000]' : 'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-white' ?>">Media</a>
                    <a href="/gents/circle/<?= urlencode($activeCircleDetail['username']) ?>?ctab=jadwal" class="py-3 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap <?= $circleTab === 'jadwal' ? 'border-[#CC0000] text-[#CC0000]' : 'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-white' ?>">Jadwal</a>
                    <a href="/gents/circle/<?= urlencode($activeCircleDetail['username']) ?>?ctab=anggota" class="py-3 text-xs sm:text-sm font-bold border-b-2 transition whitespace-nowrap <?= $circleTab === 'anggota' ? 'border-[#CC0000] text-[#CC0000]' : 'border-transparent text-zinc-500 hover:text-zinc-900 dark:hover:text-white' ?>">Anggota (<?= count($circleMembersList) ?>)</a>
                  </div>
                </div>
              </div>

              <!-- Konten Tab Circle -->
              <?php if ($circleTab === 'gents'): ?>
                <?php if ($isJoinedActiveCircle && $currentUser): ?>
                  <form method="POST" action="/api/feeds.php" class="rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs space-y-3">
                    <input type="hidden" name="circle_id" value="<?= htmlspecialchars($activeCircleDetail['id']) ?>">
                    <input type="hidden" name="circle_username" value="<?= htmlspecialchars($activeCircleDetail['username']) ?>">
                    <textarea name="content" required rows="2" placeholder="Bagikan sesuatu ke anggota <?= htmlspecialchars($activeCircleDetail['name']) ?>..." class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000] resize-none"></textarea>
                    <div class="flex justify-end">
                      <button type="submit" class="px-5 py-2 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white text-xs font-bold shadow-xs">Posting di Circle</button>
                    </div>
                  </form>
                <?php endif; ?>
                <div class="space-y-4">
                  <?php if (empty($feedsList)): ?>
                    <div class="rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-10 text-center text-xs text-zinc-400">Belum ada postingan di circle ini. Jadilah yang pertama memposting!</div>
                  <?php else: ?>
                    <?php foreach ($feedsList as $fItem): ?>
                      <?php renderProfileFeedCard($fItem, $currentUser); ?>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>

              <?php elseif ($circleTab === 'media'): ?>
                <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                  <?php
                    $hasAnyMedia = false;
                    foreach ($feedsList as $fItem) {
                        $mArr = !empty($fItem['media']) ? (is_array($fItem['media']) ? $fItem['media'] : json_decode($fItem['media'], true)) : [];
                        if (!empty($mArr)) {
                            $hasAnyMedia = true;
                            foreach ($mArr as $mUrl) {
                                echo '<div class="aspect-square rounded-2xl overflow-hidden border border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800"><img src="' . htmlspecialchars($mUrl) . '" class="w-full h-full object-cover" loading="lazy"></div>';
                            }
                        }
                    }
                    if (!$hasAnyMedia) {
                        echo '<div class="col-span-full rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-10 text-center text-xs text-zinc-400">Belum ada media di circle ini.</div>';
                    }
                  ?>
                </div>

              <?php elseif ($circleTab === 'jadwal'): ?>
                <div class="rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 space-y-4">
                  <div class="flex items-center justify-between">
                    <h3 class="text-sm font-black text-zinc-900 dark:text-white">Jadwal & Agenda Circle</h3>
                    <?php if ($isJoinedActiveCircle): ?>
                      <button type="button" onclick="document.getElementById('scheduleCircleId').value='<?= htmlspecialchars($activeCircleDetail['id']) ?>'; document.getElementById('modalAddSchedule').classList.remove('hidden');" class="px-3.5 py-2 rounded-xl bg-[#CC0000] text-white text-xs font-bold">+ Tambah Jadwal</button>
                    <?php endif; ?>
                  </div>
                  <?php if (empty($circleSchedulesList)): ?>
                    <p class="text-xs text-zinc-400 text-center py-6">Belum ada jadwal kegiatan yang dibuat.</p>
                  <?php else: ?>
                    <div class="space-y-3">
                      <?php foreach ($circleSchedulesList as $sch): ?>
                        <div class="p-4 rounded-2xl border border-zinc-100 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/50 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                          <div>
                            <h4 class="text-xs sm:text-sm font-bold text-zinc-900 dark:text-white"><?= htmlspecialchars($sch['title']) ?></h4>
                            <?php if (!empty($sch['description'])): ?>
                              <p class="text-xs text-zinc-500 mt-0.5"><?= htmlspecialchars($sch['description']) ?></p>
                            <?php endif; ?>
                            <div class="text-[11px] text-zinc-400 mt-1">📍 <?= htmlspecialchars($sch['location'] ?? 'Online') ?></div>
                          </div>
                          <div class="text-xs font-bold text-[#CC0000] bg-red-50 dark:bg-red-950/40 px-3 py-1.5 rounded-xl shrink-0">
                            📅 <?= date('d M Y, H:i', strtotime($sch['event_date'])) ?>
                          </div>
                        </div>
                      <?php endforeach; ?>
                    </div>
                  <?php endif; ?>
                </div>

              <?php elseif ($circleTab === 'anggota'): ?>
                <div class="rounded-2xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 space-y-3">
                  <h3 class="text-sm font-black text-zinc-900 dark:text-white mb-2">Daftar Anggota (<?= count($circleMembersList) ?>)</h3>
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <?php foreach ($circleMembersList as $cm): ?>
                      <a href="/profil/<?= urlencode($cm['username']) ?>" class="flex items-center justify-between p-3 rounded-2xl border border-zinc-100 dark:border-zinc-800 hover:bg-zinc-50 dark:hover:bg-zinc-800/60 transition">
                        <div class="flex items-center gap-3 min-w-0">
                          <img src="<?= htmlspecialchars(!empty($cm['avatar']) ? getSafeUserAvatar($cm['avatar']) : 'data:image/svg+xml;utf8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20viewBox%3D%220%200%20100%20100%22%3E%3Crect%20width%3D%22100%22%20height%3D%22100%22%20fill%3D%22%23cccccc%22%2F%3E%3Ccircle%20cx%3D%2250%22%20cy%3D%2236%22%20r%3D%2218%22%20fill%3D%22%23f5f5f5%22%2F%3E%3Cpath%20d%3D%22M18%2090c0-18%2014-30%2032-30s32%2012%2032%2030z%22%20fill%3D%22%23f5f5f5%22%2F%3E%3C%2Fsvg%3E') ?>" class="w-10 h-10 rounded-full object-cover shrink-0">
                          <div class="min-w-0">
                            <div class="flex items-center gap-1">
                              <span class="text-xs font-bold text-zinc-900 dark:text-white truncate"><?= htmlspecialchars($cm['name']) ?></span>
                              <?= renderVerifiedBadge($cm['verified_badge'] ?? 'none', 'w-3.5 h-3.5') ?>
                            </div>
                            <span class="text-[11px] text-zinc-400">@<?= htmlspecialchars($cm['username']) ?></span>
                          </div>
                        </div>
                        <span class="text-[10px] font-bold uppercase px-2 py-0.5 rounded-full <?= ($cm['circle_role'] === 'admin') ? 'bg-red-50 text-[#CC0000]' : 'bg-zinc-100 text-zinc-500' ?>"><?= htmlspecialchars($cm['circle_role']) ?></span>
                      </a>
                    <?php endforeach; ?>
                  </div>
                </div>
              <?php endif; ?>
            <?php endif; ?>
          </section>
        <?php else: ?>
`;

if (content.includes(targetCol2) && !content.includes('HALAMAN PROFIL CIRCLE')) {
  content = content.replace(targetCol2, circleProfile2ColHtml + '\n' + targetCol2);
  console.log('✅ 1. Added 2-column Circle Profile view');
}

// Tutup <?php endif; ?> tepat setelah Kolom 3 berakhir
const targetAfterCol3 = '        </aside>\n      </div>\n    <?php endif; ?>';
const idxAfterCol3 = content.indexOf('</aside>', content.indexOf('KOLOM 3: SIDEBAR KANAN'));
if (idxAfterCol3 !== -1 && !content.includes('END_CIRCLE_2COL_ELSE')) {
  const insertPos = idxAfterCol3 + '</aside>'.length;
  content = content.slice(0, insertPos) + '\n        <?php endif; // END_CIRCLE_2COL_ELSE ?>' + content.slice(insertPos);
  console.log('✅ 2. Closed 2-column Circle Profile conditional');
}

// 3. Tambahkan widget "Circle Kamu", "Rekomendasi Circle", dan CTA "Buat Circle" di Kolom 3 saat $feedSubView === 'circle'
const targetCol3Start = '        <!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12) - TRENDING, REKOMENDASI AKUN & CIRCLE (STICKY PATEN) -->\n        <aside class="hidden lg:block lg:col-span-3 space-y-5 sticky top-24 self-start">';
const col3CircleWidgets = `        <!-- KOLOM 3: SIDEBAR KANAN (DESKTOP: 3/12) - TRENDING, REKOMENDASI AKUN & CIRCLE (STICKY PATEN) -->
        <aside class="hidden lg:block lg:col-span-3 space-y-5 sticky top-24 self-start">
          <?php if ($feedSubView === 'circle'): ?>
            <!-- Circle Kamu (Joined) -->
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs space-y-3">
              <div class="flex items-center justify-between">
                <h3 class="text-xs font-black uppercase tracking-wider text-zinc-900 dark:text-white">Circle Kamu</h3>
                <span class="text-[11px] font-bold text-zinc-400"><?= count($joinedCircles) ?></span>
              </div>
              <?php if (empty($joinedCircles)): ?>
                <p class="text-xs text-zinc-400">Kamu belum bergabung ke circle manapun.</p>
              <?php else: ?>
                <div class="space-y-2.5">
                  <?php foreach ($joinedCircles as $jc): ?>
                    <a href="/gents/circle/<?= urlencode($jc['username']) ?>" class="flex items-center justify-between gap-2 group">
                      <div class="flex items-center gap-2.5 min-w-0">
                        <div class="w-9 h-9 rounded-xl bg-red-50 dark:bg-red-950/40 text-[#CC0000] font-black text-xs flex items-center justify-center shrink-0 border border-red-100 dark:border-red-900">
                          <?= strtoupper(substr($jc['name'], 0, 1)) ?>
                        </div>
                        <div class="min-w-0">
                          <div class="text-xs font-bold text-zinc-900 dark:text-white truncate group-hover:text-[#CC0000]"><?= htmlspecialchars($jc['name']) ?></div>
                          <div class="text-[10px] text-zinc-400"><?= number_format($jc['member_count']) ?> anggota</div>
                        </div>
                      </div>
                      <span class="text-[10px] font-bold px-2.5 py-1 rounded-full bg-zinc-100 dark:bg-zinc-800 text-zinc-600 dark:text-zinc-300">Mengikuti</span>
                    </a>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- Rekomendasi Circle -->
            <div class="rounded-3xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs space-y-3">
              <h3 class="text-xs font-black uppercase tracking-wider text-zinc-900 dark:text-white">✨ Rekomendasi Circle</h3>
              <?php if (empty($recommendedCircles)): ?>
                <p class="text-xs text-zinc-400">Belum ada rekomendasi circle baru.</p>
              <?php else: ?>
                <div class="space-y-2.5">
                  <?php foreach ($recommendedCircles as $rc): ?>
                    <div class="flex items-center justify-between gap-2">
                      <a href="/gents/circle/<?= urlencode($rc['username']) ?>" class="flex items-center gap-2.5 min-w-0 group">
                        <div class="w-9 h-9 rounded-xl bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-200 font-black text-xs flex items-center justify-center shrink-0">
                          <?= strtoupper(substr($rc['name'], 0, 1)) ?>
                        </div>
                        <div class="min-w-0">
                          <div class="text-xs font-bold text-zinc-900 dark:text-white truncate group-hover:text-[#CC0000]"><?= htmlspecialchars($rc['name']) ?></div>
                          <div class="text-[10px] text-zinc-400"><?= number_format($rc['member_count']) ?> anggota</div>
                        </div>
                      </a>
                      <button type="button" onclick="toggleJoinCircle('<?= htmlspecialchars($rc['id']) ?>', this)" class="px-3 py-1 rounded-full bg-[#CC0000] hover:bg-red-700 text-white text-[10px] font-bold shrink-0">Gabung</button>
                    </div>
                  <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <!-- CTA Buat Circle -->
            <div class="rounded-3xl bg-gradient-to-br from-rose-50 to-orange-50 dark:from-red-950/30 dark:to-zinc-900 border border-red-100 dark:border-red-900/40 p-5 space-y-3">
              <h4 class="text-sm font-black text-zinc-900 dark:text-white">Buat komunitas versimu di Gents!</h4>
              <p class="text-xs text-zinc-600 dark:text-zinc-400 leading-relaxed">Ajak teman, bagikan topik, dan bangun diskusi seru bersama.</p>
              <button type="button" onclick="document.getElementById('modalCreateCircle').classList.remove('hidden')" class="w-full py-2.5 rounded-xl bg-[#CC0000] hover:bg-red-700 text-white text-xs font-bold shadow-sm transition">
                Buat Circle &rarr;
              </button>
            </div>
          <?php else: ?>
`;

if (content.includes(targetCol3Start) && !content.includes('Circle Kamu (Joined)')) {
  content = content.replace(targetCol3Start, col3CircleWidgets);
  // Tutup <?php endif; ?> sebelum </aside>
  const idxCloseAside = content.indexOf('</aside>', content.indexOf('Circle Kamu (Joined)'));
  content = content.slice(0, idxCloseAside) + '          <?php endif; ?>\n' + content.slice(idxCloseAside);
  console.log('✅ 3. Added Circle Kamu, Rekomendasi Circle & Buat Circle CTA in Kolom 3');
}

fs.writeFileSync('public/index.php', content, 'utf8');
