import fs from 'fs';

let newsContent = fs.readFileSync('public/api/news.php', 'utf8');

// 1. Pada Update Article PUT di method POST (action === 'update' atau sejenisnya)
const targetUpdate1 = `$stmt->execute([
                    $data['category'] ?? 'NASIONAL',
                    $data['subCategory'] ?? '',
                    $data['title'] ?? '',
                    $data['content'] ?? '',
                    $data['image'] ?? '',
                    $data['caption'] ?? '',
                    !empty($data['breaking']) ? 1 : 0,
                    !empty($data['featured']) ? 1 : 0,
                    $data['popularRank'] ?? 0,
                    $bulletsJson,
                    $data['status'] ?? 'publish',
                    $id
                ]);`;

const repUpdate1 = `$stmt->execute([
                    $data['category'] ?? 'NASIONAL',
                    $data['subCategory'] ?? '',
                    $data['title'] ?? '',
                    $data['content'] ?? '',
                    $data['image'] ?? '',
                    $data['caption'] ?? '',
                    !empty($data['breaking']) ? 1 : 0,
                    !empty($data['featured']) ? 1 : 0,
                    $data['popularRank'] ?? 0,
                    $bulletsJson,
                    $data['status'] ?? 'publish',
                    $id
                ]);

                if (strtolower($data['status'] ?? 'publish') === 'publish') {
                    try { syncArticleToFeeds($id, $db); } catch (Exception $eS) {}
                }`;

// 2. Pada Create New Article (method POST)
const targetInsert = `$stmt->execute([
            $newId,
            $category,
            $data['subCategory'] ?? '',
            $title,
            $content,
            $data['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['date'] ?? date('d M Y'),
            $data['timeAgo'] ?? 'Baru saja',
            $data['author'] ?? 'Redaksi GNN',
            $data['authorEmail'] ?? '',
            $data['editor'] ?? 'Tim Redaksi GNN',
            $data['location'] ?? 'Jakarta',
            0,
            0,
            $data['status'] ?? 'publish'
        ]);`;

const repInsert = `$stmt->execute([
            $newId,
            $category,
            $data['subCategory'] ?? '',
            $title,
            $content,
            $data['image'] ?? 'https://images.unsplash.com/photo-1588668214407-6ea9a6d8c272?auto=format&fit=crop&w=1200&q=80',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['date'] ?? date('d M Y'),
            $data['timeAgo'] ?? 'Baru saja',
            $data['author'] ?? 'Redaksi GNN',
            $data['authorEmail'] ?? '',
            $data['editor'] ?? 'Tim Redaksi GNN',
            $data['location'] ?? 'Jakarta',
            0,
            0,
            $data['status'] ?? 'publish'
        ]);

        if (strtolower($data['status'] ?? 'publish') === 'publish') {
            try { syncArticleToFeeds($newId, $db); } catch (Exception $eS) {}
        }`;

// 3. Pada Method PUT
const targetPut = `$stmt->execute([
            $data['category'] ?? 'NASIONAL',
            $data['subCategory'] ?? '',
            $data['title'] ?? '',
            $data['content'] ?? '',
            $data['image'] ?? '',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['status'] ?? 'publish',
            $id
        ]);`;

const repPut = `$stmt->execute([
            $data['category'] ?? 'NASIONAL',
            $data['subCategory'] ?? '',
            $data['title'] ?? '',
            $data['content'] ?? '',
            $data['image'] ?? '',
            $data['caption'] ?? '',
            !empty($data['breaking']) ? 1 : 0,
            !empty($data['featured']) ? 1 : 0,
            $data['popularRank'] ?? 0,
            $bulletsJson,
            $data['status'] ?? 'publish',
            $id
        ]);

        if (strtolower($data['status'] ?? 'publish') === 'publish') {
            try { syncArticleToFeeds($id, $db); } catch (Exception $eS) {}
        }`;

if (newsContent.includes(targetUpdate1)) {
  newsContent = newsContent.replace(targetUpdate1, repUpdate1);
}
if (newsContent.includes(targetInsert)) {
  newsContent = newsContent.replace(targetInsert, repInsert);
}
if (newsContent.includes(targetPut)) {
  newsContent = newsContent.replace(targetPut, repPut);
}

fs.writeFileSync('public/api/news.php', newsContent, 'utf8');
console.log('Successfully patched public/api/news.php to auto-sync articles to feeds on insert/update!');
