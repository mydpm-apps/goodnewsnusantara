<?php
/**
 * GNN - Auto-clear page cache. Self-executing, no parameters needed.
 * Hapus semua file HTML cache dari uploads/cache/pages
 */
header('Content-Type: application/json');

$cacheDir = __DIR__ . '/../uploads/cache/pages';

if (!is_dir($cacheDir)) {
    echo json_encode(['success' => true, 'message' => 'Cache dir not found - already clean', 'deleted' => 0]);
    exit;
}

$files = glob($cacheDir . '/*.html');
$totalFiles = count($files);
$deleted = 0;
$freedBytes = 0;

foreach ($files as $f) {
    $size = @filesize($f);
    if (@unlink($f)) {
        $deleted++;
        $freedBytes += ($size ?: 0);
    }
}

// Hapus geo cache juga
$geoDir = __DIR__ . '/../uploads/cache/geo';
if (is_dir($geoDir)) {
    $geoFiles = glob($geoDir . '/*');
    foreach ($geoFiles as $gf) { @unlink($gf); }
}

// Hapus dir kosong
$remaining = glob($cacheDir . '/*');
if (empty($remaining)) @rmdir($cacheDir);

echo json_encode([
    'success' => true,
    'deleted' => $deleted,
    'total' => $totalFiles,
    'freed_mb' => round($freedBytes / 1024 / 1024, 1)
], JSON_PRETTY_PRINT);

// Self-destruct: hapus file ini sendiri
@unlink(__FILE__);
