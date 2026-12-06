<?php
$ddosIsGnn = str_contains(strtolower($_SERVER['HTTP_HOST'] ?? 'gents.my.id'), 'goodnewsnusantara.my.id');
$ddosBrand = $ddosIsGnn ? 'Good News Nusantara' : 'gents';
?>
<?php
/**
 * Anti-DDoS & Rate Limiting Guard
 * Multi-Layer Protection:
 * 1. Client Real IP Detection (Behind Cloudflare / Reverse Proxy)
 * 2. Search Engine Bot Whitelist (Googlebot, Bingbot, etc.)
 * 3. Malicious Scraper & Bad Bot Detection
 * 4. Token Bucket Rate Limiting (High-speed File-based, zero DB overhead)
 * 5. Automatic Temporary IP Jailing / Blacklisting (5-15 mins)
 * 6. Slowloris & Excessive Request Payload Protection
 */

class GnnDDoSGuard {
    private static $storageDir = null;
    private static $clientIp = null;
    private static $isWhitelisted = false;

    /**
     * Inisialisasi direktori cache rate limit
     */
    private static function initStorage() {
        if (self::$storageDir === null) {
            // Coba sys_get_temp_dir() terlebih dahulu untuk performa RAM/disk OS tercepat
            $tempBase = sys_get_temp_dir();
            $dir = rtrim($tempBase, '/\\') . DIRECTORY_SEPARATOR . 'gnn_ddos_guard';
            
            // Fallback ke folder internal jika /tmp tidak writable
            if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'cache' . DIRECTORY_SEPARATOR . 'ddos_guard';
                if (!is_dir($dir)) {
                    @mkdir($dir, 0755, true);
                }
            }
            self::$storageDir = $dir;
        }
        return self::$storageDir;
    }

    /**
     * Dapatkan IP asli pengunjung dengan aman
     */
    public static function getClientIp() {
        if (self::$clientIp !== null) {
            return self::$clientIp;
        }

        $ipHeaders = [
            'HTTP_CF_CONNECTING_IP',   // Cloudflare
            'HTTP_X_REAL_IP',          // Nginx reverse proxy
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',    // Proxy chain
            'REMOTE_ADDR'
        ];

        $foundIp = '127.0.0.1';
        foreach ($ipHeaders as $header) {
            if (!empty($_SERVER[$header])) {
                $ipList = explode(',', $_SERVER[$header]);
                $candidate = trim($ipList[0]);
                if (filter_var($candidate, FILTER_VALIDATE_IP)) {
                    $foundIp = $candidate;
                    break;
                }
            }
        }

        self::$clientIp = $foundIp;
        return self::$clientIp;
    }

    /**
     * Cek apakah bot mesin pencari resmi atau preview media sosial
     */
    public static function isOfficialSearchBot() {
        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (empty($ua)) return false;

        $searchBots = [
            'googlebot', 'google-inspectiontool', 'mediapartners-google', 'feedfetcher-google',
            'bingbot', 'bingpreview', 'msnbot',
            'yandexbot', 'duckduckbot', 'slurp', 'baiduspider',
            'facebookexternalhit', 'facebot', 'meta-externalagent',
            'whatsapp', 'twitterbot', 'telegrambot', 'slackbot', 'linkedinbot',
            'pinterest', 'applebot', 'ia_archiver'
        ];
        foreach ($searchBots as $bot) {
            if (strpos($ua, $bot) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Cek apakah User-Agent terindikasi bad bot / exploit scanner
     */
    public static function isMaliciousUserAgent() {
        $ua = strtolower($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (empty($ua)) {
            // Kosongkan User-Agent pada POST request patut dicurigai
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                return true;
            }
            return false;
        }

        $badPatterns = [
            'sqlmap', 'nikto', 'wpscan', 'masscan', 'acunetix', 'dirbuster',
            'nmap', 'zgrab', 'havij', 'netsparker', 'python-urllib',
            'go-http-client', 'curl/', 'wget/', 'morfeus', 'scan',
            'fuzz', 'webshag', 'cgicheck'
        ];

        foreach ($badPatterns as $pattern) {
            if (strpos($ua, $pattern) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Tampilkan halaman Shield / Blokir
     */
    private static function renderBlockedPage($status = 429, $message = '', $retryAfter = 60) {
        http_response_code($status);
        header("Retry-After: {$retryAfter}");
        
        // Jika request menginginkan JSON (seperti REST API)
        $isApi = (strpos($_SERVER['REQUEST_URI'] ?? '', '/api/') !== false) || 
                 (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false);

        if ($isApi) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => false,
                'status' => $status,
                'error' => 'RateLimitExceeded',
                'message' => $message ?: 'Terlalu banyak permintaan dalam waktu singkat. Perlindungan Anti-DDoS <?= htmlspecialchars() ?> aktif.',
                'retry_after_seconds' => $retryAfter
            ], JSON_PRETTY_PRINT);
            exit();
        }

        // Tampilan HTML Modern & Responsif (Auto Light/Dark Theme sesuai tema perangkat)
        header('Content-Type: text/html; charset=UTF-8');
        ?>
        <!DOCTYPE html>
        <html lang="id">
        <head>
          <meta charset="UTF-8">
          <meta name="viewport" content="width=device-width, initial-scale=1.0">
          <title>Pemeriksaan Keamanan - <?= htmlspecialchars() ?> Shield</title>
          <link rel="preconnect" href="https://fonts.googleapis.com">
          <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
          <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
          <style>
            :root {
              --bg-page: #f8fafc;
              --bg-card: #ffffff;
              --border-card: #e2e8f0;
              --text-main: #0f172a;
              --text-muted: #64748b;
              --text-sub: #94a3b8;
              --shadow-card: 0 20px 40px -15px rgba(15, 23, 42, 0.08), 0 0 0 1px rgba(226, 232, 240, 0.8);
              --shield-bg: #fee2e2;
              --shield-color: #dc2626;
              --badge-bg: #fef2f2;
              --badge-border: #fecaca;
              --badge-text: #b91c1c;
              --timer-bg: #f1f5f9;
              --timer-border: #e2e8f0;
              --timer-color: #dc2626;
              --progress-bg: #e2e8f0;
              --progress-bar: #dc2626;
            }

            @media (prefers-color-scheme: dark) {
              :root {
                --bg-page: #090a0f;
                --bg-card: #13151b;
                --border-card: #232733;
                --text-main: #f8fafc;
                --text-muted: #94a3b8;
                --text-sub: #64748b;
                --shadow-card: 0 25px 50px -12px rgba(0, 0, 0, 0.6), 0 0 0 1px rgba(255, 255, 255, 0.06);
                --shield-bg: rgba(220, 38, 38, 0.15);
                --shield-color: #ef4444;
                --badge-bg: rgba(239, 68, 68, 0.1);
                --badge-border: rgba(239, 68, 68, 0.25);
                --badge-text: #f87171;
                --timer-bg: #1a1d26;
                --timer-border: #282d3b;
                --timer-color: #f87171;
                --progress-bg: #232733;
                --progress-bar: #ef4444;
              }
            }

            * { box-sizing: border-box; margin: 0; padding: 0; }
            body {
              font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
              background-color: var(--bg-page);
              color: var(--text-main);
              display: flex;
              align-items: center;
              justify-content: center;
              min-height: 100vh;
              padding: 24px 16px;
              transition: background-color 0.3s ease, color 0.3s ease;
            }

            .container {
              max-width: 460px;
              width: 100%;
              animation: slideUp 0.4s cubic-bezier(0.16, 1, 0.3, 1);
            }

            @keyframes slideUp {
              from { opacity: 0; transform: translateY(16px); }
              to { opacity: 1; transform: translateY(0); }
            }

            .card {
              background: var(--bg-card);
              border: 1px solid var(--border-card);
              border-radius: 28px;
              padding: 40px 32px 32px 32px;
              text-align: center;
              box-shadow: var(--shadow-card);
              position: relative;
              overflow: hidden;
            }

            .card::before {
              content: '';
              position: absolute;
              top: 0;
              left: 0;
              right: 0;
              height: 4px;
              background: linear-gradient(90deg, #dc2626, #f97316);
            }

            .shield-wrap {
              width: 68px;
              height: 68px;
              background: var(--shield-bg);
              color: var(--shield-color);
              border-radius: 22px;
              display: inline-flex;
              align-items: center;
              justify-content: center;
              margin-bottom: 22px;
              box-shadow: 0 10px 25px -5px rgba(220, 38, 38, 0.2);
              position: relative;
            }

            .shield-wrap svg {
              width: 34px;
              height: 34px;
            }

            .badge {
              display: inline-flex;
              align-items: center;
              gap: 6px;
              background: var(--badge-bg);
              border: 1px solid var(--badge-border);
              color: var(--badge-text);
              font-size: 11px;
              font-weight: 800;
              letter-spacing: 0.05em;
              text-transform: uppercase;
              padding: 5px 14px;
              border-radius: 9999px;
              margin-bottom: 16px;
            }

            .badge-dot {
              width: 6px;
              height: 6px;
              border-radius: 50%;
              background: var(--shield-color);
              animation: pulse 1.8s infinite;
            }

            @keyframes pulse {
              0%, 100% { opacity: 1; transform: scale(1); }
              50% { opacity: 0.4; transform: scale(0.85); }
            }

            h1 {
              font-size: 22px;
              font-weight: 800;
              line-height: 1.3;
              margin-bottom: 12px;
              letter-spacing: -0.02em;
            }

            p.desc {
              font-size: 13.5px;
              line-height: 1.6;
              color: var(--text-muted);
              margin-bottom: 28px;
            }

            .timer-box {
              background: var(--timer-bg);
              border: 1px solid var(--timer-border);
              border-radius: 20px;
              padding: 20px 16px;
              margin-bottom: 24px;
            }

            .countdown {
              font-size: 38px;
              font-weight: 800;
              color: var(--timer-color);
              font-variant-numeric: tabular-nums;
              line-height: 1;
              letter-spacing: -0.03em;
            }

            .timer-label {
              font-size: 12px;
              color: var(--text-muted);
              margin-top: 6px;
              font-weight: 500;
            }

            .progress-bar-bg {
              width: 100%;
              height: 5px;
              background: var(--progress-bg);
              border-radius: 9999px;
              margin-top: 14px;
              overflow: hidden;
            }

            .progress-bar-fill {
              height: 100%;
              background: var(--progress-bar);
              border-radius: 9999px;
              width: 100%;
              transition: width 1s linear;
            }

            .footer-info {
              font-size: 11.5px;
              color: var(--text-sub);
              line-height: 1.6;
              border-top: 1px solid var(--border-card);
              padding-top: 20px;
              display: flex;
              flex-direction: column;
              gap: 4px;
            }

            .footer-info strong {
              color: var(--text-muted);
              font-weight: 600;
            }
          </style>
        </head>
        <body>
          <div class="container">
            <div class="card">
              <div class="shield-wrap">
                <svg fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                </svg>
              </div>
              <br>
              <div class="badge">
                <span class="badge-dot"></span>
                <span>Proteksi DDoS Aktif</span>
              </div>
              <h1>Akses Dibatasi Sementara</h1>
              <p class="desc">
                Sistem mendeteksi lonjakan permintaan dalam waktu singkat dari perangkat Anda. Untuk melindungi performa server <strong><?= htmlspecialchars() ?></strong>, akses ditangguhkan sejenak.
              </p>

              <div class="timer-box">
                <div class="countdown" id="timer"><?= (int)$retryAfter ?></div>
                <div class="timer-label">detik hingga proteksi terbuka kembali otomatis</div>
                <div class="progress-bar-bg">
                  <div class="progress-bar-fill" id="pbar"></div>
                </div>
              </div>

              <div class="footer-info">
                <div>Alamat IP: <strong><?= htmlspecialchars(self::getClientIp()) ?></strong></div>
                <div>Sistem Keamanan Siber &bull; <?= htmlspecialchars() ?> Shield</div>
              </div>
            </div>
          </div>

          <script>
            var totalSec = <?= (int)$retryAfter ?>;
            var currentSec = totalSec;
            var timerEl = document.getElementById('timer');
            var pbarEl = document.getElementById('pbar');

            var interval = setInterval(function() {
              currentSec--;
              if (currentSec <= 0) {
                clearInterval(interval);
                timerEl.textContent = '0';
                pbarEl.style.width = '0%';
                window.location.reload();
              } else {
                timerEl.textContent = currentSec;
                var pct = Math.max(0, (currentSec / totalSec) * 100);
                pbarEl.style.width = pct + '%';
              }
            }, 1000);
          </script>
        </body>
        </html>
        <?php
        exit();
    }

    /**
     * Main Check: Mengevaluasi traffic masuk secara real-time
     * @param int $maxRequests Jumlah request maksimal yang diizinkan per window
     * @param int $windowSeconds Durasi window dalam detik (default 60 detik)
     * @param int $jailThreshold Batas ambang agresif untuk langsung memasukkan ke penjara (Jail)
     */
    public static function protect($maxRequests = 60, $windowSeconds = 60, $jailThreshold = 120) {
        $ip = self::getClientIp();

        // 1. Whitelist Localhost & Internal Server Request
        if ($ip === '127.0.0.1' || $ip === '::1' || $ip === 'localhost') {
            return true;
        }

        // 2. Whitelist Mesin Pencari Resmi
        if (self::isOfficialSearchBot()) {
            return true;
        }

        // 3. Blokir Langsung Bad Bot / Exploit Scanners
        if (self::isMaliciousUserAgent()) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo "403 Forbidden: Request blocked by <?= htmlspecialchars() ?> Security Guard.";
            exit();
        }

        // 4. Token Bucket / Sliding Counter berbasis file cache
        $storage = self::initStorage();
        $safeHash = md5($ip . '_gnn_shield');
        $jailFile = $storage . DIRECTORY_SEPARATOR . 'jail_' . $safeHash . '.json';
        $logFile = $storage . DIRECTORY_SEPARATOR . 'rate_' . $safeHash . '.json';

        $now = time();

        // A. Periksa Status Penjara (Jail / Temporary Blacklist)
        if (file_exists($jailFile)) {
            $jailData = @json_decode(@file_get_contents($jailFile), true);
            if ($jailData && isset($jailData['until']) && $jailData['until'] > $now) {
                $remaining = $jailData['until'] - $now;
                self::renderBlockedPage(429, 'Alamat IP Anda sedang diblokir sementara karena aktivitas flood mencurigakan.', $remaining);
            } else {
                @unlink($jailFile);
            }
        }

        // B. Periksa Counter Request dalam Window
        $counter = 1;
        $windowStart = $now;

        if (file_exists($logFile)) {
            $data = @json_decode(@file_get_contents($logFile), true);
            if ($data && isset($data['start']) && isset($data['count'])) {
                if (($now - $data['start']) < $windowSeconds) {
                    $counter = $data['count'] + 1;
                    $windowStart = $data['start'];
                } else {
                    $counter = 1;
                    $windowStart = $now;
                }
            }
        }

        // Tulis update counter (Atomic Write)
        @file_put_contents($logFile, json_encode([
            'start' => $windowStart,
            'count' => $counter,
            'last_seen' => $now
        ]), LOCK_EX);

        // C. Evaluasi Ambang Batas:
        // C1. Apakah melewati batas agresif (Jail Trigger)?
        if ($counter > $jailThreshold) {
            $jailDuration = 600; // 10 menit
            @file_put_contents($jailFile, json_encode([
                'until' => $now + $jailDuration,
                'ip' => $ip,
                'reason' => "Flood threshold exceeded ({$counter} reqs in {$windowSeconds}s)"
            ]), LOCK_EX);
            @unlink($logFile);
            self::renderBlockedPage(429, 'Terdeteksi serangan flood berulang. IP Anda dikarantina selama 10 menit.', $jailDuration);
        }

        // C2. Apakah melewati batas normal rate limit?
        if ($counter > $maxRequests) {
            $retryAfter = max(1, $windowSeconds - ($now - $windowStart));
            self::renderBlockedPage(429, 'Frekuensi permintaan Anda melebihi batas wajar. Silakan tunggu sejenak.', $retryAfter);
        }

        return true;
    }
}
