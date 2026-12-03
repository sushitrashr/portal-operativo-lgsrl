<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Manejo de sesión segura y mensajes flash.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            self::enforceIdleTimeout();
            return;
        }

        if (PHP_SAPI === 'cli') {
            if (!isset($_SESSION)) {
                $_SESSION = [];
            }
            self::enforceIdleTimeout();
            return;
        }

        $isHttps = (
            (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ||
            (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        );
        $secureCookie = Env::bool('COOKIE_SECURE', $isHttps) && $isHttps;
        $sessionName = Env::get('SESSION_NAME', 'LGSRL_PORTAL_SESS') ?: 'LGSRL_PORTAL_SESS';

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');

        session_name($sessionName);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $secureCookie,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_start();
        self::enforceIdleTimeout();
    }

    private static function enforceIdleTimeout(): void
    {
        $maxMinutes = (int) (Env::get('SESSION_LIFETIME_MIN', '480') ?? '480');
        if ($maxMinutes <= 0) {
            return;
        }

        $now = time();
        $lastActivity = $_SESSION['_last_activity'] ?? null;
        if (is_int($lastActivity) && ($now - $lastActivity) > ($maxMinutes * 60)) {
            $_SESSION = [];
            if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
                session_regenerate_id(true);
            }
        }
        $_SESSION['_last_activity'] = $now;
    }

    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public static function flash(string $key, string $message): void
    {
        $_SESSION['_flash'][$key] = $message;
    }

    public static function pullFlash(string $key): ?string
    {
        if (!isset($_SESSION['_flash'][$key])) {
            return null;
        }
        $msg = (string) $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $msg;
    }
}
