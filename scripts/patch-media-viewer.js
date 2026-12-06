import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// HTML Modal Lightbox Carousel Media
const modalMediaViewerHtml = `
  <!-- ========================================== -->
  <!-- MODAL VIEWER MEDIA FOTO GESER KANAN / KIRI -->
  <!-- ========================================== -->
  <div id="modalProfileMediaViewer" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/90 backdrop-blur-md transition-opacity duration-300">
    <!-- Close Button -->
    <button type="button" onclick="closeProfileMediaViewer()" class="absolute top-4 right-4 z-50 p-2.5 rounded-full bg-white/10 hover:bg-white/20 text-white transition focus:outline-hidden" title="Tutup">
      <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
    </button>

    <!-- Counter Indicator -->
    <div id="mediaViewerCounter" class="absolute top-5 left-5 z-50 px-3 py-1 rounded-full bg-black/60 text-white text-xs font-bold border border-white/10 tracking-wider">
      1 / 1
    </div>

    <!-- Navigasi Geser Kiri (Prev) -->
    <button id="mediaViewerPrevBtn" type="button" onclick="prevProfileMedia()" class="absolute left-3 sm:left-6 z-50 p-3 rounded-full bg-black/50 hover:bg-black/80 text-white transition focus:outline-hidden border border-white/10" title="Sebelumnya">
      <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M15 19l-7-7 7-7"/></svg>
    </button>

    <!-- Container Gambar Utama -->
    <div id="mediaViewerSwipeArea" class="relative max-w-4xl max-h-[85vh] w-full mx-4 sm:mx-16 flex items-center justify-center select-none">
      <img id="mediaViewerMainImg" src="" alt="Media" class="max-w-full max-h-[80vh] object-contain rounded-xl shadow-2xl transition-all duration-200">
    </div>

    <!-- Navigasi Geser Kanan (Next) -->
    <button id="mediaViewerNextBtn" type="button" onclick="nextProfileMedia()" class="absolute right-3 sm:right-6 z-50 p-3 rounded-full bg-black/50 hover:bg-black/80 text-white transition focus:outline-hidden border border-white/10" title="Selanjutnya">
      <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M9 5l7 7-7 7"/></svg>
    </button>
  </div>
`;

// JavaScript Controller untuk Modal Viewer Media (Swipe, Keyboard, Click)
const modalMediaViewerScript = `
    // Controller Galeri Media Carousel Geser Kanan / Kiri
    let currentMediaList = [];
    let currentMediaIndex = 0;

    function openProfileMediaViewer(mediaList, startIndex = 0) {
      if (!Array.isArray(mediaList) || mediaList.length === 0) return;
      currentMediaList = mediaList;
      currentMediaIndex = Math.max(0, Math.min(startIndex, mediaList.length - 1));
      updateProfileMediaView();
      const modal = document.getElementById('modalProfileMediaViewer');
      if (modal) {
        modal.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
      }
    }

    function closeProfileMediaViewer() {
      const modal = document.getElementById('modalProfileMediaViewer');
      if (modal) {
        modal.classList.add('hidden');
        document.body.classList.remove('overflow-hidden');
      }
      currentMediaList = [];
      currentMediaIndex = 0;
    }

    function updateProfileMediaView() {
      const img = document.getElementById('mediaViewerMainImg');
      const counter = document.getElementById('mediaViewerCounter');
      const prevBtn = document.getElementById('mediaViewerPrevBtn');
      const nextBtn = document.getElementById('mediaViewerNextBtn');

      if (img && currentMediaList[currentMediaIndex]) {
        img.src = currentMediaList[currentMediaIndex];
      }

      if (counter) {
        counter.textContent = (currentMediaIndex + 1) + ' / ' + currentMediaList.length;
      }

      // Sembunyikan atau redupkan navigasi jika hanya 1 media
      if (currentMediaList.length <= 1) {
        if (prevBtn) prevBtn.classList.add('hidden');
        if (nextBtn) nextBtn.classList.add('hidden');
      } else {
        if (prevBtn) prevBtn.classList.remove('hidden');
        if (nextBtn) nextBtn.classList.remove('hidden');
      }
    }

    function nextProfileMedia() {
      if (currentMediaList.length <= 1) return;
      currentMediaIndex = (currentMediaIndex + 1) % currentMediaList.length;
      updateProfileMediaView();
    }

    function prevProfileMedia() {
      if (currentMediaList.length <= 1) return;
      currentMediaIndex = (currentMediaIndex - 1 + currentMediaList.length) % currentMediaList.length;
      updateProfileMediaView();
    }

    // Touch Swipe Gesture Support di Ponsel / HP
    let touchStartX = 0;
    let touchEndX = 0;
    document.addEventListener('DOMContentLoaded', () => {
      const swipeArea = document.getElementById('mediaViewerSwipeArea');
      if (swipeArea) {
        swipeArea.addEventListener('touchstart', (e) => {
          touchStartX = e.changedTouches[0].screenX;
        }, { passive: true });

        swipeArea.addEventListener('touchend', (e) => {
          touchEndX = e.changedTouches[0].screenX;
          handleSwipeGesture();
        }, { passive: true });
      }

      // Keyboard arrow keys (Panah Kiri & Kanan, Escape)
      window.addEventListener('keydown', (e) => {
        const modal = document.getElementById('modalProfileMediaViewer');
        if (modal && !modal.classList.contains('hidden')) {
          if (e.key === 'ArrowRight') nextProfileMedia();
          else if (e.key === 'ArrowLeft') prevProfileMedia();
          else if (e.key === 'Escape') closeProfileMediaViewer();
        }
      });
    });

    function handleSwipeGesture() {
      const diffX = touchEndX - touchStartX;
      if (Math.abs(diffX) > 40) {
        if (diffX < 0) {
          nextProfileMedia(); // Geser ke kiri -> Foto berikutnya
        } else {
          prevProfileMedia(); // Geser ke kanan -> Foto sebelumnya
        }
      }
    }
`;

// Sisipkan modal sebelum modalVerificationForm
const targetInsertModal = `<div id="modalVerificationForm"`;
if (!content.includes(targetInsertModal)) {
  console.error("modalVerificationForm not found in index.php");
  process.exit(1);
}
content = content.replace(targetInsertModal, modalMediaViewerHtml + '\n  ' + targetInsertModal);

// Sisipkan script controller di dekat closeVerificationModal
const targetInsertScript = `function closeVerificationModal() {`;
if (!content.includes(targetInsertScript)) {
  console.error("closeVerificationModal not found in index.php");
  process.exit(1);
}
content = content.replace(targetInsertScript, modalMediaViewerScript + '\n    ' + targetInsertScript);

console.log("Successfully injected Media Viewer Modal and Touch/Keyboard Carousel Script!");
fs.writeFileSync('public/index.php', content, 'utf8');
