import fs from 'fs';

let code = fs.readFileSync('public/index.php', 'utf8');

// 1. Tambahkan router untuk /gents/circle dan sub-rute gents lainnya
const routerTarget = `if (preg_match('#^/(?:tulis|feeds/compose-article|buat-artikel)/?$#i', $reqUri)) {
    $_GET['view'] = 'article_compose';
} elseif (preg_match('#^/(?:feeds|gents)/compose/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds_compose';
} elseif (preg_match('#^/(?:feeds|gents)/?$#i', $reqUri)) {
    $_GET['view'] = 'feeds';`;

const routerReplace = `if (preg_match('#^/(?:feeds|gents)/circle(?:/([^/]+))?/?$#i', $reqUri, $circleMatch)) {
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
    $_GET['view'] = 'feeds';`;

if (!code.includes(routerTarget)) {
    console.error('routerTarget not found');
    process.exit(1);
}
code = code.replace(routerTarget, routerReplace);

// 2. Perbarui isGentsPage agar mencakup artikel /tulis dan notifikasi saat diakses dalam mode gents shell
// Kita juga mengecek bila URL path adalah /feeds, /gents, /tulis, atau /notifikasi
const isGentsTarget = `$isGentsPage = ($viewParam === 'feeds' || $viewParam === 'feeds_compose');`;
const isGentsReplace = `$isGentsPage = ($viewParam === 'feeds' || $viewParam === 'feeds_compose' || $viewParam === 'article_compose' || $viewParam === 'notifications');`;

if (!code.includes(isGentsTarget)) {
    console.error('isGentsTarget not found');
    process.exit(1);
}
code = code.replace(isGentsTarget, isGentsReplace);

fs.writeFileSync('public/index.php', code, 'utf8');
console.log('SUCCESS: Router and isGentsPage updated!');
