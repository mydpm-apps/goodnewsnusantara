<?php
require_once __DIR__ . '/config.php';
@ini_set('memory_limit', '512M');
@set_time_limit(300);

try {
    $db = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'];
    $action = $_GET['action'] ?? 'backup';
    $format = strtolower($_GET['format'] ?? 'json');

    if ($method === 'GET' || $action === 'backup') {
        // Ambil seluruh daftar tabel yang ada di database secara dinamis
        $allTables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

        // SQL Format Dump (Directly importable into phpMyAdmin / MySQL)
        if ($format === 'sql') {
            header('Content-Type: application/sql; charset=UTF-8');
            header('Content-Disposition: attachment; filename="gnn_mysql_backup_' . date('Y-m-d_His') . '.sql"');

            echo "-- Good News Nusantara Full Database MySQL Backup\n";
            echo "-- Exported At: " . date('Y-m-d H:i:s') . "\n\n";
            echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach ($allTables as $tbl) {
                $rows = $db->query("SELECT * FROM `$tbl`")->fetchAll(PDO::FETCH_ASSOC);
                if (empty($rows)) continue;

                echo "-- Table: `$tbl` (" . count($rows) . " rows)\n";
                $cols = array_keys($rows[0]);
                $colList = implode('`, `', $cols);
                foreach ($rows as $row) {
                    $vals = [];
                    foreach ($cols as $c) {
                        $val = $row[$c];
                        $vals[] = ($val === null) ? 'NULL' : $db->quote((string)$val);
                    }
                    echo "INSERT IGNORE INTO `$tbl` (`$colList`) VALUES (" . implode(', ', $vals) . ");\n";
                }
                echo "\n";
            }

            echo "SET FOREIGN_KEY_CHECKS=1;\n";
            exit();
        }

        // Default: JSON Format Backup (Keseluruhan seluruh tabel database)
        $allData = [];
        foreach ($allTables as $tbl) {
            try {
                $stTbl = $db->query("SELECT * FROM `$tbl`");
                $allData[$tbl] = $stTbl->fetchAll(PDO::FETCH_ASSOC);
            } catch (Exception $eTbl) {
                $allData[$tbl] = [];
            }
        }

        $backupData = [
            "appName" => "Good News Nusantara & Gents Studio",
            "exportedAt" => date('c'),
            "version" => "2.1.0",
            "tablesCount" => count($allTables),
            "data" => $allData
        ];

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        if (defined('JSON_INVALID_UTF8_SUBSTITUTE')) {
            $flags |= JSON_INVALID_UTF8_SUBSTITUTE;
        }
        $jsonOutput = json_encode($backupData, $flags);
        if ($jsonOutput === false) {
            http_response_code(500);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                "success" => false,
                "message" => "Gagal meng-encode JSON backup: " . json_last_error_msg()
            ]);
            exit();
        }

        header('Content-Type: application/json; charset=UTF-8');
        header('Content-Disposition: attachment; filename="gnn_studio_backup_' . date('Y-m-d_His') . '.json"');
        header('Content-Length: ' . strlen($jsonOutput));
        echo $jsonOutput;
        exit();
    }

    if ($method === 'POST' || $action === 'restore') {
        $input = getJsonInput();
        $data = $input['data'] ?? $input;
        $overwrite = !empty($input['overwrite']);

        if (!$data || (!isset($data['articles']) && !isset($data['users']) && !isset($data['gallery']) && !isset($data['videos']))) {
            http_response_code(400);
            echo json_encode(["success" => false, "message" => "Format file backup tidak valid."]);
            exit();
        }

        // Restore Articles
        if (!empty($data['articles']) && is_array($data['articles'])) {
            if ($overwrite) {
                $db->exec("DELETE FROM comments");
                $db->exec("DELETE FROM articles");
            }

            $insArt = $db->prepare("INSERT INTO articles (id, category, sub_category, title, content, image, caption, breaking, featured, popular_rank, bullets, date, time_ago, author, author_email, editor, location, likes, views, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE category=VALUES(category), sub_category=VALUES(sub_category), title=VALUES(title), content=VALUES(content), image=VALUES(image), caption=VALUES(caption), breaking=VALUES(breaking), featured=VALUES(featured), popular_rank=VALUES(popular_rank), bullets=VALUES(bullets), status=VALUES(status)");

            $insCmt = $db->prepare("INSERT IGNORE INTO comments (id, article_id, user, text, time) VALUES (?, ?, ?, ?, ?)");

            foreach ($data['articles'] as $a) {
                $bulletsJson = is_array($a['bullets'] ?? null) ? json_encode($a['bullets']) : json_encode([]);
                $artId = $a['id'] ?? ('gnn-' . time() . '-' . rand(100, 999));

                $insArt->execute([
                    $artId,
                    $a['category'] ?? 'KABAR BAIK',
                    $a['subCategory'] ?? '',
                    $a['title'] ?? '',
                    $a['content'] ?? '',
                    $a['image'] ?? '',
                    $a['caption'] ?? '',
                    !empty($a['breaking']) ? 1 : 0,
                    !empty($a['featured']) ? 1 : 0,
                    $a['popularRank'] ?? 0,
                    $bulletsJson,
                    $a['date'] ?? date('d M Y'),
                    $a['timeAgo'] ?? 'Baru saja',
                    $a['author'] ?? 'Redaksi GNN',
                    $a['authorEmail'] ?? '',
                    $a['editor'] ?? 'Tim Redaksi GNN',
                    $a['location'] ?? 'Jakarta',
                    $a['likes'] ?? 0,
                    $a['views'] ?? 0,
                    $a['status'] ?? 'publish'
                ]);

                if (!empty($a['comments']) && is_array($a['comments'])) {
                    foreach ($a['comments'] as $c) {
                        $cId = $c['id'] ?? ('c-' . time() . '-' . rand(100, 999));
                        $insCmt->execute([$cId, $artId, $c['user'] ?? 'Pembaca', $c['text'] ?? '', $c['time'] ?? 'Baru saja']);
                    }
                }
            }
        }

        // Restore Users
        if (!empty($data['users']) && is_array($data['users'])) {
            if ($overwrite) {
                $db->exec("DELETE FROM users WHERE role != 'admin'");
            }

            $insUsr = $db->prepare("INSERT INTO users (id, username, email, name, role, avatar, status) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE name=VALUES(name), role=VALUES(role), avatar=VALUES(avatar), status=VALUES(status)");

            foreach ($data['users'] as $u) {
                $uId = $u['id'] ?? ('usr-' . time() . '-' . rand(100, 999));
                $insUsr->execute([
                    $uId,
                    $u['username'] ?? ('user' . rand(100, 999)),
                    $u['email'] ?? ($uId . '@gnn.id'),
                    $u['name'] ?? 'Pengguna GNN',
                    $u['role'] ?? 'sahabat',
                    $u['avatar'] ?? '',
                    $u['status'] ?? 'active'
                ]);
            }
        }

        // Restore Gallery
        if (!empty($data['gallery']) && is_array($data['gallery'])) {
            if ($overwrite) {
                $db->exec("DELETE FROM gallery");
            }

            $insGal = $db->prepare("INSERT INTO gallery (id, title, image_url, file_size_kb, caption, author, author_email, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title=VALUES(title), image_url=VALUES(image_url), caption=VALUES(caption)");

            foreach ($data['gallery'] as $g) {
                $gId = $g['id'] ?? ('gal-' . time() . '-' . rand(100, 999));
                $insGal->execute([
                    $gId,
                    $g['title'] ?? 'Foto Dokumentasi',
                    $g['imageUrl'] ?? ($g['image_url'] ?? ''),
                    $g['fileSizeKb'] ?? ($g['file_size_kb'] ?? 250),
                    $g['caption'] ?? '',
                    $g['author'] ?? 'Pengguna',
                    $g['authorEmail'] ?? ($g['author_email'] ?? ''),
                    $g['date'] ?? date('d M Y')
                ]);
            }
        }

        // Restore Videos
        if (!empty($data['videos']) && is_array($data['videos'])) {
            if ($overwrite) {
                $db->exec("DELETE FROM videos");
            }

            $insVid = $db->prepare("INSERT INTO videos (id, title, youtube_url, youtube_id, description, category, sub_category, author, author_email, date, duration) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title=VALUES(title), youtube_url=VALUES(youtube_url), youtube_id=VALUES(youtube_id), description=VALUES(description)");

            foreach ($data['videos'] as $v) {
                $vId = $v['id'] ?? ('vid-' . time() . '-' . rand(100, 999));
                $insVid->execute([
                    $vId,
                    $v['title'] ?? 'Video Berita',
                    $v['youtubeUrl'] ?? ($v['youtube_url'] ?? ''),
                    $v['youtubeId'] ?? ($v['youtube_id'] ?? ''),
                    $v['description'] ?? '',
                    $v['category'] ?? 'EKONOMI',
                    $v['subCategory'] ?? ($v['sub_category'] ?? 'Ekonomi'),
                    $v['author'] ?? 'Tim Studio GNN',
                    $v['authorEmail'] ?? ($v['author_email'] ?? 'admin@gnn.id'),
                    $v['date'] ?? date('d M Y'),
                    $v['duration'] ?? '03:45'
                ]);
            }
        }

        // Restore Seluruh Tabel Lainnya Secara Otomatis (Dinamis berdasarkan SHOW TABLES)
        $db->exec("SET FOREIGN_KEY_CHECKS=0");
        $allDbTables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        $handledTables = ['articles', 'users', 'gallery', 'videos'];
        foreach ($allDbTables as $tbl) {
            if (in_array($tbl, $handledTables, true)) continue;
            if (!empty($data[$tbl]) && is_array($data[$tbl])) {
                try {
                    if ($overwrite) {
                        $db->exec("DELETE FROM `$tbl`");
                    }
                    $tableCols = $db->query("SHOW COLUMNS FROM `$tbl`")->fetchAll(PDO::FETCH_COLUMN);
                    foreach ($data[$tbl] as $row) {
                        if (!is_array($row)) continue;
                        $validCols = array_intersect(array_keys($row), $tableCols);
                        if (empty($validCols)) continue;
                        $colNames = implode('`, `', $validCols);
                        $placeholders = implode(', ', array_fill(0, count($validCols), '?'));
                        $updates = implode(', ', array_map(fn($c) => "`$c`=VALUES(`$c`)", $validCols));
                        $sql = "INSERT INTO `$tbl` (`$colNames`) VALUES ($placeholders) ON DUPLICATE KEY UPDATE $updates";
                        $stmtR = $db->prepare($sql);
                        $vals = array_map(fn($c) => is_array($row[$c]) ? json_encode($row[$c]) : $row[$c], $validCols);
                        $stmtR->execute($vals);
                    }
                } catch (Exception $eRest) {}
            }
        }
        $db->exec("SET FOREIGN_KEY_CHECKS=1");

        echo json_encode(["success" => true, "message" => "Restore data berhasil diperbarui ke database MySQL (mencakup seluruh tabel secara otomatis)."]);
        exit();
    }
} catch (\Throwable $e) {
    http_response_code(500);
    echo json_encode([
        "success" => false,
        "message" => "Gagal memproses backup/restore: " . $e->getMessage()
    ]);
    exit();
}
