import type { Express, Request, Response } from 'express';
import fs from 'fs';
import path from 'path';

const DATA_DIR = process.cwd();
const FOLLOWS_DB = path.resolve(DATA_DIR, 'gnn_follows_db.json');
const NOTIFS_DB = path.resolve(DATA_DIR, 'gnn_notifications_db.json');
const CIRCLES_DB = path.resolve(DATA_DIR, 'gnn_circles_db.json');
const MESSAGES_DB = path.resolve(DATA_DIR, 'gnn_messages_db.json');
const VERIFICATIONS_DB = path.resolve(DATA_DIR, 'gnn_verifications_db.json');
const VISITS_DB = path.resolve(DATA_DIR, 'gnn_visits_db.json');
const SHARES_DB = path.resolve(DATA_DIR, 'gnn_shares_db.json');
const LOCATIONS_DB = path.resolve(DATA_DIR, 'gnn_locations_db.json');

interface FollowRecord {
  follower_id: string;
  following_id: string;
  created_at: string;
}

interface NotificationRecord {
  id: string;
  user_id: string;
  actor_id: string;
  actor_name?: string;
  actor_username?: string;
  actor_avatar?: string;
  type: string;
  target_id?: string | null;
  message: string;
  is_read: boolean;
  created_at: string;
}

interface CircleRecord {
  id: string;
  name: string;
  username: string;
  description: string;
  category: string;
  avatar?: string;
  cover?: string;
  owner_id: string;
  member_ids: string[];
  member_count: number;
  created_at: string;
}

interface MessageRecord {
  id: string;
  sender_id: string;
  receiver_id: string;
  message: string;
  media_url?: string;
  media_type?: 'text' | 'image' | 'audio' | 'location';
  is_read: boolean;
  archived_by?: string[];
  created_at: string;
}

interface VerificationRecord {
  id: string;
  user_id: string;
  username: string;
  name: string;
  email: string;
  badge_tier: string;
  reason?: string;
  status: 'pending' | 'approved' | 'rejected';
  notes?: string;
  reviewed_by?: string;
  reviewed_at?: string;
  created_at: string;
}

interface VisitRecord {
  id: string;
  ip_address: string;
  page_path: string;
  article_id?: string | null;
  feed_id?: string | null;
  title?: string | null;
  device: 'desktop' | 'tablet' | 'mobile';
  referrer?: string | null;
  created_at: string;
}

interface ShareRecord {
  id: string;
  content_type: 'gent' | 'article' | 'loker';
  content_id: string;
  user_id?: string | null;
  shared_to: string;
  created_at: string;
}

interface UserLocationRecord {
  user_id: string;
  name: string;
  username: string;
  avatar?: string;
  share_location: boolean;
  lat: number | null;
  lng: number | null;
  updated_at: string;
}

function readJson<T>(filePath: string, fallback: T): T {
  try {
    if (!fs.existsSync(filePath)) return fallback;
    const raw = fs.readFileSync(filePath, 'utf-8');
    if (!raw.trim()) return fallback;
    return JSON.parse(raw) as T;
  } catch {
    return fallback;
  }
}

function writeJson<T>(filePath: string, data: T): void {
  try {
    fs.writeFileSync(filePath, JSON.stringify(data, null, 2), 'utf-8');
  } catch (err) {
    console.error(`Failed writing ${path.basename(filePath)}:`, err);
  }
}

function haversineKm(lat1: number, lon1: number, lat2: number, lon2: number): number {
  const R = 6371;
  const dLat = ((lat2 - lat1) * Math.PI) / 180;
  const dLon = ((lon2 - lon1) * Math.PI) / 180;
  const a =
    Math.sin(dLat / 2) * Math.sin(dLat / 2) +
    Math.cos((lat1 * Math.PI) / 180) *
      Math.cos((lat2 * Math.PI) / 180) *
      Math.sin(dLon / 2) *
      Math.sin(dLon / 2);
  const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
  return R * c;
}

export interface CommunityHelpers {
  loadNewsAsync: () => Promise<any[]>;
  loadUsersAsync: () => Promise<any[]>;
  loadFeeds: () => any[];
}

export function registerCommunityRoutes(app: Express, helpers: CommunityHelpers): void {
  // 1. FOLLOW API (/api/follow)
  app.get('/api/follow', (req: Request, res: Response) => {
    const action = String(req.query.action || 'check');
    const userId = String(req.query.user_id || req.query.current_user_id || '');
    const targetUserId = String(req.query.target_user_id || '');
    const follows = readJson<FollowRecord[]>(FOLLOWS_DB, []);

    if (action === 'followers') {
      const followers = follows.filter((f) => f.following_id === userId);
      return res.json({ success: true, data: followers, count: followers.length });
    }

    if (action === 'following') {
      const following = follows.filter((f) => f.follower_id === userId);
      return res.json({ success: true, data: following, count: following.length });
    }

    const isFollowing = Boolean(
      userId && targetUserId && follows.some((f) => f.follower_id === userId && f.following_id === targetUserId)
    );
    const followersCount = follows.filter((f) => f.following_id === (targetUserId || userId)).length;
    const followingCount = follows.filter((f) => f.follower_id === (targetUserId || userId)).length;

    return res.json({
      success: true,
      is_following: isFollowing,
      followers_count: followersCount,
      following_count: followingCount,
    });
  });

  app.post('/api/follow', async (req: Request, res: Response) => {
    const userId = String(req.body?.user_id || req.body?.follower_id || '');
    const targetUserId = String(req.body?.target_user_id || req.body?.following_id || '');
    const actorName = String(req.body?.actor_name || 'Seseorang');
    const actorUsername = String(req.body?.actor_username || '');

    if (!userId) {
      return res.status(401).json({
        success: false,
        need_login: true,
        message: 'Silakan masuk ke akun Anda terlebih dahulu untuk mengikuti penulis.',
      });
    }
    if (!targetUserId || targetUserId === userId) {
      return res.status(400).json({ success: false, message: 'Target pengguna tidak valid.' });
    }

    const follows = readJson<FollowRecord[]>(FOLLOWS_DB, []);
    const idx = follows.findIndex((f) => f.follower_id === userId && f.following_id === targetUserId);
    let isFollowing = false;

    if (idx !== -1) {
      follows.splice(idx, 1);
      isFollowing = false;
    } else {
      follows.push({
        follower_id: userId,
        following_id: targetUserId,
        created_at: new Date().toISOString(),
      });
      isFollowing = true;

      const notifs = readJson<NotificationRecord[]>(NOTIFS_DB, []);
      notifs.unshift({
        id: `notif-${Date.now()}-${Math.floor(100 + Math.random() * 900)}`,
        user_id: targetUserId,
        actor_id: userId,
        actor_name: actorName,
        actor_username: actorUsername,
        type: 'follow',
        target_id: userId,
        message: `${actorName} mulai mengikuti Anda.`,
        is_read: false,
        created_at: new Date().toISOString(),
      });
      writeJson(NOTIFS_DB, notifs.slice(0, 500));
    }

    writeJson(FOLLOWS_DB, follows);
    const followersCount = follows.filter((f) => f.following_id === targetUserId).length;

    return res.json({
      success: true,
      is_following: isFollowing,
      followers_count: followersCount,
    });
  });

  // 2. CIRCLES API (/api/circles)
  app.get('/api/circles', (req: Request, res: Response) => {
    const action = String(req.query.action || 'list');
    const userId = String(req.query.user_id || '');
    const circles = readJson<CircleRecord[]>(CIRCLES_DB, [
      {
        id: 'circle-nusantara',
        name: 'Sahabat Good News Nusantara',
        username: 'sahabatgnn',
        description: 'Komunitas penulis dan pembaca kabar baik dari seluruh Indonesia.',
        category: 'Komunitas',
        owner_id: 'usr-1',
        member_ids: ['usr-1', 'usr-2', 'usr-3'],
        member_count: 3,
        created_at: new Date().toISOString(),
      },
    ]);

    if (action === 'detail') {
      const username = String(req.query.username || '').toLowerCase().trim();
      if (!username) {
        return res.status(400).json({ success: false, error: 'Username circle wajib diisi' });
      }
      const circle = circles.find((c) => c.username.toLowerCase() === username);
      if (!circle) {
        return res.status(404).json({ success: false, error: 'Circle tidak ditemukan' });
      }
      const isJoined = Boolean(userId && circle.member_ids.includes(userId));
      return res.json({
        success: true,
        circle,
        is_joined: isJoined,
        member_role: circle.owner_id === userId ? 'owner' : isJoined ? 'member' : '',
      });
    }

    const joined = userId ? circles.filter((c) => c.member_ids.includes(userId)) : [];
    const recommended = userId ? circles.filter((c) => !c.member_ids.includes(userId)) : circles;
    return res.json({ success: true, joined, recommended });
  });

  app.post('/api/circles', (req: Request, res: Response) => {
    const action = String(req.body?.action || req.query.action || 'create');
    const userId = String(req.body?.user_id || '');
    if (!userId) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan login terlebih dahulu.' });
    }

    const circles = readJson<CircleRecord[]>(CIRCLES_DB, []);

    if (action === 'toggle_join') {
      const circleId = String(req.body?.circle_id || '');
      const circle = circles.find((c) => c.id === circleId);
      if (!circle) {
        return res.status(404).json({ success: false, message: 'Circle tidak ditemukan.' });
      }
      const idx = circle.member_ids.indexOf(userId);
      let isJoined = false;
      if (idx === -1) {
        circle.member_ids.push(userId);
        isJoined = true;
      } else {
        circle.member_ids.splice(idx, 1);
        isJoined = false;
      }
      circle.member_count = circle.member_ids.length;
      writeJson(CIRCLES_DB, circles);
      return res.json({ success: true, is_joined: isJoined, member_count: circle.member_count });
    }

    const name = String(req.body?.name || '').trim();
    const username = String(req.body?.username || name)
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '');
    if (!name || !username) {
      return res.status(400).json({ success: false, message: 'Nama dan username circle wajib diisi.' });
    }
    if (circles.some((c) => c.username.toLowerCase() === username)) {
      return res.status(400).json({ success: false, message: 'Username circle sudah digunakan.' });
    }

    const newCircle: CircleRecord = {
      id: `circle-${Date.now()}`,
      name,
      username,
      description: String(req.body?.description || ''),
      category: String(req.body?.category || 'Umum'),
      avatar: req.body?.avatar,
      cover: req.body?.cover,
      owner_id: userId,
      member_ids: [userId],
      member_count: 1,
      created_at: new Date().toISOString(),
    };
    circles.unshift(newCircle);
    writeJson(CIRCLES_DB, circles);
    return res.status(201).json({ success: true, circle: newCircle });
  });

  // 3. DIRECT MESSAGES API (/api/messages)
  app.get('/api/messages', async (req: Request, res: Response) => {
    const action = String(req.query.action || 'conversations');
    const userId = String(req.query.user_id || '');
    if (!userId) {
      return res.status(401).json({
        success: false,
        need_login: true,
        message: 'Silakan login terlebih dahulu untuk mengakses pesan.',
      });
    }

    const messages = readJson<MessageRecord[]>(MESSAGES_DB, []);

    if (action === 'unread_count') {
      const unreadCount = messages.filter((m) => m.receiver_id === userId && !m.is_read).length;
      return res.json({ success: true, unread_count: unreadCount });
    }

    if (action === 'thread') {
      const partnerId = String(req.query.partner_id || '');
      const thread = messages
        .filter(
          (m) =>
            (m.sender_id === userId && m.receiver_id === partnerId) ||
            (m.sender_id === partnerId && m.receiver_id === userId)
        )
        .sort((a, b) => new Date(a.created_at).getTime() - new Date(b.created_at).getTime());

      let changed = false;
      for (const m of messages) {
        if (m.sender_id === partnerId && m.receiver_id === userId && !m.is_read) {
          m.is_read = true;
          changed = true;
        }
      }
      if (changed) writeJson(MESSAGES_DB, messages);

      return res.json({ success: true, data: thread });
    }

    const users = await helpers.loadUsersAsync();
    const filter = String(req.query.filter || 'all');
    const threadMap = new Map<string, any>();

    for (const m of messages) {
      if (m.sender_id !== userId && m.receiver_id !== userId) continue;
      const partnerId = m.sender_id === userId ? m.receiver_id : m.sender_id;
      const isArchived = Boolean(m.archived_by?.includes(userId));
      if (filter === 'archived' && !isArchived) continue;
      if (filter !== 'archived' && isArchived) continue;

      const existing = threadMap.get(partnerId);
      const partner = users.find((u) => u.id === partnerId || u.username === partnerId) || {
        id: partnerId,
        name: partnerId,
        username: partnerId,
      };

      const isUnread = m.receiver_id === userId && !m.is_read;
      if (!existing) {
        threadMap.set(partnerId, {
          user: partner,
          last_message_id: m.id,
          last_message: m.message,
          last_sent_by_me: m.sender_id === userId,
          last_is_read: m.is_read ? 1 : 0,
          last_message_time: m.created_at,
          unread_count: isUnread ? 1 : 0,
        });
      } else {
        if (isUnread) existing.unread_count += 1;
        if (new Date(m.created_at).getTime() > new Date(existing.last_message_time).getTime()) {
          existing.last_message_id = m.id;
          existing.last_message = m.message;
          existing.last_sent_by_me = m.sender_id === userId;
          existing.last_is_read = m.is_read ? 1 : 0;
          existing.last_message_time = m.created_at;
        }
      }
    }

    let list = Array.from(threadMap.values()).sort(
      (a, b) => new Date(b.last_message_time).getTime() - new Date(a.last_message_time).getTime()
    );
    if (filter === 'unread') {
      list = list.filter((t) => t.unread_count > 0);
    }

    return res.json({ success: true, data: list });
  });

  app.post('/api/messages', (req: Request, res: Response) => {
    const action = String(req.query.action || req.body?.action || 'send');
    const userId = String(req.body?.user_id || req.body?.sender_id || '');
    if (!userId) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan login terlebih dahulu.' });
    }

    const messages = readJson<MessageRecord[]>(MESSAGES_DB, []);

    if (action === 'toggle_archive') {
      const partnerId = String(req.body?.partner_id || '');
      const archive = Boolean(req.body?.archive ?? true);
      for (const m of messages) {
        if (
          (m.sender_id === userId && m.receiver_id === partnerId) ||
          (m.sender_id === partnerId && m.receiver_id === userId)
        ) {
          m.archived_by = m.archived_by || [];
          const idx = m.archived_by.indexOf(userId);
          if (archive && idx === -1) m.archived_by.push(userId);
          if (!archive && idx !== -1) m.archived_by.splice(idx, 1);
        }
      }
      writeJson(MESSAGES_DB, messages);
      return res.json({ success: true, is_archived: archive });
    }

    const receiverId = String(req.body?.receiver_id || '');
    const message = String(req.body?.message || '').trim();
    const mediaUrl = req.body?.media_url ? String(req.body.media_url) : undefined;
    if (!receiverId || (!message && !mediaUrl)) {
      return res.status(400).json({ success: false, message: 'Penerima dan isi pesan wajib diisi.' });
    }

    const newMsg: MessageRecord = {
      id: `msg-${Date.now()}-${Math.floor(100 + Math.random() * 900)}`,
      sender_id: userId,
      receiver_id: receiverId,
      message,
      media_url: mediaUrl,
      media_type: req.body?.media_type || (mediaUrl ? 'image' : 'text'),
      is_read: false,
      created_at: new Date().toISOString(),
    };
    messages.push(newMsg);
    writeJson(MESSAGES_DB, messages);

    return res.status(201).json({ success: true, data: newMsg });
  });

  // 4. NOTIFICATIONS API (/api/notifications)
  app.get('/api/notifications', (req: Request, res: Response) => {
    const userId = String(req.query.user_id || '');
    if (!userId) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan login terlebih dahulu.' });
    }
    const notifs = readJson<NotificationRecord[]>(NOTIFS_DB, []).filter((n) => n.user_id === userId);
    const unreadCount = notifs.filter((n) => !n.is_read).length;
    return res.json({ success: true, unread_count: unreadCount, data: notifs.slice(0, 50) });
  });

  app.post('/api/notifications', (req: Request, res: Response) => {
    const action = String(req.query.action || req.body?.action || 'mark_read');
    const userId = String(req.body?.user_id || '');
    if (!userId) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan login terlebih dahulu.' });
    }
    if (action === 'mark_read') {
      const notifs = readJson<NotificationRecord[]>(NOTIFS_DB, []);
      for (const n of notifs) {
        if (n.user_id === userId) n.is_read = true;
      }
      writeJson(NOTIFS_DB, notifs);
      return res.json({ success: true, message: 'Semua notifikasi ditandai telah dibaca.' });
    }
    return res.status(400).json({ success: false, message: 'Aksi tidak dikenali.' });
  });

  // 5. VERIFICATIONS API (/api/verifications)
  app.get('/api/verifications', async (req: Request, res: Response) => {
    const action = String(req.query.action || 'status');
    const records = readJson<VerificationRecord[]>(VERIFICATIONS_DB, []);

    if (action === 'list_all') {
      return res.json({ success: true, data: records });
    }

    const userId = String(req.query.user_id || '');
    const email = String(req.query.email || '');
    const name = String(req.query.name || '');
    if (!userId) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan masuk ke akun Anda.' });
    }

    const articles = await helpers.loadNewsAsync();
    const totalViews = articles
      .filter(
        (a) =>
          (email && a.authorEmail?.toLowerCase() === email.toLowerCase()) ||
          (name && a.author?.toLowerCase() === name.toLowerCase())
      )
      .reduce((sum, a) => sum + Number(a.views || 0), 0);

    const existingReq = records.find((r) => r.user_id === userId) || null;
    return res.json({
      success: true,
      user_id: userId,
      total_views: totalViews,
      can_apply: totalViews >= 10000,
      views_needed: Math.max(0, 10000 - totalViews),
      existing_request: existingReq,
    });
  });

  app.post('/api/verifications', (req: Request, res: Response) => {
    const action = String(req.body?.action || 'apply');
    const records = readJson<VerificationRecord[]>(VERIFICATIONS_DB, []);

    if (action === 'review') {
      const requestId = String(req.body?.request_id || '');
      const status = String(req.body?.status || 'approved') as 'approved' | 'rejected';
      const target = records.find((r) => r.id === requestId);
      if (!target) {
        return res.status(404).json({ success: false, message: 'Pengajuan tidak ditemukan.' });
      }
      target.status = status;
      target.notes = String(req.body?.notes || '');
      target.reviewed_by = String(req.body?.reviewed_by || 'Admin');
      target.reviewed_at = new Date().toISOString();
      writeJson(VERIFICATIONS_DB, records);
      return res.json({ success: true, data: target });
    }

    const { user_id, username, name, email, badge_tier, reason } = req.body || {};
    if (!user_id) {
      return res.status(401).json({ success: false, need_login: true, message: 'Silakan masuk ke akun Anda.' });
    }

    const newReq: VerificationRecord = {
      id: `ver-${Date.now()}`,
      user_id: String(user_id),
      username: String(username || ''),
      name: String(name || ''),
      email: String(email || ''),
      badge_tier: String(badge_tier || 'blue'),
      reason: String(reason || ''),
      status: 'pending',
      created_at: new Date().toISOString(),
    };
    records.unshift(newReq);
    writeJson(VERIFICATIONS_DB, records);
    return res.status(201).json({ success: true, data: newReq });
  });

  // 6. NEARBY API (/api/nearby)
  app.get('/api/nearby', (req: Request, res: Response) => {
    const userId = String(req.query.user_id || '');
    if (!userId) {
      return res.status(401).json({ ok: false, message: 'Silakan login terlebih dahulu.' });
    }
    const radius = Math.max(1, Math.min(200, Number(req.query.radius || 25)));
    const locations = readJson<UserLocationRecord[]>(LOCATIONS_DB, []);
    const me = locations.find((l) => l.user_id === userId);

    if (!me || !me.share_location || me.lat === null || me.lng === null) {
      return res.json({ ok: true, enabled: false, users: [] });
    }

    const nearby = locations
      .filter((l) => l.user_id !== userId && l.share_location && l.lat !== null && l.lng !== null)
      .map((l) => {
        const dist = haversineKm(me.lat!, me.lng!, l.lat!, l.lng!);
        return {
          id: l.user_id,
          name: l.name,
          username: l.username,
          avatar: l.avatar || '',
          distance_km: Math.round(dist * 10) / 10,
          distance_label: dist < 1 ? '< 1 km' : `${dist.toFixed(1)} km`,
        };
      })
      .filter((u) => u.distance_km <= radius)
      .sort((a, b) => a.distance_km - b.distance_km)
      .slice(0, 40);

    return res.json({ ok: true, enabled: true, radius, users: nearby });
  });

  app.post('/api/nearby', (req: Request, res: Response) => {
    const userId = String(req.body?.user_id || '');
    if (!userId) {
      return res.status(401).json({ ok: false, message: 'Silakan login terlebih dahulu.' });
    }
    const enabled = Boolean(req.body?.enabled);
    const lat = req.body?.lat !== undefined ? Number(req.body.lat) : null;
    const lng = req.body?.lng !== undefined ? Number(req.body.lng) : null;

    if (enabled && (lat === null || lng === null || !Number.isFinite(lat) || !Number.isFinite(lng))) {
      return res.status(400).json({ ok: false, message: 'Koordinat lokasi tidak valid.' });
    }

    const locations = readJson<UserLocationRecord[]>(LOCATIONS_DB, []);
    const idx = locations.findIndex((l) => l.user_id === userId);
    const entry: UserLocationRecord = {
      user_id: userId,
      name: String(req.body?.name || 'Pengguna GNN'),
      username: String(req.body?.username || userId),
      avatar: req.body?.avatar,
      share_location: enabled,
      lat: enabled ? lat : null,
      lng: enabled ? lng : null,
      updated_at: new Date().toISOString(),
    };
    if (idx !== -1) locations[idx] = entry;
    else locations.push(entry);

    writeJson(LOCATIONS_DB, locations);
    return res.json({ ok: true, enabled });
  });

  // 7. ANALYTICS TRACK API (/api/track)
  app.get('/api/track', (_req: Request, res: Response) => {
    const visits = readJson<VisitRecord[]>(VISITS_DB, []);
    return res.json({ success: true, total: visits.length, recent: visits.slice(0, 50) });
  });

  app.post('/api/track', (req: Request, res: Response) => {
    const ua = String(req.headers['user-agent'] || '').slice(0, 255);
    if (/(bot|crawl|spider|slurp|googlebot|bingbot|yahoo)/i.test(ua)) {
      return res.json({ status: 'bot_ignored' });
    }

    const forwarded = req.headers['x-forwarded-for'];
    const ip =
      typeof forwarded === 'string'
        ? forwarded.split(',')[0].trim()
        : req.socket.remoteAddress || '127.0.0.1';

    let device: 'desktop' | 'tablet' | 'mobile' = 'desktop';
    if (/(tablet|ipad|playbook|silk)|(android(?!.*mobi))/i.test(ua)) {
      device = 'tablet';
    } else if (/(mobile|iphone|ipod|blackberry|opera mini|iemobile)/i.test(ua)) {
      device = 'mobile';
    }

    const visits = readJson<VisitRecord[]>(VISITS_DB, []);
    visits.unshift({
      id: `v-${Date.now()}`,
      ip_address: ip,
      page_path: String(req.body?.url || '/').slice(0, 255),
      article_id: req.body?.article_id ? String(req.body.article_id) : null,
      feed_id: req.body?.feed_id ? String(req.body.feed_id) : null,
      title: req.body?.title ? String(req.body.title).slice(0, 255) : null,
      device,
      referrer: req.body?.referrer ? String(req.body.referrer).slice(0, 255) : null,
      created_at: new Date().toISOString(),
    });
    writeJson(VISITS_DB, visits.slice(0, 2000));
    return res.json({ status: 'ok' });
  });

  // 8. LINK PREVIEW API (/api/link-preview)
  app.get('/api/link-preview', async (req: Request, res: Response) => {
    const rawUrl = String(req.query.url || '').trim();
    if (!rawUrl) return res.json({ ok: false });

    try {
      const parsed = new URL(rawUrl);
      const host = parsed.hostname.replace(/^www\./, '').toLowerCase();
      const segments = parsed.pathname.replace(/^\/+|\/+$/g, '').split('/').filter(Boolean);

      if (host.includes('goodnewsnusantara') || host.includes('gnn.web.id') || host.includes('gents.my.id')) {
        if (segments[0] === 'feeds' && segments[1]) {
          const feed = helpers.loadFeeds().find((f) => f.id === segments[1]);
          if (feed) {
            return res.json({
              ok: true,
              badge: `gents • ${feed.topic_name || 'Postingan'}`,
              title: `${feed.author || 'Pengguna'} (@${feed.author_username || 'gnn'})`,
              description: String(feed.content || feed.article_title || '').slice(0, 140),
              image: feed.media?.[0] || feed.article_image || '',
              cta: 'Buka Gent →',
            });
          }
        }
        if (segments.length >= 2) {
          const targetSlug = segments[1].toLowerCase();
          const articles = await helpers.loadNewsAsync();
          const art = articles.find(
            (a) =>
              a.id.toLowerCase() === targetSlug ||
              String(a.title || '')
                .toLowerCase()
                .replace(/[^a-z0-9]+/g, '-')
                .replace(/^-|-$/g, '') === targetSlug
          );
          if (art) {
            return res.json({
              ok: true,
              badge: `gents • ${String(art.category || 'Artikel').toUpperCase()}`,
              title: art.title,
              description: `${art.subCategory || art.category} • ${art.author || ''}`,
              image: art.image || '',
              cta: 'Baca Artikel →',
            });
          }
        }
      }

      const resp = await fetch(rawUrl, {
        signal: AbortSignal.timeout(3000),
        headers: { 'User-Agent': 'Mozilla/5.0 (compatible; GNNPreview/1.0)' },
      });
      const html = resp.ok ? await resp.text() : '';
      const ogTitle = html.match(/<meta[^>]+property=["']og:title["'][^>]+content=["']([^"']+)["']/i)?.[1];
      const docTitle = html.match(/<title[^>]*>([^<]+)<\/title>/i)?.[1];
      const ogDesc = html.match(/<meta[^>]+property=["']og:description["'][^>]+content=["']([^"']+)["']/i)?.[1];
      const ogImg = html.match(/<meta[^>]+property=["']og:image["'][^>]+content=["']([^"']+)["']/i)?.[1];

      return res.json({
        ok: true,
        badge: host,
        title: (ogTitle || docTitle || host).trim().slice(0, 100),
        description: (ogDesc || rawUrl).trim().slice(0, 140),
        image: ogImg || '',
        cta: 'Buka Tautan →',
      });
    } catch {
      return res.json({ ok: false });
    }
  });

  // 9. SHARE COUNTER API (/api/share)
  app.post('/api/share', (req: Request, res: Response) => {
    const contentType = String(req.body?.content_type || 'gent').toLowerCase() as 'gent' | 'article' | 'loker';
    const contentId = String(req.body?.content_id || '').trim();
    const sharedTo = String(req.body?.shared_to || 'clipboard');

    if (!['gent', 'article', 'loker'].includes(contentType) || !contentId) {
      return res.status(400).json({ success: false, message: 'Parameter content_type dan content_id wajib diisi.' });
    }

    const shares = readJson<ShareRecord[]>(SHARES_DB, []);
    shares.push({
      id: `sh-${Date.now()}`,
      content_type: contentType,
      content_id: contentId,
      user_id: req.body?.user_id || null,
      shared_to: sharedTo,
      created_at: new Date().toISOString(),
    });
    writeJson(SHARES_DB, shares);

    const shareCount = shares.filter((s) => s.content_type === contentType && s.content_id === contentId).length;
    return res.json({
      success: true,
      content_type: contentType,
      content_id: contentId,
      share_count: shareCount,
      message: 'Berhasil membagikan konten.',
    });
  });

  // 10. COVER IMAGE API (/api/cover)
  app.get('/api/cover', async (req: Request, res: Response) => {
    const articleId = String(req.query.id || req.query.article || '').trim();
    const fallbackPath = path.resolve(DATA_DIR, 'public', 'iconlogo.jpg');
    const sendFallback = () => {
      if (fs.existsSync(fallbackPath)) return res.sendFile(fallbackPath);
      return res.status(404).end();
    };

    if (!articleId) return sendFallback();

    try {
      const articles = await helpers.loadNewsAsync();
      const art = articles.find(
        (a) =>
          a.id === articleId ||
          String(a.title || '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-|-$/g, '') === articleId.toLowerCase()
      );
      if (!art?.image) return sendFallback();

      const img = String(art.image).trim();
      const match = img.match(/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/i);
      if (match) {
        const mime = match[1].toLowerCase() === 'jpg' ? 'image/jpeg' : `image/${match[1].toLowerCase()}`;
        const buf = Buffer.from(match[2], 'base64');
        res.setHeader('Content-Type', mime);
        res.setHeader('Cache-Control', 'public, max-age=604800');
        return res.send(buf);
      }

      if (/^https?:\/\//i.test(img)) {
        return res.redirect(302, img);
      }

      const localPath = path.resolve(DATA_DIR, 'public', img.replace(/^\/+/, ''));
      if (fs.existsSync(localPath)) {
        return res.sendFile(localPath);
      }
      return sendFallback();
    } catch {
      return sendFallback();
    }
  });
}
