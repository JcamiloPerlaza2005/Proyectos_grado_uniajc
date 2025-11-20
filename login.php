<?php
session_start();
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Normalizar y limpiar entradas
    $correo = trim(strtolower($_POST['correo'] ?? ''));
    $contrasena = $_POST['contrasena'] ?? '';
    $rol = $_POST['rol'] ?? null;

    // Validación básica de entradas
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = 'Correo electrónico no válido.';
    } elseif (strlen($contrasena) < 4) {
        $error = 'Contraseña demasiado corta.';
    } else {
        // Buscar usuario activo
        $query = "SELECT * FROM usuarios WHERE correo = $1 AND estado = 'activo'";
        $result = pg_query_params($conn, $query, [$correo]);
        if ($result === false) {
            $error = 'Error al consultar la base de datos.';
        } else {
            $user = pg_fetch_assoc($result);

            if ($user && isset($user['contraseña']) && password_verify($contrasena, $user['contraseña'])) {
                // Validación especial para coordinación admin página
                if ($rol === 'coordinacion' && $user['correo'] !== 'admincoordinacion@uniajc.edu.co') {
                    $error = 'Solo el usuario de coordinación autorizado puede ingresar aquí.';
                }
                // Validación estricta de rol: solo puede iniciar sesión en su panel
                if (!$error && $rol && $user['rol'] !== $rol) {
                    $error = 'No tienes permisos para acceder a este panel. Debes iniciar sesión en tu sección correspondiente.';
                } elseif (!$error) {
                    // Autenticación exitosa
                    session_regenerate_id(true);
                    $_SESSION['id_usuario'] = $user['id_usuario'];
                    $_SESSION['rol'] = $user['rol'];
                    // Redirigir según el rol
                    switch ($user['rol']) {
                        case 'estudiante':
                            header('Location: panel_estudiante.php');
                            exit;
                        case 'director':
                            header('Location: panel_director.php');
                            exit;
                        case 'jurado':
                            header('Location: panel_jurado.php');
                            exit;
                        case 'coordinacion':
                            header('Location: panel_coordinacion.php');
                            exit;
                    }
                }
            } else {
                if (!$error) {
                    $error = 'Correo o contraseña incorrectos, o usuario inactivo.';
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Iniciar Sesión</title>
    <link rel="stylesheet" href="assets/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css?family=Montserrat:700,800|Roboto:400,500,700&display=swap" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: 'Montserrat', 'Roboto', Arial, sans-serif;
            position: relative;
            overflow-x: hidden;
        }
        .premium-bg {
            position: absolute;
            top: -80px;
            left: -80px;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, #3a6cf6 0%, #1746a2 80%);
            opacity: 0.13;
            border-radius: 50%;
            z-index: 0;
            filter: blur(12px);
        }
        .premium-bg2 {
            position: absolute;
            bottom: -100px;
            right: -100px;
            width: 320px;
            height: 320px;
            background: radial-gradient(circle, #1746a2 0%, #3a6cf6 80%);
            opacity: 0.11;
            border-radius: 50%;
            z-index: 0;
            filter: blur(10px);
        }
        #particles-js {
            display: none;
        }
        .login-container {
            background: rgba(255,255,255,0.98);
            border-radius: 32px;
            box-shadow: 0 16px 48px rgba(23,70,162,0.16), 0 2px 12px rgba(58,108,246,0.10);
            padding: 72px 56px 56px 56px;
            max-width: 560px;
            width: 98vw;
            margin: 60px auto;
            text-align: center;
            position: relative;
            z-index: 2;
            border: 5px solid #fff; /* antes 14px solid #fff */
            animation: fadeInUp 0.8s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes fadeInUp {
            0% { opacity: 0; transform: translateY(40px);}
            100% { opacity: 1; transform: translateY(0);}
        }
        .logo {
            width: 94px;
            height: 94px;
            margin-bottom: 24px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1746a2 60%, #3a6cf6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 6px 28px rgba(23,70,162,0.15);
            margin-left: auto;
            margin-right: auto;
            border: 3px solid #fff;
            animation: logoPop 1.1s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes logoPop {
            0% { transform: scale(0.7); opacity: 0;}
            80% { transform: scale(1.08);}
            100% { transform: scale(1); opacity: 1;}
        }
        .logo i {
            color: #fff;
            font-size: 2.9rem;
            text-shadow: 0 2px 12px rgba(58,108,246,0.18);
        }
        h2 {
            color: #1746a2;
            font-family: 'Montserrat', Arial, sans-serif;
            font-size: 2.1rem;
            font-weight: 900;
            margin-bottom: 1.3em;
            letter-spacing: 1px;
            text-shadow: 0 1px 0 #fff, 0 2px 8px rgba(23,70,162,0.07);
        }
        form {
            display: flex;
            flex-direction: column;
            gap: 1.3em;
        }
        label {
            text-align: left;
            color: #1746a2;
            font-weight: 700;
            margin-bottom: 0.2em;
            font-size: 1.13em;
            letter-spacing: 0.2px;
        }
        .input-group {
            position: relative;
        }
        .input-group i {
            position: absolute;
            left: 15px;
            top: 50%;
            transform: translateY(-50%);
            color: #1746a2;
            font-size: 1.18em;
            opacity: 0.85;
        }
        input[type="email"], input[type="password"] {
            width: 100%;
            padding: 1.2em 1.2em 1.2em 3.4em; /* más espacio interno */
            border: 2px solid #1746a2;
            border-radius: 18px; /* más redondeado */
            font-size: 1.18em;
            background: #f7f8fa;
            color: #1746a2;
            outline: none;
            transition: border 0.2s, box-shadow 0.2s, background 0.2s;
            box-shadow: 0 1px 8px rgba(23,70,162,0.09);
        }
        input[type="email"]:focus, input[type="password"]:focus {
            border: 2.5px solid #3a6cf6;
            background: #fff;
            box-shadow: 0 3px 16px rgba(23,70,162,0.15);
        }
        button[type="submit"] {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            border: none;
            border-radius: 15px;
            padding: 1em 0;
            font-size: 1.22em;
            font-weight: 800;
            margin-top: 0.5em;
            cursor: pointer;
            box-shadow: 0 3px 16px rgba(23,70,162,0.13);
            transition: background 0.2s, transform 0.2s, box-shadow 0.2s;
            letter-spacing: 0.7px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.7em;
        }
        button[type="submit"]:hover {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            transform: translateY(-2px) scale(1.04);
            box-shadow: 0 8px 32px rgba(58,108,246,0.15);
        }
        .error {
            background: linear-gradient(90deg, #f8d7da 80%, #f5c6cb 100%);
            color: #b71c1c;
            border: 2px solid #f5c6cb;
            border-radius: 11px;
            padding: 1em 1.3em;
            margin-bottom: 1.2em;
            font-size: 1.09em;
            display: flex;
            align-items: center;
            gap: 0.7em;
            justify-content: center;
            font-weight: 700;
            box-shadow: 0 2px 12px rgba(183,28,28,0.09);
            animation: fadeInError 0.6s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes fadeInError {
            0% { opacity: 0; transform: scale(0.95);}
            100% { opacity: 1; transform: scale(1);}
        }
        .error i {
            font-size: 1.18em;
        }
        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 0.4em;
            margin-top: 2em;
            color: #1746a2;
            text-decoration: none;
            font-size: 1.13em;
            font-weight: 700;
            transition: color 0.2s, text-decoration 0.2s;
            letter-spacing: 0.2px;
        }
        .back-link:hover {
            color: #3a6cf6;
            text-decoration: underline;
        }
        /* Sombra decorativa inferior */
        .login-container::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: -18px;
            transform: translateX(-50%);
            width: 70%;
            height: 18px;
            background: radial-gradient(ellipse at center, rgba(23,70,162,0.13) 0%, rgba(23,70,162,0.01) 100%);
            border-radius: 50%;
            z-index: 1;
            pointer-events: none;
        }
        @media (max-width: 600px) {
            .login-container {
                padding: 22px 4vw 22px 4vw;
                max-width: 98vw;
            }
            h2 { font-size: 1.25rem; }
        }
    </style>
</head>
<body>
    <div class="premium-bg"></div>
    <div class="premium-bg2"></div>
    <div id="particles-js"></div>
    <div class="login-container">
        <div class="logo">
            <i class="fa-solid fa-graduation-cap"></i>
        </div>
        <h2>Iniciar Sesión</h2>
        <?php if ($error) echo "<div class='error'><i class='fa-solid fa-circle-exclamation'></i> $error</div>"; ?>
        <form method="post">
            <div class="input-group">
                <i class="fa-solid fa-envelope"></i>
                <input type="email" name="correo" placeholder="Correo electrónico" required>
            </div>
            <div class="input-group">
                <i class="fa-solid fa-lock"></i>
                <input type="password" name="contrasena" placeholder="Contraseña" required>
            </div>
            <!-- Agregar campo oculto de rol según el panel -->
            <?php
            // Detectar desde qué panel se está accediendo (estudiante, director, jurado, coordinacion)
            // Si no se envía, por defecto es estudiante
            $rol_login = $_GET['rol'] ?? $rol ?? 'estudiante';
            ?>
            <input type="hidden" name="rol" value="<?php echo htmlspecialchars($rol_login); ?>">
            <button type="submit"><i class="fa-solid fa-right-to-bracket"></i> Ingresar</button>
        </form>
        <a class="back-link" href="index.php"><i class="fa-solid fa-arrow-left"></i> Volver al inicio</a>
    </div>
    <!-- Elimina el script de partículas de articulos premium --
</body>
</html>
