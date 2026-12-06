import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// 1. Ubah router
const routerTarget = `if (preg_match('#^/(?:feeds|gents)/circle(?:/([^/]+))?/?$#i', $reqUri, $circleMatch)) {
    $_GET['view'] = 'feeds';
    $_GET['filter'] = 'circle';
    if (!empty($circleMatch[1])) {
        $_GET['circle'] = $circleMatch[1];
    }
} elseif (preg_match('#^/(?:tulis|feeds/compose-article|buat-artikel)/?$#i', $reqUri)) {
    $_GET['view'] = 'article_compose';
} elseif (preg_match('#^/(?:feeds|gents)/compose/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds_compose';
} elseif (preg_match('#^/(?:feeds|gents)/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
} elseif (preg_match('#^/(?:loker|karir|lowongan)/?$#i', $reqUri)) {
    $_GET['view'] = 'loker';
} elseif (preg_match('#^/(?:gentsight|kol|kol-management)/?$#i', $reqUri)) {
    $_GET['view'] = 'gentsight';
} elseif (preg_match('#^/news/?$#i', $reqUri)) {
    $_GET['view'] = 'news';
} elseif (preg_match('#^/(?:notifikasi|notifications)/?$#i', $reqUri)) {
    $_GET['view'] = 'notifications';
} elseif (preg_match('#^/(?:pesan|messages|chat)/?$#i', $reqUri)) {`;

const routerReplace = `if (preg_match('#^/(?:feeds|gents)/circle(?:/([^/]+))?/?$#i', $reqUri, $circleMatch)) {
    $_GET['view'] = 'feeds';
    $_GET['sub'] = 'circle';
    $_GET['filter'] = 'circle';
    if (!empty($circleMatch[1])) {
        $_GET['circle'] = $circleMatch[1];
    }
} elseif (preg_match('#^/(?:tulis|feeds/compose-article|buat-artikel)/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
    $_GET['sub'] = 'article_compose';
} elseif (preg_match('#^/(?:feeds|gents)/compose/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
    $_GET['sub'] = 'feeds_compose';
} elseif (preg_match('#^/(?:feeds|gents)/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
} elseif (preg_match('#^/(?:loker|karir|lowongan)/?$#i', $reqUri)) {
    $_GET['view'] = 'loker';
} elseif (preg_match('#^/(?:gentsight|kol|kol-management)/?$#i', $reqUri)) {
    $_GET['view'] = 'gentsight';
} elseif (preg_match('#^/news/?$#i', $reqUri)) {
    $_GET['view'] = 'news';
} elseif (preg_match('#^/(?:notifikasi|notifications)/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';
    $_GET['sub'] = 'notifications';
} elseif (preg_match('#^/(?:pesan|messages|chat)/?$#i', $reqUri)) {`;

if (!code.includes(routerTarget)) {
    console.error('routerTarget not found');
    process.exit(1);
}
code = code.replace(routerTarget, routerReplace);

// 2. Di dalam blok feeds, tangkap $feedSubView
const subViewTarget = `// Filter tab feeds: untuk_anda, terbaru, populer
        $feedFilter = strtolower(trim($_GET['filter'] ?? 'untuk_anda'));
        $feedTopicFilter = trim($_GET['topic'] ?? '');
        $feedCircleFilter = trim($_GET['circle'] ?? '');`;

const subViewReplace = `// Sub-view di dalam shell 3 kolom: timeline (default), feeds_compose, article_compose, notifications, circle
        $feedSubView = trim($_GET['sub'] ?? 'timeline');
        // Filter tab feeds: untuk_anda, terbaru, populer
        $feedFilter = strtolower(trim($_GET['filter'] ?? 'untuk_anda'));
        $feedTopicFilter = trim($_GET['topic'] ?? '');
        $feedCircleFilter = trim($_GET['circle'] ?? '');`;

if (!code.includes(subViewTarget)) {
    console.error('subViewTarget not found');
    process.exit(1);
}
code = code.replace(subViewTarget, subViewReplace);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: router & subview parameters updated!');
