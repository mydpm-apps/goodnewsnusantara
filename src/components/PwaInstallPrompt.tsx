import React, { useEffect, useState } from 'react';
import { Download, X, Share, Smartphone } from 'lucide-react';

interface BeforeInstallPromptEvent extends Event {
  prompt: () => Promise<void>;
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed'; platform: string }>;
}

interface PwaInstallPromptProps {
  isDarkMode: boolean;
}

const INSTALLED_KEY = 'gnn_pwa_installed';
const DISMISSED_AT_KEY = 'gnn_pwa_dismissed_at';
const DISMISS_COOLDOWN_MS = 3 * 24 * 60 * 60 * 1000; // 3 hari

function isRunningStandalone(): boolean {
  if (typeof window === 'undefined') return false;
  return (
    window.matchMedia?.('(display-mode: standalone)').matches ||
    (window.navigator as any).standalone === true ||
    document.referrer.includes('android-app://')
  );
}

export const PwaInstallPrompt: React.FC<PwaInstallPromptProps> = ({ isDarkMode }) => {
  const [visible, setVisible] = useState(false);
  const [deferredPrompt, setDeferredPrompt] = useState<BeforeInstallPromptEvent | null>(null);
  const [isIos, setIsIos] = useState(false);
  const [installing, setInstalling] = useState(false);

  useEffect(() => {
    // Jika sudah berjalan sebagai aplikasi PWA atau sudah terinstall, jangan tampilkan lagi
    if (isRunningStandalone()) {
      try {
        localStorage.setItem(INSTALLED_KEY, '1');
      } catch {}
      return;
    }

    try {
      if (localStorage.getItem(INSTALLED_KEY) === '1') return;
      const dismissedAt = localStorage.getItem(DISMISSED_AT_KEY);
      if (dismissedAt && Date.now() - parseInt(dismissedAt, 10) < DISMISS_COOLDOWN_MS) {
        return;
      }
    } catch {}

    const ua = navigator.userAgent || '';
    const iosDevice = /iPhone|iPad|iPod/i.test(ua) && !(window as any).MSStream;
    setIsIos(iosDevice);

    const handleBeforeInstall = (e: Event) => {
      e.preventDefault();
      setDeferredPrompt(e as BeforeInstallPromptEvent);
      setVisible(true);
    };

    const handleAppInstalled = () => {
      try {
        localStorage.setItem(INSTALLED_KEY, '1');
      } catch {}
      setDeferredPrompt(null);
      setVisible(false);
    };

    window.addEventListener('beforeinstallprompt', handleBeforeInstall);
    window.addEventListener('appinstalled', handleAppInstalled);

    // Untuk iOS Safari (tidak punya beforeinstallprompt), tampilkan panduan singkat setelah jeda ringan
    let iosTimer: ReturnType<typeof setTimeout> | null = null;
    if (iosDevice) {
      iosTimer = setTimeout(() => setVisible(true), 1200);
    }

    return () => {
      window.removeEventListener('beforeinstallprompt', handleBeforeInstall);
      window.removeEventListener('appinstalled', handleAppInstalled);
      if (iosTimer) clearTimeout(iosTimer);
    };
  }, []);

  if (!visible) return null;

  const handleInstall = async () => {
    if (!deferredPrompt) return;
    setInstalling(true);
    try {
      await deferredPrompt.prompt();
      const { outcome } = await deferredPrompt.userChoice;
      if (outcome === 'accepted') {
        try {
          localStorage.setItem(INSTALLED_KEY, '1');
        } catch {}
        setVisible(false);
      }
      setDeferredPrompt(null);
    } catch (err) {
      console.warn('[PWA] Install prompt error:', err);
    } finally {
      setInstalling(false);
    }
  };

  const handleDismiss = () => {
    try {
      localStorage.setItem(DISMISSED_AT_KEY, String(Date.now()));
    } catch {}
    setVisible(false);
  };

  return (
    <div className="fixed bottom-4 left-4 right-4 sm:left-auto sm:right-5 sm:bottom-5 sm:w-96 z-50 animate-in slide-in-from-bottom-4 fade-in duration-300">
      <div
        className={`rounded-2xl border p-4 shadow-2xl flex items-start gap-3.5 ${
          isDarkMode
            ? 'bg-zinc-900/95 border-zinc-700 text-zinc-100 backdrop-blur-md'
            : 'bg-white/95 border-zinc-200 text-zinc-900 backdrop-blur-md'
        }`}
      >
        <img
          src="/logo_gents/iconaplikasi%20dan%20favicon.png"
          alt="Aplikasi Gents"
          className="w-12 h-12 rounded-xl object-cover shrink-0 border border-zinc-200 dark:border-zinc-700 shadow-xs"
        />

        <div className="flex-1 min-w-0 space-y-1.5">
          <div className="flex items-start justify-between gap-2">
            <div>
              <h4 className="text-xs sm:text-sm font-black leading-tight flex items-center gap-1.5">
                <Smartphone className="w-3.5 h-3.5 text-[#E64A19] shrink-0" />
                <span>Install Aplikasi Gents</span>
              </h4>
              <p className="text-[11px] text-zinc-500 dark:text-zinc-400 mt-0.5 leading-snug">
                Akses lebih cepat, ringan, dan tanpa delay langsung dari layar utama HP Anda.
              </p>
            </div>
            <button
              type="button"
              onClick={handleDismiss}
              className="p-1 rounded-full text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200 cursor-pointer shrink-0"
              title="Tutup"
            >
              <X className="w-4 h-4" />
            </button>
          </div>

          {isIos && !deferredPrompt ? (
            <div className="text-[11px] bg-zinc-100 dark:bg-zinc-800 rounded-xl px-2.5 py-2 text-zinc-700 dark:text-zinc-300 flex items-center gap-1.5">
              <Share className="w-3.5 h-3.5 text-[#E64A19] shrink-0" />
              <span>
                Tap <strong>Share</strong> lalu pilih <strong>Add to Home Screen</strong>.
              </span>
            </div>
          ) : (
            <div className="flex items-center gap-2 pt-1">
              <button
                type="button"
                onClick={handleInstall}
                disabled={installing}
                className="flex-1 px-3 py-2 rounded-xl bg-[#CC0000] hover:bg-[#a80000] text-white text-xs font-bold flex items-center justify-center gap-1.5 cursor-pointer disabled:opacity-60 transition-colors shadow-xs"
              >
                <Download className="w-3.5 h-3.5" />
                <span>{installing ? 'Memasang...' : 'Install Sekarang'}</span>
              </button>
              <button
                type="button"
                onClick={handleDismiss}
                className="px-3 py-2 rounded-xl border border-zinc-200 dark:border-zinc-700 text-xs font-semibold text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800 cursor-pointer transition-colors"
              >
                Nanti
              </button>
            </div>
          )}
        </div>
      </div>
    </div>
  );
};
