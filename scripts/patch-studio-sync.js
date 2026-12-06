import fs from 'fs';

let studioContent = fs.readFileSync('public/studio/index.php', 'utf8');

const targetStudio = `            // Real-time Instant Indexing to Google jika diterbitkan
            if (strtolower($status) === 'publish' && empty($err)) {`;

const replacementStudio = `            // Sinkronisasi otomatis ke Feeds Gents jika artikel berstatus publish
            $finalArtId = !empty($artId) ? $artId : ($newId ?? '');
            if (strtolower($status) === 'publish' && empty($err) && !empty($finalArtId)) {
                try {
                    syncArticleToFeeds($finalArtId, $db);
                } catch (Exception $eSync) {}
            }

            // Real-time Instant Indexing to Google jika diterbitkan
            if (strtolower($status) === 'publish' && empty($err)) {`;

if (!studioContent.includes(targetStudio)) {
  console.error("targetStudio not found in studio/index.php");
  process.exit(1);
}

studioContent = studioContent.replace(targetStudio, replacementStudio);
fs.writeFileSync('public/studio/index.php', studioContent, 'utf8');
console.log("Successfully patched studio/index.php to sync published articles to Feeds!");
