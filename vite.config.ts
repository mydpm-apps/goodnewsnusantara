import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import path from 'path';
import { defineConfig } from 'vite';

export default defineConfig(() => {
  return {
    plugins: [react(), tailwindcss()],
    resolve: {
      alias: {
        '@': path.resolve(__dirname, '.'),
      },
    },

    // ============================================================
    // Build Optimization — Code Splitting & Tree Shaking
    // ============================================================
    build: {
      target: 'es2020',
      minify: 'esbuild',
      cssMinify: true,
      sourcemap: false,

      // Chunk size warning: 500KB (warning jika chunk terlalu besar)
      chunkSizeWarningLimit: 500,

      rollupOptions: {
        output: {
          // Manual chunk splitting untuk cache yang lebih granular
          // Setiap vendor chunk bisa di-cache secara independen
          manualChunks(id) {
            // React core — jarang berubah, cache lama banget
            if (id.includes('node_modules/react') || id.includes('node_modules/react-dom')) {
              return 'vendor-react';
            }
            // Supabase client
            if (id.includes('node_modules/@supabase')) {
              return 'vendor-supabase';
            }
            // Lucide icons — besar, cache terpisah
            if (id.includes('node_modules/lucide-react')) {
              return 'vendor-icons';
            }
            // Motion/animation
            if (id.includes('node_modules/motion') || id.includes('node_modules/framer-motion')) {
              return 'vendor-motion';
            }
            // Image processing libraries (berat, lazy)
            if (
              id.includes('node_modules/html2canvas') ||
              id.includes('node_modules/html-to-image')
            ) {
              return 'vendor-image';
            }
            // QR code, canvas-confetti (jarang dipakai)
            if (id.includes('node_modules/qrcode') || id.includes('node_modules/canvas-confetti')) {
              return 'vendor-misc';
            }
            // Google AI — hanya untuk studio/admin
            if (id.includes('node_modules/@google/genai')) {
              return 'vendor-genai';
            }
            // Komponen Studio (hanya admin)
            if (id.includes('/src/components/studio/')) {
              return 'chunk-studio';
            }
            // Komponen Feeds
            if (id.includes('/src/components/feeds/')) {
              return 'chunk-feeds';
            }
          },

          // Nama file dengan content hash untuk cache busting otomatis
          chunkFileNames:  'assets/[name]-[hash].js',
          entryFileNames:  'assets/[name]-[hash].js',
          assetFileNames:  'assets/[name]-[hash].[ext]',
        },
      },
    },

    // ============================================================
    // Optimize Dependencies — Pre-bundle untuk dev mode lebih cepat
    // ============================================================
    optimizeDeps: {
      include: [
        'react',
        'react-dom',
        'lucide-react',
        '@supabase/supabase-js',
        'motion',
      ],
      exclude: [
        'html2canvas',       // Lazy load — hanya saat export story
        'html-to-image',     // Lazy load
        'qrcode',            // Lazy load
        'canvas-confetti',   // Lazy load
      ],
    },

    server: {
      host: '0.0.0.0',
      port: 3000,
      allowedHosts: true,
      // HMR dinonaktifkan saat agen AI edit (mencegah kedip)
      hmr: process.env.DISABLE_HMR !== 'true',
      watch: process.env.DISABLE_HMR === 'true' ? null : {
        ignored: ['**/gnn_*_db.json', '**/*.json', '**/*.zip', '**/dist/**'],
      },
    },
  };
});
