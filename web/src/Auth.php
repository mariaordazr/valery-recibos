<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/db.php';

final class Auth
{
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? null) === '443')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        session_name('VALERY_VISOR_SESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function check(): bool
    {
        self::startSession();
        return !empty($_SESSION['visor_user']) && is_array($_SESSION['visor_user']);
    }

    public static function user(): ?array
    {
        return self::check() ? $_SESSION['visor_user'] : null;
    }

    public static function requireAuth(bool $asJson = false): void
    {
        if (self::check()) {
            return;
        }

        if ($asJson) {
            http_response_code(401);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Sesión expirada o no autorizada']);
            exit;
        }

        header('Location: login.php');
        exit;
    }

    public static function attempt(string $usuario, string $password): bool
    {
        self::startSession();

        $usuario = trim($usuario);
        if ($usuario === '' || $password === '') {
            return false;
        }

        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, usuario, nombre, password_hash, activo
             FROM usuarios_visor
             WHERE usuario = ? LIMIT 1'
        );
        $stmt->execute([$usuario]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['activo'] !== 1) {
            return false;
        }

        if (!password_verify($password, (string) $row['password_hash'])) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['visor_user'] = [
            'id'      => (int) $row['id'],
            'usuario' => (string) $row['usuario'],
            'nombre'  => (string) $row['nombre'],
            'origen'  => 'local',
        ];

        return true;
    }

    public static function loginWithSsoToken(string $token): bool
    {
        self::startSession();

        $secret = (string) env('SSO_SHARED_SECRET', '');
        if ($secret === '' || strlen($secret) < 16) {
            return false;
        }

        $parts = explode('.', trim($token));
        if (count($parts) !== 2) {
            return false;
        }

        [$payloadB64, $sigB64] = $parts;
        $expectedSig = self::base64UrlEncode(hash_hmac('sha256', $payloadB64, $secret, true));

        if (!hash_equals($expectedSig, $sigB64)) {
            return false;
        }

        $payloadJson = self::base64UrlDecode($payloadB64);
        $payload = json_decode($payloadJson, true);

        if (!is_array($payload) || empty($payload['sub']) || empty($payload['exp'])) {
            return false;
        }

        if ((int) $payload['exp'] < time()) {
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['visor_user'] = [
            'id'      => 0,
            'usuario' => (string) $payload['sub'],
            'nombre'  => (string) ($payload['name'] ?? $payload['sub']),
            'origen'  => 'sso',
        ];

        return true;
    }

    public static function logout(): void
    {
        self::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                (bool) $params['secure'],
                (bool) $params['httponly']
            );
        }

        session_destroy();
    }

    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['csrf_token'];
    }

    public static function verifyCsrf(?string $token): bool
    {
        self::startSession();
        return is_string($token)
            && !empty($_SESSION['csrf_token'])
            && hash_equals((string) $_SESSION['csrf_token'], $token);
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $data): string
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }
}
