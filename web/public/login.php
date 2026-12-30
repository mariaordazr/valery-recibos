<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/Auth.php';

if (Auth::check()) {
    header('Location: index.php');
    exit;
}

$error = '';
if (isset($_GET['error']) && $_GET['error'] === 'sso') {
    $error = 'El enlace de acceso automático expiró. Inicia sesión o vuelve a abrirlo desde el panel principal.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!Auth::verifyCsrf($_POST['csrf_token'] ?? null)) {
        $error = 'Solicitud inválida. Recarga la página e intenta nuevamente.';
    } else {
        $usuario = (string) ($_POST['usuario'] ?? '');
        $password = (string) ($_POST['password'] ?? '');

        if (Auth::attempt($usuario, $password)) {
            header('Location: index.php');
            exit;
        }
        $error = 'Usuario o contraseña incorrectos.';
    }
}

$csrf = Auth::csrfToken();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <title>Acceso — Visor Valery | Caroní Computer</title>
    <link rel="stylesheet" href="css/styles.css">
</head>
<body class="login-page">
    <main class="login-card">
        <div class="login-header">
            <span class="login-badge">Valery Administrativo</span>
            <h1>Visor de Recibos y Catálogo</h1>
            <p>Caroní Computer</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </div>
        <?php endif; ?>

        <form method="post" action="login.php" class="login-form" autocomplete="on">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrf, ENT_QUOTES, 'UTF-8') ?>">

            <label class="field">
                <span>Usuario</span>
                <input type="text" name="usuario" required autofocus autocomplete="username">
            </label>

            <label class="field">
                <span>Contraseña</span>
                <input type="password" name="password" required autocomplete="current-password">
            </label>

            <button type="submit" class="btn btn-primary btn-full">Ingresar</button>
        </form>
    </main>
</body>
</html>
