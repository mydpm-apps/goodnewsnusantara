/**
 * GNN & Gents Local Cache Helper
 * Menggunakan localStorage browser pengguna untuk instant render (0ms delay).
 * Data disimpan di perangkat lokal klien, otomatis expired sesuai TTL.
 * Dilengkapi pendeteksi update sistem otomatis (Hot-Swap).
 */

window.GnnLocalCache = {
  // Simpan data dengan TTL (default 15 menit)
  set: function(key, data, ttlMinutes = 15) {
    try {
      const payload = {
        data: data,
        expires: Date.now() + (ttlMinutes * 60 * 1000),
        cachedAt: new Date().toISOString()
      };
      localStorage.setItem('gnn_' + key, JSON.stringify(payload));
    } catch (e) {
      console.warn('[GnnLocalCache] Quota exceeded or localStorage disabled', e);
    }
  },

  // Ambil data jika belum expired
  get: function(key) {
    try {
      const item = localStorage.getItem('gnn_' + key);
      if (!item) return null;

      const payload = JSON.parse(item);
      if (Date.now() > payload.expires) {
        localStorage.removeItem('gnn_' + key);
        return null;
      }
      return payload.data;
    } catch (e) {
      return null;
    }
  },

  // Ambil data abaikan TTL untuk instant render darurat, lalu update di background
  getFast: function(key) {
    try {
      const item = localStorage.getItem('gnn_' + key);
      if (!item) return null;
      return JSON.parse(item).data;
    } catch (e) {
      return null;
    }
  },

  // Hapus key tertentu
  remove: function(key) {
    try {
      localStorage.removeItem('gnn_' + key);
    } catch (e) {}
  },

  // Bersihkan semua cache gnn_
  clearAll: function() {
    try {
      Object.keys(localStorage).forEach(key => {
        if (key.startsWith('gnn_')) {
          localStorage.removeItem(key);
        }
      });
    } catch (e) {}
  }
};

// 1. Hot-Update Listener: Refresh halus saat Service Worker baru aktif mengambil alih
if ('serviceWorker' in navigator) {
  let isRefreshing = false;
  navigator.serviceWorker.addEventListener('controllerchange', function() {
    if (!isRefreshing) {
      isRefreshing = true;
      console.log('[GNN System] Versi sistem baru terdeteksi! Memperbarui tampilan...');
      // Bersihkan cache localStorage agar data UI langsung sinkron dengan rilis baru
      window.GnnLocalCache.clearAll();
      window.location.reload();
    }
  });
}

// 2. Prefetching Spekulatif: Muat tautan saat hover/touch untuk navigasi instan
(function() {
  const prefetchedUrls = new Set();

  function prefetchUrl(url) {
    if (!url || prefetchedUrls.has(url)) return;
    try {
      const u = new URL(url, window.location.origin);
      if (u.origin !== window.location.origin) return; // Hanya prefetch internal domain
      if (u.pathname.startsWith('/api/') || u.pathname.includes('logout') || u.pathname.includes('/admin/')) return;

      prefetchedUrls.add(url);
      const link = document.createElement('link');
      link.rel = 'prefetch';
      link.href = url;
      link.as = 'document';
      document.head.appendChild(link);
    } catch (e) {}
  }

  // Pasang event listener hover & touch pada link internal
  document.addEventListener('mouseover', function(e) {
    const a = e.target.closest('a');
    if (a && a.href && a.getAttribute('target') !== '_blank') {
      prefetchUrl(a.href);
    }
  }, { passive: true });

  document.addEventListener('touchstart', function(e) {
    const a = e.target.closest('a');
    if (a && a.href && a.getAttribute('target') !== '_blank') {
      prefetchUrl(a.href);
    }
  }, { passive: true });

  // 3. Background Pre-warm: Simpan halaman menu utama ke CacheStorage perangkat saat idle
  window.addEventListener('load', function() {
    const warmRoutes = ['/gents', '/news', '/pesan', '/gentsight', '/gents/circle'];
    const runWarm = function() {
      warmRoutes.forEach(function(route, idx) {
        if (window.location.pathname === route) return;
        setTimeout(function() {
          fetch(route, { credentials: 'same-origin', priority: 'low' }).catch(function() {});
        }, idx * 350);
      });
    };
    if ('requestIdleCallback' in window) {
      requestIdleCallback(runWarm, { timeout: 2000 });
    } else {
      setTimeout(runWarm, 800);
    }
  });
  // 4. Instant Top Progress Bar saat klik menu/tautan internal agar terasa responsif
  document.addEventListener('click', function(e) {
    const a = e.target.closest('a');
    if (!a || !a.href || a.getAttribute('target') === '_blank' || e.ctrlKey || e.metaKey || e.shiftKey) return;
    try {
      const u = new URL(a.href, window.location.origin);
      if (u.origin !== window.location.origin || u.hash && u.pathname === window.location.pathname) return;
      if (a.getAttribute('href').startsWith('#') || a.getAttribute('href').startsWith('javascript:')) return;
      let bar = document.getElementById('gnn-nav-progress');
      if (!bar) {
        bar = document.createElement('div');
        bar.id = 'gnn-nav-progress';
        bar.style.cssText = 'position:fixed;top:0;left:0;height:3px;width:35%;background:#CC0000;z-index:999999;transition:width 0.4s ease;pointer-events:none;';
        document.body.appendChild(bar);
        requestAnimationFrame(() => { bar.style.width = '85%'; });
      }
    } catch (err) {}
  }, { passive: true });
})();
