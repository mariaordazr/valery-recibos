<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Auth.php';

$token = (string) ($_GET['token'] ?? '');
$destino = ($_GET['destino'] ?? '') === 'productos' ? 'productos.php' : 'index.php';

if ($token !== '' && Auth::loginWithSsoToken($token)) {
    header("Location: {$destino}");
    exit;
}

header('Location: login.php?error=sso');
exit;
