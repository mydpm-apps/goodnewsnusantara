import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// Replace the feeds block with enhanced feeds block that includes articles, replies, reposts, and links
const oldFeedsBlockStart = `    <?php elseif ($viewParam === 'feeds'): ?>
      <!-- ========================================== -->
      <!-- HALAMAN FEEDS (SEMI MEDIA SOSIAL THREADS / X) -->
      <!-- ========================================== -->
      <?php
        // Fetch topics
        $topicsList = [];
        try {
            $topicsList = $db->query("SELECT * FROM topics ORDER BY post_count DESC LIMIT 20")->fetchAll();
        } catch (\\Exception $e) {
            // Fallback from JSON if topics table not present
            $topicsJsonFile = __DIR__ . '/../gnn_topics_db.json';
            if (file_exists($topicsJsonFile)) {
                $topicsList = json_decode(file_get_contents($topicsJsonFile), true) ?: [];
            }
        }

        // Fetch feeds
        $feedsList = [];
        try {
            $feedsList = $db->query("SELECT * FROM feeds WHERE status = 'active' AND (reply_to_id IS NULL OR reply_to_id = '') ORDER BY created_at DESC LIMIT 50")->fetchAll();
        } catch (\\Exception $e) {
            $feedsJsonFile = __DIR__ . '/../gnn_feeds_db.json';
            if (file_exists($feedsJsonFile)) {
                $feedsList = json_decode(file_get_contents($feedsJsonFile), true) ?: [];
            }
        }
      ?>`;

console.log("Checking oldFeedsBlockStart in content:", content.includes(oldFeedsBlockStart));
