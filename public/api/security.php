<?php
/**
 * Good News Nusantara (GNN) - Core Application Security Shield
 * Provides deep defense against:
 * 1. SQL Injection (SQLi)
 * 2. Cross-Site Scripting (XSS)
 * 3. Local File Inclusion / Path Traversal (RCE/LFI)
 * 4. Brute Force & Credential Stuffing Attacks
 * 5. Malicious File Uploads (Webshell / Malware)
 * 6. Information Leakage & Session Hijacking
 */

class GnnSecurity {
    private static $initialized = false;

    /**
     * Initialize Global Request Sanitization and Session Hardening
     */
    public static function init() {
        if (self::$initialized) return;
        self::$initialized = true;

        // 1. Secure PHP Session Configuration
        self::hardenSession();

        // 2. Sniff and Sanitize Global Request Inputs
        self::inspectAndSanitizeGlobals();

        // 3. Set Default Secure Security Headers
        self::setSecurityHeaders();
    }

    /**
     * Configure secure session cookies against Session Hijacking and XSS cookie theft
     */
    public static function hardenSession() {
        if (session_status() === PHP_SESSION_NONE) {
            ini_set('session.cookie_httponly', 1);
            ini_set('session.use_only_cookies', 1);
            ini_set('session.cookie_samesite', 'Lax');
            if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
                ini_set('session.cookie_secure', 1);
            }
        }
    }

    /**
     * Send robust HTTP Security Headers
     */
    public static function setSecurityHeaders() {
        if (headers_sent()) return;

        header("X-Content-Type-Options: nosniff");
        header("X-Frame-Options: SAMEORIGIN");
        header("X-XSS-Protection: 1; mode=block");
        header("Referrer-Policy: strict-origin-when-cross-origin");
        header("Permissions-Policy: geolocation=(), microphone=(), camera=()");
        
        // Expose no PHP or webserver version
        if (function_exists('header_remove')) {
            header_remove('X-Powered-By');
        }
    }

    /**
     * Inspect and Sanitize $_GET, $_POST, $_COOKIE for SQLi and XSS signatures
     */
    public static function inspectAndSanitizeGlobals() {
        // Inspect Query String and Request URI for dangerous SQLi / LFI / XSS patterns
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $query = $_SERVER['QUERY_STRING'] ?? '';
        
        if (self::hasMaliciousSignature($uri) || self::hasMaliciousSignature($query)) {
            http_response_code(403);
            header("Content-Type: application/json; charset=UTF-8");
            echo json_encode([
                "status" => "forbidden",
                "error" => "Security Violation: Malicious request pattern detected."
            ]);
            exit();
        }

        // Sanitize $_GET
        $_GET = self::sanitizeArray($_GET);

        // Sanitize $_POST
        $_POST = self::sanitizeArray($_POST);
    }

    /**
     * Detect known high-risk injection attack signatures
     */
    public static function hasMaliciousSignature($str) {
        if (empty($str)) return false;
        $decoded = rawurldecode($str);

        // Patterns for SQLi, XSS, Path Traversal, and RCE
        $patterns = [
            // SQL Injection indicators
            '/\b(union(\s+all)?\s+select)\b/i',
            '/\b(information_schema|benchmark\s*\(|sleep\s*\(|extractvalue\s*\(|load_file\s*\()/i',
            '/(--\s|--$|\/\*)/',
            // Directory Traversal / LFI
            '/(\.\.\/|\.\.\\\\|\%2e\%2e\%2f)/i',
            // XSS script tags and javascript pseudoprotocol
            '/<script\b[^>]*>/i',
            '/javascript\s*:/i',
            '/onload\s*=/i',
            '/onerror\s*=/i',
            // Dangerous PHP wrappers
            '/(php:\/\/|data:\/\/|expect:\/\/|input:\/\/)/i'
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $decoded)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Recursively clean data arrays from dangerous XSS payloads
     */
    public static function sanitizeArray($data) {
        if (!is_array($data)) {
            return self::cleanString($data);
        }

        $cleaned = [];
        foreach ($data as $key => $val) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_\-\.]/', '', (string)$key);
            $cleaned[$safeKey] = is_array($val) ? self::sanitizeArray($val) : self::cleanString($val);
        }
        return $cleaned;
    }

    /**
     * Clean individual string inputs from null bytes and dangerous tags
     */
    public static function cleanString($str) {
        if (!is_string($str)) return $str;

        // Remove NULL bytes (common in directory traversal/poisoning)
        $str = str_replace(chr(0), '', $str);

        // Strip dangerous javascript pseudoprotocols
        $str = preg_replace('/javascript\s*:/i', 'blocked:', $str);
        
        return trim($str);
    }

    /**
     * Escape output safely for HTML contexts (Anti-XSS in UI)
     */
    public static function escapeHtml($str) {
        return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Sanitize article/comment rich text while allowing safe formatting tags
     */
    public static function sanitizeHtml($html) {
        if (empty($html)) return '';

        // Strip entire script, style, applet blocks
        $cleaned = preg_replace('/<(script|style|applet)\b[^>]*>.*?<\/\1>/is', '', $html);

        // Strip javascript inline handlers (onclick, onload, onerror, onmouseover, etc.)
        $cleaned = preg_replace('/\son[a-zA-Z]+\s*=\s*(["\']).*?\1/i', '', $cleaned);
        $cleaned = preg_replace('/\son[a-zA-Z]+\s*=[^\s>]+/i', '', $cleaned);

        // Remove dangerous href/src links (allow data:image for compressed inline images, but block dangerous protocols)
        $cleaned = preg_replace('/(href|src)\s*=\s*(["\'])\s*(javascript|vbscript):.*?\2/i', '$1="#"', $cleaned);

        return $cleaned;
    }

    /**
     * Track failed login attempts and enforce Lockout against Brute Force attacks.
     * Uses zero MySQL overhead (fast file cache).
     *
     * @param string $identifier Username or IP
     * @param int $maxAttempts Max failed tries allowed (e.g. 5)
     * @param int $lockoutSeconds Lockout duration (e.g. 900 = 15 minutes)
     * @return array ['locked' => bool, 'remaining_seconds' => int, 'attempts' => int]
     */
    public static function checkLoginLockout($identifier, $maxAttempts = 5, $lockoutSeconds = 900) {
        $ip = GnnDDoSGuard::getClientIP();
        $key = 'gnn_bf_' . md5($ip . '_' . strtolower(trim($identifier)));
        $cacheDir = sys_get_temp_dir() . '/gnn_security';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/' . $key . '.lock';

        $now = time();
        $data = ['attempts' => 0, 'locked_until' => 0, 'first_attempt' => $now];

        if (file_exists($cacheFile)) {
            $content = @file_get_contents($cacheFile);
            $parsed = @json_decode($content, true);
            if (is_array($parsed)) {
                $data = $parsed;
            }
        }

        // Check if locked
        if (!empty($data['locked_until']) && $data['locked_until'] > $now) {
            return [
                'locked' => true,
                'remaining_seconds' => $data['locked_until'] - $now,
                'attempts' => $data['attempts']
            ];
        }

        // Reset window if expired (15 minutes of inactivity)
        if ($now - $data['first_attempt'] > $lockoutSeconds) {
            $data = ['attempts' => 0, 'locked_until' => 0, 'first_attempt' => $now];
        }

        return [
            'locked' => false,
            'remaining_seconds' => 0,
            'attempts' => $data['attempts']
        ];
    }

    /**
     * Record a failed login attempt
     */
    public static function recordFailedLogin($identifier, $maxAttempts = 5, $lockoutSeconds = 900) {
        $ip = GnnDDoSGuard::getClientIP();
        $key = 'gnn_bf_' . md5($ip . '_' . strtolower(trim($identifier)));
        $cacheDir = sys_get_temp_dir() . '/gnn_security';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0755, true);
        }
        $cacheFile = $cacheDir . '/' . $key . '.lock';

        $now = time();
        $data = ['attempts' => 0, 'locked_until' => 0, 'first_attempt' => $now];

        if (file_exists($cacheFile)) {
            $content = @file_get_contents($cacheFile);
            $parsed = @json_decode($content, true);
            if (is_array($parsed)) {
                $data = $parsed;
            }
        }

        $data['attempts']++;
        if ($data['attempts'] >= $maxAttempts) {
            $data['locked_until'] = $now + $lockoutSeconds;
        }

        @file_put_contents($cacheFile, json_encode($data), LOCK_EX);
    }

    /**
     * Reset failed attempts after successful login
     */
    public static function clearLoginLockout($identifier) {
        $ip = GnnDDoSGuard::getClientIP();
        $key = 'gnn_bf_' . md5($ip . '_' . strtolower(trim($identifier)));
        $cacheFile = sys_get_temp_dir() . '/gnn_security/' . $key . '.lock';
        if (file_exists($cacheFile)) {
            @unlink($cacheFile);
        }
    }

    /**
     * Verify uploaded images strictly against Webshells, Malware, and PHP payload injections.
     * Uses MIME Magic Byte inspection.
     *
     * @param array $file $_FILES['input_name']
     * @param int $maxSizeBytes Max file size (default 8MB)
     * @return array ['success' => bool, 'error' => string|null, 'extension' => string]
     */
    public static function validateImageUpload($file, $maxSizeBytes = 8388608) {
        if (!isset($file['error']) || is_array($file['error'])) {
            return ['success' => false, 'error' => 'Parameter file tidak valid.'];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'error' => 'Upload error code: ' . $file['error']];
        }

        if ($file['size'] > $maxSizeBytes) {
            return ['success' => false, 'error' => 'Ukuran file melebihi batas maksimal 8MB.'];
        }

        $tmpName = $file['tmp_name'];
        if (!is_uploaded_file($tmpName)) {
            return ['success' => false, 'error' => 'File tidak sah.'];
        }

        // 1. Strict Extension Whitelist
        $originalExt = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        if (!in_array($originalExt, $allowedExtensions)) {
            return ['success' => false, 'error' => 'Ekstensi file ditolak. Hanya format JPG, PNG, WEBP, atau GIF yang diizinkan.'];
        }

        // 2. Magic Byte MIME Type Check using finfo
        if (class_exists('finfo')) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mimeType = $finfo->file($tmpName);
            $allowedMimes = [
                'image/jpeg',
                'image/png',
                'image/webp',
                'image/gif'
            ];

            if (!in_array($mimeType, $allowedMimes)) {
                return ['success' => false, 'error' => 'Format file tidak sesuai dengan konten aslinya (MIME type mismatch).'];
            }
        }

        // 3. Scan content for embedded PHP tags (Anti-Polyglot webshell)
        $sample = @file_get_contents($tmpName, false, null, 0, 4096);
        if ($sample !== false) {
            if (preg_match('/(<\?php|<\?=|<\?|<script\s+language\s*=\s*["\']?php)/i', $sample)) {
                return ['success' => false, 'error' => 'File terdeteksi mengandung kode berbahaya (Webshell blocked).'];
            }
        }

        return ['success' => true, 'extension' => $originalExt];
    }
}

// Auto-run security inspection on every request
GnnSecurity::init();
