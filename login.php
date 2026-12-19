<?php
require_once 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Cerrar sesión explícitamente
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header("Location: login.php");
    exit();
}

// Si ya tiene sesión activa y vigente (< 10 min), enviar a index.php
if (isset($_SESSION['usuario_id'])) {
    if (!isset($_SESSION['last_activity']) || (time() - $_SESSION['last_activity']) <= 600) {
        $_SESSION['last_activity'] = time();
        header("Location: index.php");
        exit();
    } else {
        session_unset();
        session_destroy();
        session_start();
    }
}

$errorMsg = '';
if (isset($_GET['timeout'])) {
    $errorMsg = 'Tu sesión se cerró automáticamente tras 10 minutos de inactividad.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    $u = trim($_POST['username'] ?? '');
    $p = $_POST['password'] ?? '';
    $stmt = $conn->prepare("SELECT * FROM usuarios WHERE username = ? LIMIT 1");
    $stmt->bind_param("s", $u);
    $stmt->execute();
    $res = $stmt->get_result()->fetch_assoc();
    if ($res && password_verify($p, $res['password'])) {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = $res['id_usuario'];
        $_SESSION['username'] = $res['username'];
        $_SESSION['rol'] = $res['rol'];
        $_SESSION['last_activity'] = time();
        header("Location: index.php");
        exit();
    } else {
        $errorMsg = 'Usuario o contraseña incorrectos.';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - ÓpticaLab</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #f0f4f8 0%, #d9e2ec 100%);
            font-family: 'Segoe UI', Tahoma, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 15px;
        }
        .login-card {
            border-radius: 18px;
            border: none;
            overflow: hidden;
            max-width: 410px;
            width: 100%;
        }
        .login-header {
            background: linear-gradient(135deg, #6a11cb 0%, #2575fc 100%);
            color: #fff;
            padding: 28px 20px;
            text-align: center;
        }
        .btn-primary {
            background-color: #ff5e62;
            border: none;
            padding: 11px;
            font-size: 1rem;
            border-radius: 10px;
        }
        .btn-primary:hover {
            background-color: #ff9966;
        }
        .form-control {
            border-radius: 10px;
            padding: 11px 14px;
        }
    </style>
</head>
<body>
    <div class="card login-card shadow-lg">
        <div class="login-header">
            <h3 class="fw-bold mb-1">👓 ÓpticaLab</h3>
            <p class="small mb-0 opacity-75">Sistema de Inventario y Ventas</p>
        </div>
        <div class="card-body p-4">
            <?php if (!empty($errorMsg)): ?>
                <div class="alert <?php echo isset($_GET['timeout']) ? 'alert-warning' : 'alert-danger'; ?> small py-2 mb-3 text-center">
                    <?php echo htmlspecialchars($errorMsg); ?>
                </div>
            <?php endif; ?>
            <form method="POST" autocomplete="on">
                <div class="mb-3">
                    <label class="form-label small fw-bold text-secondary">Usuario</label>
                    <input type="text" name="username" class="form-control" required autofocus placeholder="Ingresa tu usuario">
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-bold text-secondary">Contraseña</label>
                    <input type="password" name="password" class="form-control" required placeholder="••••••••">
                </div>
                <button type="submit" name="login" class="btn btn-primary w-100 fw-bold shadow-sm">Ingresar al Sistema</button>
            </form>
        </div>
        <div class="card-footer bg-white border-0 text-center pb-3">
            <small class="text-muted">Cierre automático tras 10 min de inactividad</small>
        </div>
    </div>
</body>
</html>