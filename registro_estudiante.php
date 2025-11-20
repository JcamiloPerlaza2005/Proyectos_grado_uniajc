<?php
include 'db_connect.php';
$error = '';
$exito = '';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

// Obtener carreras desde la base de datos
$carreras = [];
$q_carreras = "SELECT id_carrera, nombre_carrera FROM carreras_uniajc ORDER BY nombre_carrera ASC";
$r_carreras = pg_query($conn, $q_carreras);
while ($r_carreras && ($row = pg_fetch_assoc($r_carreras))) {
    $carreras[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $correo = trim(strtolower($_POST['correo'] ?? ''));
    $contrasena = $_POST['contrasena'] ?? '';
    $codigo = trim($_POST['codigo'] ?? '');
    $id_carrera = intval($_POST['programa'] ?? 0);
    $semestre = intval($_POST['semestre'] ?? 0);
    $telefono = trim($_POST['telefono'] ?? '');
    $fecha_ingreso = $_POST['fecha_ingreso'] ?? '';

    // Obtener el nombre de la carrera seleccionada
    $nombre_carrera = '';
    foreach ($carreras as $c) {
        if ($c['id_carrera'] == $id_carrera) {
            $nombre_carrera = $c['nombre_carrera'];
            break;
        }
    }

    // Validaciones profesionales
    if (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $error = "Correo electrónico no válido.";
    } elseif (strlen($contrasena) < 6) {
        $error = "La contraseña debe tener al menos 6 caracteres.";
    } elseif (strlen($nombre) < 3) {
        $error = "Nombre demasiado corto.";
    } elseif (strlen($apellido) < 2) {
        $error = "Apellido demasiado corto.";
    } elseif (strlen($codigo) < 3) {
        $error = "Código estudiantil inválido.";
    } elseif ($semestre < 1) {
        $error = "Semestre inválido.";
    } elseif (!$fecha_ingreso) {
        $error = "Fecha de ingreso requerida.";
    } elseif (!$nombre_carrera) {
        $error = "Debe seleccionar un programa académico.";
    } else {
        // Validar que el correo no exista en usuarios
        $q = "SELECT 1 FROM usuarios WHERE correo = $1";
        $r = pg_query_params($conn, $q, [$correo]);
        if ($r && pg_fetch_assoc($r)) {
            $error = "El correo ya está registrado.";
        } else {
            $hash = password_hash($contrasena, PASSWORD_DEFAULT);
            // Insertar en usuarios
            $q1 = "INSERT INTO usuarios (nombre, apellido, correo, clave, rol) VALUES ($1, $2, $3, $4, 'estudiante') RETURNING id_usuario";
            $nombre_completo = $nombre . ' ' . $apellido;
            $r1 = pg_query_params($conn, $q1, [$nombre, $apellido, $correo, $hash]);
            $user = $r1 ? pg_fetch_assoc($r1) : null;
            if ($user) {
                $id_usuario = $user['id_usuario'];
                // Insertar en estudiantes (incluyendo nombre de carrera)
                $q2 = "INSERT INTO estudiantes (id_estudiante, nombre_completo, apellido, correo, contraseña, codigo_estudiantil, programa_academico, semestre, telefono, fecha_ingreso) VALUES ($1, $2, $3, $4, $5, $6, $7, $8, $9, $10)";
                $params = [
                    $id_usuario,
                    $nombre . ' ' . $apellido,
                    $apellido,
                    $correo,
                    $hash,
                    $codigo,
                    $nombre_carrera,
                    $semestre,
                    $telefono,
                    $fecha_ingreso
                ];
                $r2 = pg_query_params($conn, $q2, $params);
                if ($r2) {
                    $exito = "Registro exitoso. Ahora puedes iniciar sesión.";
                } else {
                    $error = "Error al registrar estudiante: " . pg_last_error($conn);
                }
            } else {
                $error = "Error al registrar usuario: " . pg_last_error($conn);
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Registro Estudiante</title>
    <link rel="stylesheet" href="assets/main.css">
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Roboto:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            font-family: 'Montserrat', 'Roboto', Arial, sans-serif;
            margin: 0;
            padding: 0;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .logo-universidad {
            width: 160px;
            height: 160px;
            margin: 2.5rem auto 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            border-radius: 50%;
            box-shadow: 0 8px 32px rgba(23,70,162,0.18);
            border: 4px solid #3a6cf6;
            transition: box-shadow 0.3s;
        }
        .logo-universidad:hover {
            box-shadow: 0 16px 48px rgba(23,70,162,0.28);
        }
        .logo-universidad img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
            background: #fff;
            border: none;
        }
        .register-container {
            background: rgba(255,255,255,0.97);
            max-width: 620px; /* antes 480px */
            margin: 3.5rem auto 0 auto;
            border-radius: 32px;
            box-shadow: 0 12px 40px rgba(23,70,162,0.18);
            padding: 4rem 3.2rem 3.2rem 3.2rem; /* antes 3.2rem 2.5rem 2.5rem 2.5rem */
            position: relative;
            border: 2px solid #1746a2;
            backdrop-filter: blur(2px);
            animation: fadeInUp 0.7s cubic-bezier(.42,0,.58,1);
        }
        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(40px);}
            to { opacity: 1; transform: translateY(0);}
        }
        h2 {
            color: #1746a2;
            margin-bottom: 2rem;
            letter-spacing: 1.2px;
            text-align: center;
            font-weight: 700;
            font-size: 2.2rem;
            font-family: 'Montserrat', Arial, sans-serif;
            text-shadow: 0 2px 8px rgba(23,70,162,0.08);
        }
        form {
            display: flex;
            flex-direction: column;
            gap: 1.1rem;
        }
        label {
            font-weight: 600;
            color: #1746a2;
            margin-bottom: 0.3rem;
            letter-spacing: 0.2px;
            font-size: 1.07rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        input[type="text"], input[type="email"], input[type="password"], input[type="number"], input[type="date"], select {
            width: 100%;
            padding: 0.75rem 1rem;
            border: 1.5px solid #3a6cf6;
            border-radius: 12px;
            font-size: 1.07rem;
            background: #f7f8fa;
            margin-bottom: 0.2rem;
            transition: border 0.2s, box-shadow 0.2s, background 0.2s;
            font-family: 'Montserrat', 'Roboto', Arial, sans-serif;
            color: #1746a2;
            box-shadow: 0 2px 8px rgba(23,70,162,0.07);
        }
        input[type="text"]:focus, input[type="email"]:focus, input[type="password"]:focus, input[type="number"]:focus, input[type="date"]:focus, select:focus {
            border: 2px solid #1746a2;
            outline: none;
            background: #e0f2fe;
            box-shadow: 0 4px 16px rgba(23,70,162,0.13);
        }
        select {
            cursor: pointer;
        }
        button[type="submit"] {
            background: linear-gradient(90deg, #1746a2 0%, #3a6cf6 100%);
            color: #fff;
            padding: 1rem 0;
            border-radius: 14px;
            font-size: 1.18rem;
            font-weight: 700;
            border: none;
            margin-top: 1.5rem;
            cursor: pointer;
            box-shadow: 0 4px 16px rgba(23,70,162,0.10);
            transition: background 0.2s, color 0.2s, box-shadow 0.2s, transform 0.2s;
            letter-spacing: 0.7px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.7rem;
        }
        button[type="submit"]:hover {
            background: linear-gradient(90deg, #3a6cf6 0%, #1746a2 100%);
            color: #fff;
            box-shadow: 0 8px 32px rgba(58,108,246,0.18);
            transform: translateY(-2px) scale(1.03);
        }
        .success, .error {
            padding: 1.1rem 1.5rem;
            border-radius: 12px;
            margin-bottom: 1.5rem;
            font-weight: 600;
            text-align: center;
            font-size: 1.13rem;
            display: flex;
            align-items: center;
            gap: 0.7rem;
            justify-content: center;
            box-shadow: 0 2px 8px rgba(23,70,162,0.08);
        }
        .success {
            background: linear-gradient(90deg, #e0f2fe 0%, #b3e0ff 100%);
            color: #1746a2;
            border: 1.5px solid #3a6cf6;
        }
        .success:before {
            content: "\f058";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #3a6cf6;
            font-size: 1.3rem;
        }
        .error {
            background: linear-gradient(90deg, #f8d7da 0%, #f5c6cb 100%);
            color: #b71c1c;
            border: 1.5px solid #f5c6cb;
        }
        .error:before {
            content: "\f06a";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #e63946;
            font-size: 1.3rem;
        }
        .back-link {
            display: block;
            margin: 2.2rem auto 0 auto;
            text-align: center;
            color: #1746a2;
            text-decoration: none;
            font-weight: 700;
            font-size: 1.13rem;
            transition: color 0.2s, text-shadow 0.2s;
            letter-spacing: 0.3px;
            text-shadow: 0 2px 8px rgba(23,70,162,0.07);
        }
        .back-link:hover {
            color: #3a6cf6;
            text-shadow: 0 4px 16px rgba(58,108,246,0.13);
        }
        /* Animación para los campos */
        input, select, button {
            opacity: 0;
            transform: translateY(20px);
            animation: fadeField 0.7s forwards;
        }
        input:nth-child(1), label:nth-child(1) { animation-delay: 0.1s;}
        input:nth-child(2), label:nth-child(2) { animation-delay: 0.2s;}
        input:nth-child(3), label:nth-child(3) { animation-delay: 0.3s;}
        input:nth-child(4), label:nth-child(4) { animation-delay: 0.4s;}
        input:nth-child(5), label:nth-child(5) { animation-delay: 0.5s;}
        select, label[for="programa"] { animation-delay: 0.6s;}
        input:nth-child(7), label:nth-child(7) { animation-delay: 0.7s;}
        input:nth-child(8), label:nth-child(8) { animation-delay: 0.8s;}
        input:nth-child(9), label:nth-child(9) { animation-delay: 0.9s;}
        button { animation-delay: 1s;}
        @keyframes fadeField {
            to { opacity: 1; transform: translateY(0);}
        }
        /* Responsive */
        @media (max-width: 600px) {
            .register-container {
                padding: 1.2rem 0.5rem;
                border-radius: 18px;
                max-width: 98vw; /* ajusta el ancho en móviles */
            }
            h2 {
                font-size: 1.4rem;
            }
            .logo-universidad {
                width: 110px;
                height: 110px;
            }
        }
    </style>
</head>
<body>
    <div class="logo-universidad">
        <img src="https://www.uniajc.edu.co/uniajc/firma/logoUNIAJC.png" alt="Logo UNIAJC">
    </div>
    <div class="register-container">
        <h2><i class="fa-solid fa-user-plus"></i> Registro de Estudiante</h2>
        <?php if ($error) echo "<div class='error'>$error</div>"; ?>
        <?php if ($exito) echo "<div class='success'>$exito</div>"; ?>
        <form method="post">
            <label><i class="fa-solid fa-user"></i> Nombre:</label>
            <input type="text" name="nombre" required>
            <label><i class="fa-solid fa-user"></i> Apellido:</label>
            <input type="text" name="apellido" required>
            <label><i class="fa-solid fa-envelope"></i> Correo:</label>
            <input type="email" name="correo" required>
            <label><i class="fa-solid fa-lock"></i> Contraseña:</label>
            <input type="password" name="contrasena" required>
            <label><i class="fa-solid fa-id-card"></i> Código estudiantil:</label>
            <input type="text" name="codigo" required>
            <label><i class="fa-solid fa-graduation-cap"></i> Programa académico:</label>
            <select name="programa" required>
                <option value="">Seleccione...</option>
                <?php foreach ($carreras as $c): ?>
                    <option value="<?php echo $c['id_carrera']; ?>"><?php echo htmlspecialchars($c['nombre_carrera']); ?></option>
                <?php endforeach; ?>
            </select>
            <label><i class="fa-solid fa-layer-group"></i> Semestre:</label>
            <input type="number" name="semestre" min="1" required>
            <label><i class="fa-solid fa-phone"></i> Teléfono:</label>
            <input type="text" name="telefono">
            <label><i class="fa-solid fa-calendar-day"></i> Fecha de ingreso:</label>
            <input type="date" name="fecha_ingreso" required>
            <button type="submit"><i class="fa-solid fa-user-plus"></i> Registrarse</button>
        </form>
        <a class="back-link" href="index.php"><i class="fa-solid fa-arrow-left"></i> Volver al inicio</a>
    </div>
</body>
</html>
