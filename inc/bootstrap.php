<?php
declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

$configFile = APP_ROOT . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('Chybí config.php – zkopírujte config.sample.php a vyplňte přístup k databázi.');
}
$CONFIG = require $configFile;

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

// 1) Vynucení HTTPS (config: 'force_https' => true)
if (PHP_SAPI !== 'cli' && !empty($CONFIG['force_https']) && !is_https()) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

// 4) Bezpečnostní hlavičky
if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if (is_https() && !empty($CONFIG['force_https'])) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    if (($CONFIG['csp'] ?? true) !== false) {
        header("Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' https://open.spotify.com; "
            . "style-src 'self'; "
            . "img-src 'self' https: data:; "          // obálky z Cover Art Archive / archive.org / vlastní URL
            . "frame-src https://open.spotify.com; "   // přehrávač Spotify
            . "connect-src 'self'; "
            . "object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
    }
}

mb_internal_encoding('UTF-8');
date_default_timezone_set('Europe/Prague');

session_name('gramo');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => is_https(),
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        global $CONFIG;
        $c = $CONFIG['db'];
        $pdo = new PDO(
            "mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4",
            $c['user'],
            $c['pass'],
            [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );
    }
    return $pdo;
}

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function flash(?string $msg = null): ?string
{
    if ($msg !== null) {
        $_SESSION['flash'] = $msg;
        return null;
    }
    $m = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $m;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    $sent = $_POST['csrf'] ?? $_SERVER['HTTP_X_CSRF'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Neplatný CSRF token. Obnovte stránku a zkuste to znovu.');
    }
}

function require_login(bool $json = false): void
{
    if (empty($_SESSION['uid'])) {
        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json');
            exit('{"error":"Nejste přihlášeni."}');
        }
        redirect('login.php');
    }
}

function json_out(mixed $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** WHERE část a parametry pro fulltextové hledání ve sbírce (sdíleno seznamem a exportem). */
function record_filter(string $q): array
{
    if ($q === '') {
        return ['', []];
    }
    $cols = ['artist', 'title', 'label', 'genre', 'catalog_no', 'notes'];
    $where = 'WHERE ' . implode(' OR ', array_map(fn($c) => "$c LIKE ?", $cols));
    return [$where, array_fill(0, count($cols), '%' . addcslashes($q, '%_\\') . '%')];
}

function fmt_duration(?int $ms): string
{
    if (!$ms) {
        return '';
    }
    $s = intdiv($ms, 1000);
    return intdiv($s, 60) . ':' . str_pad((string)($s % 60), 2, '0', STR_PAD_LEFT);
}
