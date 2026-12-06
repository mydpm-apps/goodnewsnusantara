<?php
/**
 * Render Verified Badge SVG Helper
 * 8-pointed star burst with clean white checkmark
 * Persis seperti ikon lencana resmi (Twitter/X verified 8-star scalloped badge)
 *
 * Tiers (Terendah ke Tertinggi):
 * - clear       : Transparan/outline — min 10.000 tayangan
 * - emerald     : Hijau zamrud (#10B981) — min 25.000 tayangan
 * - silver      : Perak metalik (#94A3B8) — min 50.000 tayangan
 * - gold        : Emas (#F59E0B) — min 100.000 tayangan
 * - amethyst    : Ungu (#8B5CF6) — min 250.000 tayangan
 * - blue / premium_blue   : Biru safir (#1D9BF0) — min 500.000 tayangan
 * - red / platinum_red    : Merah Crimson (#E11D48) — min 1.000.000 tayangan
 */
function renderVerifiedBadge($tier = '', $size = 'w-4 h-4', $extraClass = '') {
    $tier = strtolower(trim($tier ?: ''));
    if (empty($tier) || $tier === 'none') {
        return '';
    }

    $colorHex = '#94A3B8'; // default silver
    $title    = 'Terverifikasi';

    switch ($tier) {
        case 'clear':
        case 'starter':
            $colorHex = '#D4D4D8';
            $title    = 'Terverifikasi Clear/Starter (Min. 10.000 Tayangan)';
            break;
        case 'emerald':
        case 'green':
            $colorHex = '#10B981';
            $title    = 'Terverifikasi Emerald (Min. 25.000 Tayangan)';
            break;
        case 'silver':
            $colorHex = '#94A3B8';
            $title    = 'Terverifikasi Silver (Min. 50.000 Tayangan)';
            break;
        case 'gold':
            $colorHex = '#F59E0B';
            $title    = 'Terverifikasi Gold (Min. 100.000 Tayangan)';
            break;
        case 'amethyst':
        case 'violet':
            $colorHex = '#8B5CF6';
            $title    = 'Terverifikasi Amethyst (Min. 250.000 Tayangan)';
            break;
        case 'blue':
        case 'premium_blue':
        case 'sapphire':
            $colorHex = '#1D9BF0';
            $title    = 'Terverifikasi Sapphire Blue (Min. 500.000 Tayangan)';
            break;
        case 'red':
        case 'platinum_red':
        case 'crimson':
            $colorHex = '#E11D48';
            $title    = 'Terverifikasi Crimson/Platinum (Min. 1.000.000 Tayangan)';
            break;
    }

    // 8-star scalloped badge persis icon Twitter/X verified
    return '<span class="inline-flex items-center shrink-0 ' . htmlspecialchars($extraClass) . '" title="' . htmlspecialchars($title) . '">
        <svg class="' . htmlspecialchars($size) . ' shrink-0" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path fill-rule="evenodd" clip-rule="evenodd" d="M8.641 2.383a2 2 0 0 1 2.718 0l1.22 1.13c.36.333.834.52 1.325.52h1.66a2 2 0 0 1 2 2v1.66c0 .491.187.965.52 1.325l1.13 1.22a2 2 0 0 1 0 2.718l-1.13 1.22c-.333.36-.52.834-.52 1.325v1.66a2 2 0 0 1-2 2h-1.66c-.491 0-.965.187-1.325.52l-1.22 1.13a2 2 0 0 1-2.718 0l-1.22-1.13a1.996 1.996 0 0 0-1.325-.52h-1.66a2 2 0 0 1-2-2v-1.66c0-.491-.187-.965-.52-1.325l-1.13-1.22a2 2 0 0 1 0-2.718l1.13-1.22c.333-.36.52-.834.52-1.325v-1.66a2 2 0 0 1 2-2h1.66c.491 0 .965-.187 1.325-.52l1.22-1.13z" fill="' . $colorHex . '"/>
            <path d="M10.2 15.6l-3.2-3.2a1 1 0 0 1 1.414-1.414l1.786 1.786 4.786-4.786a1 1 0 0 1 1.414 1.414l-5.5 5.5a1 1 0 0 1-1.414 0z" fill="#FFFFFF"/>
        </svg>
    </span>';
}

/**
 * Render Insight Pill with bling sparkle effect based on verification tier.
 *
 * @param int    $totalViews   Total view count (integer)
 * @param string $tier         Verification tier string from DB
 * @param string $displayText  Formatted display text, e.g. "9.6rb"
 * @return string              HTML <span> pill
 */
function renderInsightPill($totalViews = 0, $tier = 'none', $displayText = '') {
    $tier = strtolower(trim($tier ?: 'none'));
    if (empty($displayText)) {
        $displayText = number_format((int)$totalViews);
    }

    // ── Tier config: [bgGradient, border, textColor, starColor, crown, animClass]
    $tiers = [
        'clear'       => ['bg: linear-gradient(135deg,rgba(255,255,255,0.15),rgba(212,212,216,0.2))', 'rgba(212,212,216,0.7)', '#a1a1aa', '#d4d4d8', false, 'gnn-pill-clear'],
        'starter'     => ['bg: linear-gradient(135deg,rgba(255,255,255,0.15),rgba(212,212,216,0.2))', 'rgba(212,212,216,0.7)', '#a1a1aa', '#d4d4d8', false, 'gnn-pill-clear'],
        'emerald'     => ['linear-gradient(135deg,#064e3b,#10b981,#059669)',                           '#10B981',                '#fff',    '#6ee7b7', false, 'gnn-pill-emerald'],
        'green'       => ['linear-gradient(135deg,#064e3b,#10b981,#059669)',                           '#10B981',                '#fff',    '#6ee7b7', false, 'gnn-pill-emerald'],
        'silver'      => ['linear-gradient(135deg,#64748b,#cbd5e1,#94a3b8,#e2e8f0)',                   '#94A3B8',                '#1e293b', '#e2e8f0', false, 'gnn-pill-silver'],
        'gold'        => ['linear-gradient(135deg,#78350f,#f59e0b,#fbbf24,#fef3c7)',                   '#F59E0B',                '#78350f', '#fde68a', true,  'gnn-pill-gold'],
        'amethyst'    => ['linear-gradient(135deg,#4c1d95,#8b5cf6,#a78bfa,#ddd6fe)',                   '#8B5CF6',                '#fff',    '#c4b5fd', true,  'gnn-pill-amethyst'],
        'violet'      => ['linear-gradient(135deg,#4c1d95,#8b5cf6,#a78bfa,#ddd6fe)',                   '#8B5CF6',                '#fff',    '#c4b5fd', true,  'gnn-pill-amethyst'],
        'blue'        => ['linear-gradient(135deg,#0c4a6e,#1d9bf0,#38bdf8,#bae6fd)',                   '#1D9BF0',                '#fff',    '#7dd3fc', true,  'gnn-pill-blue'],
        'premium_blue'=> ['linear-gradient(135deg,#0c4a6e,#1d9bf0,#38bdf8,#bae6fd)',                   '#1D9BF0',                '#fff',    '#7dd3fc', true,  'gnn-pill-blue'],
        'sapphire'    => ['linear-gradient(135deg,#0c4a6e,#1d9bf0,#38bdf8,#bae6fd)',                   '#1D9BF0',                '#fff',    '#7dd3fc', true,  'gnn-pill-blue'],
        'red'         => ['linear-gradient(135deg,#4c0519,#e11d48,#f43f5e,#fecdd3)',                   '#E11D48',                '#fff',    '#fda4af', true,  'gnn-pill-red'],
        'platinum_red'=> ['linear-gradient(135deg,#4c0519,#e11d48,#f43f5e,#fecdd3)',                   '#E11D48',                '#fff',    '#fda4af', true,  'gnn-pill-red'],
        'crimson'     => ['linear-gradient(135deg,#4c0519,#e11d48,#f43f5e,#fecdd3)',                   '#E11D48',                '#fff',    '#fda4af', true,  'gnn-pill-red'],
    ];

    // No tier / none → plain pill (original style)
    if (!isset($tiers[$tier])) {
        return '<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-black border border-zinc-900 dark:border-zinc-100 text-zinc-900 dark:text-zinc-100 bg-transparent tracking-tight" title="Total Insight Akun (Seluruh Tayangan Karya Penulis)">'
            . htmlspecialchars($displayText)
            . '</span>';
    }

    [$bgGrad, $borderColor, $textColor, $starColor, $hasCrown, $animClass] = $tiers[$tier];

    $crown = $hasCrown
        ? '<span class="gnn-crown" aria-hidden="true">👑</span>'
        : '';

    // 4 sparkle stars at corners (positioned absolutely)
    $stars = '<span class="gnn-star gnn-s1" style="color:' . $starColor . ';" aria-hidden="true">✦</span>'
           . '<span class="gnn-star gnn-s2" style="color:' . $starColor . ';" aria-hidden="true">✦</span>'
           . '<span class="gnn-star gnn-s3" style="color:' . $starColor . ';" aria-hidden="true">✦</span>'
           . '<span class="gnn-star gnn-s4" style="color:' . $starColor . ';" aria-hidden="true">✦</span>';

    $style = 'background:' . $bgGrad . ';'
           . 'border-color:' . $borderColor . ';'
           . 'color:' . $textColor . ';';

    return '<span class="gnn-pill ' . $animClass . '" style="' . $style . '" title="Total Insight Akun (Seluruh Tayangan Karya Penulis)">'
        . $stars
        . $crown
        . '<span class="gnn-pill-text">' . htmlspecialchars($displayText) . '</span>'
        . '</span>';
}
if (!function_exists('fmtViews')) {
    function fmtViews(int $n): string {
        $units = [[1000000000, 'b'], [1000000, 'm'], [1000, 'k']];
        foreach ($units as [$div, $suffix]) {
            if ($n >= $div) {
                $val = $n / $div;
                if ($val >= 100) return (int)round($val) . $suffix;
                $rounded = round($val, 1);
                if ($rounded >= 100) return '100' . $suffix;
                return rtrim(rtrim(number_format($rounded, 1, ',', ''), '0'), ',') . $suffix;
            }
        }
        return (string)$n;
    }
}
if (!function_exists('renderAuthorBadgePill')) {
    function renderAuthorBadgePill($authorName) {
        global $db;
        static $authorMetaCache = [];
        $key = strtolower(trim($authorName ?: ''));
        if ($key === '') return '';
        if (!isset($authorMetaCache[$key])) {
            $badge = 'none'; $views = 0;
            try {
                $stU = $db->prepare('SELECT verified_badge, name, username FROM users WHERE LOWER(name) = ? OR LOWER(username) = ? LIMIT 1');
                $stU->execute([$key, $key]);
                $uRow = $stU->fetch();
                if ($uRow) {
                    $badge = $uRow['verified_badge'] ?? 'none';
                    $stV = $db->prepare("SELECT COALESCE(SUM(views),0) FROM articles WHERE LOWER(author) = ? AND status = 'publish'");
                    $stV->execute([strtolower($uRow['name'])]);
                    $views = intval($stV->fetchColumn());
                }
            } catch (Exception $e) {}
            if ($badge === 'none' && in_array($key, ['gents', 'fadhil al anshor', 'fadhilalanshor', 'gnext indonesia', 'good news nusantara'])) {
                $badge = 'platinum_red';
            }
            $authorMetaCache[$key] = ['badge' => $badge, 'views' => $views];
        }
        $m = $authorMetaCache[$key];
        $out = '';
        if ($m['badge'] !== 'none' && function_exists('renderVerifiedBadge')) {
            $out .= '<span class="inline-flex shrink-0">' . renderVerifiedBadge($m['badge'], 'w-3 h-3') . '</span>';
        }
        if (function_exists('renderInsightPill')) {
            $pillText = fmtViews($m['views']);
            $out .= '<span class="inline-flex shrink-0 scale-75 origin-left -mr-2">' . renderInsightPill($m['views'], $m['badge'], $pillText) . '</span>';
        }
        return $out;
    }
}
