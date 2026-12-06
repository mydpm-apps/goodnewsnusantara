import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Snippet HTML & JS Modal Report Global
const modalReportHtml = `
  <!-- ============================================== -->
  <!-- MODAL LAPORKAN KONTEN / ENTITAS GLOBAL (GNN)   -->
  <!-- ============================================== -->
  <div id="modalGlobalReport" class="fixed inset-0 z-[99999] bg-black/70 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white dark:bg-zinc-900 border border-zinc-200 dark:border-zinc-800 rounded-3xl max-w-md w-full p-6 shadow-2xl relative space-y-4 animate-in fade-in zoom-in-95 duration-200">
      <div class="flex items-center justify-between border-b pb-3 border-zinc-100 dark:border-zinc-800">
        <div class="flex items-center gap-2.5">
          <div class="w-9 h-9 rounded-2xl bg-rose-50 dark:bg-rose-950/40 text-rose-600 dark:text-rose-400 flex items-center justify-center">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
          </div>
          <div>
            <h3 class="text-base font-black text-zinc-900 dark:text-zinc-100">Laporkan Konten</h3>
            <p id="reportTargetLabel" class="text-xs text-zinc-500 dark:text-zinc-400">Pilih alasan pelaporan</p>
          </div>
        </div>
        <button type="button" onclick="closeReportModal()" class="w-8 h-8 rounded-full flex items-center justify-center text-zinc-400 hover:text-zinc-700 dark:hover:text-white hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>

      <form id="formGlobalReport" onsubmit="submitGlobalReport(event)" class="space-y-3.5">
        <input type="hidden" id="reportTargetType" name="target_type" value="">
        <input type="hidden" id="reportTargetId" name="target_id" value="">
        <input type="hidden" id="reportTargetTitle" name="target_title" value="">
        <input type="hidden" id="reportTargetUrl" name="target_url" value="">

        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1.5">Alasan Pelaporan</label>
          <select id="reportReason" name="reason" required class="w-full text-xs sm:text-sm py-2.5 px-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 font-medium focus:outline-none focus:border-rose-500">
            <option value="">-- Pilih Alasan Pelanggaran --</option>
            <option value="spam">Spam / Iklan Mengganggu</option>
            <option value="hate_speech">Ujaran Kebencian / SARA</option>
            <option value="harassment">Pelecehan / Perundungan</option>
            <option value="misinformation">Hoaks / Misinformasi</option>
            <option value="pornography">Konten Vulgar / Pornografi</option>
            <option value="violence">Kekerasan / Konten Berbahaya</option>
            <option value="fraud">Penipuan / Lowongan Palsu / Scam</option>
            <option value="impersonation">Peniruan Identitas (Impersonasi)</option>
            <option value="other">Lainnya</option>
          </select>
        </div>

        <div>
          <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1.5">Catatan Tambahan (Opsional)</label>
          <textarea id="reportNotes" name="notes" rows="3" placeholder="Jelaskan secara singkat detail pelanggaran..." class="w-full text-xs sm:text-sm p-3 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800 text-zinc-800 dark:text-zinc-200 placeholder-zinc-400 focus:outline-none focus:border-rose-500 transition resize-none"></textarea>
        </div>

        <div id="reportFeedback" class="hidden text-xs p-3 rounded-xl"></div>

        <div class="pt-2 flex items-center justify-end gap-2">
          <button type="button" onclick="closeReportModal()" class="px-4 py-2 rounded-xl text-xs font-bold text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 transition">
            Batal
          </button>
          <button type="submit" id="btnSubmitReport" class="px-5 py-2 rounded-xl text-xs font-bold bg-rose-600 hover:bg-rose-700 text-white transition shadow-sm flex items-center gap-1.5">
            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
            <span>Kirim Laporan</span>
          </button>
        </div>
      </form>
    </div>
  </div>

  <script>
    function openReportModal(targetType, targetId, targetTitle = '', targetUrl = '') {
      const modal = document.getElementById('modalGlobalReport');
      if (!modal) return;
      document.getElementById('reportTargetType').value = targetType;
      document.getElementById('reportTargetId').value = targetId;
      document.getElementById('reportTargetTitle').value = targetTitle;
      document.getElementById('reportTargetUrl').value = targetUrl || window.location.href;
      
      const typeLabels = {
        'account': 'Akun Pengguna',
        'article': 'Artikel Berita',
        'post': 'Postingan Gent',
        'reply': 'Balasan Gent',
        'message': 'Pesan DM',
        'loker': 'Informasi Loker'
      };
      const label = typeLabels[targetType] || targetType;
      document.getElementById('reportTargetLabel').textContent = 'Melaporkan ' + label + (targetTitle ? ': \"' + targetTitle.substring(0, 30) + '...\"' : '');
      
      const fb = document.getElementById('reportFeedback');
      fb.classList.add('hidden');
      document.getElementById('reportReason').value = '';
      document.getElementById('reportNotes').value = '';
      
      modal.classList.remove('hidden');
    }

    function closeReportModal() {
      const modal = document.getElementById('modalGlobalReport');
      if (modal) modal.classList.add('hidden');
    }

    async function submitGlobalReport(e) {
      e.preventDefault();
      const btn = document.getElementById('btnSubmitReport');
      const fb = document.getElementById('reportFeedback');
      const targetType = document.getElementById('reportTargetType').value;
      const targetId = document.getElementById('reportTargetId').value;
      const targetTitle = document.getElementById('reportTargetTitle').value;
      const targetUrl = document.getElementById('reportTargetUrl').value;
      const reason = document.getElementById('reportReason').value;
      const notes = document.getElementById('reportNotes').value;

      btn.disabled = true;
      btn.innerHTML = '<span>Mengirim...</span>';
      fb.classList.add('hidden');

      try {
        const res = await fetch('/api/reports.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            target_type: targetType,
            target_id: targetId,
            target_title: targetTitle,
            target_url: targetUrl,
            reason: reason,
            notes: notes
          })
        });
        const data = await res.json();
        if (data.success) {
          fb.className = 'text-xs p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800';
          fb.textContent = data.message || 'Laporan berhasil dikirim. Terima kasih telah menjaga kenyamanan komunitas!';
          fb.classList.remove('hidden');
          setTimeout(() => {
            closeReportModal();
          }, 2000);
        } else {
          fb.className = 'text-xs p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800';
          fb.textContent = data.error || 'Gagal mengirim laporan. Silakan coba lagi.';
          fb.classList.remove('hidden');
        }
      } catch (err) {
        fb.className = 'text-xs p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800';
        fb.textContent = 'Terjadi kesalahan koneksi saat mengirim laporan.';
        fb.classList.remove('hidden');
      } finally {
        btn.disabled = false;
        btn.innerHTML = '<svg class=\"w-3.5 h-3.5\" fill=\"none\" stroke=\"currentColor\" viewBox=\"0 0 24 24\"><path stroke-linecap=\"round\" stroke-linejoin=\"round\" stroke-width=\"2\" d=\"M12 19l9 2-9-18-9 18 9-2zm0 0v-8\"/></svg><span>Kirim Laporan</span>';
      }
    }
  </script>
`;

if (!content.includes('id="modalGlobalReport"')) {
  content = content.replace('</body>', modalReportHtml + '\n</body>');
  console.log('Inserted Modal Global Report into public/index.php');
} else {
  console.log('Modal Global Report already exists');
}

fs.writeFileSync('public/index.php', content, 'utf8');
