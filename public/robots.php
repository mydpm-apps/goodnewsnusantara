<?php
header('Content-Type: text/plain; charset=UTF-8');
$host = strtolower($_SERVER['HTTP_HOST'] ?? 'gents.my.id');
$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$baseUrl = $scheme . '://' . $host;
$isGnnOnly = (strpos($host, 'goodnewsnusantara.my.id') !== false);
$siteLabel = $isGnnOnly ? 'Good News Nusantara | Jadi Tahu Indonesia' : 'gents. a social-news platform';
?>
# Robots.txt for <?= $siteLabel . "\n" ?>
# Domain: <?= $baseUrl . "/\n" ?>

User-agent: *
Allow: /
Allow: /gents
Allow: /news
Allow: /loker
Allow: /series/
Allow: /profil/
Allow: /penulis/
Allow: /u/
Allow: /icon/
Allow: /logo_gents/
Allow: /uploads/
Disallow: /studio/
Disallow: /api/

User-agent: Googlebot
Allow: /

User-agent: Googlebot-Image
Allow: /
Allow: /uploads/
Allow: /icon/
Allow: /logo_gents/

User-agent: Googlebot-News
Allow: /

User-agent: Bingbot
Allow: /

# XML Sitemaps (Host-Aware)
Sitemap: <?= $baseUrl ?>/sitemap.xml
