import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Pastikan $isGentsPage mencakup circle
content = content.replace(
  '$isGentsPage = ($viewParam === \'feeds\' || $viewParam === \'feeds_compose\' || $viewParam === \'article_compose\' || $viewParam === \'notifications\');',
  '$isGentsPage = ($viewParam === \'feeds\' || $viewParam === \'feeds_compose\' || $viewParam === \'article_compose\' || $viewParam === \'notifications\' || $feedSubView === \'circle\');'
);

// 2. Tambahkan query Circle di awal blok feeds (setelah $feedCircleFilter = trim($_GET['circle'] ?? '');)
const circleQueriesPhp = `
        // Fetch Circles data (Joined & Recommended)
        $joinedCircles = [];
        $recommendedCircles = [];
        $activeCircleDetail = null;
        $isJoinedActiveCircle = false;
        $activeCircleRole = '';
        $circleMembersList = [];
        $circleSchedulesList = [];
        $circleTab = strtolower(trim($_GET['ctab'] ?? 'gents'));

        try {
            if ($currentUserId) {
                $stJC = $db->prepare("SELECT c.*, cm.role as member_role FROM circles c JOIN circle_members cm ON c.id = cm.circle_id WHERE cm.user_id = ? ORDER BY c.member_count DESC");
                $stJC->execute([$currentUserId]);
                $joinedCircles = $stJC->fetchAll();

                $stRC = $db->prepare("SELECT c.* FROM circles c WHERE c.id NOT IN (SELECT circle_id FROM circle_members WHERE user_id = ?) ORDER BY c.member_count DESC LIMIT 8");
                $stRC->execute([$currentUserId]);
                $recommendedCircles = $stRC->fetchAll();
            } else {
                $recommendedCircles = $db->query("SELECT * FROM circles ORDER BY member_count DESC LIMIT 8")->fetchAll();
            }

            if ($feedSubView === 'circle' && !empty($feedCircleFilter)) {
                $stACD = $db->prepare("SELECT * FROM circles WHERE LOWER(username) = ? LIMIT 1");
                $stACD->execute([strtolower($feedCircleFilter)]);
                $activeCircleDetail = $stACD->fetch();

                if ($activeCircleDetail) {
                    if ($currentUserId) {
                        $stChkJ = $db->prepare("SELECT role FROM circle_members WHERE circle_id = ? AND user_id = ? LIMIT 1");
                        $stChkJ->execute([$activeCircleDetail['id'], $currentUserId]);
                        $mRow = $stChkJ->fetch();
                        if ($mRow) {
                            $isJoinedActiveCircle = true;
                            $activeCircleRole = $mRow['role'];
                        }
                    }

                    // Fetch Anggota Circle
                    $stCML = $db->prepare("SELECT u.id, u.name, u.username, u.avatar, u.verified_badge, cm.role as circle_role, cm.joined_at FROM circle_members cm JOIN users u ON cm.user_id = u.id WHERE cm.circle_id = ? ORDER BY cm.joined_at ASC LIMIT 100");
                    $stCML->execute([$activeCircleDetail['id']]);
                    $circleMembersList = $stCML->fetchAll();

                    // Fetch Jadwal Circle
                    $stCSL = $db->prepare("SELECT * FROM circle_schedules WHERE circle_id = ? ORDER BY event_date ASC LIMIT 50");
                    $stCSL->execute([$activeCircleDetail['id']]);
                    $circleSchedulesList = $stCSL->fetchAll();
                }
            }
        } catch (Exception $e) {}
`;

const targetAfterFilter = "$feedCircleFilter = trim($_GET['circle'] ?? '');";
if (content.includes(targetAfterFilter) && !content.includes('$joinedCircles = [];')) {
  content = content.replace(targetAfterFilter, targetAfterFilter + '\n' + circleQueriesPhp);
  console.log('✅ 1. Added Circle database queries');
}

// 3. Update filter $whereFeed untuk circle
const oldCircleWhere = `            if (!empty($feedCircleFilter)) {
                $whereFeed[] = "(f.topic_name = ? OR f.topic_name = ? OR f.content LIKE ?)";
                $paramsFeed[] = $feedCircleFilter;
                $paramsFeed[] = '#' . $feedCircleFilter;
                $paramsFeed[] = '%' . $feedCircleFilter . '%';
            }`;

const newCircleWhere = `            if ($feedSubView === 'circle') {
                if (!empty($feedCircleFilter) && $activeCircleDetail) {
                    $whereFeed[] = "(f.circle_id = ? OR LOWER(f.circle_username) = ?)";
                    $paramsFeed[] = $activeCircleDetail['id'];
                    $paramsFeed[] = strtolower($activeCircleDetail['username']);
                } elseif ($currentUserId && !empty($joinedCircles)) {
                    $jIds = array_column($joinedCircles, 'id');
                    $placeholders = implode(',', array_fill(0, count($jIds), '?'));
                    $whereFeed[] = "f.circle_id IN ($placeholders)";
                    foreach ($jIds as $jid) { $paramsFeed[] = $jid; }
                } else {
                    $whereFeed[] = "(f.circle_id IS NOT NULL AND f.circle_id != '')";
                }
            }`;

if (content.includes(oldCircleWhere)) {
  content = content.replace(oldCircleWhere, newCircleWhere);
  console.log('✅ 2. Updated Circle feed query filter');
}

// 4. Tambahkan Modal Buat Circle & Modal Tambah Jadwal + JS sebelum </body>
const circleModalsAndJs = `
  <!-- ============================================== -->
  <!-- MODAL BUAT CIRCLE BARU                         -->
  <!-- ============================================== -->
  <div id="modalCreateCircle" class="fixed inset-0 z-[99999] bg-black/70 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl max-w-md w-full p-6 shadow-2xl relative space-y-4">
      <div class="flex items-center justify-between border-b pb-3 border-zinc-100 dark:border-zinc-800">
        <h3 class="text-base font-black text-zinc-900 dark:text-zinc-100">Buat Komunitas (Circle) Baru</h3>
        <button type="button" onclick="document.getElementById('modalCreateCircle').classList.add('hidden')" class="w-8 h-8 rounded-full flex items-center justify-center text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800">✕</button>
      </div>
      <form onsubmit="submitCreateCircle(event)" class="space-y-3.5">
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Nama Circle</label>
          <input type="text" id="circleNameInput" required placeholder="Contoh: Teknologi Indonesia" class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Username Circle (URL)</label>
          <div class="relative">
            <span class="absolute left-3 top-3 text-zinc-400 font-bold text-xs">@</span>
            <input type="text" id="circleUsernameInput" required placeholder="teknologi_id" class="w-full text-xs sm:text-sm p-3 pl-7 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
          </div>
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Kategori</label>
          <select id="circleCategoryInput" class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
            <option value="Umum">Umum</option>
            <option value="Teknologi">Teknologi</option>
            <option value="Ekonomi & Bisnis">Ekonomi & Bisnis</option>
            <option value="Pendidikan">Pendidikan</option>
            <option value="Hobi & Komunitas">Hobi & Komunitas</option>
            <option value="Daerah">Daerah</option>
          </select>
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Deskripsi Singkat</label>
          <textarea id="circleDescInput" rows="3" placeholder="Jelaskan tentang komunitas ini..." class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000] resize-none"></textarea>
        </div>
        <div id="createCircleError" class="hidden text-xs text-rose-600 bg-rose-50 p-2.5 rounded-xl"></div>
        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('modalCreateCircle').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs font-bold text-zinc-600 hover:bg-zinc-100">Batal</button>
          <button type="submit" id="btnSubmitCreateCircle" class="px-5 py-2 rounded-xl text-xs font-bold bg-[#CC0000] hover:bg-red-700 text-white shadow-sm">Buat Circle</button>
        </div>
      </form>
    </div>
  </div>

  <!-- ============================================== -->
  <!-- MODAL TAMBAH JADWAL CIRCLE                     -->
  <!-- ============================================== -->
  <div id="modalAddSchedule" class="fixed inset-0 z-[99999] bg-black/70 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl max-w-md w-full p-6 shadow-2xl relative space-y-4">
      <div class="flex items-center justify-between border-b pb-3 border-zinc-100 dark:border-zinc-800">
        <h3 class="text-base font-black text-zinc-900 dark:text-zinc-100">Tambah Jadwal Kegiatan Circle</h3>
        <button type="button" onclick="document.getElementById('modalAddSchedule').classList.add('hidden')" class="w-8 h-8 rounded-full flex items-center justify-center text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800">✕</button>
      </div>
      <form onsubmit="submitAddSchedule(event)" class="space-y-3.5">
        <input type="hidden" id="scheduleCircleId" value="">
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Nama Kegiatan / Acara</label>
          <input type="text" id="scheduleTitleInput" required placeholder="Contoh: Kopdar & Diskusi Mingguan" class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Tanggal & Waktu</label>
          <input type="datetime-local" id="scheduleDateInput" required class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Lokasi / Link</label>
          <input type="text" id="scheduleLocationInput" placeholder="Online (Zoom) / Jakarta" class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000]">
        </div>
        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1">Keterangan</label>
          <textarea id="scheduleDescInput" rows="2" placeholder="Detail agenda..." class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-900 dark:text-white focus:outline-none focus:border-[#CC0000] resize-none"></textarea>
        </div>
        <div class="pt-2 flex justify-end gap-2">
          <button type="button" onclick="document.getElementById('modalAddSchedule').classList.add('hidden')" class="px-4 py-2 rounded-xl text-xs font-bold text-zinc-600 hover:bg-zinc-100">Batal</button>
          <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-[#CC0000] hover:bg-red-700 text-white shadow-sm">Simpan Jadwal</button>
        </div>
      </form>
    </div>
  </div>

  <script>
    async function submitCreateCircle(e) {
      e.preventDefault();
      const btn = document.getElementById('btnSubmitCreateCircle');
      const errBox = document.getElementById('createCircleError');
      btn.disabled = true;
      btn.textContent = 'Membuat...';
      errBox.classList.add('hidden');
      try {
        const res = await fetch('/api/circles.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'create',
            name: document.getElementById('circleNameInput').value,
            username: document.getElementById('circleUsernameInput').value,
            category: document.getElementById('circleCategoryInput').value,
            description: document.getElementById('circleDescInput').value
          })
        });
        const data = await res.json();
        if (data.need_login) {
          window.location.href = '/studio/?tab=login&redirect=' + encodeURIComponent(window.location.pathname);
          return;
        }
        if (data.success && data.redirect) {
          window.location.href = data.redirect;
        } else {
          errBox.textContent = data.error || 'Gagal membuat circle';
          errBox.classList.remove('hidden');
        }
      } catch (err) {
        errBox.textContent = 'Terjadi kesalahan koneksi';
        errBox.classList.remove('hidden');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Buat Circle';
      }
    }

    async function toggleJoinCircle(circleId, btn) {
      try {
        const res = await fetch('/api/circles.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ action: 'toggle_join', circle_id: circleId })
        });
        const data = await res.json();
        if (data.need_login) {
          window.location.href = '/studio/?tab=login&redirect=' + encodeURIComponent(window.location.pathname);
          return;
        }
        if (data.success) {
          window.location.reload();
        }
      } catch (e) { console.error(e); }
    }

    async function submitAddSchedule(e) {
      e.preventDefault();
      const circleId = document.getElementById('scheduleCircleId').value;
      try {
        const res = await fetch('/api/circles.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            action: 'add_schedule',
            circle_id: circleId,
            title: document.getElementById('scheduleTitleInput').value,
            event_date: document.getElementById('scheduleDateInput').value,
            location: document.getElementById('scheduleLocationInput').value,
            description: document.getElementById('scheduleDescInput').value
          })
        });
        const data = await res.json();
        if (data.success) {
          window.location.reload();
        } else {
          alert(data.error || 'Gagal menambah jadwal');
        }
      } catch (err) { alert('Kesalahan koneksi'); }
    }
  </script>
`;

if (!content.includes('id="modalCreateCircle"')) {
  content = content.replace('</body>', circleModalsAndJs + '\n</body>');
  console.log('✅ 3. Added Circle Modals & JS');
}

fs.writeFileSync('public/index.php', content, 'utf8');
