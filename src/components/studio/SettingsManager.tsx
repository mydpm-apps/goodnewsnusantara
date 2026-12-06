import React, { useState } from 'react';
import {
  Sliders,
  CheckCircle2,
  AlertTriangle,
  Menu,
  ExternalLink,
  PanelLeftClose,
  PanelLeftOpen,
  Link2,
  UserCog,
  ShieldCheck,
  Wallet,
  Share2,
  KeyRound,
  History,
  Plus,
  Trash2,
  Check,
  Monitor,
  Smartphone,
  Building2,
  CreditCard,
  Instagram,
  Youtube,
  Globe,
  AppWindow,
  Copy,
  UserPlus,
} from 'lucide-react';
import { User } from '../../types/studio';

interface SettingsManagerProps {
  currentUser: User;
  onBackup?: () => void;
  onRestore?: (jsonData: any, overwrite: boolean) => Promise<void>;
  onToggleSidebar?: () => void;
  isCollapsed?: boolean;
  onOpenMobileSidebar?: () => void;
  onBackToPortal?: () => void;
}

type SettingsMenuId =
  | 'akun-terhubung'
  | 'kelola-akun'
  | 'keamanan'
  | 'keuangan'
  | 'abc-kol'
  | 'ikon-aplikasi';

interface ConnectedAccount {
  id: string;
  provider: string;
  label: string;
  connected: boolean;
  accountInfo?: string;
}

interface LoginHistoryItem {
  id: string;
  device: string;
  browser: string;
  location: string;
  ip: string;
  time: string;
  current: boolean;
}

interface PayoutAccount {
  id: string;
  bankName: string;
  accountNumber: string;
  accountHolder: string;
  type: 'bank' | 'ewallet';
  isPrimary: boolean;
}

interface KolSocialAccount {
  id: string;
  platform: 'Instagram' | 'TikTok' | 'YouTube' | 'Threads' | 'X' | 'Facebook';
  handle: string;
  url: string;
  followers: string;
  verified: boolean;
}

export const SettingsManager: React.FC<SettingsManagerProps> = ({
  currentUser,
  onToggleSidebar,
  isCollapsed,
  onOpenMobileSidebar,
  onBackToPortal,
}) => {
  const storagePrefix = `gnn_settings_${currentUser.id || currentUser.email}`;

  const [activeMenu, setActiveMenu] = useState<SettingsMenuId>('kelola-akun');
  const [toast, setToast] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

  const showToast = (text: string, type: 'success' | 'error' = 'success') => {
    setToast({ text, type });
    setTimeout(() => setToast(null), 3500);
  };

  // 1. Akun Terhubung
  const [connectedAccounts, setConnectedAccounts] = useState<ConnectedAccount[]>(() => {
    try {
      const saved = localStorage.getItem(`${storagePrefix}_connected`);
      if (saved) return JSON.parse(saved);
    } catch {}
    return [
      { id: 'google', provider: 'Google', label: 'Akun Google', connected: true, accountInfo: currentUser.email },
      { id: 'facebook', provider: 'Facebook', label: 'Facebook', connected: false },
      { id: 'apple', provider: 'Apple', label: 'Apple ID', connected: false },
      { id: 'x', provider: 'X', label: 'X (Twitter)', connected: false },
    ];
  });

  const toggleConnectedAccount = (id: string) => {
    const updated = connectedAccounts.map((acc) => {
      if (acc.id !== id) return acc;
      const nextConnected = !acc.connected;
      return {
        ...acc,
        connected: nextConnected,
        accountInfo: nextConnected ? currentUser.email : undefined,
      };
    });
    setConnectedAccounts(updated);
    localStorage.setItem(`${storagePrefix}_connected`, JSON.stringify(updated));
    showToast('Status akun terhubung diperbarui.');
  };

  // 2. Kelola Akun
  const [profileForm, setProfileForm] = useState(() => {
    try {
      const saved = localStorage.getItem(`${storagePrefix}_profile`);
      if (saved) return JSON.parse(saved);
    } catch {}
    return {
      name: currentUser.name || '',
      username: currentUser.username || '',
      email: currentUser.email || '',
      bio: '',
      phone: '',
    };
  });

  const handleSaveProfile = (e: React.FormEvent) => {
    e.preventDefault();
    localStorage.setItem(`${storagePrefix}_profile`, JSON.stringify(profileForm));
    showToast('Informasi akun berhasil disimpan.');
  };

  // 3. Keamanan (Sandi dan Pin, Riwayat Login)
  const [securitySubTab, setSecuritySubTab] = useState<'sandi-pin' | 'riwayat-login'>('sandi-pin');
  const [passwordForm, setPasswordForm] = useState({
    currentPassword: '',
    newPassword: '',
    confirmPassword: '',
  });
  const [pinForm, setPinForm] = useState({
    pin: '',
    confirmPin: '',
  });
  const [hasPin, setHasPin] = useState<boolean>(() => {
    return Boolean(localStorage.getItem(`${storagePrefix}_pin_set`));
  });

  const [loginHistory, setLoginHistory] = useState<LoginHistoryItem[]>([
    {
      id: 'sess-1',
      device: 'Windows PC',
      browser: 'Chrome',
      location: 'Jakarta, Indonesia',
      ip: '103.147.xx.xx',
      time: 'Aktif sekarang',
      current: true,
    },
    {
      id: 'sess-2',
      device: 'Android Mobile',
      browser: 'GNN App / WebView',
      location: 'Jakarta, Indonesia',
      ip: '114.122.xx.xx',
      time: 'Kemarin, 19:42 WIB',
      current: false,
    },
  ]);

  const handleSavePassword = (e: React.FormEvent) => {
    e.preventDefault();
    if (!passwordForm.currentPassword || !passwordForm.newPassword) {
      showToast('Lengkapi kata sandi saat ini dan kata sandi baru.', 'error');
      return;
    }
    if (passwordForm.newPassword.length < 6) {
      showToast('Kata sandi baru minimal 6 karakter.', 'error');
      return;
    }
    if (passwordForm.newPassword !== passwordForm.confirmPassword) {
      showToast('Konfirmasi kata sandi tidak cocok.', 'error');
      return;
    }
    setPasswordForm({ currentPassword: '', newPassword: '', confirmPassword: '' });
    showToast('Kata sandi berhasil diperbarui.');
  };

  const handleSavePin = (e: React.FormEvent) => {
    e.preventDefault();
    if (!/^\d{6}$/.test(pinForm.pin)) {
      showToast('PIN keamanan harus terdiri dari 6 digit angka.', 'error');
      return;
    }
    if (pinForm.pin !== pinForm.confirmPin) {
      showToast('Konfirmasi PIN tidak cocok.', 'error');
      return;
    }
    localStorage.setItem(`${storagePrefix}_pin_set`, 'true');
    setHasPin(true);
    setPinForm({ pin: '', confirmPin: '' });
    showToast('PIN keamanan 6 digit berhasil disimpan.');
  };

  const handleRevokeSession = (id: string) => {
    setLoginHistory((prev) => prev.filter((item) => item.id !== id));
    showToast('Sesi perangkat berhasil dikeluarkan.');
  };

  // 4. Keuangan (Kelola Rekening Pencairan)
  const [payoutAccounts, setPayoutAccounts] = useState<PayoutAccount[]>(() => {
    try {
      const saved = localStorage.getItem(`${storagePrefix}_payouts`);
      if (saved) return JSON.parse(saved);
    } catch {}
    return [];
  });
  const [newPayout, setNewPayout] = useState({
    bankName: 'BCA',
    accountNumber: '',
    accountHolder: currentUser.name || '',
    type: 'bank' as 'bank' | 'ewallet',
  });

  const handleAddPayout = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newPayout.accountNumber.trim() || !newPayout.accountHolder.trim()) {
      showToast('Lengkapi nomor rekening/e-wallet dan nama pemilik.', 'error');
      return;
    }
    const item: PayoutAccount = {
      id: `pay-${Date.now()}`,
      bankName: newPayout.bankName,
      accountNumber: newPayout.accountNumber.trim(),
      accountHolder: newPayout.accountHolder.trim(),
      type: newPayout.type,
      isPrimary: payoutAccounts.length === 0,
    };
    const updated = [...payoutAccounts, item];
    setPayoutAccounts(updated);
    localStorage.setItem(`${storagePrefix}_payouts`, JSON.stringify(updated));
    setNewPayout((prev) => ({ ...prev, accountNumber: '' }));
    showToast('Rekening pencairan berhasil ditambahkan.');
  };

  const handleSetPrimaryPayout = (id: string) => {
    const updated = payoutAccounts.map((p) => ({ ...p, isPrimary: p.id === id }));
    setPayoutAccounts(updated);
    localStorage.setItem(`${storagePrefix}_payouts`, JSON.stringify(updated));
    showToast('Rekening utama diperbarui.');
  };

  const handleDeletePayout = (id: string) => {
    const updated = payoutAccounts.filter((p) => p.id !== id);
    if (updated.length > 0 && !updated.some((p) => p.isPrimary)) {
      updated[0].isPrimary = true;
    }
    setPayoutAccounts(updated);
    localStorage.setItem(`${storagePrefix}_payouts`, JSON.stringify(updated));
    showToast('Rekening pencairan dihapus.');
  };

  // 5. ABC Kol (Kelola Akun medsos untuk KOL & Referral)
  const [abcKolSubTab, setAbcKolSubTab] = useState<'medsos' | 'referral'>('medsos');
  const referralCode = (currentUser.username || currentUser.email.split('@')[0] || 'gnn')
    .replace(/[^a-zA-Z0-9]/g, '')
    .toUpperCase();
  const referralLink = `${typeof window !== 'undefined' ? window.location.origin : ''}/#/daftar?ref=${referralCode}`;

  const handleCopyReferral = async (text: string, label: string) => {
    try {
      await navigator.clipboard.writeText(text);
      showToast(`${label} berhasil disalin.`);
    } catch {
      showToast(`Gagal menyalin ${label}.`, 'error');
    }
  };

  const [kolAccounts, setKolAccounts] = useState<KolSocialAccount[]>(() => {
    try {
      const saved = localStorage.getItem(`${storagePrefix}_kol_socials`);
      if (saved) return JSON.parse(saved);
    } catch {}
    return [];
  });
  const [newKol, setNewKol] = useState({
    platform: 'Instagram' as KolSocialAccount['platform'],
    handle: '',
    url: '',
    followers: '',
  });

  const handleAddKol = (e: React.FormEvent) => {
    e.preventDefault();
    if (!newKol.handle.trim()) {
      showToast('Masukkan username/handle akun medsos KOL.', 'error');
      return;
    }
    const item: KolSocialAccount = {
      id: `kol-${Date.now()}`,
      platform: newKol.platform,
      handle: newKol.handle.trim(),
      url: newKol.url.trim(),
      followers: newKol.followers.trim() || '-',
      verified: false,
    };
    const updated = [...kolAccounts, item];
    setKolAccounts(updated);
    localStorage.setItem(`${storagePrefix}_kol_socials`, JSON.stringify(updated));
    setNewKol({ platform: 'Instagram', handle: '', url: '', followers: '' });
    showToast('Akun medsos KOL berhasil ditambahkan.');
  };

  const handleDeleteKol = (id: string) => {
    const updated = kolAccounts.filter((k) => k.id !== id);
    setKolAccounts(updated);
    localStorage.setItem(`${storagePrefix}_kol_socials`, JSON.stringify(updated));
    showToast('Akun medsos KOL dihapus.');
  };

  // 6. Ikon Aplikasi Gents
  const APP_ICON_OPTIONS = [
    { id: 'utama', label: 'Utama', bg: 'from-red-600 to-red-800', accent: 'text-white' },
    { id: 'gaya-1', label: 'Gaya 1', bg: 'from-zinc-900 to-zinc-700', accent: 'text-red-500' },
    { id: 'gaya-2', label: 'Gaya 2', bg: 'from-blue-600 to-indigo-800', accent: 'text-white' },
    { id: 'gaya-3', label: 'Gaya 3', bg: 'from-emerald-600 to-teal-800', accent: 'text-white' },
    { id: 'gaya-4', label: 'Gaya 4', bg: 'from-amber-500 to-orange-700', accent: 'text-white' },
    { id: 'gaya-5', label: 'Gaya 5', bg: 'from-purple-600 to-fuchsia-800', accent: 'text-white' },
    { id: 'gaya-6', label: 'Gaya 6', bg: 'from-rose-500 to-pink-700', accent: 'text-white' },
    { id: 'gaya-7', label: 'Gaya 7', bg: 'from-cyan-600 to-sky-800', accent: 'text-white' },
    { id: 'gaya-8', label: 'Gaya 8', bg: 'from-slate-800 to-slate-950', accent: 'text-amber-400' },
    { id: 'gaya-9', label: 'Gaya 9', bg: 'from-lime-600 to-green-800', accent: 'text-white' },
    { id: 'gaya-10', label: 'Gaya 10', bg: 'from-violet-600 to-indigo-900', accent: 'text-white' },
    { id: 'gaya-11', label: 'Gaya 11', bg: 'from-neutral-100 to-zinc-300', accent: 'text-red-600' },
  ];

  const [selectedAppIcon, setSelectedAppIcon] = useState<string>(() => {
    return localStorage.getItem('gnn_app_icon') || 'utama';
  });

  const handleSelectAppIcon = (iconId: string, label: string) => {
    setSelectedAppIcon(iconId);
    localStorage.setItem('gnn_app_icon', iconId);
    localStorage.setItem(`${storagePrefix}_app_icon`, iconId);
    showToast(`Ikon aplikasi diubah ke "${label}".`);
  };

  const SETTINGS_MENUS: {
    id: SettingsMenuId;
    label: string;
    description: string;
    icon: React.ComponentType<{ className?: string }>;
  }[] = [
    {
      id: 'akun-terhubung',
      label: 'Akun Terhubung',
      description: 'Hubungkan akun pihak ketiga',
      icon: Link2,
    },
    {
      id: 'kelola-akun',
      label: 'Kelola Akun',
      description: 'Profil & informasi dasar',
      icon: UserCog,
    },
    {
      id: 'keamanan',
      label: 'Keamanan',
      description: 'Sandi, PIN & riwayat login',
      icon: ShieldCheck,
    },
    {
      id: 'keuangan',
      label: 'Keuangan',
      description: 'Kelola rekening pencairan',
      icon: Wallet,
    },
    {
      id: 'abc-kol',
      label: 'ABC Kol',
      description: 'Kelola akun medsos KOL',
      icon: Share2,
    },
    {
      id: 'ikon-aplikasi',
      label: 'Ikon Aplikasi',
      description: 'Pilih ikon aplikasi favorit',
      icon: AppWindow,
    },
  ];

  const visibleMenus = SETTINGS_MENUS;

  return (
    <div className="bg-zinc-50 min-h-screen">
      {/* Top Bar */}
      <div className="bg-white border-b border-zinc-200 px-4 md:px-6 h-14 flex items-center justify-between sticky top-0 z-20">
        <div className="flex items-center gap-3">
          {onOpenMobileSidebar && (
            <button
              onClick={onOpenMobileSidebar}
              className="md:hidden p-2 rounded-lg text-zinc-500 hover:text-zinc-900 hover:bg-zinc-100 transition cursor-pointer"
              title="Buka Menu"
            >
              <Menu className="w-5 h-5" />
            </button>
          )}
          {onToggleSidebar && (
            <button
              onClick={onToggleSidebar}
              className="hidden md:flex p-1.5 rounded-lg text-zinc-400 hover:text-zinc-900 hover:bg-zinc-100 transition cursor-pointer"
              title={isCollapsed ? 'Perlebar Sidebar' : 'Ciutkan Sidebar'}
            >
              {isCollapsed ? <PanelLeftOpen className="w-4 h-4" /> : <PanelLeftClose className="w-4 h-4" />}
            </button>
          )}
          <div className="flex items-center gap-2">
            <Sliders className="w-5 h-5 text-red-600" />
            <h1 className="text-base md:text-lg font-extrabold text-zinc-900">
              Pengaturan Akun
            </h1>
          </div>
        </div>

        {onBackToPortal && (
          <button
            onClick={onBackToPortal}
            className="text-xs font-bold text-zinc-600 hover:text-red-600 flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-zinc-200 hover:border-red-200 bg-white transition cursor-pointer"
          >
            <ExternalLink className="w-3.5 h-3.5" />
            <span className="hidden sm:inline">Portal Berita</span>
          </button>
        )}
      </div>

      {/* Toast Notification */}
      {toast && (
        <div className="fixed bottom-5 right-5 z-50">
          <div
            className={`px-4 py-3 rounded-xl shadow-lg border text-xs font-bold flex items-center gap-2 ${
              toast.type === 'success'
                ? 'bg-emerald-50 border-emerald-200 text-emerald-800'
                : 'bg-red-50 border-red-200 text-red-800'
            }`}
          >
            {toast.type === 'success' ? (
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            ) : (
              <AlertTriangle className="w-4 h-4 text-red-600 shrink-0" />
            )}
            <span>{toast.text}</span>
          </div>
        </div>
      )}

      {/* Main Content */}
      <div className="max-w-6xl mx-auto p-4 md:p-6">
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
          {/* Left Settings Sub-Menu */}
          <div className="lg:col-span-4 xl:col-span-3">
            <div className="bg-white border border-zinc-200 rounded-2xl p-2 shadow-xs space-y-1">
              {visibleMenus.map((menu) => {
                const Icon = menu.icon;
                const isActive = activeMenu === menu.id;
                return (
                  <button
                    key={menu.id}
                    onClick={() => setActiveMenu(menu.id)}
                    className={`w-full text-left px-3 py-2.5 rounded-xl transition flex items-center gap-3 cursor-pointer ${
                      isActive
                        ? 'bg-red-50 text-red-700 border border-red-200/70'
                        : 'text-zinc-700 hover:bg-zinc-50 border border-transparent'
                    }`}
                  >
                    <div
                      className={`w-8 h-8 rounded-lg flex items-center justify-center shrink-0 ${
                        isActive ? 'bg-red-600 text-white' : 'bg-zinc-100 text-zinc-500'
                      }`}
                    >
                      <Icon className="w-4 h-4" />
                    </div>
                    <div className="min-w-0">
                      <p className="text-xs font-extrabold truncate">{menu.label}</p>
                      <p className="text-[11px] text-zinc-500 truncate">{menu.description}</p>
                    </div>
                  </button>
                );
              })}
            </div>
          </div>

          {/* Right Settings Panel */}
          <div className="lg:col-span-8 xl:col-span-9">
            {/* 1. AKUN TERHUBUNG */}
            {activeMenu === 'akun-terhubung' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div>
                  <h2 className="text-base font-extrabold text-zinc-900">Akun Terhubung</h2>
                  <p className="text-xs text-zinc-500 mt-1">
                    Kelola koneksi akun pihak ketiga untuk mempermudah login dan sinkronisasi.
                  </p>
                </div>

                <div className="divide-y divide-zinc-100 border border-zinc-200 rounded-xl overflow-hidden">
                  {connectedAccounts.map((acc) => (
                    <div
                      key={acc.id}
                      className="p-4 flex items-center justify-between gap-4 bg-white"
                    >
                      <div className="flex items-center gap-3 min-w-0">
                        <div className="w-9 h-9 rounded-lg bg-zinc-100 flex items-center justify-center text-zinc-700 font-extrabold text-xs shrink-0">
                          {acc.provider.slice(0, 2).toUpperCase()}
                        </div>
                        <div className="min-w-0">
                          <p className="text-sm font-bold text-zinc-900">{acc.label}</p>
                          <p className="text-xs text-zinc-500 truncate">
                            {acc.connected
                              ? `Terhubung (${acc.accountInfo || currentUser.email})`
                              : 'Belum terhubung'}
                          </p>
                        </div>
                      </div>

                      <button
                        onClick={() => toggleConnectedAccount(acc.id)}
                        className={`px-3 py-1.5 rounded-lg text-xs font-bold transition cursor-pointer shrink-0 ${
                          acc.connected
                            ? 'bg-zinc-100 hover:bg-red-50 text-zinc-700 hover:text-red-600 border border-zinc-200'
                            : 'bg-red-600 hover:bg-red-700 text-white'
                        }`}
                      >
                        {acc.connected ? 'Putuskan' : 'Hubungkan'}
                      </button>
                    </div>
                  ))}
                </div>
              </div>
            )}

            {/* 2. KELOLA AKUN */}
            {activeMenu === 'kelola-akun' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div>
                  <h2 className="text-base font-extrabold text-zinc-900">Kelola Akun</h2>
                  <p className="text-xs text-zinc-500 mt-1">
                    Perbarui informasi profil dan detail akun Anda.
                  </p>
                </div>

                <form onSubmit={handleSaveProfile} className="space-y-4">
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                      <label className="block text-xs font-bold text-zinc-700 mb-1.5">
                        Nama Lengkap
                      </label>
                      <input
                        type="text"
                        value={profileForm.name}
                        onChange={(e) => setProfileForm({ ...profileForm, name: e.target.value })}
                        className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                        placeholder="Nama lengkap"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-bold text-zinc-700 mb-1.5">
                        Username
                      </label>
                      <input
                        type="text"
                        value={profileForm.username}
                        onChange={(e) => setProfileForm({ ...profileForm, username: e.target.value })}
                        className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                        placeholder="username"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-bold text-zinc-700 mb-1.5">
                        Email
                      </label>
                      <input
                        type="email"
                        value={profileForm.email}
                        onChange={(e) => setProfileForm({ ...profileForm, email: e.target.value })}
                        className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                        placeholder="email@domain.com"
                      />
                    </div>
                    <div>
                      <label className="block text-xs font-bold text-zinc-700 mb-1.5">
                        Nomor Telepon / WhatsApp
                      </label>
                      <input
                        type="tel"
                        value={profileForm.phone}
                        onChange={(e) => setProfileForm({ ...profileForm, phone: e.target.value })}
                        className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                        placeholder="08xxxxxxxxxx"
                      />
                    </div>
                  </div>

                  <div>
                    <label className="block text-xs font-bold text-zinc-700 mb-1.5">
                      Bio Singkat
                    </label>
                    <textarea
                      rows={3}
                      value={profileForm.bio}
                      onChange={(e) => setProfileForm({ ...profileForm, bio: e.target.value })}
                      className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                      placeholder="Ceritakan sedikit tentang Anda..."
                    />
                  </div>

                  <div className="flex justify-end">
                    <button
                      type="submit"
                      className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl transition cursor-pointer"
                    >
                      Simpan Perubahan
                    </button>
                  </div>
                </form>
              </div>
            )}

            {/* 3. KEAMANAN (Sandi dan Pin, Riwayat Login) */}
            {activeMenu === 'keamanan' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <h2 className="text-base font-extrabold text-zinc-900">Keamanan</h2>
                    <p className="text-xs text-zinc-500 mt-1">
                      Atur kata sandi, PIN keamanan, dan pantau riwayat login akun Anda.
                    </p>
                  </div>

                  <div className="flex bg-zinc-100 p-1 rounded-xl self-start">
                    <button
                      onClick={() => setSecuritySubTab('sandi-pin')}
                      className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition cursor-pointer ${
                        securitySubTab === 'sandi-pin'
                          ? 'bg-white text-zinc-900 shadow-xs'
                          : 'text-zinc-500 hover:text-zinc-800'
                      }`}
                    >
                      <KeyRound className="w-3.5 h-3.5" />
                      <span>Sandi dan PIN</span>
                    </button>
                    <button
                      onClick={() => setSecuritySubTab('riwayat-login')}
                      className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition cursor-pointer ${
                        securitySubTab === 'riwayat-login'
                          ? 'bg-white text-zinc-900 shadow-xs'
                          : 'text-zinc-500 hover:text-zinc-800'
                      }`}
                    >
                      <History className="w-3.5 h-3.5" />
                      <span>Riwayat Login</span>
                    </button>
                  </div>
                </div>

                {securitySubTab === 'sandi-pin' && (
                  <div className="grid grid-cols-1 md:grid-cols-2 gap-6 pt-2">
                    {/* Ubah Kata Sandi */}
                    <form
                      onSubmit={handleSavePassword}
                      className="border border-zinc-200 rounded-xl p-4 space-y-3"
                    >
                      <h3 className="text-sm font-extrabold text-zinc-900">Ubah Kata Sandi</h3>
                      <div>
                        <label className="block text-xs font-bold text-zinc-700 mb-1">
                          Kata Sandi Saat Ini
                        </label>
                        <input
                          type="password"
                          value={passwordForm.currentPassword}
                          onChange={(e) =>
                            setPasswordForm({ ...passwordForm, currentPassword: e.target.value })
                          }
                          className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                          placeholder="••••••••"
                        />
                      </div>
                      <div>
                        <label className="block text-xs font-bold text-zinc-700 mb-1">
                          Kata Sandi Baru
                        </label>
                        <input
                          type="password"
                          value={passwordForm.newPassword}
                          onChange={(e) =>
                            setPasswordForm({ ...passwordForm, newPassword: e.target.value })
                          }
                          className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                          placeholder="Minimal 6 karakter"
                        />
                      </div>
                      <div>
                        <label className="block text-xs font-bold text-zinc-700 mb-1">
                          Konfirmasi Kata Sandi Baru
                        </label>
                        <input
                          type="password"
                          value={passwordForm.confirmPassword}
                          onChange={(e) =>
                            setPasswordForm({ ...passwordForm, confirmPassword: e.target.value })
                          }
                          className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                          placeholder="Ulangi kata sandi baru"
                        />
                      </div>
                      <button
                        type="submit"
                        className="w-full py-2 bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-bold rounded-xl transition cursor-pointer"
                      >
                        Perbarui Kata Sandi
                      </button>
                    </form>

                    {/* Atur PIN Keamanan */}
                    <form
                      onSubmit={handleSavePin}
                      className="border border-zinc-200 rounded-xl p-4 space-y-3"
                    >
                      <div className="flex items-center justify-between">
                        <h3 className="text-sm font-extrabold text-zinc-900">PIN Keamanan (6 Digit)</h3>
                        {hasPin && (
                          <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">
                            Aktif
                          </span>
                        )}
                      </div>
                      <p className="text-xs text-zinc-500">
                        Digunakan untuk verifikasi pencairan dana dan perubahan data sensitif.
                      </p>
                      <div>
                        <label className="block text-xs font-bold text-zinc-700 mb-1">
                          PIN Baru (6 Angka)
                        </label>
                        <input
                          type="password"
                          maxLength={6}
                          inputMode="numeric"
                          value={pinForm.pin}
                          onChange={(e) =>
                            setPinForm({ ...pinForm, pin: e.target.value.replace(/\D/g, '') })
                          }
                          className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl tracking-widest focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                          placeholder="••••••"
                        />
                      </div>
                      <div>
                        <label className="block text-xs font-bold text-zinc-700 mb-1">
                          Konfirmasi PIN
                        </label>
                        <input
                          type="password"
                          maxLength={6}
                          inputMode="numeric"
                          value={pinForm.confirmPin}
                          onChange={(e) =>
                            setPinForm({ ...pinForm, confirmPin: e.target.value.replace(/\D/g, '') })
                          }
                          className="w-full px-3 py-2 text-sm border border-zinc-200 rounded-xl tracking-widest focus:outline-none focus:ring-2 focus:ring-red-500/20 focus:border-red-500"
                          placeholder="••••••"
                        />
                      </div>
                      <button
                        type="submit"
                        className="w-full py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl transition cursor-pointer"
                      >
                        {hasPin ? 'Ubah PIN' : 'Aktifkan PIN'}
                      </button>
                    </form>
                  </div>
                )}

                {securitySubTab === 'riwayat-login' && (
                  <div className="space-y-3 pt-2">
                    {loginHistory.map((sess) => (
                      <div
                        key={sess.id}
                        className="p-4 border border-zinc-200 rounded-xl flex items-center justify-between gap-4"
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          <div className="w-9 h-9 rounded-lg bg-zinc-100 flex items-center justify-center text-zinc-600 shrink-0">
                            {sess.device.toLowerCase().includes('android') ||
                            sess.device.toLowerCase().includes('mobile') ? (
                              <Smartphone className="w-4 h-4" />
                            ) : (
                              <Monitor className="w-4 h-4" />
                            )}
                          </div>
                          <div className="min-w-0">
                            <div className="flex items-center gap-2">
                              <p className="text-sm font-bold text-zinc-900 truncate">
                                {sess.device} • {sess.browser}
                              </p>
                              {sess.current && (
                                <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">
                                  Perangkat Ini
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-zinc-500 truncate">
                              {sess.location} • IP {sess.ip} • {sess.time}
                            </p>
                          </div>
                        </div>

                        {!sess.current && (
                          <button
                            onClick={() => handleRevokeSession(sess.id)}
                            className="px-3 py-1.5 text-xs font-bold text-red-600 hover:bg-red-50 border border-red-200 rounded-lg transition cursor-pointer shrink-0"
                          >
                            Keluarkan
                          </button>
                        )}
                      </div>
                    ))}
                  </div>
                )}
              </div>
            )}

            {/* 4. KEUANGAN (Kelola Rekening Pencairan) */}
            {activeMenu === 'keuangan' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div>
                  <h2 className="text-base font-extrabold text-zinc-900">
                    Keuangan — Kelola Rekening Pencairan
                  </h2>
                  <p className="text-xs text-zinc-500 mt-1">
                    Tambahkan dan kelola rekening bank atau e-wallet untuk pencairan dana.
                  </p>
                </div>

                {/* Form Tambah Rekening */}
                <form
                  onSubmit={handleAddPayout}
                  className="bg-zinc-50 border border-zinc-200 rounded-xl p-4 space-y-3"
                >
                  <p className="text-xs font-extrabold text-zinc-800">Tambah Rekening Baru</p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <select
                      value={newPayout.type}
                      onChange={(e) =>
                        setNewPayout({
                          ...newPayout,
                          type: e.target.value as 'bank' | 'ewallet',
                          bankName: e.target.value === 'bank' ? 'BCA' : 'GoPay',
                        })
                      }
                      className="px-3 py-2 text-xs font-bold border border-zinc-200 rounded-xl bg-white"
                    >
                      <option value="bank">Transfer Bank</option>
                      <option value="ewallet">E-Wallet</option>
                    </select>

                    <select
                      value={newPayout.bankName}
                      onChange={(e) => setNewPayout({ ...newPayout, bankName: e.target.value })}
                      className="px-3 py-2 text-xs font-bold border border-zinc-200 rounded-xl bg-white"
                    >
                      {newPayout.type === 'bank' ? (
                        <>
                          <option value="BCA">Bank BCA</option>
                          <option value="Mandiri">Bank Mandiri</option>
                          <option value="BNI">Bank BNI</option>
                          <option value="BRI">Bank BRI</option>
                          <option value="BSI">Bank BSI</option>
                        </>
                      ) : (
                        <>
                          <option value="GoPay">GoPay</option>
                          <option value="OVO">OVO</option>
                          <option value="DANA">DANA</option>
                          <option value="ShopeePay">ShopeePay</option>
                        </>
                      )}
                    </select>

                    <input
                      type="text"
                      value={newPayout.accountNumber}
                      onChange={(e) =>
                        setNewPayout({ ...newPayout, accountNumber: e.target.value })
                      }
                      placeholder="Nomor Rekening / HP"
                      className="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-white"
                    />

                    <input
                      type="text"
                      value={newPayout.accountHolder}
                      onChange={(e) =>
                        setNewPayout({ ...newPayout, accountHolder: e.target.value })
                      }
                      placeholder="Nama Pemilik Rekening"
                      className="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-white"
                    />
                  </div>
                  <div className="flex justify-end">
                    <button
                      type="submit"
                      className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl flex items-center gap-1.5 transition cursor-pointer"
                    >
                      <Plus className="w-3.5 h-3.5" />
                      <span>Tambah Rekening</span>
                    </button>
                  </div>
                </form>

                {/* Daftar Rekening */}
                <div className="space-y-2.5">
                  {payoutAccounts.length === 0 ? (
                    <div className="text-center py-8 border border-dashed border-zinc-200 rounded-xl text-xs text-zinc-500">
                      Belum ada rekening pencairan yang tersimpan.
                    </div>
                  ) : (
                    payoutAccounts.map((acc) => (
                      <div
                        key={acc.id}
                        className="p-4 border border-zinc-200 rounded-xl flex items-center justify-between gap-4"
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          <div className="w-9 h-9 rounded-lg bg-zinc-100 flex items-center justify-center text-zinc-700 shrink-0">
                            {acc.type === 'bank' ? (
                              <Building2 className="w-4 h-4" />
                            ) : (
                              <CreditCard className="w-4 h-4" />
                            )}
                          </div>
                          <div className="min-w-0">
                            <div className="flex items-center gap-2">
                              <p className="text-sm font-bold text-zinc-900">
                                {acc.bankName} • {acc.accountNumber}
                              </p>
                              {acc.isPrimary && (
                                <span className="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700">
                                  Utama
                                </span>
                              )}
                            </div>
                            <p className="text-xs text-zinc-500 truncate">a.n. {acc.accountHolder}</p>
                          </div>
                        </div>

                        <div className="flex items-center gap-2 shrink-0">
                          {!acc.isPrimary && (
                            <button
                              onClick={() => handleSetPrimaryPayout(acc.id)}
                              className="px-2.5 py-1.5 text-xs font-bold text-zinc-700 hover:bg-zinc-100 border border-zinc-200 rounded-lg transition cursor-pointer flex items-center gap-1"
                            >
                              <Check className="w-3.5 h-3.5" />
                              <span>Jadikan Utama</span>
                            </button>
                          )}
                          <button
                            onClick={() => handleDeletePayout(acc.id)}
                            className="p-1.5 text-zinc-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition cursor-pointer"
                            title="Hapus rekening"
                          >
                            <Trash2 className="w-4 h-4" />
                          </button>
                        </div>
                      </div>
                    ))
                  )}
                </div>
              </div>
            )}

            {/* 5. ABC KOL (Kelola Akun medsos untuk KOL & Referral) */}
            {activeMenu === 'abc-kol' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                  <div>
                    <h2 className="text-base font-extrabold text-zinc-900">ABC Kol</h2>
                    <p className="text-xs text-zinc-500 mt-1">
                      Kelola akun media sosial KOL dan undang pengguna melalui program referral.
                    </p>
                  </div>

                  <div className="flex bg-zinc-100 p-1 rounded-xl self-start">
                    <button
                      onClick={() => setAbcKolSubTab('medsos')}
                      className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition cursor-pointer ${
                        abcKolSubTab === 'medsos'
                          ? 'bg-white text-zinc-900 shadow-xs'
                          : 'text-zinc-500 hover:text-zinc-800'
                      }`}
                    >
                      <Share2 className="w-3.5 h-3.5" />
                      <span>Kelola Akun Medsos</span>
                    </button>
                    <button
                      onClick={() => setAbcKolSubTab('referral')}
                      className={`px-3 py-1.5 rounded-lg text-xs font-bold flex items-center gap-1.5 transition cursor-pointer ${
                        abcKolSubTab === 'referral'
                          ? 'bg-white text-zinc-900 shadow-xs'
                          : 'text-zinc-500 hover:text-zinc-800'
                      }`}
                    >
                      <UserPlus className="w-3.5 h-3.5" />
                      <span>Referral</span>
                    </button>
                  </div>
                </div>

                {abcKolSubTab === 'medsos' && (
                  <>
                    {/* Form Tambah Akun Medsos KOL */}
                <form
                  onSubmit={handleAddKol}
                  className="bg-zinc-50 border border-zinc-200 rounded-xl p-4 space-y-3"
                >
                  <p className="text-xs font-extrabold text-zinc-800">Tambah Akun Medsos KOL</p>
                  <div className="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 gap-3">
                    <select
                      value={newKol.platform}
                      onChange={(e) =>
                        setNewKol({
                          ...newKol,
                          platform: e.target.value as KolSocialAccount['platform'],
                        })
                      }
                      className="px-3 py-2 text-xs font-bold border border-zinc-200 rounded-xl bg-white"
                    >
                      <option value="Instagram">Instagram</option>
                      <option value="TikTok">TikTok</option>
                      <option value="YouTube">YouTube</option>
                      <option value="Threads">Threads</option>
                      <option value="X">X (Twitter)</option>
                      <option value="Facebook">Facebook</option>
                    </select>

                    <input
                      type="text"
                      value={newKol.handle}
                      onChange={(e) => setNewKol({ ...newKol, handle: e.target.value })}
                      placeholder="@username"
                      className="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-white"
                    />

                    <input
                      type="url"
                      value={newKol.url}
                      onChange={(e) => setNewKol({ ...newKol, url: e.target.value })}
                      placeholder="https://..."
                      className="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-white"
                    />

                    <input
                      type="text"
                      value={newKol.followers}
                      onChange={(e) => setNewKol({ ...newKol, followers: e.target.value })}
                      placeholder="Jumlah Followers (mis. 25K)"
                      className="px-3 py-2 text-xs border border-zinc-200 rounded-xl bg-white"
                    />
                  </div>
                  <div className="flex justify-end">
                    <button
                      type="submit"
                      className="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl flex items-center gap-1.5 transition cursor-pointer"
                    >
                      <Plus className="w-3.5 h-3.5" />
                      <span>Tambah Akun Medsos</span>
                    </button>
                  </div>
                </form>

                {/* Daftar Akun Medsos KOL */}
                <div className="space-y-2.5">
                  {kolAccounts.length === 0 ? (
                    <div className="text-center py-8 border border-dashed border-zinc-200 rounded-xl text-xs text-zinc-500">
                      Belum ada akun media sosial KOL yang terdaftar.
                    </div>
                  ) : (
                    kolAccounts.map((kol) => (
                      <div
                        key={kol.id}
                        className="p-4 border border-zinc-200 rounded-xl flex items-center justify-between gap-4"
                      >
                        <div className="flex items-center gap-3 min-w-0">
                          <div className="w-9 h-9 rounded-lg bg-zinc-100 flex items-center justify-center text-zinc-700 shrink-0">
                            {kol.platform === 'Instagram' ? (
                              <Instagram className="w-4 h-4" />
                            ) : kol.platform === 'YouTube' ? (
                              <Youtube className="w-4 h-4" />
                            ) : (
                              <Globe className="w-4 h-4" />
                            )}
                          </div>
                          <div className="min-w-0">
                            <p className="text-sm font-bold text-zinc-900 truncate">
                              {kol.platform} • {kol.handle}
                            </p>
                            <p className="text-xs text-zinc-500 truncate">
                              Followers: {kol.followers}
                              {kol.url ? ` • ${kol.url}` : ''}
                            </p>
                          </div>
                        </div>

                        <button
                          onClick={() => handleDeleteKol(kol.id)}
                          className="p-1.5 text-zinc-400 hover:text-red-600 hover:bg-red-50 rounded-lg transition cursor-pointer shrink-0"
                          title="Hapus akun medsos"
                        >
                          <Trash2 className="w-4 h-4" />
                        </button>
                      </div>
                    ))
                  )}
                </div>
                  </>
                )}

                {abcKolSubTab === 'referral' && (
                  <div className="space-y-4 pt-1">
                    <div className="bg-zinc-50 border border-zinc-200 rounded-xl p-4 space-y-3">
                      <div>
                        <h3 className="text-sm font-extrabold text-zinc-900">
                          Undang Pengguna (Referral)
                        </h3>
                        <p className="text-xs text-zinc-500 mt-0.5">
                          Bagikan kode atau tautan referral Anda untuk mengundang pengguna baru bergabung.
                        </p>
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div className="bg-white border border-zinc-200 rounded-xl p-3 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <p className="text-[11px] font-bold text-zinc-500">Kode Referral Anda</p>
                            <p className="text-sm font-black text-zinc-900 tracking-wider truncate">
                              {referralCode}
                            </p>
                          </div>
                          <button
                            type="button"
                            onClick={() => handleCopyReferral(referralCode, 'Kode referral')}
                            className="px-3 py-1.5 bg-zinc-900 hover:bg-zinc-800 text-white text-xs font-bold rounded-lg flex items-center gap-1.5 transition cursor-pointer shrink-0"
                          >
                            <Copy className="w-3.5 h-3.5" />
                            <span>Salin</span>
                          </button>
                        </div>

                        <div className="bg-white border border-zinc-200 rounded-xl p-3 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <p className="text-[11px] font-bold text-zinc-500">Tautan Undangan</p>
                            <p className="text-xs font-bold text-zinc-800 truncate">{referralLink}</p>
                          </div>
                          <button
                            type="button"
                            onClick={() => handleCopyReferral(referralLink, 'Tautan referral')}
                            className="px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-lg flex items-center gap-1.5 transition cursor-pointer shrink-0"
                          >
                            <Copy className="w-3.5 h-3.5" />
                            <span>Salin Link</span>
                          </button>
                        </div>
                      </div>
                    </div>

                    <div className="border border-dashed border-zinc-200 rounded-xl p-6 text-center text-xs text-zinc-500">
                      Belum ada pengguna yang mendaftar menggunakan kode referral Anda.
                    </div>
                  </div>
                )}
              </div>
            )}

            {/* 6. IKON APLIKASI GENTS */}
            {activeMenu === 'ikon-aplikasi' && (
              <div className="bg-white border border-zinc-200 rounded-2xl p-5 md:p-6 shadow-xs space-y-5">
                <div>
                  <h2 className="text-base font-extrabold text-zinc-900">Ikon Aplikasi Gents</h2>
                  <p className="text-xs text-zinc-500 mt-1">
                    Pilih ikon aplikasi favorit Anda (otomatis berubah di HP Anda).
                  </p>
                </div>

                <div className="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                  {APP_ICON_OPTIONS.map((opt) => {
                    const isSelected = selectedAppIcon === opt.id;
                    return (
                      <button
                        key={opt.id}
                        type="button"
                        onClick={() => handleSelectAppIcon(opt.id, opt.label)}
                        className={`p-3 rounded-2xl border text-center transition flex flex-col items-center gap-2.5 cursor-pointer ${
                          isSelected
                            ? 'border-red-500 bg-red-50/50 ring-2 ring-red-500/20'
                            : 'border-zinc-200 bg-white hover:border-zinc-300 hover:bg-zinc-50'
                        }`}
                      >
                        <div
                          className={`w-14 h-14 rounded-2xl bg-gradient-to-br ${opt.bg} flex items-center justify-center shadow-sm font-black text-lg ${opt.accent}`}
                        >
                          G
                        </div>
                        <div className="flex items-center gap-1">
                          <span className="text-xs font-extrabold text-zinc-900">{opt.label}</span>
                          {isSelected && <CheckCircle2 className="w-3.5 h-3.5 text-red-600 shrink-0" />}
                        </div>
                      </button>
                    );
                  })}
                </div>
              </div>
            )}
          </div>
        </div>
      </div>
    </div>
  );
};
