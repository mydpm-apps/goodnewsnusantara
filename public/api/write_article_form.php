              <form method="POST" action="<?= htmlspecialchars($formAction ?? '') ?>" class="space-y-5" id="articleWriteForm">
                <input type="hidden" name="action" value="<?= htmlspecialchars($formHiddenAction ?? 'save_article') ?>">
                <input type="hidden" name="id" value="<?= htmlspecialchars($editArticle['id'] ?? '') ?>">

                <!-- 1. Judul Artikel -->
                <div>
                  <label class="block text-xs font-semibold text-zinc-600 mb-1.5">
                    Judul Artikel <span class="text-[#CC0000]">*</span>
                  </label>
                  <input type="text" name="title" required value="<?= htmlspecialchars($editArticle['title'] ?? '') ?>" placeholder="Tulis judul artikel..." class="w-full px-3.5 py-2.5 text-sm sm:text-base font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] focus:ring-1 focus:ring-[#CC0000] outline-none transition placeholder-zinc-400">
                </div>

                <!-- 2. Kategori, Sub Kategori & Lokasi -->
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                  <!-- Kategori -->
                  <div>
                    <label class="block text-xs font-semibold text-zinc-600 mb-1.5">
                      Kategori <span class="text-[#CC0000]">*</span>
                    </label>
                    <select id="selectCategory" name="category" onchange="updateSubCategories()" class="w-full px-3 py-2 text-xs font-semibold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white cursor-pointer">
                      <?php foreach ($navbarCategories as $mainCat => $subs): ?>
                        <option value="<?= $mainCat ?>" <?= (strcasecmp($editArticle['category'] ?? 'Ekonomi', $mainCat) === 0) ? 'selected' : '' ?>><?= $mainCat ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <!-- Sub Kategori -->
                  <div>
                    <label class="block text-xs font-semibold text-zinc-600 mb-1.5">
                      Sub Kategori <span class="text-zinc-400 font-normal">(opsional)</span>
                    </label>
                    <select id="selectSubCategory" name="sub_category" class="w-full px-3 py-2 text-xs font-semibold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white cursor-pointer">
                      <?php 
                        $currentCat = $editArticle['category'] ?? 'Ekonomi';
                        // Cari case-insensitive match
                        $activeSubs = [];
                        foreach ($navbarCategories as $mk => $mv) {
                          if (strcasecmp($mk, $currentCat) === 0) {
                            $activeSubs = $mv;
                            break;
                          }
                        }
                        $curSub = $editArticle['sub_category'] ?? '';
                      ?>
                      <option value="<?= htmlspecialchars($currentCat) ?>"><?= htmlspecialchars($currentCat) ?> (Utama)</option>
                      <?php foreach ($activeSubs as $s): ?>
                        <?php if (strcasecmp($s, $currentCat) !== 0): ?>
                          <option value="<?= htmlspecialchars($s) ?>" <?= (strcasecmp($curSub, $s) === 0) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($s) ?>
                          </option>
                        <?php endif; ?>
                      <?php endforeach; ?>
                    </select>
                  </div>

                  <!-- Lokasi -->
                  <div>
                    <label class="block text-xs font-semibold text-zinc-600 mb-1.5">
                      Lokasi <span class="text-[#CC0000]">*</span>
                    </label>
                    <input type="text" name="location" required value="<?= htmlspecialchars($editArticle['location'] ?? 'Jakarta') ?>" placeholder="Contoh: Jakarta, Surabaya, Jayapura" class="w-full px-3.5 py-2.5 text-xs font-semibold border border-zinc-200 rounded-2xl focus:border-[#CC0000] outline-none">
                  </div>

                  <!-- Pengelompokan Series / Cerita Bersambung (Dengan Checkbox Default Tidak Dicentang) -->
                  <?php
                    $allSeriesList = [];
                    try {
                        $allSeriesList = $db->query("SELECT id, title FROM series ORDER BY title ASC")->fetchAll();
                    } catch(Exception $e) {}
                  ?>
                  <div class="sm:col-span-3 p-4 bg-zinc-50/80 rounded-2xl border border-zinc-200/80 space-y-3">
                    <div class="flex items-center justify-between flex-wrap gap-2">
                      <label class="flex items-center gap-2.5 cursor-pointer select-none">
                        <input type="checkbox" id="checkEnableSeries" onchange="toggleSeriesSection(this.checked)" class="w-4 h-4 text-[#CC0000] rounded-md border-zinc-300 focus:ring-red-500 cursor-pointer">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-zinc-800">Bagian dari Series / Cerita Bersambung</span>
                      </label>
                      <span class="text-[10px] text-zinc-400 font-medium">(Centang untuk mengaktifkan)</span>
                    </div>

                    <!-- Series Form (Hidden secara default) -->
                    <div id="containerSeriesFields" class="hidden pt-2 border-t border-zinc-200/70 animate-in fade-in duration-200">
                      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                        <div class="sm:col-span-8">
                          <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Pilih Series</label>
                          <select id="selectSeriesId" name="series_id" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white cursor-pointer">
                            <option value="">-- Pilih Judul Series --</option>
                            <?php foreach ($allSeriesList as $s): ?>
                              <option value="<?= htmlspecialchars($s['id']) ?>" <?= (($editArticle['series_id'] ?? '') === $s['id']) ? 'selected' : '' ?>>
                                📚 <?= htmlspecialchars($s['title']) ?>
                              </option>
                            <?php endforeach; ?>
                          </select>
                        </div>
                        <div class="sm:col-span-4">
                          <label class="block text-[11px] font-bold text-zinc-600 uppercase mb-1">Episode / Part Ke-</label>
                          <input type="number" id="inputSeriesOrder" name="series_order" min="1" value="<?= htmlspecialchars($editArticle['series_order'] ?? '1') ?>" class="w-full px-3.5 py-2.5 text-xs font-bold border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white">
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                <!-- 3. Foto Cover Artikel (Preview, Unggah / Galeri, Potong, Caption & Kredit) -->
                <div class="border border-zinc-200 rounded-3xl p-5 bg-zinc-50/60 space-y-4">
                  <div class="flex items-center justify-between gap-2 pb-3 border-b border-zinc-200/80">
                    <div>
                      <label class="text-xs font-semibold text-zinc-700 block">
                        Foto Cover <span class="text-[#CC0000]">*</span>
                      </label>
                    </div>

                    <!-- Action Buttons (Icon-only untuk semua mode tampilan) -->
                    <div class="flex items-center gap-2 shrink-0">
                      <button type="button" onclick="document.getElementById('fileUploadCover').click()" class="p-2 bg-white border border-zinc-200 hover:border-zinc-300 text-zinc-700 rounded-xl transition flex items-center justify-center shadow-2xs" title="Unggah Gambar Baru">
                        <svg class="w-4 h-4 text-zinc-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                      </button>
                      <input type="file" id="fileUploadCover" accept="image/*" class="hidden" onchange="handleCoverFileUpload(this)">

                      <button type="button" onclick="openGalleryPickerModal()" class="p-2 bg-white border border-zinc-200 hover:border-zinc-300 text-zinc-700 rounded-xl transition flex items-center justify-center shadow-2xs" title="Pilih dari Galeri Foto">
                        <svg class="w-4 h-4 text-zinc-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                      </button>

                      <button type="button" onclick="openCropRatioModal()" class="p-2 bg-red-50 text-[#CC0000] border border-red-200 hover:bg-red-100 rounded-xl transition flex items-center justify-center shadow-2xs" title="Potong & Atur Foto">
                        <svg class="w-4 h-4 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 2v14a2 2 0 002 2h14M18 22V8a2 2 0 00-2-2H2"/></svg>
                      </button>
                    </div>
                  </div>

                  <!-- Hidden Image Value (Synchronized with File Upload & Gallery) -->
                  <input type="hidden" name="image" id="artImageInput" required value="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>">
                  <input type="hidden" name="cover_position" id="artCoverPositionInput" value="<?= htmlspecialchars($editArticle['cover_position'] ?? '50% 50%') ?>">
                  <input type="hidden" name="cover_zoom" id="artCoverZoomInput" value="<?= htmlspecialchars($editArticle['cover_zoom'] ?? '1') ?>">
                  <input type="hidden" name="cover_offset_x" id="artCoverOffsetXInput" value="<?= htmlspecialchars($editArticle['cover_offset_x'] ?? '0') ?>">
                  <input type="hidden" name="cover_offset_y" id="artCoverOffsetYInput" value="<?= htmlspecialchars($editArticle['cover_offset_y'] ?? '0') ?>">

                  <!-- Cover Compression Status Indicator -->
                  <div id="coverCompressNotice" class="hidden px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-800 font-semibold flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span id="coverCompressNoticeText">Foto cover berhasil dikompresi optimal (&le; 60 KB).</span>
                  </div>

                  <!-- Cover Preview Box -->
                  <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
                    <div class="md:col-span-5 aspect-video bg-zinc-200 rounded-2xl overflow-hidden border border-zinc-200 relative group shadow-2xs">
                      <img id="coverPreviewImg" style="object-position: <?= htmlspecialchars($editArticle['cover_position'] ?? '50% 50%') ?>;" src="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>" alt="Cover Preview" class="w-full h-full object-cover transition duration-300 group-hover:scale-102" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';">
                      <div class="absolute bottom-2 left-2 bg-black/70 backdrop-blur-xs text-white text-[10px] font-bold px-2 py-0.5 rounded uppercase tracking-wider">
                        16:9 Cover Preview
                      </div>
                    </div>

                    <!-- Caption & Image Credit -->
                    <div class="md:col-span-7 space-y-3">
                      <div>
                        <label class="block text-xs font-semibold text-zinc-600 mb-1">
                          Caption
                        </label>
                        <input type="text" name="caption" id="inputCaption" value="<?= htmlspecialchars($editArticle['caption'] ?? '') ?>" placeholder="Keterangan peristiwa / objek dokumentasi foto" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white">
                      </div>

                      <div>
                        <label class="block text-xs font-semibold text-zinc-600 mb-1">
                          Sumber
                        </label>
                        <input type="text" name="image_credit" id="inputImageCredit" value="<?= htmlspecialchars($editArticle['image_credit'] ?? '') ?>" placeholder="Contoh: Dok. Redaksi / Unsplash / Antara Foto" class="w-full px-3.5 py-2 text-xs border border-zinc-200 rounded-xl focus:border-[#CC0000] outline-none bg-white">
                      </div>
                    </div>
                  </div>
                </div>

            <script>
              const navbarCategoryData = <?= json_encode($navbarCategories) ?>;
              const currentCategoryVal = '<?= htmlspecialchars($editArticle['category'] ?? 'Ekonomi') ?>';
              const currentSubCategoryVal = '<?= htmlspecialchars($editArticle['sub_category'] ?? '') ?>';

              function updateSubCategories(preferSub = null) {
                const selCat = document.getElementById('selectCategory');
                const selSub = document.getElementById('selectSubCategory');
                if (!selCat || !selSub) return;

                const chosen = selCat.value;
                // Case-insensitive lookup di objek data kategori
                let subs = navbarCategoryData[chosen] || [];
                if (!subs || subs.length === 0) {
                  for (let key in navbarCategoryData) {
                    if (key.toLowerCase() === chosen.toLowerCase()) {
                      subs = navbarCategoryData[key];
                      break;
                    }
                  }
                }

                selSub.innerHTML = '';
                const defOpt = document.createElement('option');
                defOpt.value = chosen;
                defOpt.textContent = chosen + ' (Utama)';
                selSub.appendChild(defOpt);

                const activeSubVal = preferSub !== null ? preferSub : (currentSubCategoryVal || '');

                if (Array.isArray(subs)) {
                  subs.forEach(s => {
                    if (s.toLowerCase() !== chosen.toLowerCase()) {
                      const opt = document.createElement('option');
                      opt.value = s;
                      opt.textContent = s;
                      if (activeSubVal && s.toLowerCase() === activeSubVal.toLowerCase()) {
                        opt.selected = true;
                      }
                      selSub.appendChild(opt);
                    }
                  });
                }
              }

              // Initialize on load
              document.addEventListener('DOMContentLoaded', () => {
                updateSubCategories();
                syncEditorToTextarea();
                updateWordCount();
              });

              // WYSIWYG functions (Exposed to window)
              window.formatEditor = function(command, val = null) {
                const editor = document.getElementById('editorContent');
                if (editor) editor.focus();
                document.execCommand(command, false, val);
                window.syncEditorToTextarea();
              };

              window.toggleHighlightText = function() {
                const sel = window.getSelection();
                if (!sel || sel.rangeCount === 0 || sel.isCollapsed) {
                  alert('Silakan blok/sorot sebagian teks yang ingin diberi warna stabilo kuning terlebih dahulu.');
                  return;
                }
                document.getElementById('editorContent').focus();
                document.execCommand('hiliteColor', false, '#fef08a'); // soft yellow highlight
                window.syncEditorToTextarea();
              };

              window.insertHorizontalRule = function() {
                document.getElementById('editorContent').focus();
                document.execCommand('insertHorizontalRule', false, null);
                window.syncEditorToTextarea();
              };

              window.syncEditorToTextarea = function() {
                const editor = document.getElementById('editorContent');
                const textarea = document.getElementById('hiddenContentTextarea');
                if (editor && textarea) {
                  // Buat kloningan bersih untuk disimpan ke database (tanpa tombol overlay edit)
                  const clone = editor.cloneNode(true);
                  clone.querySelectorAll('.figure-edit-toolbar').forEach(el => el.remove());
                  textarea.value = clone.innerHTML;
                  if (typeof updateWordCount === 'function') updateWordCount();
                }
              };

              // Event listener: Klik dua kali pada foto naskah atau klik tombol Edit untuk memperbarui foto/teks
              (function initInlinePhotoEditListeners() {
                const editor = document.getElementById('editorContent');
                if (!editor) return;

                editor.addEventListener('click', function(e) {
                  // Cek jika klik tombol navigasi prev slide
                  const prevBtn = e.target.closest('.gnn-slider-prev-btn, .gnn-article-slider button.left-3, .gnn-article-slider button[class*="left"]');
                  if (prevBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    const fig = prevBtn.closest('.gnn-article-slider');
                    if (fig) window.gnnPrevArticleSlide(fig);
                    return;
                  }

                  // Cek jika klik tombol navigasi next slide
                  const nextBtn = e.target.closest('.gnn-slider-next-btn, .gnn-article-slider button.right-3, .gnn-article-slider button[class*="right"]');
                  if (nextBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    const fig = nextBtn.closest('.gnn-article-slider');
                    if (fig) window.gnnNextArticleSlide(fig);
                    return;
                  }

                  // Cek jika klik tombol edit pada figure
                  const editBtn = e.target.closest('.btn-edit-inline-figure');
                  if (editBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    const fig = editBtn.closest('figure');
                    if (fig) insertArticleImage(fig);
                    return;
                  }

                  // Cek jika klik tombol hapus figure
                  const delBtn = e.target.closest('.btn-delete-inline-figure');
                  if (delBtn) {
                    e.preventDefault();
                    e.stopPropagation();
                    if (confirm('Hapus foto ini dari naskah?')) {
                      const fig = delBtn.closest('figure');
                      if (fig) {
                        fig.remove();
                        syncEditorToTextarea();
                      }
                    }
                    return;
                  }

                  // Cek jika klik pada gambar atau slider di dalam figure untuk membuka edit modal
                  const clickedFigure = e.target.closest('figure');
                  if (clickedFigure) {
                    // Jangan intercept jika klik sembarang button di dalam figure
                    if (e.target.closest('button')) {
                      return;
                    }
                    e.preventDefault();
                    insertArticleImage(clickedFigure);
                  }
                });
              })();

              function updateWordCount() {
                const editor = document.getElementById('editorContent');
                const label = document.getElementById('wordCountLabel');
                if (editor && label) {
                  const text = editor.innerText.trim();
                  const words = text ? text.split(/\s+/).length : 0;
                  label.textContent = words + ' kata';
                }
              }

              // Fitur Rekomendasi Tagar Otomatis (5-10 Tagar Kata/Frasa Berulang)
              function autoGenerateTags() {
                const titleInput = document.querySelector('input[name="title"]');
                const editor = document.getElementById('editorContent');
                const keywordsInput = document.getElementById('articleKeywordsInput');
                const recBox = document.getElementById('tagRecommendationsBox');
                const recList = document.getElementById('tagRecommendationsList');
                const btn = document.getElementById('btnAutoTags');

                const titleText = (titleInput ? titleInput.value : '').trim();
                const bodyText = (editor ? (editor.innerText || editor.textContent) : '').trim();

                if (!titleText && !bodyText) {
                  alert('Silakan isi judul atau naskah artikel terlebih dahulu agar sistem dapat menganalisis kata kunci.');
                  return;
                }

                if (btn) {
                  btn.disabled = true;
                  btn.innerHTML = '<span>⏳</span> <span>Menganalisis...</span>';
                }

                setTimeout(() => {
                  const tags = extractKeywordsFromText(titleText, bodyText);

                  if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = '<span>✨</span> <span>Isi Rekomendasi Otomatis</span>';
                  }

                  if (!tags || tags.length === 0) {
                    alert('Belum cukup kata atau frasa berulang dalam artikel untuk menghasilkan rekomendasi tagar.');
                    return;
                  }

                  // Masukkan langsung ke input tagar (dipisahkan dengan koma)
                  if (keywordsInput) {
                    keywordsInput.value = tags.join(', ');
                  }

                  // Render preview interactive pills
                  if (recBox && recList) {
                    recBox.classList.remove('hidden');
                    recList.innerHTML = '';
                    tags.forEach(t => {
                      const pill = document.createElement('button');
                      pill.type = 'button';
                      pill.className = 'px-2.5 py-1 rounded-lg text-xs font-semibold bg-white border border-zinc-200 text-zinc-800 hover:border-red-300 hover:text-red-600 transition flex items-center gap-1 shadow-2xs';
                      pill.innerHTML = `<span>#${t}</span><span class="text-zinc-400 hover:text-red-500 font-bold">&times;</span>`;
                      pill.onclick = function() {
                        toggleTagInInput(t);
                        pill.classList.toggle('opacity-40');
                        pill.classList.toggle('line-through');
                      };
                      recList.appendChild(pill);
                    });
                  }
                }, 300);
              }

              function toggleTagInInput(tag) {
                const kwInput = document.getElementById('articleKeywordsInput');
                if (!kwInput) return;
                let current = kwInput.value.split(',').map(s => s.trim()).filter(Boolean);
                const idx = current.findIndex(s => s.toLowerCase() === tag.toLowerCase());
                if (idx !== -1) {
                  current.splice(idx, 1);
                } else {
                  current.push(tag);
                }
                kwInput.value = current.join(', ');
              }

              function extractKeywordsFromText(title, body) {
                const stopwords = new Set([
                  'yang','untuk','pada','ke','para','namun','menurut','antara','dia','dua','ia','ini','itu','atau',
                  'oleh','juga','karena','jika','akan','bisa','ada','tidak','saat','dari','dengan','dalam','dan',
                  'tersebut','telah','sudah','sedang','serta','sebagai','secara','bahwa','olehnya','kepada','dapat',
                  'kami','kita','mereka','anda','saya','lagi','lalu','kemudian','hingga','sampai','adalah','yaitu',
                  'yakni','seperti','begitu','ketika','bagi','tanpa','bila','hanya','pun','punya','agar','supaya',
                  'amat','sangat','paling','lebih','kurang','masih','belum','lain','lainnya','suatu','setiap','semua',
                  'beberapa','banyak','sedikit','hal','kasus','masalah','hari','tahun','bulan','minggu','waktu','kali',
                  'kata','ucap','ujar','sebut','tutur','jelas','tegas','terkait','mengenai','tentang','terhadap',
                  'atas','bawah','depan','belakang','luar','bukan','jangan','tidaklah','belumlah','apakah','mengapa',
                  'bagaimana','kenapa','siapa','dimana','kemana','dimanakah','tersebutlah','tak','bapak','ibu','mas',
                  'mbak','pak','bu','ambil','buka','tutup','langsung','kembali','menjadi','melalui','satu','tiga',
                  'empat','lima','enam','tujuh','delapan','sembilan','sepuluh','sebuah','adanya','ialah','yakni',
                  'seusai','usai','setelah','sebelum','selama','kurang','lebih','sejak','sempat','memang','pihak',
                  'sampaikan','sampaikanlah','berlangsung','membenarkan','merespons','menegaskan','menyusul','mengingat',
                  'menerbitkan','menyatakan','mengabulkan','menolak','bergulir','menghadap','memohon','mengutarakan'
                ]);

                const cleanTitle = (title || '').toLowerCase().replace(/<[^>]*>/g, ' ').replace(/[^a-z0-9\s]/g, ' ');
                const cleanBody = (body || '').toLowerCase().replace(/<[^>]*>/g, ' ').replace(/[^a-z0-9\s]/g, ' ');

                const titleWords = cleanTitle.split(/\s+/).filter(w => w.length > 2);
                const bodyWords = cleanBody.split(/\s+/).filter(w => w.length > 2);

                const unigrams = {};
                const bigrams = {};

                // Frekuensi unigram & bigram dalam teks body
                for (let i = 0; i < bodyWords.length; i++) {
                  const w = bodyWords[i];
                  if (!stopwords.has(w) && isNaN(w)) {
                    unigrams[w] = (unigrams[w] || 0) + 1;
                  }
                  if (i < bodyWords.length - 1) {
                    const w2 = bodyWords[i + 1];
                    if (!stopwords.has(w) && !stopwords.has(w2) && isNaN(w) && isNaN(w2)) {
                      const bg = w + ' ' + w2;
                      bigrams[bg] = (bigrams[bg] || 0) + 1;
                    }
                  }
                }

                // Frekuensi dalam judul artikel diberikan bobot tambahan (boost 3x)
                for (let i = 0; i < titleWords.length; i++) {
                  const w = titleWords[i];
                  if (!stopwords.has(w) && isNaN(w)) {
                    unigrams[w] = (unigrams[w] || 0) + 3;
                  }
                  if (i < titleWords.length - 1) {
                    const w2 = titleWords[i + 1];
                    if (!stopwords.has(w) && !stopwords.has(w2) && isNaN(w) && isNaN(w2)) {
                      const bg = w + ' ' + w2;
                      bigrams[bg] = (bigrams[bg] || 0) + 3;
                    }
                  }
                }

                const scored = [];
                // Prioritas Frasa 2 Kata (Bigram)
                for (const [bg, cnt] of Object.entries(bigrams)) {
                  if (cnt >= 2) {
                    scored.push({ tag: bg, score: cnt * 3, isBigram: true });
                  }
                }
                // Kata Tunggal (Unigram)
                for (const [w, cnt] of Object.entries(unigrams)) {
                  if (cnt >= 2) {
                    scored.push({ tag: w, score: cnt * 1.2, isBigram: false });
                  }
                }

                // Urutkan dari frekuensi dan skor relevansi tertinggi
                scored.sort((a, b) => b.score - a.score);

                // Ambil 5 hingga 10 tagar terbaik yang unik
                const finalTags = [];
                const seen = new Set();

                for (const item of scored) {
                  if (seen.has(item.tag)) continue;
                  seen.add(item.tag);
                  finalTags.push(item.tag);
                  if (finalTags.length >= 10) break;
                }

                // Jika kata yang berulang kurang dari 5, tambahkan kata penting dari judul atau body
                if (finalTags.length < 5) {
                  for (const tw of titleWords) {
                    if (!stopwords.has(tw) && isNaN(tw) && !seen.has(tw)) {
                      seen.add(tw);
                      finalTags.push(tw);
                      if (finalTags.length >= 5) break;
                    }
                  }
                }

                return finalTags;
              }

              function insertArticleLink() {
                saveEditorSelection();
                const sel = window.getSelection();
                let selectedText = '';
                if (sel && sel.rangeCount > 0) {
                  selectedText = sel.toString().trim();
                }

                const url = prompt('Masukkan alamat URL tautan (link):', 'https://');
                if (!url || url.trim() === '' || url.trim() === 'https://') return;
                const cleanUrl = url.trim();

                document.getElementById('editorContent').focus();
                restoreEditorSelection();

                if (selectedText.length > 0) {
                  document.execCommand('createLink', false, cleanUrl);
                  const currentSel = window.getSelection();
                  if (currentSel && currentSel.anchorNode) {
                    let parent = currentSel.anchorNode.parentElement;
                    while (parent && parent.tagName !== 'A' && parent.id !== 'editorContent') {
                      parent = parent.parentElement;
                    }
                    if (parent && parent.tagName === 'A') {
                      parent.setAttribute('target', '_blank');
                      parent.setAttribute('rel', 'noopener noreferrer');
                      parent.className = 'text-[#CC0000] underline font-bold';
                      parent.style.color = '#CC0000';
                      parent.style.textDecoration = 'underline';
                      parent.style.fontWeight = 'bold';
                    }
                  }
                } else {
                  const displayText = prompt('Masukkan teks tampilan untuk tautan ini:', cleanUrl);
                  if (displayText && displayText.trim() !== '') {
                    const linkHtml = `<a href="${cleanUrl}" target="_blank" rel="noopener noreferrer" style="color: #CC0000; text-decoration: underline; font-weight: bold;" class="text-[#CC0000] underline font-bold">${displayText.trim()}</a>&nbsp;`;
                    document.execCommand('insertHTML', false, linkHtml);
                  }
                }
                syncEditorToTextarea();
              }

              // Utility: Kompres gambar ke format WebP/JPEG di bawah 60 KB dengan Canvas agar tetap jernih & tajam
              function compressImageToUnder60KB(fileOrDataUrl, maxKb = 60) {
                return new Promise((resolve, reject) => {
                  const img = new Image();
                  img.crossOrigin = 'anonymous';

                  img.onload = () => {
                    let width = img.naturalWidth || img.width;
                    let height = img.naturalHeight || img.height;

                    // Batas resolusi maksimal lanskap artikel agar tetap proporsional
                    const MAX_DIM = 1200;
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
                    const ctx = canvas.getContext('2d');
                    if (!ctx) {
                      resolve({ dataUrl: typeof fileOrDataUrl === 'string' ? fileOrDataUrl : '', sizeKb: 60 });
                      return;
                    }

                    ctx.imageSmoothingEnabled = true;
                    ctx.imageSmoothingQuality = 'high';

                    let currentWidth = width;
                    let currentHeight = height;
                    let quality = 0.88;
                    let resultDataUrl = '';
                    let currentSizeKb = Infinity;
                    let attempts = 0;

                    while (currentSizeKb > maxKb && attempts < 15) {
                      attempts++;
                      canvas.width = currentWidth;
                      canvas.height = currentHeight;
                      ctx.clearRect(0, 0, currentWidth, currentHeight);
                      ctx.drawImage(img, 0, 0, currentWidth, currentHeight);

                      // WebP didukung hampir seluruh browser modern dan menghasilkan kompresi sangat jernih
                      resultDataUrl = canvas.toDataURL('image/jpeg', quality);
                      if (!resultDataUrl.startsWith('data:image/jpeg')) {
                        resultDataUrl = canvas.toDataURL('image/jpeg', quality);
                      }

                      currentSizeKb = Math.round((resultDataUrl.length * 0.75) / 1024);
                      if (currentSizeKb <= maxKb) break;

                      if (quality > 0.45) {
                        quality -= 0.08;
                      } else {
                        currentWidth = Math.round(currentWidth * 0.88);
                        currentHeight = Math.round(currentHeight * 0.88);
                      }
                    }

                    resolve({
                      dataUrl: resultDataUrl,
                      sizeKb: currentSizeKb,
                      width: currentWidth,
                      height: currentHeight
                    });
                  };

                  img.onerror = (err) => reject(err);

                  if (fileOrDataUrl instanceof File) {
                    const reader = new FileReader();
                    reader.onload = (e) => { img.src = e.target.result; };
                    reader.onerror = (err) => reject(err);
                    reader.readAsDataURL(fileOrDataUrl);
                  } else {
                    img.src = fileOrDataUrl;
                  }
                });
              }

              // Simpan posisi kursor editor teks sebelum membuka modal
              let savedEditorRange = null;
              function saveEditorSelection() {
                const sel = window.getSelection();
                if (sel && sel.rangeCount > 0) {
                  savedEditorRange = sel.getRangeAt(0).cloneRange();
                }
              }

              function restoreEditorSelection() {
                if (savedEditorRange) {
                  const sel = window.getSelection();
                  if (sel) {
                    sel.removeAllRanges();
                    sel.addRange(savedEditorRange);
                  }
                  savedEditorRange = null;
                }
              }

              // Checkbox Toggle Bagian dari Series (selalu default unchecked)
              function toggleSeriesSection(checked) {
                const cont = document.getElementById('containerSeriesFields');
                const sel = document.getElementById('selectSeriesId');
                if (cont) {
                  cont.classList.toggle('hidden', !checked);
                }
                if (!checked && sel) {
                  sel.value = '';
                }
              }

              // MODAL: Sisipkan / Edit Foto ke Dalam Naskah (Inline Photo & Slide Carousel)
              let currentInlineCompressedDataUrl = null;
              let editingInlineFigureElement = null; // Menyimpan referensi figure yang sedang diedit
              let activeInsertPhotoMode = 'single'; // 'single' atau 'slide'
              let currentInlinePhotoRatio = '16:9'; // '16:9', '4:3', '1:1', '4:5', '9:16'
              let currentInlineSinglePosition = '50% 50%'; // Persentase object-position
              let currentSlideImagesList = []; // Array of { dataUrl, sizeKb, name, caption, credit, position }

              // Crop Adjuster States for Inline Photos
              let inlineCropTargetType = 'single'; // 'single' atau index number
              let inlineCropPanX = 0;
              let inlineCropPanY = 0;
              let isInlineCropDragging = false;
              let inlineCropDragStartX = 0;
              let inlineCropDragStartY = 0;

              function setInlinePhotoRatio(ratio) {
                currentInlinePhotoRatio = ratio || '16:9';
                const ratios = ['16:9', '4:3', '1:1', '4:5', '9:16'];
                ratios.forEach(r => {
                  const key = r.replace(':', '_');
                  const btn = document.getElementById('ratioBtn_' + key);
                  if (btn) {
                    if (r === currentInlinePhotoRatio) {
                      btn.className = 'px-3 py-1.5 rounded-xl border transition cursor-pointer bg-red-50 text-[#CC0000] border-red-300 font-extrabold shadow-2xs';
                    } else {
                      btn.className = 'px-3 py-1.5 rounded-xl border transition cursor-pointer bg-white text-zinc-600 border-zinc-200 hover:border-zinc-300';
                    }
                  }
                });

                // Update Single Preview Viewport Aspect Ratio class
                const vp = document.getElementById('inlineSingleViewport');
                if (vp) {
                  vp.className = vp.className.replace(/aspect-S+/g, '');
                  vp.classList.add(getRatioAspectClass(currentInlinePhotoRatio));
                }

                // Update Crop Adjuster Viewport Aspect Ratio
                const cropVp = document.getElementById('inlineCropViewport');
                if (cropVp) {
                  cropVp.className = cropVp.className.replace(/aspect-S+/g, '');
                  cropVp.classList.add(getRatioAspectClass(currentInlinePhotoRatio));
                }
              }

              function getRatioAspectClass(r) {
                switch(r) {
                  case '4:3': return 'aspect-[4/3]';
                  case '1:1': return 'aspect-square';
                  case '4:5': return 'aspect-[4/5]';
                  case '9:16': return 'aspect-[9/16]';
                  default: return 'aspect-video'; // 16:9
                }
              }

              function switchInsertPhotoMode(mode) {
                activeInsertPhotoMode = mode;
                const tabSingle = document.getElementById('tabBtnSinglePhoto');
                const tabSlide = document.getElementById('tabBtnSlidePhoto');
                const paneSingle = document.getElementById('paneSinglePhoto');
                const paneSlide = document.getElementById('paneSlidePhoto');
                const btnConfirm = document.getElementById('btnConfirmInsertPhoto');

                if (mode === 'single') {
                  tabSingle.className = 'flex-1 py-2 text-xs font-bold rounded-xl transition bg-white text-zinc-900 shadow-2xs cursor-pointer flex items-center justify-center gap-1.5';
                  tabSlide.className = 'flex-1 py-2 text-xs font-bold rounded-xl transition text-zinc-500 hover:text-zinc-900 cursor-pointer flex items-center justify-center gap-1.5';
                  paneSingle.classList.remove('hidden');
                  paneSlide.classList.add('hidden');
                  btnConfirm.disabled = !currentInlineCompressedDataUrl;
                } else {
                  tabSlide.className = 'flex-1 py-2 text-xs font-bold rounded-xl transition bg-white text-zinc-900 shadow-2xs cursor-pointer flex items-center justify-center gap-1.5';
                  tabSingle.className = 'flex-1 py-2 text-xs font-bold rounded-xl transition text-zinc-500 hover:text-zinc-900 cursor-pointer flex items-center justify-center gap-1.5';
                  paneSlide.classList.remove('hidden');
                  paneSingle.classList.add('hidden');
                  btnConfirm.disabled = currentSlideImagesList.length < 2;
                }
              }

              function updateSinglePreviewOverlay() {
                const cap = document.getElementById('inlinePhotoCaption').value.trim();
                const cred = document.getElementById('inlinePhotoCredit').value.trim();
                const capEl = document.getElementById('inlinePreviewOverlayCaption');
                const credEl = document.getElementById('inlinePreviewOverlayCredit');
                if (capEl) capEl.textContent = cap || 'Keterangan foto akan muncul di sini...';
                if (credEl) {
                  if (cred) {
                    credEl.textContent = 'Foto: ' + cred;
                    credEl.classList.remove('hidden');
                  } else {
                    credEl.classList.add('hidden');
                  }
                }
              }

              function insertArticleImage(targetFigure = null) {
                saveEditorSelection();
                editingInlineFigureElement = targetFigure;
                currentInlineCompressedDataUrl = null;
                currentSlideImagesList = [];
                currentInlinePhotoRatio = '16:9';
                currentInlineSinglePosition = '50% 50%';

                const fileInput = document.getElementById('fileUploadArticleInline');
                if (fileInput) fileInput.value = '';
                const slideInput = document.getElementById('fileUploadArticleSlide');
                if (slideInput) slideInput.value = '';

                const modalTitle = document.getElementById('inlinePhotoModalTitle');
                const modalDesc = document.getElementById('inlinePhotoModalDesc');
                const btnConfirm = document.getElementById('btnConfirmInsertPhoto');
                const captionInput = document.getElementById('inlinePhotoCaption');
                const creditInput = document.getElementById('inlinePhotoCredit');
                const previewCont = document.getElementById('inlinePhotoPreviewContainer');
                const previewImg = document.getElementById('inlinePhotoPreviewImg');
                const badge = document.getElementById('inlinePhotoSizeBadge');

                if (targetFigure) {
                  // Cek apakah target figure adalah slider atau foto tunggal
                  const isSlider = targetFigure.classList.contains('gnn-article-slider');

                  if (isSlider) {
                    // MODE EDIT SLIDER FOTO
                    switchInsertPhotoMode('slide');
                    if (modalTitle) modalTitle.textContent = 'Edit Slide Foto & Keterangan';
                    if (modalDesc) modalDesc.textContent = 'Atur rasio, ubah foto slide, atau sesuaikan keterangan & kredit';
                    if (btnConfirm) {
                      btnConfirm.textContent = 'Simpan Perubahan Slide';
                      btnConfirm.disabled = false;
                    }

                    const savedRatio = targetFigure.getAttribute('data-ratio') || '16:9';
                    setInlinePhotoRatio(savedRatio);

                    const slideItems = targetFigure.querySelectorAll('.gnn-slide-item');
                    currentSlideImagesList = [];
                    slideItems.forEach((si, sIdx) => {
                      const img = si.querySelector('img');
                      const cap = si.getAttribute('data-caption') || (img ? img.getAttribute('alt') || '' : '');
                      const cred = si.getAttribute('data-credit') || '';
                      const pos = (img ? img.style.objectPosition : '') || '50% 50%';
                      const src = img ? img.getAttribute('src') : '';
                      if (src) {
                        currentSlideImagesList.push({
                          dataUrl: src,
                          sizeKb: 60,
                          name: 'Slide ' + (sIdx + 1),
                          caption: cap,
                          credit: cred,
                          position: pos
                        });
                      }
                    });
                    renderSlideThumbs();
                  } else {
                    // MODE EDIT FOTO TUNGGAL
                    switchInsertPhotoMode('single');
                    if (modalTitle) modalTitle.textContent = 'Edit Foto & Keterangan Naskah';
                    if (modalDesc) modalDesc.textContent = 'Atur rasio, ganti foto, atau ubah posisi crop & keterangan';
                    if (btnConfirm) {
                      btnConfirm.textContent = 'Simpan Perubahan Foto';
                      btnConfirm.disabled = false;
                    }

                    const savedRatio = targetFigure.getAttribute('data-ratio') || '16:9';
                    setInlinePhotoRatio(savedRatio);

                    const existingImg = targetFigure.querySelector('img');
                    const existingFigcaption = targetFigure.querySelector('figcaption');

                    if (existingImg && existingImg.getAttribute('src')) {
                      currentInlineCompressedDataUrl = existingImg.getAttribute('src');
                      if (previewImg) {
                        previewImg.src = currentInlineCompressedDataUrl;
                        currentInlineSinglePosition = existingImg.style.objectPosition || '50% 50%';
                        previewImg.style.objectPosition = currentInlineSinglePosition;
                      }
                      if (previewCont) previewCont.classList.remove('hidden');
                      if (badge) badge.textContent = 'Foto Terpasang';
                    }

                    let rawCap = '';
                    let rawCred = targetFigure.getAttribute('data-credit') || '';
                    if (existingFigcaption) {
                      const strongSpan = existingFigcaption.querySelector('span.font-semibold');
                      rawCap = strongSpan ? strongSpan.textContent.trim() : existingFigcaption.textContent.replace(/Foto:.*$/i, '').trim();
                    } else if (existingImg) {
                      rawCap = existingImg.getAttribute('alt') || '';
                    }

                    if (captionInput) captionInput.value = rawCap;
                    if (creditInput) creditInput.value = rawCred;
                    updateSinglePreviewOverlay();
                  }
                } else {
                  // MODE BARU (Default 16:9 Landscape)
                  switchInsertPhotoMode('single');
                  setInlinePhotoRatio('16:9');
                  if (modalTitle) modalTitle.textContent = 'Sisipkan Foto ke Dalam Naskah';
                  if (modalDesc) modalDesc.textContent = 'Pilih rasio foto (otomatis 16:9 landscape), kompresi optimal &le; 60 KB';
                  if (btnConfirm) {
                    btnConfirm.textContent = 'Sisipkan ke Naskah';
                    btnConfirm.disabled = true;
                  }
                  if (previewCont) previewCont.classList.add('hidden');
                  if (captionInput) captionInput.value = '';
                  if (creditInput) creditInput.value = '';
                  renderSlideThumbs();
                }

                const modal = document.getElementById('modalInsertArticlePhoto');
                if (modal) {
                  modal.classList.remove('hidden');
                  modal.style.display = 'flex';
                }
              }

              function closeInsertPhotoModal() {
                editingInlineFigureElement = null;
                const modal = document.getElementById('modalInsertArticlePhoto');
                if (modal) {
                  modal.classList.add('hidden');
                  modal.style.display = 'none';
                }
              }

              async function handleArticleImageSelected(input) {
                if (input.files && input.files[0]) {
                  const file = input.files[0];
                  try {
                    const btn = document.getElementById('btnConfirmInsertPhoto');
                    btn.disabled = true;
                    btn.textContent = 'Mengompresi...';

                    const res = await compressImageToUnder60KB(file, 60);
                    currentInlineCompressedDataUrl = res.dataUrl;

                    const previewImg = document.getElementById('inlinePhotoPreviewImg');
                    previewImg.src = res.dataUrl;
                    currentInlineSinglePosition = '50% 50%';
                    previewImg.style.objectPosition = currentInlineSinglePosition;

                    const badge = document.getElementById('inlinePhotoSizeBadge');
                    badge.textContent = `Tersimpan: ${res.sizeKb} KB (Jernih)`;

                    document.getElementById('inlinePhotoPreviewContainer').classList.remove('hidden');

                    const fileNameClean = file.name.replace(/\.[^/.]+$/, '');
                    if (!document.getElementById('inlinePhotoCaption').value) {
                      document.getElementById('inlinePhotoCaption').value = fileNameClean;
                    }
                    updateSinglePreviewOverlay();

                    btn.disabled = false;
                    btn.textContent = editingInlineFigureElement ? 'Simpan Perubahan Foto' : 'Sisipkan ke Naskah';
                  } catch (err) {
                    alert('Gagal memproses gambar: ' + err.message);
                  }
                }
              }

              async function handleArticleSlideImagesSelected(input) {
                if (input.files && input.files.length > 0) {
                  const btn = document.getElementById('btnConfirmInsertPhoto');
                  btn.disabled = true;
                  btn.textContent = 'Memproses Foto Slide...';

                  for (let i = 0; i < input.files.length; i++) {
                    const file = input.files[i];
                    try {
                      const res = await compressImageToUnder60KB(file, 60);
                      currentSlideImagesList.push({
                        dataUrl: res.dataUrl,
                        sizeKb: res.sizeKb,
                        name: file.name,
                        caption: '',
                        credit: '',
                        position: '50% 50%'
                      });
                    } catch (e) {
                      console.error('Error compress slide image:', e);
                    }
                  }

                  renderSlideThumbs();
                  input.value = '';
                  btn.textContent = editingInlineFigureElement ? 'Simpan Perubahan Slide' : 'Sisipkan ke Naskah';
                  btn.disabled = currentSlideImagesList.length < 2;
                }
              }

              function renderSlideThumbs() {
                const cont = document.getElementById('slideListContainer');
                const list = document.getElementById('slideThumbsList');
                const countLbl = document.getElementById('slideCountLabel');
                const btnConfirm = document.getElementById('btnConfirmInsertPhoto');

                if (!cont || !list) return;

                if (currentSlideImagesList.length === 0) {
                  cont.classList.add('hidden');
                  list.innerHTML = '';
                  if (activeInsertPhotoMode === 'slide') btnConfirm.disabled = true;
                  return;
                }

                cont.classList.remove('hidden');
                countLbl.textContent = `${currentSlideImagesList.length} Foto Slide Terpilih`;
                if (activeInsertPhotoMode === 'slide') {
                  btnConfirm.disabled = currentSlideImagesList.length < 2;
                }

                const aspectClass = getRatioAspectClass(currentInlinePhotoRatio);

                list.innerHTML = currentSlideImagesList.map((item, idx) => `
                  <div class="p-3 rounded-2xl border border-zinc-200 bg-zinc-50/90 space-y-2.5 relative">
                    <div class="flex items-start gap-3">
                      <!-- Thumbnail with chosen aspect ratio preview -->
                      <div class="relative w-24 ${aspectClass} rounded-xl overflow-hidden shrink-0 border border-zinc-300 bg-zinc-950 shadow-2xs">
                        <img src="${item.dataUrl}" style="object-position: ${item.position || '50% 50%'};" class="w-full h-full object-cover">
                        <span class="absolute top-1 left-1 bg-black/75 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full">#${idx + 1}</span>
                        <span class="absolute bottom-1 right-1 bg-black/60 text-white text-[8px] font-mono px-1 rounded">${item.sizeKb || 60}KB</span>
                      </div>
                      <div class="flex-1 min-w-0 space-y-1.5">
                        <div class="flex items-center justify-between">
                          <span class="text-[10px] font-black uppercase tracking-wider text-[#CC0000]">Foto Slide ${idx + 1}</span>
                          <div class="flex items-center gap-2">
                            <!-- Tombol Ganti Foto Slide -->
                            <button type="button" onclick="document.getElementById('fileReplaceSlide_${idx}').click()" class="text-blue-600 hover:underline text-[11px] font-bold transition inline-flex items-center gap-0.5 cursor-pointer">
                              <span>Ganti Foto</span>
                            </button>
                            <input type="file" id="fileReplaceSlide_${idx}" accept="image/*" class="hidden" onchange="replaceSlidePhotoFile(${idx}, this)">
                            <span class="text-zinc-300">|</span>
                            <!-- Tombol Atur Posisi Slide -->
                            <button type="button" onclick="openCropPositionModalForSlide(${idx})" class="text-zinc-700 hover:text-black text-[11px] font-bold transition inline-flex items-center gap-0.5 cursor-pointer">
                              <span>Atur Posisi</span>
                            </button>
                            <span class="text-zinc-300">|</span>
                            <!-- Tombol Hapus Slide -->
                            <button type="button" onclick="removeSlidePhoto(${idx})" class="text-zinc-400 hover:text-red-600 text-[11px] font-bold transition inline-flex items-center gap-0.5 cursor-pointer">
                              <span>Hapus</span>
                            </button>
                          </div>
                        </div>
                        <div>
                          <input type="text" value="${escapeHtmlAttr(item.caption || '')}" oninput="updateSlideCaption(${idx}, this.value)" placeholder="Keterangan foto #${idx + 1}..." class="w-full px-2.5 py-1.5 text-xs border border-zinc-200 rounded-lg focus:border-[#CC0000] bg-white outline-none">
                        </div>
                        <div>
                          <input type="text" value="${escapeHtmlAttr(item.credit || '')}" oninput="updateSlideCredit(${idx}, this.value)" placeholder="Kredit foto #${idx + 1} (cth: Dok. Redaksi)..." class="w-full px-2.5 py-1.5 text-xs border border-zinc-200 rounded-lg focus:border-[#CC0000] bg-white outline-none">
                        </div>
                      </div>
                    </div>
                  </div>
                `).join('');
              }

              async function replaceSlidePhotoFile(index, input) {
                if (input.files && input.files[0] && currentSlideImagesList[index]) {
                  try {
                    const res = await compressImageToUnder60KB(input.files[0], 60);
                    currentSlideImagesList[index].dataUrl = res.dataUrl;
                    currentSlideImagesList[index].sizeKb = res.sizeKb;
                    currentSlideImagesList[index].position = '50% 50%';
                    renderSlideThumbs();
                  } catch (e) {
                    alert('Gagal mengganti foto slide: ' + e.message);
                  }
                }
              }

              function updateSlideCaption(index, val) {
                if (currentSlideImagesList[index]) {
                  currentSlideImagesList[index].caption = val;
                }
              }

              function updateSlideCredit(index, val) {
                if (currentSlideImagesList[index]) {
                  currentSlideImagesList[index].credit = val;
                }
              }

              function removeSlidePhoto(index) {
                currentSlideImagesList.splice(index, 1);
                renderSlideThumbs();
              }

              // MODAL KHUSUS ATUR POSISI FOTO (CROP & DRAG PAN)
              function openCropPositionModalForSingle() {
                if (!currentInlineCompressedDataUrl) return;
                inlineCropTargetType = 'single';
                const img = document.getElementById('inlineCropImg');
                img.src = currentInlineCompressedDataUrl;
                setupInlineCropAdjuster(currentInlineSinglePosition);
              }

              function openCropPositionModalForSlide(index) {
                if (!currentSlideImagesList[index]) return;
                inlineCropTargetType = index;
                const img = document.getElementById('inlineCropImg');
                img.src = currentSlideImagesList[index].dataUrl;
                setupInlineCropAdjuster(currentSlideImagesList[index].position || '50% 50%');
              }

              function setupInlineCropAdjuster(initialPosStr) {
                const vp = document.getElementById('inlineCropViewport');
                vp.className = vp.className.replace(/aspect-S+/g, '');
                vp.classList.add(getRatioAspectClass(currentInlinePhotoRatio));

                // Parse initial percentage
                const parts = (initialPosStr || '50% 50%').split(' ');
                const pctX = parseFloat(parts[0]) || 50;
                const pctY = parseFloat(parts[1]) || 50;

                const img = document.getElementById('inlineCropImg');
                img.onload = () => {
                  inlineCropPanX = 0;
                  inlineCropPanY = 0;
                  updateInlineCropTransform();
                };

                document.getElementById('modalInlineCropAdjuster').classList.remove('hidden');
              }

              function closeInlineCropAdjuster() {
                document.getElementById('modalInlineCropAdjuster').classList.add('hidden');
              }

              function updateInlineCropTransform() {
                const img = document.getElementById('inlineCropImg');
                if (!img) return;
                img.style.transform = `translate(${inlineCropPanX}px, ${inlineCropPanY}px)`;
              }

              function setInlineQuickFocus(pos) {
                const vp = document.getElementById('inlineCropViewport');
                const img = document.getElementById('inlineCropImg');
                if (!vp || !img) return;

                const vpW = vp.clientWidth;
                const vpH = vp.clientHeight;
                const scaleCover = Math.max(vpW / img.naturalWidth, vpH / img.naturalHeight);
                const maxPanY = Math.max(0, (img.naturalHeight * scaleCover - vpH) / 2);

                if (pos === 'top') {
                  inlineCropPanY = maxPanY;
                  inlineCropPanX = 0;
                } else if (pos === 'bottom') {
                  inlineCropPanY = -maxPanY;
                  inlineCropPanX = 0;
                } else {
                  inlineCropPanX = 0;
                  inlineCropPanY = 0;
                }
                updateInlineCropTransform();
              }

              function applyInlineCropAdjuster() {
                const vp = document.getElementById('inlineCropViewport');
                const img = document.getElementById('inlineCropImg');
                let posPercentStr = '50% 50%';

                if (vp && img && img.naturalWidth && img.naturalHeight) {
                  const vpW = vp.clientWidth;
                  const vpH = vp.clientHeight;
                  const scaleCover = Math.max(vpW / img.naturalWidth, vpH / img.naturalHeight);
                  const maxPanX = Math.max(1, (img.naturalWidth * scaleCover - vpW) / 2);
                  const maxPanY = Math.max(1, (img.naturalHeight * scaleCover - vpH) / 2);
                  const pctX = Math.round(50 - (inlineCropPanX / maxPanX) * 50);
                  const pctY = Math.round(50 - (inlineCropPanY / maxPanY) * 50);
                  posPercentStr = `${Math.min(100, Math.max(0, pctX))}% ${Math.min(100, Math.max(0, pctY))}%`;
                }

                if (inlineCropTargetType === 'single') {
                  currentInlineSinglePosition = posPercentStr;
                  const previewImg = document.getElementById('inlinePhotoPreviewImg');
                  if (previewImg) previewImg.style.objectPosition = currentInlineSinglePosition;
                } else if (typeof inlineCropTargetType === 'number' && currentSlideImagesList[inlineCropTargetType]) {
                  currentSlideImagesList[inlineCropTargetType].position = posPercentStr;
                  renderSlideThumbs();
                }

                closeInlineCropAdjuster();
              }

              // Event listeners for dragging in Inline Crop Modal
              (function initInlineCropDragListeners() {
                const vp = document.getElementById('inlineCropViewport');
                if (!vp) return;

                function startDrag(clientX, clientY) {
                  isInlineCropDragging = true;
                  inlineCropDragStartX = clientX - inlineCropPanX;
                  inlineCropDragStartY = clientY - inlineCropPanY;
                }

                function moveDrag(clientX, clientY) {
                  if (!isInlineCropDragging) return;
                  inlineCropPanX = clientX - inlineCropDragStartX;
                  inlineCropPanY = clientY - inlineCropDragStartY;
                  updateInlineCropTransform();
                }

                function endDrag() {
                  isInlineCropDragging = false;
                }

                vp.addEventListener('mousedown', (e) => { e.preventDefault(); startDrag(e.clientX, e.clientY); });
                window.addEventListener('mousemove', (e) => { moveDrag(e.clientX, e.clientY); });
                window.addEventListener('mouseup', endDrag);

                vp.addEventListener('touchstart', (e) => {
                  if (e.touches.length === 1) startDrag(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchmove', (e) => {
                  if (e.touches.length === 1) moveDrag(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchend', endDrag);
              })();

              function confirmInsertArticlePhoto() {
                const ratio = currentInlinePhotoRatio || '16:9';
                const aspectClass = getRatioAspectClass(ratio);

                if (activeInsertPhotoMode === 'single') {
                  if (!currentInlineCompressedDataUrl) return;
                  const caption = document.getElementById('inlinePhotoCaption').value.trim();
                  const credit = document.getElementById('inlinePhotoCredit').value.trim();
                  const creditHtml = credit ? `<span class="text-zinc-300 text-[10px]">Foto: ${escapeHtmlAttr(credit)}</span>` : '';

                  if (editingInlineFigureElement) {
                    editingInlineFigureElement.setAttribute('data-ratio', ratio);
                    if (credit) editingInlineFigureElement.setAttribute('data-credit', credit);
                    else editingInlineFigureElement.removeAttribute('data-credit');

                    const wrapDiv = editingInlineFigureElement.querySelector('.gnn-photo-wrap');
                    if (wrapDiv) {
                      wrapDiv.className = wrapDiv.className.replace(/aspect-\S+/g, '');
                      wrapDiv.classList.add(aspectClass);
                    }

                    const imgEl = editingInlineFigureElement.querySelector('img');
                    if (imgEl) {
                      imgEl.src = currentInlineCompressedDataUrl;
                      imgEl.alt = caption;
                      imgEl.style.objectPosition = currentInlineSinglePosition;
                    }

                    let figcapEl = editingInlineFigureElement.querySelector('figcaption');
                    if (figcapEl) {
                      figcapEl.innerHTML = `<span class="block font-semibold">${escapeHtmlAttr(caption)}</span>${creditHtml}`;
                    }

                    closeInsertPhotoModal();
                    syncEditorToTextarea();
                    return;
                  }

                  // INSERT FOTO TUNGGAL BARU DENGAN OVERLAY CAPTION DI BAWAH KIRI
                  const figHtml = `<figure class="my-6 text-center relative group cursor-pointer overflow-hidden rounded-2xl shadow-sm border border-zinc-200" contenteditable="false"${credit ? ` data-credit="${escapeHtmlAttr(credit)}"` : ''} data-ratio="${ratio}" itemscope itemtype="https://schema.org/ImageObject"><div class="gnn-photo-wrap relative w-full overflow-hidden ${aspectClass} bg-zinc-950"><img src="${currentInlineCompressedDataUrl}" alt="${escapeHtmlAttr(caption)}" itemprop="contentUrl" loading="lazy" decoding="async" style="object-position: ${currentInlineSinglePosition};" class="w-full h-full object-cover select-none hover:opacity-95 transition" /><meta itemprop="name" content="${escapeHtmlAttr(caption)}" /><figcaption class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/90 via-black/55 to-transparent p-3 pt-7 text-left text-white text-[11px] font-medium leading-relaxed pointer-events-none" itemprop="caption description"><span class="block font-semibold">${escapeHtmlAttr(caption)}</span>${creditHtml}</figcaption></div></figure><p><br></p>`;

                  closeInsertPhotoModal();
                  document.getElementById('editorContent').focus();
                  restoreEditorSelection();
                  document.execCommand('insertHTML', false, figHtml);
                  syncEditorToTextarea();

                } else if (activeInsertPhotoMode === 'slide') {
                  if (currentSlideImagesList.length < 2) {
                    alert('Harap pilih minimal 2 foto untuk membuat slide foto (carousel).');
                    return;
                  }

                  const firstCap = (currentSlideImagesList[0]?.caption || '').trim();
                  const firstCred = (currentSlideImagesList[0]?.credit || '').trim();
                  const firstCreditHtml = firstCred ? `<span class="text-zinc-300 text-[10px]">Foto: ${escapeHtmlAttr(firstCred)}</span>` : '';

                  const slidesHtml = currentSlideImagesList.map((item, idx) => {
                    const cap = (item.caption || '').trim();
                    const cred = (item.credit || '').trim();
                    const altText = cap || `Foto ${idx + 1}`;
                    const pos = item.position || '50% 50%';
                    return `
                    <div class="gnn-slide-item ${idx === 0 ? 'block' : 'hidden'} transition-all duration-300" style="${idx === 0 ? 'display: block;' : 'display: none;'}" data-slide-index="${idx}" data-caption="${escapeHtmlAttr(cap)}" data-credit="${escapeHtmlAttr(cred)}" itemscope itemtype="https://schema.org/ImageObject">
                      <img src="${item.dataUrl}" alt="${escapeHtmlAttr(altText)}" itemprop="contentUrl" loading="lazy" decoding="async" style="object-position: ${pos};" class="w-full h-full object-cover select-none" />
                      <meta itemprop="name" content="${escapeHtmlAttr(altText)}" />
                      <meta itemprop="caption description" content="${escapeHtmlAttr(cap ? (cred ? `${cap} (Foto: ${cred})` : cap) : altText)}" />
                    </div>
                  `;
                  }).join('');

                  if (editingInlineFigureElement && editingInlineFigureElement.classList.contains('gnn-article-slider')) {
                    // EDIT SLIDER YANG SUDAH ADA
                    const sliderId = editingInlineFigureElement.id || ('gnn-slider-' + Math.random().toString(36).substring(2, 9));
                    editingInlineFigureElement.id = sliderId;
                    editingInlineFigureElement.setAttribute('data-total', currentSlideImagesList.length);
                    editingInlineFigureElement.setAttribute('data-ratio', ratio);

                    const vp = editingInlineFigureElement.querySelector('.gnn-slider-viewport');
                    if (vp) {
                      vp.className = vp.className.replace(/aspect-\S+/g, '');
                      vp.classList.add(aspectClass);
                    }

                    const track = editingInlineFigureElement.querySelector('.gnn-slider-track');
                    if (track) {
                      track.innerHTML = slidesHtml;
                    } else if (vp) {
                      vp.innerHTML = `<div class="gnn-slider-track">${slidesHtml}</div>`;
                    }

                    const countTotalSpan = editingInlineFigureElement.querySelector('.gnn-slide-total');
                    if (countTotalSpan) countTotalSpan.textContent = currentSlideImagesList.length;

                    const figcap = editingInlineFigureElement.querySelector('.gnn-slide-caption');
                    if (figcap) {
                      figcap.innerHTML = `<span class="block font-semibold">${escapeHtmlAttr(firstCap)}</span>${firstCreditHtml}`;
                    }

                    closeInsertPhotoModal();
                    syncEditorToTextarea();
                    return;
                  }

                  // INSERT SLIDER CAROUSEL BARU DENGAN 1 RASIO DAN OVERLAY CAPTION
                  const sliderId = 'gnn-slider-' + Math.random().toString(36).substring(2, 9);
                  const sliderBlockHtml = `
                    <figure class="my-6 text-center relative select-none gnn-article-slider overflow-hidden rounded-2xl shadow-sm border border-zinc-200" id="${sliderId}" data-current="0" data-total="${currentSlideImagesList.length}" data-ratio="${ratio}" contenteditable="false">
                      <div class="gnn-slider-viewport relative w-full overflow-hidden ${aspectClass} bg-zinc-950 group">
                        <div class="gnn-slider-track">
                          ${slidesHtml}
                        </div>
                        
                        <!-- Navigasi Geser Kiri / Kanan -->
                        <button type="button" onclick="gnnPrevArticleSlide('${sliderId}')" class="gnn-slider-prev-btn absolute left-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-black/60 hover:bg-black/85 text-white flex items-center justify-center font-black text-lg shadow-lg cursor-pointer transition opacity-90 hover:scale-105 z-20 select-none">
                          &#8249;
                        </button>
                        <button type="button" onclick="gnnNextArticleSlide('${sliderId}')" class="gnn-slider-next-btn absolute right-3 top-1/2 -translate-y-1/2 w-9 h-9 rounded-full bg-black/60 hover:bg-black/85 text-white flex items-center justify-center font-black text-lg shadow-lg cursor-pointer transition opacity-90 hover:scale-105 z-20 select-none">
                          &#8250;
                        </button>
                        
                        <!-- Badge Indikator Slide -->
                        <div class="absolute top-3 right-3 bg-black/75 backdrop-blur-xs text-white text-[11px] font-bold px-2.5 py-1 rounded-full pointer-events-none z-20">
                          <span class="gnn-slide-current">1</span> / <span class="gnn-slide-total">${currentSlideImagesList.length}</span>
                        </div>

                        <!-- Caption Overlay Layer di Sisi Bawah Foto -->
                        <figcaption class="gnn-slide-caption absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/90 via-black/60 to-transparent p-3 pt-7 text-left text-white text-[11px] font-medium leading-relaxed pointer-events-none z-20">
                          <span class="block font-semibold">${escapeHtmlAttr(firstCap)}</span>${firstCreditHtml}
                        </figcaption>
                      </div>
                    </figure><p><br></p>
                  `;

                  closeInsertPhotoModal();
                  document.getElementById('editorContent').focus();
                  restoreEditorSelection();
                  document.execCommand('insertHTML', false, sliderBlockHtml);
                  syncEditorToTextarea();
                }
              }

              // Navigasi Slide Foto di dalam Editor & Tampilan
              window.gnnPrevArticleSlide = function(sliderId) {
                const slider = typeof sliderId === 'string' ? document.getElementById(sliderId) : sliderId;
                if (!slider) return;
                const items = slider.querySelectorAll('.gnn-slide-item');
                const total = items.length || parseInt(slider.getAttribute('data-total') || '1', 10);
                let cur = parseInt(slider.getAttribute('data-current') || '0', 10);
                cur = (cur - 1 + total) % total;
                updateArticleSlideView(slider, cur);
              };

              window.gnnNextArticleSlide = function(sliderId) {
                const slider = typeof sliderId === 'string' ? document.getElementById(sliderId) : sliderId;
                if (!slider) return;
                const items = slider.querySelectorAll('.gnn-slide-item');
                const total = items.length || parseInt(slider.getAttribute('data-total') || '1', 10);
                let cur = parseInt(slider.getAttribute('data-current') || '0', 10);
                cur = (cur + 1) % total;
                updateArticleSlideView(slider, cur);
              };

              function updateArticleSlideView(slider, newIdx) {
                slider.setAttribute('data-current', newIdx);
                const items = slider.querySelectorAll('.gnn-slide-item');
                const track = slider.querySelector('.gnn-slider-track');
                let activeCap = '';
                let activeCred = '';

                if (track) {
                  // Jika slider menggunakan struktur track modern
                  track.style.transform = `translate3d(-${newIdx * 100}%, 0, 0)`;
                  items.forEach((el, idx) => {
                    el.classList.remove('hidden');
                    el.classList.add('block');
                    el.style.display = 'block';
                    if (idx === newIdx) {
                      activeCap = (el.getAttribute('data-caption') || '').trim();
                      activeCred = (el.getAttribute('data-credit') || '').trim();
                    }
                  });
                } else {
                  // Fallback struktur lama (hide/show)
                  items.forEach((el, idx) => {
                    if (idx === newIdx) {
                      el.classList.remove('hidden');
                      el.classList.add('block');
                      el.style.display = 'block';
                      activeCap = (el.getAttribute('data-caption') || '').trim();
                      activeCred = (el.getAttribute('data-credit') || '').trim();
                    } else {
                      el.classList.remove('block');
                      el.classList.add('hidden');
                      el.style.display = 'none';
                    }
                  });
                }

                const curSpan = slider.querySelector('.gnn-slide-current');
                if (curSpan) curSpan.textContent = newIdx + 1;

                const figcap = slider.querySelector('.gnn-slide-caption');
                if (figcap) {
                  const creditHtml = activeCred ? `<span class="text-zinc-300 text-[10px]">Foto: ${escapeHtmlAttr(activeCred)}</span>` : '';
                  figcap.innerHTML = `<span class="block font-semibold">${escapeHtmlAttr(activeCap)}</span>${creditHtml}`;
                }
              }

              // MODAL: Sisipkan Media Sosial dengan Live Preview (YouTube, Instagram, Twitter/X, Facebook)
              let activeSocialPlatform = 'youtube';
              let currentSocialEmbedCode = '';

              function insertSocialEmbed() {
                saveEditorSelection();
                const urlInput = document.getElementById('socialEmbedUrlInput');
                if (urlInput) urlInput.value = '';
                const previewArea = document.getElementById('socialPreviewArea');
                if (previewArea) previewArea.innerHTML = 'Masukkan URL di atas dan klik "Pratinjau" untuk melihat tampilan embed media sosial.';
                const btnConfirm = document.getElementById('btnConfirmSocialEmbed');
                if (btnConfirm) btnConfirm.disabled = true;
                setSocialPlatform('youtube');

                const modal = document.getElementById('modalSocialEmbed');
                if (modal) {
                  modal.classList.remove('hidden');
                  modal.style.display = 'flex';
                }
              }

              function closeSocialEmbedModal() {
                const modal = document.getElementById('modalSocialEmbed');
                if (modal) {
                  modal.classList.add('hidden');
                  modal.style.display = 'none';
                }
              }

              function setSocialPlatform(platform) {
                activeSocialPlatform = platform;
                const platforms = ['youtube', 'instagram', 'twitter', 'facebook'];
                platforms.forEach(p => {
                  const tab = document.getElementById('tabSocial' + p.charAt(0).toUpperCase() + p.slice(1));
                  if (tab) {
                    if (p === platform) {
                      if (p === 'youtube') tab.className = 'py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 bg-red-600 text-white shadow-xs';
                      else if (p === 'instagram') tab.className = 'py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 bg-gradient-to-r from-purple-600 to-pink-600 text-white shadow-xs';
                      else if (p === 'twitter') tab.className = 'py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 bg-zinc-900 text-white shadow-xs';
                      else if (p === 'facebook') tab.className = 'py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 bg-blue-600 text-white shadow-xs';
                    } else {
                      tab.className = 'py-2 text-xs font-bold rounded-xl transition flex items-center justify-center gap-1.5 text-zinc-600 hover:text-zinc-900';
                    }
                  }
                });

                const label = document.getElementById('socialUrlLabel');
                const input = document.getElementById('socialEmbedUrlInput');
                if (platform === 'youtube') {
                  label.textContent = 'URL Video YouTube';
                  input.placeholder = 'Contoh: https://www.youtube.com/watch?v=... atau https://youtu.be/...';
                } else if (platform === 'instagram') {
                  label.textContent = 'URL Postingan / Reel Instagram';
                  input.placeholder = 'Contoh: https://www.instagram.com/p/... atau https://www.instagram.com/reel/...';
                } else if (platform === 'twitter') {
                  label.textContent = 'URL Postingan X (Twitter)';
                  input.placeholder = 'Contoh: https://x.com/username/status/...';
                } else if (platform === 'facebook') {
                  label.textContent = 'URL Postingan Facebook';
                  input.placeholder = 'Contoh: https://www.facebook.com/.../posts/...';
                }

                if (input.value.trim()) {
                  generateSocialPreview();
                }
              }

              function handleSocialUrlInput(val) {
                const trimmed = val.trim();
                // Auto detect platform based on URL
                if (trimmed.includes('youtube.com') || trimmed.includes('youtu.be')) {
                  if (activeSocialPlatform !== 'youtube') setSocialPlatform('youtube');
                } else if (trimmed.includes('instagram.com')) {
                  if (activeSocialPlatform !== 'instagram') setSocialPlatform('instagram');
                } else if (trimmed.includes('twitter.com') || trimmed.includes('x.com')) {
                  if (activeSocialPlatform !== 'twitter') setSocialPlatform('twitter');
                } else if (trimmed.includes('facebook.com') || trimmed.includes('fb.watch')) {
                  if (activeSocialPlatform !== 'facebook') setSocialPlatform('facebook');
                }
              }

              function generateSocialPreview() {
                const url = document.getElementById('socialEmbedUrlInput').value.trim();
                const previewArea = document.getElementById('socialPreviewArea');
                const btnConfirm = document.getElementById('btnConfirmSocialEmbed');

                if (!url) {
                  previewArea.innerHTML = '<span class="text-zinc-400">Harap masukkan URL terlebih dahulu.</span>';
                  btnConfirm.disabled = true;
                  return;
                }

                currentSocialEmbedCode = '';

                if (activeSocialPlatform === 'youtube') {
                  const match = url.match(/(?:v=|\/embed\/|\/watch\?v=|&v=|\/v\/|youtu\.be\/|\/shorts\/)([^#&?]*)/);
                  const videoId = (match && match[1]) ? match[1] : '';
                  if (!videoId) {
                    previewArea.innerHTML = '<span class="text-red-500 font-semibold">⚠️ Format URL YouTube tidak valid. Gunakan link video standar atau share link.</span>';
                    btnConfirm.disabled = true;
                    return;
                  }
                  currentSocialEmbedCode = `
                    <div class="embed-social embed-youtube my-5 relative rounded-2xl overflow-hidden shadow-md bg-black border border-zinc-200" contenteditable="false">
                      <div class="aspect-video w-full">
                        <iframe src="https://www.youtube-nocookie.com/embed/${videoId}" title="YouTube video player" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen class="w-full h-full rounded-2xl"></iframe>
                      </div>
                    </div>
                  `;
                  previewArea.innerHTML = currentSocialEmbedCode;
                  btnConfirm.disabled = false;
                } else if (activeSocialPlatform === 'instagram') {
                  const match = url.match(/(?:p|reel|tv)\/([^/?#]+)/);
                  const postId = (match && match[1]) ? match[1] : '';
                  const embedSrc = postId ? `https://www.instagram.com/p/${postId}/embed` : url;
                  currentSocialEmbedCode = `
                    <div class="embed-social embed-instagram my-5 max-w-md mx-auto rounded-2xl overflow-hidden shadow-md border border-zinc-200 bg-white p-2" contenteditable="false">
                      <iframe src="${embedSrc}" width="100%" height="480" frameborder="0" scrolling="no" allowtransparency="true" class="w-full h-[480px] rounded-xl"></iframe>
                    </div>
                  `;
                  previewArea.innerHTML = currentSocialEmbedCode;
                  btnConfirm.disabled = false;
                } else if (activeSocialPlatform === 'twitter') {
                  // X / Twitter interactive embed widget
                  currentSocialEmbedCode = `
                    <div class="embed-social embed-twitter my-5 max-w-lg mx-auto rounded-2xl overflow-hidden shadow-md border border-zinc-200 bg-white p-4 text-center" contenteditable="false">
                      <blockquote class="twitter-tweet" data-dnt="true" data-theme="light">
                        <a href="${url}">Memuat postingan X / Twitter...</a>
                      </blockquote>
                      <script async src="https://platform.twitter.com/widgets.js" charset="utf-8"><\/script>
                    </div>
                  `;
                  previewArea.innerHTML = `
                    <div class="p-4 bg-zinc-900 text-white rounded-xl text-left w-full space-y-2">
                      <div class="flex items-center gap-2 text-xs font-bold text-zinc-300">
                        <svg class="w-4 h-4 text-white" fill="currentColor" viewBox="0 0 24 24"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>
                        <span>Postingan X (Twitter) Terverifikasi</span>
                      </div>
                      <p class="text-xs text-zinc-200 truncate font-mono">${url}</p>
                      <p class="text-[11px] text-zinc-400">Postingan ini akan otomatis dirender sebagai embed interaktif resmi di tengah naskah artikel.</p>
                    </div>
                  `;
                  btnConfirm.disabled = false;
                } else if (activeSocialPlatform === 'facebook') {
                  const encodedUrl = encodeURIComponent(url);
                  currentSocialEmbedCode = `
                    <div class="embed-social embed-facebook my-5 max-w-lg mx-auto rounded-2xl overflow-hidden shadow-md border border-zinc-200 bg-white p-2" contenteditable="false">
                      <iframe src="https://www.facebook.com/plugins/post.php?href=${encodedUrl}&show_text=true&width=500" width="100%" height="420" style="border:none;overflow:hidden" scrolling="no" frameborder="0" allowfullscreen="true" allow="autoplay; clipboard-write; encrypted-media; picture-in-picture; web-share" class="w-full h-[420px] rounded-xl"></iframe>
                    </div>
                  `;
                  previewArea.innerHTML = currentSocialEmbedCode;
                  btnConfirm.disabled = false;
                }
              }

              function confirmInsertSocialEmbed() {
                if (!currentSocialEmbedCode) return;
                const embedWithSpacing = `${currentSocialEmbedCode}<p><br></p>`;
                closeSocialEmbedModal();
                document.getElementById('editorContent').focus();
                restoreEditorSelection();
                document.execCommand('insertHTML', false, embedWithSpacing);
                syncEditorToTextarea();
              }

              // File Upload Cover Photo dengan kompresi <= 60 KB
              async function handleCoverFileUpload(input) {
                if (input.files && input.files[0]) {
                  const file = input.files[0];
                  try {
                    const notice = document.getElementById('coverCompressNotice');
                    const noticeText = document.getElementById('coverCompressNoticeText');
                    if (notice) {
                      notice.classList.remove('hidden');
                      noticeText.textContent = 'Sedang mengompresi gambar cover...';
                    }

                    const res = await compressImageToUnder60KB(file, 60);

                    document.getElementById('artImageInput').value = res.dataUrl;
                    const _credUnlock = document.getElementById('inputImageCredit'); if (_credUnlock) { _credUnlock.readOnly = false; _credUnlock.classList.remove('bg-zinc-100', 'cursor-not-allowed', 'opacity-80'); _credUnlock.title = ''; }
                document.getElementById('coverPreviewImg').src = res.dataUrl;

                    if (notice) {
                      noticeText.textContent = `✓ Foto cover berhasil dikompresi: ${res.sizeKb} KB (Jernih & Tajam).`;
                    }

                    const fileNameClean = file.name.replace(/\.[^/.]+$/, '');
                    if (!document.getElementById('inputCaption').value) {
                      document.getElementById('inputCaption').value = fileNameClean;
                    }
                  } catch (err) {
                    alert('Gagal mengompresi foto cover: ' + err.message);
                  }
                }
              }

              // Gallery Picker (Google Image Search Style)
              function openGalleryPickerModal() {
                document.getElementById('modalGalleryPicker').classList.remove('hidden');
                setTimeout(function() {
                  const input = document.getElementById('gallerySearchInput');
                  if (input) input.focus();
                }, 100);
                filterGalleryPhotos();
              }

              function closeGalleryPickerModal() {
                document.getElementById('modalGalleryPicker').classList.add('hidden');
              }

              function clearGallerySearch() {
                const input = document.getElementById('gallerySearchInput');
                if (input) input.value = '';
                setGalleryChipFilter('');
                filterGalleryPhotos();
              }

              let currentGalleryChip = '';
              function setGalleryChipFilter(keyword) {
                currentGalleryChip = keyword.toLowerCase();
                const chips = document.querySelectorAll('.chip-filter');
                chips.forEach(c => {
                  const chipVal = (c.getAttribute('data-chip') || '').toLowerCase();
                  if (chipVal === currentGalleryChip) {
                    c.className = 'chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-900 text-white transition shrink-0 cursor-pointer';
                  } else {
                    c.className = 'chip-filter px-3 py-1 rounded-full text-[11px] font-bold bg-zinc-100 hover:bg-zinc-200 text-zinc-600 transition shrink-0 cursor-pointer';
                  }
                });
                filterGalleryPhotos();
              }

              function filterGalleryPhotos() {
                const searchInput = document.getElementById('gallerySearchInput');
                const clearBtn = document.getElementById('gallerySearchClearBtn');
                const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
                
                if (clearBtn) {
                  clearBtn.classList.toggle('hidden', query.length === 0);
                }

                const cards = document.querySelectorAll('.gallery-photo-card');
                let visibleCount = 0;

                cards.forEach(card => {
                  const title = (card.getAttribute('data-title') || '').toLowerCase();
                  const caption = (card.getAttribute('data-caption') || '').toLowerCase();
                  const keywords = (card.getAttribute('data-keywords') || '').toLowerCase();
                  
                  const matchQuery = !query || title.includes(query) || caption.includes(query) || keywords.includes(query);
                  const matchChip = !currentGalleryChip || title.includes(currentGalleryChip) || caption.includes(currentGalleryChip) || keywords.includes(currentGalleryChip);

                  if (matchQuery && matchChip) {
                    card.classList.remove('hidden');
                    visibleCount++;
                  } else {
                    card.classList.add('hidden');
                  }
                });

                const countEl = document.getElementById('galleryResultCount');
                if (countEl) {
                  if (query || currentGalleryChip) {
                    countEl.textContent = 'Ditemukan ' + visibleCount + ' foto untuk pencarian ini';
                  } else {
                    countEl.textContent = 'Menampilkan seluruh ' + visibleCount + ' foto redaksi';
                  }
                }

                const emptyState = document.getElementById('galleryEmptyState');
                if (emptyState) {
                  emptyState.classList.toggle('hidden', visibleCount > 0);
                }
              }

              function selectGalleryPhoto(url, caption, credit) {
                document.getElementById('artImageInput').value = url;
                document.getElementById('coverPreviewImg').src = url;
                const capEl = document.getElementById('inputCaption');
                const credEl = document.getElementById('inputImageCredit');
                if (capEl && caption) {
                  capEl.value = caption;
                  capEl.readOnly = false;
                }
                if (credEl) {
                  credEl.value = credit || '';
                  credEl.readOnly = true;
                  credEl.classList.add('bg-zinc-100', 'cursor-not-allowed', 'opacity-80');
                  credEl.title = 'Kredit foto dari galeri otomatis terisi dan tidak dapat diubah';
                }

                const notice = document.getElementById('coverCompressNotice');
                const noticeText = document.getElementById('coverCompressNoticeText');
                if (notice) {
                  notice.classList.remove('hidden');
                  noticeText.textContent = '✓ Foto terpilih dari Galeri Foto Redaksi.';
                }

                closeGalleryPickerModal();
              }

              // Interactive Drag, Zoom & Bounding Clamp Crop Modal
              let cropPanX = 0;
              let cropPanY = 0;
              let cropZoom = 1;
              let isCropDragging = false;
              let cropDragStartX = 0;
              let cropDragStartY = 0;

              function clampCropOffset(newX, newY, curZoom) {
                const vp = document.getElementById('cropInteractiveViewport');
                const img = document.getElementById('cropModalPreview');
                if (!vp || !img || !img.naturalWidth || !img.naturalHeight) return { x: newX, y: newY };

                const vpW = vp.clientWidth;
                const vpH = vp.clientHeight;
                const scaleCover = Math.max(vpW / img.naturalWidth, vpH / img.naturalHeight);
                const effectiveScale = scaleCover * curZoom;

                const renderedW = img.naturalWidth * effectiveScale;
                const renderedH = img.naturalHeight * effectiveScale;

                const maxPanX = Math.max(0, (renderedW - vpW) / 2);
                const maxPanY = Math.max(0, (renderedH - vpH) / 2);

                return {
                  x: Math.min(maxPanX, Math.max(-maxPanX, newX)),
                  y: Math.min(maxPanY, Math.max(-maxPanY, newY))
                };
              }

              function updateCropModalTransform() {
                const img = document.getElementById('cropModalPreview');
                if (!img) return;
                img.style.transform = `translate(${cropPanX}px, ${cropPanY}px) scale(${cropZoom})`;
                document.getElementById('cropZoomLabel').textContent = Math.round(cropZoom * 100) + '%';
              }

              function handleCropZoomChange(val) {
                cropZoom = Math.max(1, val);
                const clamped = clampCropOffset(cropPanX, cropPanY, cropZoom);
                cropPanX = clamped.x;
                cropPanY = clamped.y;
                updateCropModalTransform();
              }

              function resetCropModalPanZoom() {
                cropPanX = 0;
                cropPanY = 0;
                cropZoom = 1;
                document.getElementById('cropZoomSlider').value = 1;
                updateCropModalTransform();
              }

              function setQuickFocusPreset(pos) {
                const vp = document.getElementById('cropInteractiveViewport');
                const img = document.getElementById('cropModalPreview');
                if (!vp || !img) return;

                const vpW = vp.clientWidth;
                const vpH = vp.clientHeight;
                const scaleCover = Math.max(vpW / img.naturalWidth, vpH / img.naturalHeight);
                const effectiveScale = scaleCover * cropZoom;
                const maxPanY = Math.max(0, (img.naturalHeight * effectiveScale - vpH) / 2);

                if (pos === 'top') {
                  cropPanY = maxPanY; // Shifts image down, showing top
                  cropPanX = 0;
                } else if (pos === 'bottom') {
                  cropPanY = -maxPanY; // Shifts image up, showing bottom
                  cropPanX = 0;
                } else {
                  cropPanX = 0;
                  cropPanY = 0;
                }
                updateCropModalTransform();
              }

              function openCropRatioModal() {
                const currentImg = document.getElementById('artImageInput').value;
                const img = document.getElementById('cropModalPreview');
                img.src = currentImg;

                // Load existing offset if available
                cropZoom = parseFloat(document.getElementById('artCoverZoomInput').value) || 1;
                cropPanX = parseFloat(document.getElementById('artCoverOffsetXInput').value) || 0;
                cropPanY = parseFloat(document.getElementById('artCoverOffsetYInput').value) || 0;
                document.getElementById('cropZoomSlider').value = cropZoom;

                img.onload = () => {
                  const clamped = clampCropOffset(cropPanX, cropPanY, cropZoom);
                  cropPanX = clamped.x;
                  cropPanY = clamped.y;
                  updateCropModalTransform();
                };

                document.getElementById('modalCropRatio').classList.remove('hidden');
                if (img.complete && img.naturalWidth > 0) img.onload();
              }

              function closeCropRatioModal() {
                document.getElementById('modalCropRatio').classList.add('hidden');
              }

              function applyCropSetting() {
                const vp = document.getElementById('cropInteractiveViewport');
                const img = document.getElementById('cropModalPreview');
                let posPercentStr = '50% 50%';

                if (vp && img && img.naturalWidth && img.naturalHeight) {
                  const vpW = vp.clientWidth;
                  const vpH = vp.clientHeight;
                  const scaleCover = Math.max(vpW / img.naturalWidth, vpH / img.naturalHeight);
                  const effectiveScale = scaleCover * cropZoom;

                  const maxPanX = Math.max(1, (img.naturalWidth * effectiveScale - vpW) / 2);
                  const maxPanY = Math.max(1, (img.naturalHeight * effectiveScale - vpH) / 2);

                  const pctX = Math.round(50 - (cropPanX / maxPanX) * 50);
                  const pctY = Math.round(50 - (cropPanY / maxPanY) * 50);

                  posPercentStr = `${Math.min(100, Math.max(0, pctX))}% ${Math.min(100, Math.max(0, pctY))}%`;
                }

                document.getElementById('artCoverPositionInput').value = posPercentStr;
                document.getElementById('artCoverZoomInput').value = cropZoom;
                document.getElementById('artCoverOffsetXInput').value = cropPanX;
                document.getElementById('artCoverOffsetYInput').value = cropPanY;

                document.getElementById('coverPreviewImg').style.objectPosition = posPercentStr;
                closeCropRatioModal();
              }

              // Event listeners for dragging in modal
              (function initCropDragListeners() {
                const vp = document.getElementById('cropInteractiveViewport');
                if (!vp) return;

                function startDrag(clientX, clientY) {
                  isCropDragging = true;
                  cropDragStartX = clientX - cropPanX;
                  cropDragStartY = clientY - cropPanY;
                }

                function moveDrag(clientX, clientY) {
                  if (!isCropDragging) return;
                  const rawX = clientX - cropDragStartX;
                  const rawY = clientY - cropDragStartY;
                  const clamped = clampCropOffset(rawX, rawY, cropZoom);
                  cropPanX = clamped.x;
                  cropPanY = clamped.y;
                  updateCropModalTransform();
                }

                function endDrag() {
                  isCropDragging = false;
                }

                vp.addEventListener('mousedown', (e) => { e.preventDefault(); startDrag(e.clientX, e.clientY); });
                window.addEventListener('mousemove', (e) => { moveDrag(e.clientX, e.clientY); });
                window.addEventListener('mouseup', endDrag);

                vp.addEventListener('touchstart', (e) => {
                  if (e.touches.length === 1) startDrag(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchmove', (e) => {
                  if (e.touches.length === 1) moveDrag(e.touches[0].clientX, e.touches[0].clientY);
                }, { passive: true });
                window.addEventListener('touchend', endDrag);
              })();
            </script>
                <!-- 4. Isi Artikel (WYSIWYG Tampilan dengan Toolbar Lengkap) -->
                <div>
                  <div class="flex items-center justify-between mb-1.5">
                    <label class="text-xs font-bold text-zinc-800 uppercase tracking-wider">
                      Isi Artikel <span class="text-[#CC0000]">*</span>
                    </label>
                    <span class="text-[11px] text-zinc-400 font-semibold" id="wordCountLabel">0 kata</span>
                  </div>

                  <!-- WYSIWYG Toolbar (Lengkap & Beragam) -->
                  <div class="border border-zinc-200 rounded-t-2xl bg-zinc-100/90 p-2.5 flex items-center flex-wrap gap-1.5 border-b-0 shadow-2xs">
                    
                    <!-- Dropdown Format Teks (Normal, H1, H2, H3, H4) -->
                    <div class="relative inline-block">
                      <select onchange="formatEditor('formatBlock', this.value); this.value='';" class="px-2.5 py-1.5 bg-white hover:bg-zinc-50 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition cursor-pointer outline-none shadow-2xs">
                        <option value="" disabled selected>Heading</option>
                        <option value="<p>">Paragraf Normal (P)</option>
                        <option value="<h2>">Judul Sub-Bab (H2)</option>
                        <option value="<h3>">Sub-Judul Rinci (H3)</option>
                        <option value="<h4>">Poin Sub (H4)</option>
                      </select>
                    </div>

                    <!-- Quick Buttons H2 & H3 -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('formatBlock', '<h2>')" class="px-2.5 py-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition shadow-2xs" title="Heading 2">
                      H2
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('formatBlock', '<h3>')" class="px-2.5 py-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition shadow-2xs" title="Heading 3">
                      H3
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Gaya Teks: Bold, Italic, Underline, Strikethrough -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('bold')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-black text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Tebal (Ctrl+B)">
                      B
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('italic')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs italic font-serif text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Miring (Ctrl+I)">
                      I
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('underline')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs underline font-bold text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Garis Bawah (Ctrl+U)">
                      U
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('strikeThrough')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs line-through font-bold text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Coret Teks (Strikethrough)">
                      S
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Highlight Marker Warna Kuning -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="toggleHighlightText()" class="px-2 py-1 bg-amber-100 hover:bg-amber-200 border border-amber-300 rounded-lg text-xs font-bold text-amber-900 transition flex items-center gap-1 shadow-2xs" title="Stabilo / Sorot Kuning">
                      <span class="w-2.5 h-2.5 rounded-full bg-amber-400 border border-amber-600"></span>
                      <span>Stabilo</span>
                    </button>

                    <!-- Quote Block Kutipan -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('formatBlock', '<blockquote>')" class="px-2 py-1 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition shadow-2xs" title="Kutipan (Blockquote)">
                      &ldquo;&rdquo; Kutipan
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Penomoran Poin 1, 2, 3 (Ordered List) & Bullet (Unordered List) -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('insertOrderedList')" class="px-2 py-1 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition flex items-center gap-0.5 shadow-2xs" title="Penomoran Poin (1, 2, 3...)">
                      <span>1.</span>
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('insertUnorderedList')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Daftar Poin (Bullet)">
                      &bull;
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Perataan Paragraf (Kiri, Tengah, Kanan, Rata Kanan-Kiri/Justify) -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('justifyLeft')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Rata Kiri">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h10M4 18h14"/></svg>
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('justifyCenter')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Rata Tengah">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M7 12h10M5 18h14"/></svg>
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('justifyRight')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Rata Kanan">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M10 12h10M6 18h14"/></svg>
                    </button>
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('justifyFull')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-zinc-700 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Rata Kiri Kanan (Justify)">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Garis Pembatas (Horizontal Rule) -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="insertHorizontalRule()" class="px-2 py-1 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition shadow-2xs" title="Sisipkan Garis Pembatas Paragraf">
                      &mdash; Garis
                    </button>

                    <!-- Link Teks -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="insertArticleLink()" class="px-2.5 py-1 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-xs font-bold text-zinc-700 transition flex items-center gap-1 cursor-pointer shadow-2xs" title="Sisipkan Link Tautan">
                      <svg class="w-3.5 h-3.5 text-zinc-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                      <span>Link</span>
                    </button>

                    <!-- Sisipkan Foto / Slide Carousel -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="insertArticleImage()" class="px-2.5 py-1 bg-red-50 hover:bg-red-100 border border-red-200 text-[#CC0000] rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shadow-2xs" title="Sisipkan Foto / Slide Foto ke Dalam Naskah">
                      <svg class="w-3.5 h-3.5 text-[#CC0000]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                      <span>Sisipkan Foto</span>
                    </button>

                    <!-- Sisipkan Media Sosial -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="insertSocialEmbed()" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 border border-blue-200 text-blue-700 rounded-lg text-xs font-bold transition flex items-center gap-1.5 cursor-pointer shadow-2xs" title="Sisipkan Media Sosial (Embed Instagram / Twitter / YouTube / Facebook)">
                      <svg class="w-3.5 h-3.5 text-blue-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/></svg>
                      <span>Sisipkan Media Sosial</span>
                    </button>

                    <div class="h-5 w-[1px] bg-zinc-300 mx-0.5"></div>

                    <!-- Clear Formatting (Bersihkan Format) -->
                    <button type="button" onmousedown="event.preventDefault()" onclick="formatEditor('removeFormat')" class="p-1.5 bg-white hover:bg-zinc-200 border border-zinc-200 rounded-lg text-zinc-500 hover:text-zinc-800 transition w-7 h-7 flex items-center justify-center shadow-2xs" title="Bersihkan Format Teks">
                      <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                  </div>

                  <!-- WYSIWYG Editable Document Workspace -->
                  <style>
                    #editorContent:empty:before {
                      content: attr(data-placeholder);
                      color: #a1a1aa;
                      pointer-events: none;
                    }
                    #editorContent ol { list-style-type: decimal !important; padding-left: 1.5rem !important; margin: 0.5rem 0 !important; }
                    #editorContent ul { list-style-type: disc !important; padding-left: 1.5rem !important; margin: 0.5rem 0 !important; }
                    #editorContent li { display: list-item !important; margin: 0.25rem 0 !important; }
                  </style>
                  <div id="editorContent" contenteditable="true" data-placeholder="Tuliskan naskah berita secara lengkap, akurat, dan mengalir di sini..." class="min-h-[340px] h-auto overflow-visible p-5 border border-zinc-200 rounded-b-2xl bg-white text-zinc-900 leading-relaxed font-sans focus:outline-none focus:border-[#CC0000] focus:ring-1 focus:ring-[#CC0000] prose prose-zinc max-w-none text-sm" oninput="syncEditorToTextarea()"><?= $editArticle['content'] ?? '' ?></div>

                  <!-- Hidden Textarea for Form POST Sync -->
                  <textarea name="content" id="hiddenContentTextarea" required class="hidden"><?= htmlspecialchars($editArticle['content'] ?? '') ?></textarea>
                </div>

                <!-- 5. Kata Kunci / Tagar (Hashtag) -->
                <div>
                  <div class="flex items-center justify-between mb-1.5 flex-wrap gap-2">
                    <div>
                      <label class="block text-xs font-bold text-zinc-800 uppercase tracking-wider">
                        Kata Kunci
                      </label>
                      <span class="block text-[11px] text-zinc-400 font-normal">Pisahkan dengan koma</span>
                    </div>
                    <button type="button" onclick="autoGenerateTags()" id="btnAutoTags" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-red-50 hover:bg-red-100 text-[#CC0000] border border-red-200 text-xs font-bold transition shadow-2xs cursor-pointer active:scale-95" title="Analisis judul & isi artikel untuk mengisi 5-10 rekomendasi tagar otomatis">
                      <span>✨</span>
                      <span>Isi Rekomendasi Otomatis</span>
                    </button>
                  </div>
                  <div class="relative">
                    <input type="text" name="keywords" id="articleKeywordsInput" value="<?= htmlspecialchars($editArticle['keywords'] ?? 'kabar baik, indonesia, inovasi nusantara') ?>" placeholder="Contoh: kabar baik, indonesia, inovasi nusantara" class="w-full px-4 py-2.5 text-xs font-semibold border border-zinc-200 rounded-2xl focus:border-[#CC0000] outline-none" oninput="handleStudioKeywordSearch(this)">
                    <!-- Popover Saran Topik dari Database Topik -->
                    <div id="studioTopicSuggestions" class="hidden absolute z-30 left-0 right-0 mt-1 bg-white border border-zinc-200 rounded-2xl shadow-xl p-2 space-y-1 max-h-48 overflow-y-auto"></div>
                  </div>
                  
                  <!-- Area Pill Rekomendasi Hasil Analisis -->
                  <div id="tagRecommendationsBox" class="hidden mt-2.5 p-3 rounded-2xl bg-zinc-50 border border-zinc-200/80">
                    <div class="flex items-center justify-between mb-2">
                      <span class="text-[11px] font-bold text-zinc-600 flex items-center gap-1">
                        <span>🎯</span> Rekomendasi Terdeteksi dari Teks:
                      </span>
                      <span class="text-[10px] text-zinc-400">Klik tag untuk tambah/hapus</span>
                    </div>
                    <div id="tagRecommendationsList" class="flex flex-wrap gap-1.5"></div>
                  </div>
                </div>



                <!-- 6. Hidden Penulis Otomatis & Status Penerbitan Terkontrol Tombol Aksi -->
                <input type="hidden" name="author" value="<?= htmlspecialchars($editArticle['author'] ?? $currentUser['name']) ?>">
                <input type="hidden" name="status" id="articleStatusInput" value="<?= htmlspecialchars($editArticle['status'] ?? 'publish') ?>">

                <!-- Footer Action Buttons -->
                <div class="pt-6 border-t border-zinc-100 flex items-center justify-between">
                  <a href="?tab=articles" class="text-xs font-bold text-zinc-400 hover:text-zinc-700 transition">
                    &larr; Batal &amp; Kembali
                  </a>
                  <div class="flex items-center gap-3">
                    <button type="button" onclick="document.getElementById('articleStatusInput').value='draft'; document.getElementById('articleWriteForm').submit();" class="px-5 py-2.5 border border-zinc-200 text-zinc-700 hover:bg-zinc-50 font-bold text-xs rounded-full shadow-2xs transition cursor-pointer">
                      Simpan Draf
                    </button>
                    <button type="submit" onclick="document.getElementById('articleStatusInput').value='publish';" class="px-7 py-3 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full shadow-sm transition uppercase tracking-wider cursor-pointer">
                      <?= ($editArticle && ($editArticle['status'] ?? '') === 'publish') ? 'Perbarui & Terbitkan' : 'Terbitkan Sekarang' ?>
                    </button>
                  </div>
                </div>
              <!-- Modal Potong & Atur Foto Cover -->
              <div id="modalCropRatio" class="hidden fixed inset-0 z-50 bg-black/70 backdrop-blur-xs flex items-center justify-center p-4">
                <div class="bg-white dark:bg-zinc-900 rounded-3xl max-w-lg w-full p-5 space-y-4 shadow-2xl border border-zinc-200 dark:border-zinc-800">
                  <div class="flex items-center justify-between border-b border-zinc-100 dark:border-zinc-800 pb-3">
                    <h3 class="text-sm font-black text-zinc-900 dark:text-zinc-100">Potong &amp; Atur Foto Cover</h3>
                    <button type="button" onclick="closeCropRatioModal()" class="text-zinc-400 hover:text-zinc-700 text-lg font-bold">&times;</button>
                  </div>
                  <div id="cropInteractiveViewport" class="relative w-full aspect-[16/10] bg-zinc-100 dark:bg-zinc-800 rounded-2xl overflow-hidden cursor-grab active:cursor-grabbing select-none">
                    <img id="cropModalPreview" src="" alt="Preview" class="w-full h-full object-cover pointer-events-none select-none">
                  </div>
                  <div class="flex items-center gap-3">
                    <span class="text-xs font-bold text-zinc-500">Zoom</span>
                    <input type="range" id="cropZoomSlider" min="1" max="2.5" step="0.05" value="1" oninput="cropZoom=parseFloat(this.value); updateCropModalTransform();" class="flex-1 accent-[#CC0000]">
                  </div>
                  <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" onclick="closeCropRatioModal()" class="px-4 py-2 rounded-xl text-xs font-bold text-zinc-600 hover:bg-zinc-100">Batal</button>
                    <button type="button" onclick="applyCropSetting()" class="px-5 py-2 rounded-xl text-xs font-bold bg-[#CC0000] hover:bg-red-700 text-white">Terapkan</button>
                  </div>
                </div>
              </div>
              </form>