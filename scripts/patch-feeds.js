import fs from 'fs';

let content = fs.readFileSync('public/index.php', 'utf8');

// 1. Update comments POST handler
const oldCommentHandler = `// Handle Comments POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'comment') {
    $articleId = trim($_POST['article_id'] ?? '');
    $user = trim($_POST['user'] ?? '');
    $text = trim($_POST['text'] ?? '');
    if ($articleId && $user && $text) {
        $commentId = 'c-' . time() . '-' . rand(100, 999);
        $stmtCmt = $db->prepare("INSERT INTO comments (id, article_id, user, text, time) VALUES (?, ?, ?, ?, ?)");
        $stmtCmt->execute([$commentId, $articleId, $user, $text, 'Baru saja']);
        purgeGnnPageCache();
        $chkArt = $db->prepare("SELECT title FROM articles WHERE id = ?");
        $chkArt->execute([$articleId]);
        $artRow = $chkArt->fetch();
        $targetUrl = $artRow ? getArticleUrl($artRow) : '?article=' . urlencode($articleId);
        header("Location: " . $targetUrl . "#komentar");
        exit();
    }
}`;

const newCommentHandler = `// Handle Comments POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'comment') {
    $articleId = trim($_POST['article_id'] ?? '');
    $user = trim($_POST['user'] ?? '');
    $text = trim($_POST['text'] ?? '');
    $fromFeeds = !empty($_POST['from_feeds']);
    
    // Auto populate author from logged-in session if available
    if ($currentUser) {
        $user = $currentUser['username'] ?: ($currentUser['name'] ?: $user);
    }
    
    if ($articleId && $user && $text) {
        $commentId = 'c-' . time() . '-' . rand(100, 999);
        $stmtCmt = $db->prepare("INSERT INTO comments (id, article_id, user, text, time) VALUES (?, ?, ?, ?, ?)");
        $stmtCmt->execute([$commentId, $articleId, $user, $text, 'Baru saja']);
        purgeGnnPageCache();

        // Jika request via AJAX / Fetch JSON
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'))) {
            $cCountStmt = $db->prepare("SELECT COUNT(*) as cnt FROM comments WHERE article_id = ?");
            $cCountStmt->execute([$articleId]);
            $totCmt = (int)($cCountStmt->fetch()['cnt'] ?? 0);
            
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => true,
                'comment_id' => $commentId,
                'user' => $user,
                'text' => $text,
                'total_comments' => $totCmt
            ]);
            exit();
        }

        if ($fromFeeds) {
            header("Location: /feeds?replied=" . urlencode($articleId));
            exit();
        }

        $chkArt = $db->prepare("SELECT title FROM articles WHERE id = ?");
        $chkArt->execute([$articleId]);
        $artRow = $chkArt->fetch();
        $targetUrl = $artRow ? getArticleUrl($artRow) : '?article=' . urlencode($articleId);
        header("Location: " . $targetUrl . "#komentar");
        exit();
    }
}`;

if (content.includes(oldCommentHandler)) {
    content = content.replace(oldCommentHandler, newCommentHandler);
    console.log("Replaced comments POST handler successfully!");
} else {
    console.warn("oldCommentHandler not matched!");
}

fs.writeFileSync('public/index.php', content, 'utf8');
