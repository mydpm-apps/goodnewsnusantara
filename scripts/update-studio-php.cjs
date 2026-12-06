const fs = require('fs');

console.log('--- Updating public/studio/index.php ---');
let content = fs.readFileSync('public/studio/index.php', 'utf8');

// 1. Save article handler in PHP: handle cover_position, cover_zoom, cover_offset_x, cover_offset_y
const oldSaveArt = `$bulletsArr = array_filter(array_map('trim', explode("\\n", $bulletsText)));`;
const newSaveArt = `$coverPosition = trim($_POST['cover_position'] ?? '50% 50%');
        $coverZoom = floatval($_POST['cover_zoom'] ?? 1);
        $coverOffsetX = floatval($_POST['cover_offset_x'] ?? 0);
        $coverOffsetY = floatval($_POST['cover_offset_y'] ?? 0);
        $bulletsArr = array_filter(array_map('trim', explode("\\n", $bulletsText)));`;

if (content.includes(oldSaveArt)) {
  content = content.replace(oldSaveArt, newSaveArt);
  console.log('Added cover_position POST parsing');
}

// 2. Update SQL UPDATE statement
const oldUpdateSql = `$stmt = $db->prepare("UPDATE articles SET title=?, category=?, sub_category=?, location=?, image=?, caption=?, image_credit=?, content=?, keywords=?, bullets=?, author=?, editor=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                    $stmt->execute([$title, $category, $subCategory, $location, $image, $caption, $imageCredit, $content, $keywords, $bulletsJson, $author, $editorName, $status, $artId]);`;

const newUpdateSql = `$stmt = $db->prepare("UPDATE articles SET title=?, category=?, sub_category=?, location=?, image=?, caption=?, image_credit=?, cover_position=?, cover_zoom=?, cover_offset_x=?, cover_offset_y=?, content=?, keywords=?, bullets=?, author=?, editor=?, status=?, updated_at=CURRENT_TIMESTAMP WHERE id=?");
                    $stmt->execute([$title, $category, $subCategory, $location, $image, $caption, $imageCredit, $coverPosition, $coverZoom, $coverOffsetX, $coverOffsetY, $content, $keywords, $bulletsJson, $author, $editorName, $status, $artId]);`;

if (content.includes(oldUpdateSql)) {
  content = content.replace(oldUpdateSql, newUpdateSql);
  console.log('Updated articles UPDATE SQL');
}

// 3. Update SQL INSERT statement
const oldInsertSql = `$stmt = $db->prepare("INSERT INTO articles (id, title, category, sub_category, location, image, caption, image_credit, content, keywords, bullets, author, author_email, editor, likes, views, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?)");
                $stmt->execute([$newId, $title, $category, $subCategory, $location, $image, $caption, $imageCredit, $content, $keywords, $bulletsJson, $author, $authorEmail, $editorName, $status, date('d M Y')]);`;

const newInsertSql = `$stmt = $db->prepare("INSERT INTO articles (id, title, category, sub_category, location, image, caption, image_credit, cover_position, cover_zoom, cover_offset_x, cover_offset_y, content, keywords, bullets, author, author_email, editor, likes, views, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?)");
                $stmt->execute([$newId, $title, $category, $subCategory, $location, $image, $caption, $imageCredit, $coverPosition, $coverZoom, $coverOffsetX, $coverOffsetY, $content, $keywords, $bulletsJson, $author, $authorEmail, $editorName, $status, date('d M Y')]);`;

if (content.includes(oldInsertSql)) {
  content = content.replace(oldInsertSql, newInsertSql);
  console.log('Updated articles INSERT SQL');
}

// 4. Hidden inputs in the write tab form
const oldHiddenImg = `<input type="hidden" name="image" id="artImageInput" required value="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>">`;
const newHiddenImg = `<input type="hidden" name="image" id="artImageInput" required value="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>">
                  <input type="hidden" name="cover_position" id="artCoverPositionInput" value="<?= htmlspecialchars($editArticle['cover_position'] ?? '50% 50%') ?>">
                  <input type="hidden" name="cover_zoom" id="artCoverZoomInput" value="<?= htmlspecialchars($editArticle['cover_zoom'] ?? '1') ?>">
                  <input type="hidden" name="cover_offset_x" id="artCoverOffsetXInput" value="<?= htmlspecialchars($editArticle['cover_offset_x'] ?? '0') ?>">
                  <input type="hidden" name="cover_offset_y" id="artCoverOffsetYInput" value="<?= htmlspecialchars($editArticle['cover_offset_y'] ?? '0') ?>">`;

if (content.includes(oldHiddenImg)) {
  content = content.replace(oldHiddenImg, newHiddenImg);
  console.log('Added hidden inputs for cover_position, zoom, offsets');
}

// 5. Update coverPreviewImg style
const oldCoverImgTag = `<img id="coverPreviewImg" src="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>" alt="Cover Preview" class="w-full h-full object-cover transition duration-300 group-hover:scale-102" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';">`;
const newCoverImgTag = `<img id="coverPreviewImg" style="object-position: <?= htmlspecialchars($editArticle['cover_position'] ?? '50% 50%') ?>;" src="<?= htmlspecialchars($editArticle['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80') ?>" alt="Cover Preview" class="w-full h-full object-cover transition duration-300 group-hover:scale-102" onerror="this.onerror=null; this.src='https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80';">`;

if (content.includes(oldCoverImgTag)) {
  content = content.replace(oldCoverImgTag, newCoverImgTag);
  console.log('Added initial object-position style to coverPreviewImg');
}

// 6. Replace modalCropRatio HTML with rich interactive dragging viewport
const oldModalCrop = `<div id="modalCropRatio" class="fixed inset-0 bg-black/70 z-50 flex items-center justify-center p-4 hidden">
              <div class="bg-white rounded-3xl max-w-lg w-full p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-zinc-100">
                  <h3 class="font-extrabold text-base text-zinc-900">Potong &amp; Atur Rasio Foto Cover</h3>
                  <button type="button" onclick="closeCropRatioModal()" class="text-zinc-400 hover:text-zinc-700 text-xl font-bold">&times;</button>
                </div>
                <div class="space-y-3">
                  <p class="text-xs text-zinc-600">Pilih orientasi posisi fokus gambar untuk format standar portal web (16:9):</p>
                  
                  <div class="aspect-video bg-zinc-200 rounded-2xl overflow-hidden border border-zinc-300 relative shadow-inner">
                    <img id="cropModalPreview" src="" alt="Preview" class="w-full h-full object-cover">
                  </div>

                  <div class="grid grid-cols-3 gap-2 pt-2">
                    <button type="button" onclick="setCoverObjectPosition('center')" class="px-3 py-2 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-700 hover:border-[#CC0000] focus:border-[#CC0000] focus:bg-red-50">
                      Tengah (Center)
                    </button>
                    <button type="button" onclick="setCoverObjectPosition('top')" class="px-3 py-2 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-700 hover:border-[#CC0000] focus:border-[#CC0000] focus:bg-red-50">
                      Atas (Top)
                    </button>
                    <button type="button" onclick="setCoverObjectPosition('bottom')" class="px-3 py-2 border border-zinc-200 rounded-xl text-xs font-bold text-zinc-700 hover:border-[#CC0000] focus:border-[#CC0000] focus:bg-red-50">
                      Bawah (Bottom)
                    </button>
                  </div>
                </div>
                <div class="pt-4 border-t border-zinc-100 flex justify-end gap-2">
                  <button type="button" onclick="closeCropRatioModal()" class="px-4 py-2 text-xs font-bold text-zinc-500 hover:text-zinc-800">Batal</button>
                  <button type="button" onclick="applyCropSetting()" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-full">Terapkan Pengaturan</button>
                </div>
              </div>
            </div>`;

const newModalCrop = `<div id="modalCropRatio" class="fixed inset-0 bg-black/80 backdrop-blur-xs z-50 flex items-center justify-center p-3 sm:p-4 hidden">
              <div class="bg-white rounded-3xl max-w-xl w-full shadow-2xl overflow-hidden flex flex-col max-h-[95vh] animate-in fade-in zoom-in-95 duration-200">
                <div class="px-5 py-3.5 border-b border-zinc-100 flex items-center justify-between bg-zinc-50">
                  <div class="flex items-center gap-2.5">
                    <div class="w-8 h-8 rounded-xl bg-red-50 text-[#CC0000] flex items-center justify-center font-bold">
                      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v16h16M8 4v8a2 2 0 002 2h8"/></svg>
                    </div>
                    <div>
                      <h3 class="font-extrabold text-sm sm:text-base text-zinc-900 leading-tight">Potong &amp; Geser Foto Cover</h3>
                      <p class="text-[11px] text-zinc-500">File asli tetap utuh di database, cover tampil terpotong presisi</p>
                    </div>
                  </div>
                  <button type="button" onclick="closeCropRatioModal()" class="w-8 h-8 rounded-full bg-zinc-200/80 hover:bg-zinc-300 text-zinc-600 flex items-center justify-center text-lg font-bold transition cursor-pointer">&times;</button>
                </div>

                <div class="p-4 sm:p-5 space-y-4 overflow-y-auto">
                  <!-- Interactive Viewport -->
                  <div id="cropInteractiveViewport" class="relative w-full aspect-video bg-zinc-950 rounded-2xl overflow-hidden border-2 border-zinc-300 select-none flex items-center justify-center cursor-grab active:cursor-grabbing shadow-inner">
                    <img id="cropModalPreview" src="" alt="Preview" class="max-w-none max-h-none select-none pointer-events-none transition-transform duration-75">

                    <!-- Grid Overlay -->
                    <div class="absolute inset-0 grid grid-cols-3 grid-rows-3 pointer-events-none">
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-r border-b border-white/25"></div>
                      <div class="border-b border-white/25"></div>
                      <div class="border-r border-white/25"></div>
                      <div class="border-r border-white/25"></div>
                      <div></div>
                    </div>

                    <!-- Drag Hint Overlay -->
                    <div class="absolute bottom-2.5 left-1/2 -translate-x-1/2 bg-black/70 backdrop-blur-xs text-white text-[10px] font-bold px-3 py-1 rounded-full flex items-center gap-1.5 pointer-events-none shadow-md">
                      <span>🖐️ Geser foto untuk menentukan area fokus cover</span>
                    </div>
                  </div>

                  <!-- Zoom Controls -->
                  <div class="px-4 py-2.5 bg-zinc-900 rounded-2xl flex items-center justify-between gap-3 text-white">
                    <div class="flex items-center gap-2.5 flex-1">
                      <span class="text-xs text-zinc-400 font-bold">Zoom:</span>
                      <input type="range" id="cropZoomSlider" min="1" max="3" step="0.05" value="1" oninput="handleCropZoomChange(parseFloat(this.value))" class="w-full accent-red-600 cursor-pointer h-1.5">
                      <span id="cropZoomLabel" class="text-xs font-mono font-bold text-zinc-300 w-12 text-right">100%</span>
                    </div>
                    <button type="button" onclick="resetCropModalPanZoom()" class="px-3 py-1 bg-zinc-800 hover:bg-zinc-700 text-zinc-200 text-xs font-bold rounded-xl transition cursor-pointer">
                      Reset
                    </button>
                  </div>

                  <!-- Quick Position Presets -->
                  <div class="flex items-center justify-between gap-2 pt-1">
                    <span class="text-[11px] font-bold text-zinc-500 uppercase tracking-wider">Fokus Cepat:</span>
                    <div class="flex items-center gap-1.5">
                      <button type="button" onclick="setQuickFocusPreset('top')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Atas (Top)</button>
                      <button type="button" onclick="setQuickFocusPreset('center')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Tengah (Center)</button>
                      <button type="button" onclick="setQuickFocusPreset('bottom')" class="px-3 py-1.5 border border-zinc-200 hover:border-red-600 text-zinc-700 text-xs font-bold rounded-xl transition">Bawah (Bottom)</button>
                    </div>
                  </div>
                </div>

                <div class="px-5 py-3 border-t border-zinc-100 flex items-center justify-between bg-zinc-50">
                  <span class="text-[11px] text-zinc-500 font-medium">16:9 Standard Portal Frame</span>
                  <div class="flex items-center gap-2">
                    <button type="button" onclick="closeCropRatioModal()" class="px-4 py-2 text-xs font-bold text-zinc-600 bg-zinc-200 hover:bg-zinc-300 rounded-xl transition cursor-pointer">Batal</button>
                    <button type="button" onclick="applyCropSetting()" class="px-5 py-2 bg-[#CC0000] hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-md transition cursor-pointer">Terapkan Pengaturan</button>
                  </div>
                </div>
              </div>
            </div>`;

if (content.includes(oldModalCrop)) {
  content = content.replace(oldModalCrop, newModalCrop);
  console.log('Replaced modalCropRatio HTML');
}

// 7. Update Crop Modal script functions in studio index.php
const oldCropScript = `              // Crop Modal
              function openCropRatioModal() {
                const currentImg = document.getElementById('artImageInput').value;
                document.getElementById('cropModalPreview').src = currentImg;
                document.getElementById('modalCropRatio').classList.remove('hidden');
              }
              function closeCropRatioModal() {
                document.getElementById('modalCropRatio').classList.add('hidden');
              }
              let chosenObjectPos = 'center';
              function setCoverObjectPosition(pos) {
                chosenObjectPos = pos;
                document.getElementById('cropModalPreview').style.objectPosition = pos;
              }
              function applyCropSetting() {
                document.getElementById('coverPreviewImg').style.objectPosition = chosenObjectPos;
                closeCropRatioModal();
              }`;

const newCropScript = `              // Interactive Drag, Zoom & Bounding Clamp Crop Modal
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
                img.style.transform = \`translate(\${cropPanX}px, \${cropPanY}px) scale(\${cropZoom})\`;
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

                  posPercentStr = \`\${Math.min(100, Math.max(0, pctX))}%\ \${Math.min(100, Math.max(0, pctY))}%\`;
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
              })();`;

if (content.includes(oldCropScript)) {
  content = content.replace(oldCropScript, newCropScript);
  console.log('Replaced Crop Modal Script');
}

fs.writeFileSync('public/studio/index.php', content, 'utf8');
console.log('public/studio/index.php successfully updated');
