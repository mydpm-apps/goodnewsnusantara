import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Update the Toolbar icons:
// Add direct Camera button + clarify 5MB limit
const oldToolbarFoto = `<label class="cursor-pointer hover:text-zinc-700 dark:hover:text-zinc-300 transition" title="Tambah Foto (Bisa pilih banyak, maks 60KB/foto)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <input type="file" id="composeFileInput" accept="image/*" multiple class="hidden" onchange="handleMultiGentImageSelect(this)">
                      </label>`;

const newToolbarFoto = `<!-- 1a. Multi Foto (Galeri, auto compress max 5MB) -->
                      <label class="cursor-pointer hover:text-zinc-700 dark:hover:text-zinc-300 transition" title="Pilih Foto dari Galeri (Maks 5MB per berkas, auto compress & ada fitur edit)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        <input type="file" id="composeFileInput" accept="image/*" multiple class="hidden" onchange="handleMultiGentImageSelect(this)">
                      </label>

                      <!-- 1b. Ambil Foto Langsung (Kamera HP/Webcam) -->
                      <label class="cursor-pointer hover:text-zinc-700 dark:hover:text-zinc-300 transition" title="Ambil Foto Langsung (Kamera)">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        <input type="file" id="composeCameraInput" accept="image/*" capture="environment" class="hidden" onchange="handleMultiGentImageSelect(this)">
                      </label>`;

if (!content.includes(oldToolbarFoto)) {
  console.error('oldToolbarFoto NOT found!');
  process.exit(1);
}
content = content.replace(oldToolbarFoto, newToolbarFoto);

// 2. Update Video Tooltip in Toolbar
content = content.replace(
  'title="Unggah Video (Maks 1 menit, <= 2MB)"',
  'title="Unggah Video (Maksimal 1 menit, berkas max 5MB, ada fitur edit & pangkas durasi)"'
);

// 3. Update Video Preview Box with Trim & Edit Controls:
const oldVideoPreview = `<div id="composeVideoPreviewWrap" class="hidden relative rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-black mt-2">
                      <video id="composeVideoPreview" controls class="w-full max-h-56"></video>
                      <button type="button" onclick="clearComposeVideo()" class="absolute top-2 right-2 w-6 h-6 rounded-full bg-black/70 text-white text-xs font-bold cursor-pointer">&times;</button>
                    </div>`;

const newVideoPreview = `<div id="composeVideoPreviewWrap" class="hidden space-y-2 mt-2">
                      <div class="relative rounded-2xl overflow-hidden border border-zinc-200 dark:border-zinc-700 bg-black">
                        <video id="composeVideoPreview" controls playsinline class="w-full max-h-64 object-contain mx-auto"></video>
                        <button type="button" onclick="clearComposeVideo()" class="absolute top-2.5 right-2.5 w-7 h-7 rounded-full bg-black/80 hover:bg-red-600 text-white text-sm font-bold flex items-center justify-center transition cursor-pointer" title="Hapus Video">&times;</button>
                      </div>
                      <!-- Video Trimming & Information Bar -->
                      <div class="p-3 rounded-2xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/60 space-y-2.5">
                        <div class="flex items-center justify-between text-xs">
                          <span class="font-bold text-zinc-800 dark:text-zinc-200 flex items-center gap-1.5">
                            <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                            Pangkas &amp; Atur Durasi Video
                          </span>
                          <span id="composeVideoDurationInfo" class="font-mono text-[11px] font-bold text-zinc-500 dark:text-zinc-400">0s / maks 60s</span>
                        </div>
                        <div class="grid grid-cols-2 gap-3 text-xs">
                          <div>
                            <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Mulai (Detik):</label>
                            <input type="number" id="composeVideoStartTime" min="0" step="0.5" value="0" class="w-full px-2.5 py-1.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white font-mono text-xs focus:outline-none" oninput="updateVideoTrimRange()">
                          </div>
                          <div>
                            <label class="block text-[11px] font-semibold text-zinc-500 dark:text-zinc-400 mb-1">Selesai (Detik):</label>
                            <input type="number" id="composeVideoEndTime" min="0" step="0.5" value="60" class="w-full px-2.5 py-1.5 rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-900 dark:text-white font-mono text-xs focus:outline-none" oninput="updateVideoTrimRange()">
                          </div>
                        </div>
                        <input type="hidden" name="video_trim_start" id="composeVideoTrimStart" value="0">
                        <input type="hidden" name="video_trim_end" id="composeVideoTrimEnd" value="60">
                        <div class="flex items-center justify-between text-[11px] text-zinc-400">
                          <span>💡 Maksimal 1 menit (60 detik), ukuran berkas s/d 5MB.</span>
                          <button type="button" onclick="previewTrimmedVideo()" class="text-xs font-bold text-[#CC0000] hover:underline cursor-pointer">Putar Potongan</button>
                        </div>
                      </div>
                    </div>`;

if (!content.includes(oldVideoPreview)) {
  console.error('oldVideoPreview NOT found!');
  process.exit(1);
}
content = content.replace(oldVideoPreview, newVideoPreview);

// 4. Modal Edit Foto (Crop, Rotate, Filter)
const modalEditFotoHTML = `
  <!-- MODAL EDIT FOTO (Crop, Putar, Filter) -->
  <div id="modalEditFotoGent" class="hidden fixed inset-0 z-50 flex items-center justify-center p-3 bg-black/80 backdrop-blur-xs">
    <div class="w-full max-w-lg bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl border border-zinc-200 dark:border-zinc-800 overflow-hidden flex flex-col max-h-[90vh]">
      <div class="px-4 py-3 border-b border-zinc-100 dark:border-zinc-800 flex items-center justify-between">
        <h3 class="font-black text-sm text-zinc-900 dark:text-zinc-100 flex items-center gap-2">
          <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
          Edit Foto
        </h3>
        <button type="button" onclick="closeEditFotoModal()" class="w-7 h-7 rounded-full flex items-center justify-center hover:bg-zinc-100 dark:hover:bg-zinc-800 text-zinc-400 cursor-pointer">&times;</button>
      </div>
      <div class="p-4 flex-1 overflow-y-auto space-y-4">
        <!-- Kanvas Editor -->
        <div class="relative w-full aspect-square max-h-72 bg-zinc-950 rounded-xl overflow-hidden flex items-center justify-center">
          <img id="editFotoCanvasImg" src="" class="max-w-full max-h-full object-contain transition-transform" style="filter: none; transform: rotate(0deg);">
        </div>
        <!-- Kontrol Rotasi & Filter -->
        <div class="space-y-3">
          <div class="flex items-center justify-center gap-2">
            <button type="button" onclick="rotateEditFoto(-90)" class="px-3 py-1.5 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-bold hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center gap-1.5 cursor-pointer">
              ↺ Putar Kiri 90°
            </button>
            <button type="button" onclick="rotateEditFoto(90)" class="px-3 py-1.5 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-bold hover:bg-zinc-100 dark:hover:bg-zinc-800 flex items-center gap-1.5 cursor-pointer">
              ↻ Putar Kanan 90°
            </button>
          </div>
          <div>
            <label class="block text-xs font-bold text-zinc-700 dark:text-zinc-300 mb-1.5">Efek / Filter:</label>
            <div class="grid grid-cols-4 gap-2 text-center text-xs">
              <button type="button" onclick="applyEditFilter('none')" class="p-2 rounded-xl border border-zinc-200 dark:border-zinc-700 hover:border-[#CC0000] font-medium cursor-pointer">Normal</button>
              <button type="button" onclick="applyEditFilter('grayscale(100%)')" class="p-2 rounded-xl border border-zinc-200 dark:border-zinc-700 hover:border-[#CC0000] font-medium cursor-pointer">Hitam Putih</button>
              <button type="button" onclick="applyEditFilter('sepia(70%)')" class="p-2 rounded-xl border border-zinc-200 dark:border-zinc-700 hover:border-[#CC0000] font-medium cursor-pointer">Sepia</button>
              <button type="button" onclick="applyEditFilter('contrast(130%) brightness(110%)')" class="p-2 rounded-xl border border-zinc-200 dark:border-zinc-700 hover:border-[#CC0000] font-medium cursor-pointer">Cerah</button>
            </div>
          </div>
        </div>
      </div>
      <div class="px-4 py-3 border-t border-zinc-100 dark:border-zinc-800 flex items-center justify-end gap-2 bg-zinc-50 dark:bg-zinc-900/60">
        <button type="button" onclick="closeEditFotoModal()" class="px-4 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-bold text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer">Batal</button>
        <button type="button" onclick="saveEditedFoto()" class="px-5 py-2 rounded-xl bg-[#CC0000] hover:bg-[#b00000] text-white text-xs font-bold shadow-xs cursor-pointer">Simpan Perubahan</button>
      </div>
    </div>
  </div>`;

// Place modalEditFotoHTML just after newVideoPreview
content = content.replace(newVideoPreview, newVideoPreview + '\n' + modalEditFotoHTML);

// 5. Update the JavaScript functions for compression, preview, edit, camera, and video trim
const oldJsBlock = `let composeMediaItems = [];
              function syncComposeMediaList() {
                document.getElementById('composeMediaDataList').value = JSON.stringify(composeMediaItems);
                const grid = document.getElementById('composeMediaGridPreview');
                if (composeMediaItems.length === 0) {
                  grid.classList.add('hidden');
                  grid.innerHTML = '';
                  return;
                }
                grid.classList.remove('hidden');
                grid.innerHTML = composeMediaItems.map((src, idx) => \`
                  <div class="relative rounded-xl overflow-hidden border border-zinc-200 dark:border-zinc-700 aspect-square bg-zinc-100 dark:bg-zinc-800">
                    <img src="\${src}" class="w-full h-full object-cover">
                    <button type="button" onclick="composeMediaItems.splice(\${idx},1);syncComposeMediaList();" class="absolute top-1 right-1 w-6 h-6 rounded-full bg-black/70 text-white text-xs font-bold cursor-pointer">&times;</button>
                  </div>
                \`).join('');
              }

              async function handleMultiGentImageSelect(input) {
                const files = Array.from(input.files || []);
                for (const file of files) {
                  if (composeMediaItems.length >= 10) break;
                  if (typeof compressGentImage === 'function') {
                    const b64 = await compressGentImage(file, 60); // Maks 60KB per foto
                    composeMediaItems.push(b64);
                  }
                }
                syncComposeMediaList();
                input.value = '';
              }

              function handleComposeVideoSelect(input) {
                const file = input.files && input.files[0];
                if (!file) return;
                if (file.size > 2 * 1024 * 1024) {
                  alert('Ukuran video maksimal 2 MB agar sesuai kapasitas server. Silakan kompres video terlebih dahulu.');
                  input.value = '';
                  return;
                }
                const url = URL.createObjectURL(file);
                const vid = document.getElementById('composeVideoPreview');
                vid.src = url;
                vid.onloadedmetadata = () => {
                  if (vid.duration > 60) {
                    alert('Durasi video maksimal 60 detik (1 menit).');
                    clearComposeVideo();
                    return;
                  }
                  // Ekstrak cover otomatis di detik 0.2
                  vid.currentTime = 0.2;
                };
                vid.onseeked = () => {
                  try {
                    const canvas = document.createElement('canvas');
                    canvas.width = vid.videoWidth || 480;
                    canvas.height = vid.videoHeight || 270;
                    canvas.getContext('2d').drawImage(vid, 0, 0, canvas.width, canvas.height);
                    document.getElementById('composeVideoCoverData').value = canvas.toDataURL('image/jpeg', 0.75);
                  } catch (e) {}
                };
                document.getElementById('composeVideoPreviewWrap').classList.remove('hidden');
              }`;

const newJsBlock = `let composeMediaItems = [];
              let currentEditingFotoIndex = -1;
              let currentEditingRotation = 0;
              let currentEditingFilter = 'none';

              // Robust image compressor directly available in scope (max 5MB file input, compressed to target quality)
              function compressGentImageLocal(file, targetMaxKb = 400) {
                return new Promise((resolve, reject) => {
                  const reader = new FileReader();
                  reader.onload = (e) => {
                    const img = new Image();
                    img.onload = () => {
                      let width = img.naturalWidth || img.width;
                      let height = img.naturalHeight || img.height;
                      const MAX_DIM = 1600;
                      if (width > MAX_DIM || height > MAX_DIM) {
                        if (width > height) {
                          height = Math.round((height * MAX_DIM) / width);
                          width = MAX_DIM;
                        } else {
                          width = Math.round((width * MAX_DIM) / height);
                          height = MAX_DIM;
                        }
                      }
                      const canvas = document.createElement('canvas');
                      canvas.width = width;
                      canvas.height = height;
                      const ctx = canvas.getContext('2d');
                      ctx.drawImage(img, 0, 0, width, height);

                      let quality = 0.88;
                      let dataUrl = canvas.toDataURL('image/jpeg', quality);
                      let sizeKb = Math.round((dataUrl.length * 0.75) / 1024);

                      while (sizeKb > targetMaxKb && quality > 0.35) {
                        quality -= 0.1;
                        dataUrl = canvas.toDataURL('image/jpeg', quality);
                        sizeKb = Math.round((dataUrl.length * 0.75) / 1024);
                      }
                      resolve(dataUrl);
                    };
                    img.onerror = () => reject(new Error('Gagal memuat berkas gambar.'));
                    img.src = e.target.result;
                  };
                  reader.onerror = () => reject(new Error('Gagal membaca berkas.'));
                  reader.readAsDataURL(file);
                });
              }

              function syncComposeMediaList() {
                document.getElementById('composeMediaDataList').value = JSON.stringify(composeMediaItems);
                const grid = document.getElementById('composeMediaGridPreview');
                if (composeMediaItems.length === 0) {
                  grid.classList.add('hidden');
                  grid.innerHTML = '';
                  return;
                }
                grid.classList.remove('hidden');
                grid.innerHTML = composeMediaItems.map((src, idx) => \`
                  <div class="group relative rounded-2xl overflow-hidden border border-zinc-200 dark:border-zinc-700 aspect-square bg-zinc-100 dark:bg-zinc-800 shadow-2xs">
                    <img src="\${src}" class="w-full h-full object-cover">
                    <!-- Tombol Aksi Hapus & Edit Foto -->
                    <div class="absolute inset-x-0 bottom-0 p-1.5 bg-gradient-to-t from-black/80 via-black/40 to-transparent flex items-center justify-between gap-1 opacity-90 sm:opacity-0 sm:group-hover:opacity-100 transition">
                      <button type="button" onclick="openEditFotoModal(\${idx})" class="px-2 py-0.5 rounded-lg bg-white/90 hover:bg-white text-zinc-900 text-[10px] font-bold flex items-center gap-1 shadow cursor-pointer">
                        <svg class="w-3 h-3 text-[#CC0000]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        Edit
                      </button>
                      <button type="button" onclick="composeMediaItems.splice(\${idx},1);syncComposeMediaList();" class="w-6 h-6 rounded-full bg-red-600/90 hover:bg-red-600 text-white text-xs font-bold flex items-center justify-center cursor-pointer shadow" title="Hapus Foto">&times;</button>
                    </div>
                  </div>
                \`).join('');
              }

              async function handleMultiGentImageSelect(input) {
                const files = Array.from(input.files || []);
                const MAX_ALLOWED_FILE_BYTES = 5 * 1024 * 1024; // 5MB limit
                for (const file of files) {
                  if (composeMediaItems.length >= 10) {
                    alert('Maksimal 10 foto dalam 1 Gent.');
                    break;
                  }
                  if (file.size > MAX_ALLOWED_FILE_BYTES) {
                    alert(\`Ukuran file "\${file.name}" melebihi batas 5MB. Foto otomatis dilewati.\`);
                    continue;
                  }
                  try {
                    const dataUrl = await compressGentImageLocal(file, 400);
                    if (dataUrl && typeof dataUrl === 'string') {
                      composeMediaItems.push(dataUrl);
                    }
                  } catch (err) {
                    console.error('Gagal kompresi foto:', err);
                  }
                }
                syncComposeMediaList();
                input.value = '';
              }

              // Fitur Edit Foto (Rotasi, Filter & Render ke Canvas)
              function openEditFotoModal(idx) {
                if (!composeMediaItems[idx]) return;
                currentEditingFotoIndex = idx;
                currentEditingRotation = 0;
                currentEditingFilter = 'none';
                const img = document.getElementById('editFotoCanvasImg');
                img.src = composeMediaItems[idx];
                img.style.transform = 'rotate(0deg)';
                img.style.filter = 'none';
                document.getElementById('modalEditFotoGent').classList.remove('hidden');
              }

              function closeEditFotoModal() {
                document.getElementById('modalEditFotoGent').classList.add('hidden');
                currentEditingFotoIndex = -1;
              }

              function rotateEditFoto(deg) {
                currentEditingRotation = (currentEditingRotation + deg) % 360;
                const img = document.getElementById('editFotoCanvasImg');
                img.style.transform = \`rotate(\${currentEditingRotation}deg)\`;
              }

              function applyEditFilter(filterVal) {
                currentEditingFilter = filterVal;
                const img = document.getElementById('editFotoCanvasImg');
                img.style.filter = filterVal;
              }

              function saveEditedFoto() {
                if (currentEditingFotoIndex < 0 || !composeMediaItems[currentEditingFotoIndex]) {
                  closeEditFotoModal();
                  return;
                }
                const rawSrc = composeMediaItems[currentEditingFotoIndex];
                const img = new Image();
                img.onload = () => {
                  const canvas = document.createElement('canvas');
                  const rad = (currentEditingRotation * Math.PI) / 180;
                  const sin = Math.abs(Math.sin(rad));
                  const cos = Math.abs(Math.cos(rad));
                  const w = img.naturalWidth || img.width;
                  const h = img.naturalHeight || img.height;
                  canvas.width = Math.round(w * cos + h * sin);
                  canvas.height = Math.round(w * sin + h * cos);
                  const ctx = canvas.getContext('2d');
                  if (currentEditingFilter && currentEditingFilter !== 'none') {
                    ctx.filter = currentEditingFilter;
                  }
                  ctx.translate(canvas.width / 2, canvas.height / 2);
                  ctx.rotate(rad);
                  ctx.drawImage(img, -w / 2, -h / 2);
                  const newB64 = canvas.toDataURL('image/jpeg', 0.88);
                  composeMediaItems[currentEditingFotoIndex] = newB64;
                  syncComposeMediaList();
                  closeEditFotoModal();
                };
                img.src = rawSrc;
              }

              // Fitur Video (Upload max 5MB, Deteksi Durasi max 1 menit, Edit & Pangkas Mulai-Selesai)
              function handleComposeVideoSelect(input) {
                const file = input.files && input.files[0];
                if (!file) return;
                const MAX_VIDEO_BYTES = 5 * 1024 * 1024; // 5 MB
                if (file.size > MAX_VIDEO_BYTES) {
                  alert('Ukuran video melebihi batas maksimal 5 MB. Silakan pilih berkas video yang lebih kecil.');
                  input.value = '';
                  return;
                }
                const url = URL.createObjectURL(file);
                const vid = document.getElementById('composeVideoPreview');
                vid.src = url;
                vid.onloadedmetadata = () => {
                  const duration = Math.round(vid.duration * 10) / 10;
                  const startInput = document.getElementById('composeVideoStartTime');
                  const endInput = document.getElementById('composeVideoEndTime');
                  const info = document.getElementById('composeVideoDurationInfo');

                  startInput.value = 0;
                  startInput.max = duration;
                  // Jika durasi melebihi 60 detik, otomatis batasi end ke 60 detik
                  const initialEnd = Math.min(duration, 60);
                  endInput.value = initialEnd;
                  endInput.max = duration;

                  document.getElementById('composeVideoTrimStart').value = 0;
                  document.getElementById('composeVideoTrimEnd').value = initialEnd;

                  if (info) {
                    info.textContent = \`Durasi asli: \${duration}s | Pangkas: 0s - \${initialEnd}s\`;
                  }

                  if (duration > 60) {
                    alert('Durasi video Anda ' + duration + ' detik. Durasi dibatasi maksimal 60 detik (1 menit). Anda dapat menggeser/menyesuaikan titik mulai dan selesai pemangkasan di panel bawah.');
                  }
                  vid.currentTime = 0.2;
                };
                vid.onseeked = () => {
                  try {
                    const canvas = document.createElement('canvas');
                    canvas.width = vid.videoWidth || 480;
                    canvas.height = vid.videoHeight || 270;
                    canvas.getContext('2d').drawImage(vid, 0, 0, canvas.width, canvas.height);
                    document.getElementById('composeVideoCoverData').value = canvas.toDataURL('image/jpeg', 0.75);
                  } catch (e) {}
                };
                document.getElementById('composeVideoPreviewWrap').classList.remove('hidden');
              }

              function updateVideoTrimRange() {
                const vid = document.getElementById('composeVideoPreview');
                const startInput = document.getElementById('composeVideoStartTime');
                const endInput = document.getElementById('composeVideoEndTime');
                let start = parseFloat(startInput.value) || 0;
                let end = parseFloat(endInput.value) || 60;
                const maxDur = vid.duration || 60;

                if (start < 0) start = 0;
                if (start > maxDur) start = maxDur - 1;
                if (end > maxDur) end = maxDur;
                if (end - start > 60) {
                  end = start + 60;
                  endInput.value = Math.round(end * 10) / 10;
                  alert('Durasi potongan video tidak boleh lebih dari 60 detik (1 menit).');
                }
                if (end <= start) {
                  end = Math.min(start + 5, maxDur);
                  endInput.value = Math.round(end * 10) / 10;
                }

                document.getElementById('composeVideoTrimStart').value = start;
                document.getElementById('composeVideoTrimEnd').value = end;

                const cutDur = Math.round((end - start) * 10) / 10;
                const info = document.getElementById('composeVideoDurationInfo');
                if (info) {
                  info.textContent = \`Potongan: \${start}s - \${end}s (\${cutDur}s) | Maks 60s\`;
                }
              }

              function previewTrimmedVideo() {
                const vid = document.getElementById('composeVideoPreview');
                const start = parseFloat(document.getElementById('composeVideoTrimStart').value) || 0;
                const end = parseFloat(document.getElementById('composeVideoTrimEnd').value) || (vid.duration || 60);
                vid.currentTime = start;
                vid.play();
                const checkEnd = () => {
                  if (vid.currentTime >= end) {
                    vid.pause();
                    vid.currentTime = start;
                    vid.removeEventListener('timeupdate', checkEnd);
                  }
                };
                vid.addEventListener('timeupdate', checkEnd);
              }`;

if (!content.includes(oldJsBlock)) {
  console.error('oldJsBlock NOT found!');
  process.exit(1);
}
content = content.replace(oldJsBlock, newJsBlock);

fs.writeFileSync('public/index.php', content, 'utf8');
console.log('Successfully updated public/index.php with camera, edit foto, 5MB compress, and video trim!');
