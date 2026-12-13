import { createRoot } from 'react-dom/client';
import App from './App.tsx';
import './index.css';
import { initCache } from './utils/localCache';

// ============================================================
// 1. Init IndexedDB local cache (bersihkan entry expired)
// ============================================================
initCache();

// ============================================================
// 2. Mount React App
// ============================================================
createRoot(document.getElementById('root')!).render(<App />);

// ============================================================
// 3. Register Service Worker (Hanya Production; di Dev mode bersihkan SW lama)
// ============================================================
if ('serviceWorker' in navigator) {
  window.addEventListener('load', () => {
    if (import.meta.env.DEV) {
      navigator.serviceWorker.getRegistrations()
        .then((regs) => Promise.all(regs.map((r) => r.unregister())))
        .catch(() => {});
      if ('caches' in window) {
        caches.keys()
          .then((keys) => Promise.all(keys.filter((k) => k.startsWith('gnn-')).map((k) => caches.delete(k))))
          .catch(() => {});
      }
      return;
    }

    navigator.serviceWorker
      .register('/sw.js', { scope: '/' })
      .then((registration) => {
        console.log('[GNN SW] Terdaftar, scope:', registration.scope);

        // Periksa update SW secara periodik (tiap 60 detik)
        setInterval(() => {
          registration.update().catch(() => {});
        }, 60 * 1000);

        // Jika ada SW baru menunggu, aktifkan langsung
        registration.addEventListener('updatefound', () => {
          const newWorker = registration.installing;
          if (!newWorker) return;
          newWorker.addEventListener('statechange', () => {
            if (newWorker.state === 'installed' && navigator.serviceWorker.controller) {
              // SW baru tersedia — kirim sinyal SKIP_WAITING
              newWorker.postMessage({ type: 'SKIP_WAITING' });
              console.log('[GNN SW] Update tersedia, diaktifkan.');
            }
          });
        });
      })
      .catch((err) => {
        console.warn('[GNN SW] Gagal mendaftar:', err);
      });

    // Pembaruan otomatis di background tanpa memaksa reload halaman
    navigator.serviceWorker.addEventListener('controllerchange', () => {
      console.log('[GNN SW] Versi baru aktif otomatis di background (tanpa reload).');
      window.dispatchEvent(new CustomEvent('gnn:pwa-updated'));
    });
  });
}

// ============================================================
// 4. Sembunyikan splash screen setelah React siap
// ============================================================
window.addEventListener('DOMContentLoaded', () => {
  const splash = document.getElementById('gnn-splash');
  if (splash) {
    // Beri waktu singkat agar React render pertama selesai
    requestAnimationFrame(() => {
      requestAnimationFrame(() => {
        splash.classList.add('hidden');
        setTimeout(() => splash.remove(), 350);
      });
    });
  }
});
