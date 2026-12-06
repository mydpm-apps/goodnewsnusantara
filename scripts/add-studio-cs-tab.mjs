import fs from 'fs';

let s = fs.readFileSync('public/studio/index.php', 'utf8');

// 1. Add AJAX/POST handler for tab=cs right after $db = getDBConnection(); (or early in studio/index.php)
const dbConnMarker = '$db = getDBConnection();';
if (!s.includes(dbConnMarker)) {
  console.error('dbConnMarker NOT found in studio/index.php!');
  process.exit(1);
}

const csBackendHandler = `$db = getDBConnection();

// === GENTS CS REALTIME INBOX HANDLER (?tab=cs) ===
if (($_GET['tab'] ?? '') === 'cs' && !empty($_SESSION['gnn_user']) && in_array(strtolower($_SESSION['gnn_user']['role'] ?? ''), ['admin', 'redaksi', 'editor'])) {
    $csAccountId = 'user-gentscs-official';
    try {
        $stCsId = $db->query("SELECT id FROM users WHERE LOWER(username) = 'gentscs' LIMIT 1");
        $foundCsId = $stCsId->fetchColumn();
        if ($foundCsId) $csAccountId = $foundCsId;
    } catch (Exception $e) {}

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cs_reply_to'], $_POST['cs_reply_msg'])) {
        header('Content-Type: application/json; charset=UTF-8');
        $toId = trim($_POST['cs_reply_to']);
        $msg = trim($_POST['cs_reply_msg']);
        if ($toId !== '' && $msg !== '') {
            try {
                $db->prepare("INSERT INTO messages (sender_id, receiver_id, content, created_at) VALUES (?, ?, ?, NOW())")->execute([$csAccountId, $toId, $msg]);
                echo json_encode(['success' => true]);
            } catch (Exception $e) {
                echo json_encode(['success' => false, 'error' => $e->getMessage()]);
            }
        } else {
            echo json_encode(['success' => false]);
        }
        exit();
    }

    if (isset($_GET['ajax_cs'])) {
        header('Content-Type: application/json; charset=UTF-8');
        $activeUid = trim($_GET['uid'] ?? '');
        $threads = [];
        try {
            $stTh = $db->prepare("
                SELECT u.id, u.name, u.username, u.avatar,
                       MAX(m.created_at) AS last_at,
                       (SELECT content FROM messages m2 WHERE (m2.sender_id = u.id AND m2.receiver_id = ?) OR (m2.sender_id = ? AND m2.receiver_id = u.id) ORDER BY m2.created_at DESC LIMIT 1) AS last_msg
                FROM messages m
                JOIN users u ON u.id = IF(m.sender_id = ?, m.receiver_id, m.sender_id)
                WHERE (m.sender_id = ? OR m.receiver_id = ?) AND u.id != ?
                GROUP BY u.id, u.name, u.username, u.avatar
                ORDER BY last_at DESC LIMIT 50
            ");
            $stTh->execute([$csAccountId, $csAccountId, $csAccountId, $csAccountId, $csAccountId, $csAccountId]);
            $threads = $stTh->fetchAll() ?: [];
        } catch (Exception $e) {}

        $msgs = [];
        if ($activeUid !== '') {
            try {
                $stM = $db->prepare("SELECT sender_id, receiver_id, content, created_at FROM messages WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) ORDER BY created_at ASC LIMIT 200");
                $stM->execute([$csAccountId, $activeUid, $activeUid, $csAccountId]);
                $msgs = $stM->fetchAll() ?: [];
            } catch (Exception $e) {}
        }
        echo json_encode(['threads' => $threads, 'messages' => $msgs, 'cs_id' => $csAccountId]);
        exit();
    }
}`;

if (!s.includes('GENTS CS REALTIME INBOX HANDLER')) {
  s = s.replace(dbConnMarker, csBackendHandler);
}

// 2. Render tab=cs UI in studio/index.php right before </body>
const csUiHtml = `
<?php if (($tab ?? ($_GET['tab'] ?? '')) === 'cs'): ?>
  <div class="max-w-6xl mx-auto px-4 py-6">
    <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-zinc-200 dark:border-zinc-800 shadow-sm overflow-hidden">
      <div class="px-5 py-4 border-b border-zinc-100 dark:border-zinc-800 flex items-center justify-between">
        <div>
          <h2 class="text-base font-black text-zinc-900 dark:text-white">gents CS — Aduan Layanan Realtime (@gentscs)</h2>
          <p class="text-xs text-zinc-500">Pesan yang dikirim pengguna ke @gentscs muncul otomatis setiap 4 detik.</p>
        </div>
        <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">● Live</span>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-12 min-h-[480px]">
        <div id="csThreadList" class="md:col-span-4 border-r border-zinc-100 dark:border-zinc-800 divide-y divide-zinc-100 dark:divide-zinc-800 overflow-y-auto max-h-[540px]">
          <div class="p-4 text-xs text-zinc-400">Memuat daftar aduan...</div>
        </div>
        <div class="md:col-span-8 flex flex-col justify-between">
          <div id="csChatHeader" class="px-4 py-3 border-b border-zinc-100 dark:border-zinc-800 text-xs font-bold text-zinc-600">Pilih pengguna di sebelah kiri untuk membalas</div>
          <div id="csChatBody" class="flex-1 p-4 space-y-2.5 overflow-y-auto max-h-[420px] bg-zinc-50/50 dark:bg-zinc-950/30"></div>
          <form id="csReplyForm" class="p-3 border-t border-zinc-100 dark:border-zinc-800 flex gap-2" onsubmit="sendCsReply(event)">
            <input type="text" id="csReplyInput" placeholder="Tulis balasan sebagai gents CS..." class="flex-1 px-3.5 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-xs focus:outline-none">
            <button type="submit" class="px-4 py-2 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold cursor-pointer">Kirim</button>
          </form>
        </div>
      </div>
    </div>
  </div>
  <script>
    let csActiveUid = '';
    async function loadCsData() {
      try {
        const res = await fetch('/studio/?tab=cs&ajax_cs=1&uid=' + encodeURIComponent(csActiveUid));
        const d = await res.json();
        const tl = document.getElementById('csThreadList');
        if (tl) {
          if (!d.threads || d.threads.length === 0) {
            tl.innerHTML = '<div class="p-4 text-xs text-zinc-400">Belum ada pesan aduan masuk ke @gentscs.</div>';
          } else {
            tl.innerHTML = d.threads.map(t => \`
              <button type="button" onclick="csActiveUid='\${t.id}';document.getElementById('csChatHeader').textContent='\${t.name} (@\${t.username})';loadCsData();" class="w-full text-left p-3.5 hover:bg-zinc-50 dark:hover:bg-zinc-800/60 transition \${csActiveUid === t.id ? 'bg-red-50/60 dark:bg-red-950/20' : ''}">
                <div class="text-xs font-bold text-zinc-900 dark:text-white truncate">\${t.name || t.username}</div>
                <div class="text-[11px] text-zinc-500 truncate mt-0.5">\${t.last_msg || ''}</div>
              </button>
            \`).join('');
          }
        }
        const cb = document.getElementById('csChatBody');
        if (cb && csActiveUid) {
          cb.innerHTML = (d.messages || []).map(m => {
            const isCs = (m.sender_id === d.cs_id);
            return \`<div class="flex \${isCs ? 'justify-end' : 'justify-start'}">
              <div class="max-w-[75%] px-3.5 py-2 rounded-2xl text-xs \${isCs ? 'bg-[#CC0000] text-white' : 'bg-white dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 text-zinc-800 dark:text-zinc-200'}">
                \${m.content}
              </div>
            </div>\`;
          }).join('');
          cb.scrollTop = cb.scrollHeight;
        }
      } catch (e) {}
    }
    async function sendCsReply(e) {
      e.preventDefault();
      const inp = document.getElementById('csReplyInput');
      const msg = inp.value.trim();
      if (!csActiveUid || !msg) return;
      const fd = new FormData();
      fd.append('cs_reply_to', csActiveUid);
      fd.append('cs_reply_msg', msg);
      inp.value = '';
      await fetch('/studio/?tab=cs', { method: 'POST', body: fd });
      loadCsData();
    }
    loadCsData();
    setInterval(loadCsData, 4000);
  </script>
<?php endif; ?>
</body>`;

if (!s.includes('id="csThreadList"')) {
  s = s.replace('</body>', csUiHtml);
}

fs.writeFileSync('public/studio/index.php', s, 'utf8');
console.log('Added realtime CS inbox (?tab=cs) to public/studio/index.php');
