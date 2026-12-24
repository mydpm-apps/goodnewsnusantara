// ============================================================
// GNN Local Cache Utility — IndexedDB + localStorage
// Berbasis cache perangkat lokal (bukan system cache / HTTP cache)
// Digunakan untuk: data artikel, feeds, videos, profil gentsight
// ============================================================

const IDB_NAME    = 'gnn-local-cache';
const IDB_VERSION = 3;
const STORE_NAME  = 'cache-entries';

// TTL default per tipe data
export const CACHE_TTL = {
  articles:  5 * 60 * 1000,         // 5 menit
  feeds:     3 * 60 * 1000,         // 3 menit
  videos:    10 * 60 * 1000,        // 10 menit
  topics:    15 * 60 * 1000,        // 15 menit
  gentsight: 2 * 60 * 1000,         // 2 menit
  gallery:   10 * 60 * 1000,        // 10 menit
  images:    24 * 60 * 60 * 1000,   // 24 jam
  default:   5 * 60 * 1000,
};

// ============================================================
// IndexedDB wrapper (async, non-blocking)
// ============================================================
let _db: IDBDatabase | null = null;

function openDB(): Promise<IDBDatabase> {
  if (_db) return Promise.resolve(_db);
  return new Promise((resolve, reject) => {
    const req = indexedDB.open(IDB_NAME, IDB_VERSION);
    req.onupgradeneeded = (e) => {
      const db = (e.target as IDBOpenDBRequest).result;
      if (db.objectStoreNames.contains(STORE_NAME)) {
        db.deleteObjectStore(STORE_NAME);
      }
      const store = db.createObjectStore(STORE_NAME, { keyPath: 'key' });
      store.createIndex('expiresAt', 'expiresAt', { unique: false });
    };
    req.onsuccess = (e) => {
      _db = (e.target as IDBOpenDBRequest).result;
      resolve(_db!);
    };
    req.onerror = () => reject(req.error);
  });
}

interface CacheEntry<T> {
  key: string;
  data: T;
  cachedAt: number;
  expiresAt: number;
}

// ============================================================
// SET — Simpan data ke IndexedDB lokal perangkat
// ============================================================
export async function idbSet<T>(key: string, data: T, ttl: number): Promise<void> {
  try {
    const db    = await openDB();
    const entry: CacheEntry<T> = {
      key,
      data,
      cachedAt:  Date.now(),
      expiresAt: Date.now() + ttl,
    };
    await new Promise<void>((resolve, reject) => {
      const tx   = db.transaction(STORE_NAME, 'readwrite');
      const req  = tx.objectStore(STORE_NAME).put(entry);
      req.onsuccess = () => resolve();
      req.onerror   = () => reject(req.error);
    });
  } catch (err) {
    console.warn('[GNN Cache] idbSet error:', err);
  }
}

// ============================================================
// GET — Ambil data dari cache lokal, cek TTL
// ============================================================
export async function idbGet<T>(key: string): Promise<T | null> {
  try {
    const db = await openDB();
    return new Promise((resolve) => {
      const tx  = db.transaction(STORE_NAME, 'readonly');
      const req = tx.objectStore(STORE_NAME).get(key);
      req.onsuccess = () => {
        const entry = req.result as CacheEntry<T> | undefined;
        if (!entry) return resolve(null);
        if (Date.now() > entry.expiresAt) return resolve(null); // Expired
        resolve(entry.data);
      };
      req.onerror = () => resolve(null);
    });
  } catch {
    return null;
  }
}

// ============================================================
// DELETE — Hapus satu entry
// ============================================================
export async function idbDelete(key: string): Promise<void> {
  try {
    const db = await openDB();
    await new Promise<void>((resolve) => {
      const tx = db.transaction(STORE_NAME, 'readwrite');
      tx.objectStore(STORE_NAME).delete(key);
      tx.oncomplete = () => resolve();
    });
  } catch {}
}

// ============================================================
// CLEAR — Bersihkan entry yang expired
// ============================================================
export async function idbClearExpired(): Promise<void> {
  try {
    const db  = await openDB();
    const now = Date.now();
    await new Promise<void>((resolve) => {
      const tx    = db.transaction(STORE_NAME, 'readwrite');
      const store = tx.objectStore(STORE_NAME);
      const idx   = store.index('expiresAt');
      const range = IDBKeyRange.upperBound(now);
      const req   = idx.openCursor(range);
      req.onsuccess = (e) => {
        const cursor = (e.target as IDBRequest<IDBCursorWithValue>).result;
        if (cursor) { cursor.delete(); cursor.continue(); }
        else resolve();
      };
      req.onerror = () => resolve();
    });
  } catch {}
}

// ============================================================
// FETCH WITH CACHE — Fetcher otomatis dengan fallback cache
// Priority: Cache → Network → stale cache (offline)
// ============================================================
export async function fetchWithCache<T>(
  url: string,
  ttl: number = CACHE_TTL.default,
  cacheKey?: string
): Promise<T | null> {
  const key = cacheKey || url;

  // 1. Coba dari IndexedDB lokal dulu (instant)
  const cached = await idbGet<T>(key);
  if (cached !== null) {
    // Background refresh jika hampir expired (80% TTL terlewati)
    const entry = await getRawEntry<T>(key);
    if (entry) {
      const elapsed = Date.now() - entry.cachedAt;
      if (elapsed > ttl * 0.8) {
        // Revalidate di background tanpa blocking UI
        refreshInBackground(url, key, ttl);
      }
    }
    return cached;
  }

  // 2. Fetch dari network
  try {
    const res  = await fetch(url);
    const data = await res.json() as T;
    await idbSet(key, data, ttl);
    return data;
  } catch (err) {
    // 3. Offline fallback: kembalikan data expired jika ada
    const stale = await getStaleEntry<T>(key);
    return stale;
  }
}

async function getRawEntry<T>(key: string): Promise<CacheEntry<T> | null> {
  try {
    const db = await openDB();
    return new Promise((resolve) => {
      const tx  = db.transaction(STORE_NAME, 'readonly');
      const req = tx.objectStore(STORE_NAME).get(key);
      req.onsuccess = () => resolve(req.result || null);
      req.onerror   = () => resolve(null);
    });
  } catch { return null; }
}

async function getStaleEntry<T>(key: string): Promise<T | null> {
  try {
    const db = await openDB();
    return new Promise((resolve) => {
      const tx  = db.transaction(STORE_NAME, 'readonly');
      const req = tx.objectStore(STORE_NAME).get(key);
      req.onsuccess = () => resolve(req.result?.data || null);
      req.onerror   = () => resolve(null);
    });
  } catch { return null; }
}

async function refreshInBackground(url: string, key: string, ttl: number) {
  try {
    const res  = await fetch(url);
    const data = await res.json();
    await idbSet(key, data, ttl);
  } catch {}
}

// ============================================================
// INVALIDATE — Hapus cache untuk key tertentu (setelah mutasi)
// ============================================================
export async function invalidateCache(keys: string[]): Promise<void> {
  await Promise.all(keys.map((k) => idbDelete(k)));
}

// ============================================================
// INIT — Jalankan pembersihan saat app start
// ============================================================
export function initCache(): void {
  // Bersihkan expired entries setiap 5 menit
  idbClearExpired();
  setInterval(idbClearExpired, 5 * 60 * 1000);
}
