<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'coordinacion') {
    header('Location: login.php');
    exit;
}
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

// --- Asignar director y jurados ---
$asignar_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar'])) {
    $id_proyecto = intval($_POST['id_proyecto']);
    $id_director = intval($_POST['id_director']);
    $id_jurado1 = intval($_POST['id_jurado1']);
    $id_jurado2 = !empty($_POST['id_jurado2']) ? intval($_POST['id_jurado2']) : null;

    if ($id_proyecto && $id_director && $id_jurado1) {
        $q = "INSERT INTO asignaciones (id_proyecto, id_director, id_jurado1, id_jurado2) VALUES ($1, $2, $3, $4)";
        $params = [$id_proyecto, $id_director, $id_jurado1, $id_jurado2];
        $r = pg_query_params($conn, $q, $params);
        $asignar_msg = $r ? "Asignación realizada." : "Error al asignar.";
    } else {
        $asignar_msg = "Datos de asignación incompletos.";
    }
}

// --- Programar sustentación ---
$sustentar_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sustentar'])) {
    $id_proyecto = intval($_POST['id_proyecto_sus']);
    $fecha = $_POST['fecha'];
    $hora = $_POST['hora'];
    $lugar = trim($_POST['lugar']);

    if ($id_proyecto && $fecha && $hora && $lugar) {
        $q = "INSERT INTO sustentaciones (id_proyecto, fecha, hora, lugar) VALUES ($1, $2, $3, $4)";
        $params = [$id_proyecto, $fecha, $hora, $lugar];
        $r = pg_query_params($conn, $q, $params);
        $sustentar_msg = $r ? "Sustentación programada." : "Error al programar.";
    } else {
        $sustentar_msg = "Datos de sustentación incompletos.";
    }
}

// --- Subir/generar acta final ---
$acta_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['acta'])) {
    $id_proyecto = intval($_POST['id_proyecto_acta']);
    $promedio = floatval($_POST['promedio_final']);
    $archivo = $_FILES['archivo_pdf'] ?? null;
    $observaciones = trim($_POST['observaciones'] ?? '');
    $ruta_pdf = null;

    if ($id_proyecto && $promedio >= 0 && $archivo && $archivo['error'] === UPLOAD_ERR_OK) {
        $nombre_pdf = basename($archivo['name']);
        $ext = strtolower(pathinfo($nombre_pdf, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            $acta_msg = "El archivo debe ser PDF.";
        } else {
            if (!is_dir("actas")) mkdir("actas", 0775, true);
            $ruta_pdf = "actas/" . uniqid() . "_" . preg_replace('/[^a-zA-Z0-9_\-.]/', '', $nombre_pdf);
            if (move_uploaded_file($archivo['tmp_name'], $ruta_pdf)) {
                $q = "INSERT INTO actas (id_proyecto, promedio_final, archivo_pdf, observaciones) VALUES ($1, $2, $3, $4)";
                $params = [$id_proyecto, $promedio, $ruta_pdf, $observaciones];
                $r = pg_query_params($conn, $q, $params);
                $acta_msg = $r ? "Acta registrada." : "Error al registrar acta.";
                // Notificar al estudiante
                notificar_estudiante($conn, $id_proyecto, "Coordinación ha subido el acta final de tu proyecto.");
            } else {
                $acta_msg = "Error al subir el archivo PDF.";
            }
        }
    } else {
        $acta_msg = "Datos de acta incompletos o archivo inválido.";
    }
}

// --- Crear usuario jurado/director ---
$crear_usuario_msg = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['crear_usuario'])) {
    $nombre = trim($_POST['nombre'] ?? '');
    $apellido = trim($_POST['apellido'] ?? '');
    $correo = trim(strtolower($_POST['correo'] ?? ''));
    $contrasena = $_POST['contrasena'] ?? '';
    $rol = $_POST['rol_usuario'] ?? '';
    $telefono = trim($_POST['telefono'] ?? '');
    $extra = trim($_POST['extra'] ?? '');

    // Validaciones profesionales
    if (!in_array($rol, ['director', 'jurado'])) {
        $crear_usuario_msg = "Rol no permitido.";
    } elseif (!filter_var($correo, FILTER_VALIDATE_EMAIL)) {
        $crear_usuario_msg = "Correo electrónico no válido.";
    } elseif (strlen($contrasena) < 6) {
        $crear_usuario_msg = "La contraseña debe tener al menos 6 caracteres.";
    } elseif (strlen($nombre) < 3) {
        $crear_usuario_msg = "Nombre demasiado corto.";
    } elseif (strlen($apellido) < 2) {
        $crear_usuario_msg = "Apellido demasiado corto.";
    } else {
        // Validar que el correo no exista
        $q = "SELECT 1 FROM usuarios WHERE correo = $1";
        $r = pg_query_params($conn, $q, [$correo]);
        if ($r && pg_fetch_assoc($r)) {
            $crear_usuario_msg = "El correo ya está registrado.";
        } else {
            $hash = password_hash($contrasena, PASSWORD_DEFAULT);
            $nombre_completo = $nombre . ' ' . $apellido;
            $q1 = "INSERT INTO usuarios (nombre_completo, correo, contraseña, rol) VALUES ($1, $2, $3, $4) RETURNING id_usuario";
            $r1 = pg_query_params($conn, $q1, [$nombre_completo, $correo, $hash, $rol]);
            $user = $r1 ? pg_fetch_assoc($r1) : null;
            if ($user) {
                $id_usuario = $user['id_usuario'];
                if ($rol === 'director') {
                    $q2 = "INSERT INTO directores (id_director, especialidad, telefono) VALUES ($1, $2, $3)";
                    $params = [$id_usuario, $extra, $telefono];
                    $r2 = pg_query_params($conn, $q2, $params);
                } elseif ($rol === 'jurado') {
                    $q2 = "INSERT INTO jurados (id_jurado, area_conocimiento, telefono) VALUES ($1, $2, $3)";
                    $params = [$id_usuario, $extra, $telefono];
                    $r2 = pg_query_params($conn, $q2, $params);
                }
                $crear_usuario_msg = "Usuario creado exitosamente.";
            } else {
                $crear_usuario_msg = "Error al crear usuario.";
            }
        }
    }
}

// --- Listar proyectos ---
$q = "SELECT p.id_proyecto, p.titulo, p.estado, u.nombre_completo AS estudiante
      FROM proyectos p
      JOIN estudiantes es ON p.id_estudiante = es.id_estudiante
      JOIN usuarios u ON es.id_estudiante = u.id_usuario
      ORDER BY p.id_proyecto DESC";
$r = pg_query($conn, $q);
$proyectos = [];
while ($r && ($row = pg_fetch_assoc($r))) {
    $proyectos[] = $row;
}

// --- Listar directores y jurados para asignar ---
$directores = [];
$r2 = pg_query($conn, "SELECT d.id_director, u.nombre_completo FROM directores d JOIN usuarios u ON d.id_director = u.id_usuario");
while ($r2 && ($row = pg_fetch_assoc($r2))) {
    $directores[] = $row;
}
$jurados = [];
$r3 = pg_query($conn, "SELECT j.id_jurado, u.nombre_completo FROM jurados j JOIN usuarios u ON j.id_jurado = u.id_usuario");
while ($r3 && ($row = pg_fetch_assoc($r3))) {
    $jurados[] = $row;
}

// Auditoría y seguimiento de proyectos
$auditorias = [];
foreach ($proyectos as $p) {
    $idp = $p['id_proyecto'];
    $auditorias[$idp] = [];

    // Asignaciones
    $q_asig = "SELECT * FROM asignaciones WHERE id_proyecto = $1";
    $r_asig = pg_query_params($conn, $q_asig, [$idp]);
    while ($r_asig && ($row = pg_fetch_assoc($r_asig))) {
        $auditorias[$idp][] = [
            'tipo' => 'Asignación',
            'detalle' => 'Director/Jurados asignados',
            'fecha' => $row['fecha_asignacion'] ?? ''
        ];
    }

    // Entregables
    $q_ent = "SELECT tipo, fecha_subida, nombre_archivo FROM entregables WHERE id_proyecto = $1 ORDER BY fecha_subida";
    $r_ent = pg_query_params($conn, $q_ent, [$idp]);
    while ($r_ent && ($row = pg_fetch_assoc($r_ent))) {
        $auditorias[$idp][] = [
            'tipo' => 'Entregable',
            'detalle' => $row['tipo'] . ' (' . $row['nombre_archivo'] . ')',
            'fecha' => $row['fecha_subida']
        ];
    }

    // Evaluaciones
    $q_eval = "SELECT nota, comentario, fecha FROM evaluaciones WHERE id_proyecto = $1 ORDER BY fecha";
    $r_eval = pg_query_params($conn, $q_eval, [$idp]);
    while ($r_eval && ($row = pg_fetch_assoc($r_eval))) {
        $auditorias[$idp][] = [
            'tipo' => 'Evaluación',
            'detalle' => 'Nota: ' . $row['nota'] . ' - ' . $row['comentario'],
            'fecha' => $row['fecha']
        ];
    }

    // Sustentaciones
    $q_sus = "SELECT fecha, hora, lugar FROM sustentaciones WHERE id_proyecto = $1";
    $r_sus = pg_query_params($conn, $q_sus, [$idp]);
    while ($r_sus && ($row = pg_fetch_assoc($r_sus))) {
        $auditorias[$idp][] = [
            'tipo' => 'Sustentación',
            'detalle' => 'Lugar: ' . $row['lugar'] . ' Hora: ' . $row['hora'],
            'fecha' => $row['fecha']
        ];
    }

    // Actas
    $q_acta = "SELECT promedio_final, archivo_pdf, observaciones FROM actas WHERE id_proyecto = $1";
    $r_acta = pg_query_params($conn, $q_acta, [$idp]);
    while ($r_acta && ($row = pg_fetch_assoc($r_acta))) {
        $auditorias[$idp][] = [
            'tipo' => 'Acta',
            'detalle' => 'Promedio: ' . $row['promedio_final'] . ' PDF: ' . $row['archivo_pdf'],
            'fecha' => ''
        ];
    }
}

// Obtener historial de auditoría de cada proyecto
$auditoria_historial = [];
foreach ($proyectos as $p) {
    $idp = $p['id_proyecto'];
    $auditoria_historial[$idp] = [];
    $q_aud = "SELECT a.*, u.nombre_completo FROM auditoria_proyectos a LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario WHERE a.id_proyecto = $1 ORDER BY a.fecha DESC";
    $r_aud = pg_query_params($conn, $q_aud, [$idp]);
    while ($r_aud && ($row = pg_fetch_assoc($r_aud))) {
        $auditoria_historial[$idp][] = $row;
    }
}

// Función para notificar al estudiante
function notificar_estudiante($conn, $id_proyecto, $mensaje) {
    $q = "SELECT id_estudiante FROM proyectos WHERE id_proyecto = $1";
    $r = pg_query_params($conn, $q, [$id_proyecto]);
    if ($r && ($row = pg_fetch_assoc($r))) {
        $id_estudiante = $row['id_estudiante'];
        $q2 = "INSERT INTO notificaciones (id_usuario, mensaje, fecha, leida) VALUES ($1, $2, NOW(), false)";
        pg_query_params($conn, $q2, [$id_estudiante, $mensaje]);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel Coordinación Académica</title>
    <link rel="stylesheet" href="assets/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css?family=Montserrat:700,800|Roboto:400,500,700&display=swap" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(120deg, #1746a2 0%, #3a6cf6 100%);
            font-family: 'Roboto', 'Montserrat', Arial, sans-serif;
            margin: 0;
            position: relative;
            overflow-x: hidden;
        }
        .logo-universidad {
            width: 170px;
            height: 170px;
            margin: 2.5rem auto 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            border-radius: 50%;
            box-shadow: 0 12px 40px rgba(23,70,162,0.28), 0 2px 8px rgba(58,108,246,0.10);
            border: 5px solid #3a6cf6;
            transition: box-shadow 0.3s;
            animation: logoFadeIn 1.2s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes logoFadeIn {
            0% { opacity: 0; transform: scale(0.8);}
            100% { opacity: 1; transform: scale(1);}
        }
        .logo-universidad img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
            background: #fff;
            border: 4px solid #1746a2;
        }
        #particles-js {
            display: none;
        }
        nav {
            background: #fff;
            box-shadow: 0 4px 24px rgba(23,70,162,0.13);
            border-radius: 0 0 32px 32px;
            padding: 28px 0 18px 0;
            display: flex;
            justify-content: center;
            gap: 2.7em;
            font-size: 1.18em;
            font-family: 'Montserrat', Arial, sans-serif;
            font-weight: 900;
            margin-bottom: 44px;
            z-index: 2;
            position: relative;
            border-bottom: 3px solid #1746a2;
        }
        nav a {
            color: #1746a2;
            text-decoration: none;
            transition: color 0.2s, box-shadow 0.2s, background 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.7em;
            padding: 0.9em 1.5em;
            border-radius: 22px;
            font-size: 1.08em;
            position: relative;
        }
        nav a:hover, nav a.active {
            color: #fff;
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            box-shadow: 0 4px 18px rgba(58,108,246,0.13);
            text-decoration: none;
        }
        .panel-container {
            background: rgba(255,255,255,0.99);
            border-radius: 60px;
            box-shadow: 0 120px 320px rgba(23,70,162,0.40), 0 24px 80px rgba(58,108,246,0.23);
            padding: 90px 7vw 90px 7vw;
            max-width: 1400px;
            margin: 56px auto 56px auto;
            position: relative;
            z-index: 2;
            border: 7px solid #1746a2;
            animation: panelFadeIn 1.2s cubic-bezier(.23,1.01,.32,1) both;
            overflow: hidden;
            backdrop-filter: blur(3px);
        }
        @keyframes panelFadeIn {
            0% { opacity: 0; transform: translateY(60px) scale(0.97);}
            80% { opacity: 0.9; }
            100% { opacity: 1; transform: translateY(0) scale(1);}
        }
        @media (max-width: 1200px) {
            .panel-container {
                padding: 40px 3vw 40px 3vw;
                border-radius: 36px;
                max-width: 98vw;
            }
        }
        @media (max-width: 700px) {
            .panel-container {
                padding: 10px 2vw 10px 2vw;
                border-radius: 18px;
            }
        }
        .logo {
            width: 140px;
            height: 140px;
            margin-bottom: 22px;
            border-radius: 50%;
            background: linear-gradient(135deg, #1746a2 60%, #3a6cf6 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 12px 48px rgba(23,70,162,0.18);
            margin-left: auto;
            margin-right: auto;
            border: 6px solid #fff;
            transition: box-shadow 0.3s;
            animation: logoFadeIn 1.2s cubic-bezier(.23,1.01,.32,1) both;
        }
        .logo i {
            color: #fff;
            font-size: 5.5rem;
            text-shadow: 0 2px 24px rgba(23,70,162,0.18);
        }
        h2 {
            font-size: 2.9rem;
            font-weight: 900;
            color: #1746a2;
            margin-bottom: 1.2em;
            letter-spacing: 1.5px;
            text-shadow: 0 2px 12px rgba(23,70,162,0.07);
            text-align: center;
        }
        h3 {
            font-size: 1.45rem;
            margin-top: 2.5em;
            color: #1746a2;
            font-weight: 900;
            letter-spacing: 1px;
            border-left: 8px solid #3a6cf6;
            padding-left: 16px;
            margin-bottom: 1em;
            background: linear-gradient(90deg, #e0eafc 60%, #f8fafc 100%);
            border-radius: 12px;
            box-shadow: 0 2px 12px rgba(23,70,162,0.07);
        }
        h4 {
            font-size: 1.13rem;
            font-weight: 700;
            margin-top: 1.5em;
            color: #1746a2;
            letter-spacing: 1px;
        }
        table {
            border-radius: 28px;
            box-shadow: 0 12px 40px rgba(23,70,162,0.13);
            border: 3px solid #e0eafc;
            font-size: 1.35em;
            background: rgba(248,250,252,0.99);
            margin-bottom: 2em;
            overflow: hidden;
            animation: tableFadeIn 0.8s cubic-bezier(.23,1.01,.32,1) both;
            width: 100%;
            max-width: 1100px;
            margin-left: auto;
            margin-right: auto;
        }
        th, td {
            padding: 1.7em 2.2em;
            text-align: left;
            font-size: 1.18em;
        }
        th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            font-size: 1.35em;
            border-bottom: 3px solid #3a6cf6;
            letter-spacing: 1.2px;
        }
        tr:nth-child(even) {
            background: #e0eafc;
        }
        tr:nth-child(odd) {
            background: #f8fafc;
        }
        tr:hover {
            background: #dbeafe;
            transition: background 0.2s;
        }
        .badge {
            display: inline-block;
            padding: 0.3em 1em;
            border-radius: 12px;
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            font-size: 0.98em;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(23,70,162,0.09);
        }
        .success {
            background: linear-gradient(90deg, #e0f2fe 80%, #e0eafc 100%);
            color: #1746a2;
            border: 2px solid #3a6cf6;
            border-radius: 18px;
            padding: 1.5em 2em;
            margin-bottom: 1.2em;
            font-size: 1.18em;
            display: flex;
            align-items: center;
            gap: 0.7em;
            justify-content: center;
            font-weight: 700;
            box-shadow: 0 4px 18px rgba(27,94,32,0.10);
            transition: box-shadow 0.2s, transform 0.2s;
        }
        .success:hover {
            box-shadow: 0 12px 40px rgba(58,108,246,0.15);
            transform: scale(1.03);
        }
        .form-card {
            background: #fff;
            border-radius: 32px;
            box-shadow: 0 8px 32px rgba(23,70,162,0.13);
            padding: 2.5em 2em 2em 2em;
            margin-bottom: 2.5em;
            max-width: 900px;
            margin-left: auto;
            margin-right: auto;
            border: 2px solid #e0eafc;
            transition: box-shadow 0.2s;
            animation: cardFadeIn 1s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes cardFadeIn {
            0% { opacity: 0; transform: translateY(30px);}
            100% { opacity: 1; transform: translateY(0);}
        }
        .form-card:hover {
            box-shadow: 0 16px 48px rgba(58,108,246,0.18);
        }
        .form-row {
            display: flex;
            flex-wrap: wrap;
            gap: 2em 3em;
            margin-bottom: 1.2em;
        }
        .form-group {
            flex: 1 1 220px;
            min-width: 220px;
            display: flex;
            flex-direction: column;
        }
        .form-group label {
            font-weight: 700;
            color: #1746a2;
            margin-bottom: 0.3em;
            min-width: 160px;
            display: block;
            font-size: 1.08em;
        }
        .form-actions {
            display: flex;
            justify-content: flex-end;
            margin-top: 1.5em;
        }
        form input[type="text"], form input[type="email"], form input[type="password"], form input[type="number"], form input[type="date"], form input[type="time"], form select {
            border: 2px solid #3a6cf6;
            border-radius: 14px;
            padding: 0.8em 1.2em;
            font-size: 1.08em;
            margin-bottom: 0.7em;
            background: #fff;
            color: #1746a2;
            font-family: 'Roboto', Arial, sans-serif;
            transition: border 0.2s, box-shadow 0.2s;
            box-shadow: 0 2px 8px rgba(23,70,162,0.07);
        }
        form input:focus, form select:focus {
            border-color: #1746a2;
            box-shadow: 0 4px 16px rgba(58,108,246,0.13);
            outline: none;
            background: #e0eafc;
        }
        form input[type="file"] {
            border: none;
            background: none;
            color: #1746a2;
            font-size: 1em;
            margin-bottom: 0.7em;
        }
        button[type="submit"], button[name] {
            background: linear-gradient(90deg,#1746a2 60%,#3a6cf6 100%);
            color: #fff;
            border: none;
            border-radius: 22px;
            padding: 1.2em 2.5em;
            font-size: 1.22em;
            font-weight: 900;
            margin-top: 0.5em;
            cursor: pointer;
            box-shadow: 0 6px 24px rgba(23,70,162,0.15);
            transition: background 0.2s, transform 0.2s, box-shadow 0.2s;
            letter-spacing: 1.2px;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 0.7em;
        }
        button[type="submit"]:hover, button[name]:hover {
            background: linear-gradient(90deg,#3a6cf6 60%,#1746a2 100%);
            transform: translateY(-2px) scale(1.05);
            box-shadow: 0 8px 32px rgba(58,108,246,0.13);
        }
        details {
            background: #f8fafc;
            border-radius: 18px;
            box-shadow: 0 2px 12px rgba(23,70,162,0.07);
            margin-bottom: 1.2em;
            padding: 1.2em 1.5em;
            transition: box-shadow 0.2s;
            animation: cardFadeIn 1s cubic-bezier(.23,1.01,.32,1) both;
        }
        details[open] {
            box-shadow: 0 8px 32px rgba(23,70,162,0.13);
        }
        summary {
            font-weight: 700;
            color: #1746a2;
            font-size: 1.13em;
            cursor: pointer;
            outline: none;
            display: flex;
            align-items: center;
            gap: 0.7em;
        }
        /* Scrollbar premium */
        ::-webkit-scrollbar {
            width: 10px;
            background: #e0eafc;
            border-radius: 10px;
        }
        ::-webkit-scrollbar-thumb {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            border-radius: 10px;
        }
        @media (max-width: 900px) {
            .form-row {
                flex-direction: column;
                gap: 1em 0;
            }
            .form-group {
                min-width: 100%;
            }
            .form-card {
                padding: 1.2em 1em 1em 1em;
            }
        }
    </style>
</head>
<body>
    <div class="logo-universidad">
        <img src="https://www.uniajc.edu.co/uniajc/firma/logoUNIAJC.png" alt="Logo UNIAJC">
    </div>
    <div id="particles-js"></div>
    <nav>
        <a href="panel_coordinacion.php"><i class="fa-solid fa-table-columns"></i> Gestión de Proyectos</a>
        <a href="#asignar"><i class="fa-solid fa-user-plus"></i> Asignar Directores y Jurados</a>
        <a href="#sustentar"><i class="fa-solid fa-calendar-check"></i> Programar Sustentaciones</a>
        <a href="#actas"><i class="fa-solid fa-file-pdf"></i> Generar Actas Finales</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Cerrar sesión</a>
    </nav>
    <div class="panel-container">
    <div class="logo">
        <i class="fa-solid fa-graduation-cap"></i>
    </div>
    <h2>Gestión de Proyectos</h2>
    <table>
        <tr>
            <th>ID</th>
            <th>Título</th>
            <th>Estudiante</th>
            <th>Estado</th>
        </tr>
        <?php foreach ($proyectos as $p): ?>
        <tr>
            <td style="font-weight:700;"><?php echo $p['id_proyecto']; ?></td>
            <td style="font-size:1.22em;"><?php echo htmlspecialchars($p['titulo']); ?></td>
            <td style="font-size:1.18em;"><?php echo htmlspecialchars($p['estudiante']); ?></td>
            <td><span class="badge"><?php echo htmlspecialchars($p['estado']); ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <!-- Formulario Asignar Director y Jurados -->
    <hr id="asignar">
    <h3><i class="fa-solid fa-user-plus"></i> Asignar Director y Jurados</h3>
    <?php if ($asignar_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $asignar_msg</div>"; ?>
    <div class="form-card">
        <form method="post">
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
                    <select name="id_proyecto" required>
                        <?php foreach ($proyectos as $p): ?>
                            <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-chalkboard-user"></i> Director:</label>
                    <select name="id_director" required>
                        <?php foreach ($directores as $d): ?>
                            <option value="<?php echo $d['id_director']; ?>"><?php echo $d['nombre_completo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fa-solid fa-user-tie"></i> Jurado 1:</label>
                    <select name="id_jurado1" required>
                        <?php foreach ($jurados as $j): ?>
                            <option value="<?php echo $j['id_jurado']; ?>"><?php echo $j['nombre_completo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-user-tie"></i> Jurado 2 (opcional):</label>
                    <select name="id_jurado2">
                        <option value="">-- Ninguno --</option>
                        <?php foreach ($jurados as $j): ?>
                            <option value="<?php echo $j['id_jurado']; ?>"><?php echo $j['nombre_completo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" name="asignar"><i class="fa-solid fa-user-plus"></i> Asignar</button>
            </div>
        </form>
    </div>

    <!-- Formulario Programar Sustentación -->
    <hr id="sustentar">
    <h3><i class="fa-solid fa-calendar-check"></i> Programar Sustentación</h3>
    <?php if ($sustentar_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $sustentar_msg</div>"; ?>
    <div class="form-card">
        <form method="post">
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
                    <select name="id_proyecto_sus" required>
                        <?php foreach ($proyectos as $p): ?>
                            <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-calendar-day"></i> Fecha:</label>
                    <input type="date" name="fecha" required>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-clock"></i> Hora:</label>
                    <input type="time" name="hora" required>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-location-dot"></i> Lugar:</label>
                    <input type="text" name="lugar" required>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" name="sustentar"><i class="fa-solid fa-calendar-check"></i> Programar</button>
            </div>
        </form>
    </div>

    <!-- Formulario Generar/Subir Acta Final -->
    <hr id="actas">
    <h3><i class="fa-solid fa-file-pdf"></i> Generar/Subir Acta Final</h3>
    <?php if ($acta_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $acta_msg</div>"; ?>
    <div class="form-card">
        <form method="post" enctype="multipart/form-data">
            <div class="form-row">
                <div class="form-group">
                    <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
                    <select name="id_proyecto_acta" required>
                        <?php foreach ($proyectos as $p): ?>
                            <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-star"></i> Promedio Final:</label>
                    <input type="number" name="promedio_final" min="0" max="5" step="0.01" required>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-file-pdf"></i> Archivo PDF:</label>
                    <input type="file" name="archivo_pdf" accept="application/pdf" required>
                </div>
                <div class="form-group">
                    <label><i class="fa-solid fa-comment-dots"></i> Observaciones:</label>
                    <input type="text" name="observaciones">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" name="acta"><i class="fa-solid fa-upload"></i> Subir Acta</button>
            </div>
        </form>
    </div>

    <!-- Formulario Crear Usuario Jurado/Director -->
    <hr>
    <h3><i class="fa-solid fa-user-plus"></i> Crear Usuario Jurado/Director</h3>
    <?php if ($crear_usuario_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $crear_usuario_msg</div>"; ?>
    <div class="form-card">
        <form method="post">
            <div class="form-row">
                <div class="form-group">
                    <label>Nombre:</label>
                    <input type="text" name="nombre" required>
                </div>
                <div class="form-group">
                    <label>Apellido:</label>
                    <input type="text" name="apellido" required>
                </div>
                <div class="form-group">
                    <label>Correo:</label>
                    <input type="email" name="correo" required>
                </div>
                <div class="form-group">
                    <label>Contraseña:</label>
                    <input type="password" name="contrasena" required>
                </div>
                <div class="form-group">
                    <label>Rol:</label>
                    <select name="rol_usuario" required onchange="mostrarExtra(this.value)">
                        <option value="">Seleccione...</option>
                        <option value="director">Director</option>
                        <option value="jurado">Jurado</option>
                    </select>
                </div>
                <div class="form-group">
                    <label id="label_extra" style="display:none;"></label>
                    <input type="text" name="extra" id="input_extra" style="display:none;">
                </div>
                <div class="form-group">
                    <label>Teléfono:</label>
                    <input type="text" name="telefono">
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" name="crear_usuario"><i class="fa-solid fa-user-plus"></i> Crear Usuario</button>
            </div>
        </form>
    </div>
    <script>
    function mostrarExtra(rol) {
        var label = document.getElementById('label_extra');
        var input = document.getElementById('input_extra');
        if (rol === 'director') {
            label.style.display = '';
            input.style.display = '';
            label.innerText = 'Especialidad:';
            input.placeholder = 'Especialidad';
        } else if (rol === 'jurado') {
            label.style.display = '';
            input.style.display = '';
            label.innerText = 'Área de conocimiento:';
            input.placeholder = 'Área de conocimiento';
        } else {
            label.style.display = 'none';
            input.style.display = 'none';
        }
    }
    </script>

    <!-- Auditoría y Seguimiento de Proyectos -->
    <hr>
    <h3><i class="fa-solid fa-magnifying-glass-chart"></i> Auditoría y Seguimiento de Proyectos</h3>
    <div style="margin-bottom:2em;">
        <?php foreach ($proyectos as $p): ?>
            <details style="margin-bottom:1.2em;">
                <summary style="font-weight:700;color:#1746a2;">
                    <span>
                        <strong>Estudiante:</strong> <?php echo htmlspecialchars($p['estudiante']); ?> |
                        <strong>Proyecto:</strong> <?php echo htmlspecialchars($p['titulo']); ?>
                    </span>
                </summary>
                <table style="margin-top:0.7em;">
                    <tr>
                        <th>Tipo</th>
                        <th>Detalle</th>
                        <th>Fecha</th>
                    </tr>
                    <?php foreach ($auditorias[$p['id_proyecto']] as $a): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($a['tipo']); ?></td>
                        <td><?php echo htmlspecialchars($a['detalle']); ?></td>
                        <td><?php echo htmlspecialchars($a['fecha']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <!-- Tabla de fases y observaciones -->
                <h4 style="margin-top:1.5em;color:#1746a2;">Fases y Observaciones</h4>
                <table>
                    <tr>
                        <th>Fase</th>
                        <th>Estado</th>
                        <th>Inicio</th>
                        <th>Fin</th>
                        <th>Observaciones</th>
                    </tr>
                    <?php foreach ($fases_proyectos[$p['id_proyecto']] as $fase): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($fase['nombre_fase']); ?></td>
                        <td><?php echo htmlspecialchars($fase['estado']); ?></td>
                        <td><?php echo htmlspecialchars($fase['fecha_inicio']); ?></td>
                        <td><?php echo htmlspecialchars($fase['fecha_fin']); ?></td>
                        <td><?php echo htmlspecialchars($fase['observaciones']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                <!-- Historial de auditoría -->
                <h4 style="margin-top:1.5em;color:#1746a2;">Historial de Auditoría</h4>
                <table>
                    <tr>
                        <th>Fecha</th>
                        <th>Evento</th>
                        <th>Usuario</th>
                        <th>Descripción</th>
                    </tr>
                    <?php foreach ($auditoria_historial[$p['id_proyecto']] as $aud): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($aud['fecha']); ?></td>
                        <td><?php echo htmlspecialchars($aud['evento']); ?></td>
                        <td><?php echo htmlspecialchars($aud['nombre_completo'] ?? 'Sistema'); ?></td>
                        <td><?php echo htmlspecialchars($aud['descripcion']); ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </details>
        <?php endforeach; ?>
    </div>
    </div>
</body>
</html>
