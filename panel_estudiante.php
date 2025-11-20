<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'estudiante') {
    header('Location: login.php');
    exit;
}
include 'db_connect.php';

// Crear tabla auditoria_proyectos si no existe (antes de cualquier consulta)
$q_create_auditoria = "CREATE TABLE IF NOT EXISTS auditoria_proyectos (
    id_auditoria SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL,
    id_usuario INTEGER,
    evento VARCHAR(100) NOT NULL,
    descripcion TEXT,
    fecha TIMESTAMP DEFAULT NOW()
)";
pg_query($conn, $q_create_auditoria);

// Función para registrar notificación al estudiante
function notificar_estudiante($conn, $id_estudiante, $mensaje) {
    $q = "INSERT INTO notificaciones (id_usuario, mensaje, fecha, leido) VALUES ($1, $2, NOW(), false)";
    pg_query_params($conn, $q, [$id_estudiante, $mensaje]);
}

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$id_usuario = $_SESSION['id_usuario'];

// Obtener nombre completo del estudiante
$q_nombre = "SELECT nombre_completo FROM usuarios WHERE id_usuario = $1";
$r_nombre = pg_query_params($conn, $q_nombre, [$id_usuario]);
$nombre_estudiante = '';
if ($r_nombre && ($row_nombre = pg_fetch_assoc($r_nombre))) {
    $nombre_estudiante = $row_nombre['nombre_completo'];
}

// Obtener información del proyecto del estudiante
$q = "SELECT * FROM proyectos WHERE id_estudiante = $1";
$r = pg_query_params($conn, $q, [$id_usuario]);
$proyecto = $r ? pg_fetch_assoc($r) : null;

// --- NUEVO: Registrar proyecto si no existe ---
$mensaje_registro = '';
if (!$proyecto && $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['registrar_proyecto'])) {
    $titulo = trim($_POST['titulo'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $archivo = $_FILES['archivo_proyecto'] ?? null;

    if (strlen($titulo) < 5) {
        $mensaje_registro = "El título es demasiado corto.";
    } elseif (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
        $mensaje_registro = "Debe adjuntar un archivo Word o PDF.";
    } else {
        $nombre_archivo = basename($archivo['name']);
        $ext = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
        $permitidos = ['pdf', 'doc', 'docx'];
        if (!in_array($ext, $permitidos)) {
            $mensaje_registro = "Solo se permiten archivos PDF o Word.";
        } elseif ($archivo['size'] > 15*1024*1024) {
            $mensaje_registro = "El archivo supera el tamaño máximo permitido (15MB).";
        } else {
            $nombre_archivo = preg_replace('/[^a-zA-Z0-9_\.\-]/', '_', $nombre_archivo);
            if (!is_dir("uploads")) mkdir("uploads", 0775, true);
            $ruta_destino = "uploads/proyecto_" . $id_usuario . "_" . uniqid() . "_" . $nombre_archivo;
            if (move_uploaded_file($archivo['tmp_name'], $ruta_destino)) {
                $q_insert = "INSERT INTO proyectos (id_estudiante, titulo, descripcion, archivo, estado) VALUES ($1, $2, $3, $4, 'registrado')";
                $params = [$id_usuario, $titulo, $descripcion, $ruta_destino];
                $r_insert = pg_query_params($conn, $q_insert, $params);
                if ($r_insert) {
                    $mensaje_registro = "Proyecto registrado correctamente.";
                    // Recargar datos del proyecto
                    $q = "SELECT * FROM proyectos WHERE id_estudiante = $1";
                    $r = pg_query_params($conn, $q, [$id_usuario]);
                    $proyecto = $r ? pg_fetch_assoc($r) : null;
                } else {
                    $mensaje_registro = "Error al registrar el proyecto.";
                }
            } else {
                $mensaje_registro = "Error al subir el archivo.";
            }
        }
    }
}

// Subida de entregable
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['subir_entregable']) && $proyecto) {
    $tipo = $_POST['tipo'];
    $comentario = trim($_POST['comentario'] ?? '');
    $archivo = $_FILES['archivo'] ?? null;

    if ($archivo && $archivo['error'] === UPLOAD_ERR_OK) {
        $nombre_archivo = basename($archivo['name']);
        $ext = strtolower(pathinfo($nombre_archivo, PATHINFO_EXTENSION));
        $permitidos = ['pdf', 'doc', 'docx', 'zip', 'rar'];
        if (!in_array($ext, $permitidos)) {
            $mensaje = "Tipo de archivo no permitido.";
        } elseif ($archivo['size'] > 10*1024*1024) {
            $mensaje = "El archivo supera el tamaño máximo permitido (10MB).";
        } else {
            $nombre_archivo = preg_replace('/[^a-zA-Z0-9_\.\-]/', '_', $nombre_archivo);
            if (!is_dir("uploads")) mkdir("uploads", 0775, true);
            $ruta_destino = "uploads/" . uniqid() . "_" . $nombre_archivo;
            if (move_uploaded_file($archivo['tmp_name'], $ruta_destino)) {
                $q2 = "INSERT INTO entregables (nombre_archivo, tipo, observaciones, id_proyecto, archivo_url, fecha_subida) VALUES ($1, $2, $3, $4, $5, NOW())";
                $params2 = [$ruta_destino, $tipo, $comentario, $proyecto['id_proyecto'], $ruta_destino];
                $r2 = pg_query_params($conn, $q2, $params2);
                if ($r2) {
                    $mensaje = "Entregable subido correctamente.";
                    // Actualizar la lista de entregables inmediatamente después de subir
                    $entregables = [];
                    $q3 = "SELECT e.*, COALESCE(e.comentario_director,'') AS comentario_director, COALESCE(e.aprobado_director,false) AS aprobado_director,
                          COALESCE(ev.nota, NULL) AS nota_jurado, COALESCE(ev.comentario, '') AS comentario_jurado, COALESCE(ev.fecha, NULL) AS fecha_evaluacion
                   FROM entregables e
                   LEFT JOIN evaluaciones ev ON ev.id_proyecto = e.id_proyecto AND ev.id_jurado IS NOT NULL
                   WHERE e.id_proyecto = $1
                   ORDER BY e.fecha_subida DESC";
                    $r3 = pg_query_params($conn, $q3, [$proyecto['id_proyecto']]);
                    while ($r3 && ($row = pg_fetch_assoc($r3))) {
                        $entregables[] = $row;
                    }
                } else {
                    $mensaje = "Error al guardar el entregable: " . pg_last_error($conn);
                }
            } else {
                $mensaje = "Error al mover el archivo.";
            }
        }
    } else {
        $mensaje = "Archivo no válido.";
    }
}

// Obtener historial de entregables con versiones y retroalimentación
$entregables = [];
if ($proyecto) {
    $q3 = "SELECT e.*, 
                  COALESCE(e.comentario_director,'') AS comentario_director, 
                  COALESCE(e.aprobado_director,false) AS aprobado_director
           FROM entregables e
           WHERE e.id_proyecto = $1
           ORDER BY e.fecha_subida DESC";
    $r3 = pg_query_params($conn, $q3, [$proyecto['id_proyecto']]);
    while ($r3 && ($row = pg_fetch_assoc($r3))) {
        // Obtener la última evaluación del jurado para este entregable
        $q_eval = "SELECT nota, comentario, fecha FROM evaluaciones WHERE id_entregable = $1 ORDER BY fecha DESC LIMIT 1";
        $r_eval = pg_query_params($conn, $q_eval, [$row['id_entregable']]);
        if ($r_eval && ($row_eval = pg_fetch_assoc($r_eval))) {
            $row['nota_jurado'] = $row_eval['nota'];
            $row['comentario_jurado'] = $row_eval['comentario'];
            $row['fecha_evaluacion'] = $row_eval['fecha'];
            $row['calificado'] = true;
        } else {
            $row['nota_jurado'] = null;
            $row['comentario_jurado'] = '';
            $row['fecha_evaluacion'] = '';
            $row['calificado'] = false;
        }
        $entregables[] = $row;
    }
}

// Obtener fechas límite y sustentación
$fechas_limite = [];
if ($proyecto) {
    // Verificar si la tabla fechas_limite existe antes de consultar
    $tabla_fechas = pg_query($conn, "SELECT to_regclass('fechas_limite') AS existe");
    $existe_fechas = $tabla_fechas && ($row = pg_fetch_assoc($tabla_fechas)) && $row['existe'];
    if ($existe_fechas) {
        $q_fechas = "SELECT tipo, fecha_limite FROM fechas_limite WHERE id_proyecto = $1 ORDER BY fecha_limite ASC";
        $r_fechas = pg_query_params($conn, $q_fechas, [$proyecto['id_proyecto']]);
        while ($r_fechas && ($row = pg_fetch_assoc($r_fechas))) {
            $fechas_limite[] = $row;
        }
    }
}

// Obtener evaluaciones del proyecto (notas y retroalimentación)
$evaluaciones = [];
if ($proyecto) {
    $q_eval = "SELECT e.nota, e.comentario, e.fecha, u.nombre_completo AS evaluador, u.rol
               FROM evaluaciones e
               JOIN usuarios u ON e.id_jurado = u.id_usuario
               WHERE e.id_proyecto = $1
               ORDER BY e.fecha DESC";
    $r_eval = pg_query_params($conn, $q_eval, [$proyecto['id_proyecto']]);
    while ($r_eval && ($row = pg_fetch_assoc($r_eval))) {
        $evaluaciones[] = $row;
    }
}

// Obtener sustentación del proyecto
$sustentacion = null;
if ($proyecto) {
    $q_sus = "SELECT fecha, hora, lugar FROM sustentaciones WHERE id_proyecto = $1 ORDER BY fecha DESC LIMIT 1";
    $r_sus = pg_query_params($conn, $q_sus, [$proyecto['id_proyecto']]);
    $sustentacion = $r_sus ? pg_fetch_assoc($r_sus) : null;
}

// Obtener acta final del proyecto
$acta = null;
if ($proyecto) {
    $q_acta = "SELECT promedio_final, archivo_pdf, observaciones FROM actas WHERE id_proyecto = $1 ORDER BY id_acta DESC LIMIT 1";
    $r_acta = pg_query_params($conn, $q_acta, [$proyecto['id_proyecto']]);
    $acta = $r_acta ? pg_fetch_assoc($r_acta) : null;
}

// Listar notificaciones
$notificaciones = [];
$q4 = "SELECT * FROM notificaciones WHERE id_usuario = $1 ORDER BY fecha DESC LIMIT 10";
$r4 = pg_query_params($conn, $q4, [$id_usuario]);
while ($r4 && ($row = pg_fetch_assoc($r4))) {
    $notificaciones[] = $row;
}

// Obtener historial de auditoría del proyecto del estudiante
$auditoria_historial = [];
if ($proyecto) {
    $q_aud = "SELECT a.*, u.nombre_completo FROM auditoria_proyectos a LEFT JOIN usuarios u ON a.id_usuario = u.id_usuario WHERE a.id_proyecto = $1 ORDER BY a.fecha DESC";
    $r_aud = pg_query_params($conn, $q_aud, [$proyecto['id_proyecto']]);
    while ($r_aud && ($row = pg_fetch_assoc($r_aud))) {
        $auditoria_historial[] = $row;
    }
}

// Obtener nombre del director asignado
$nombre_director = '';
if ($proyecto) {
    $q_dir = "SELECT u.nombre_completo FROM asignaciones a JOIN usuarios u ON a.id_director = u.id_usuario WHERE a.id_proyecto = $1 LIMIT 1";
    $r_dir = pg_query_params($conn, $q_dir, [$proyecto['id_proyecto']]);
    if ($r_dir && ($row_dir = pg_fetch_assoc($r_dir))) {
        $nombre_director = $row_dir['nombre_completo'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel Estudiante</title>
    <link rel="stylesheet" href="assets/main.css">
    <!-- Google Fonts y FontAwesome para iconos y mejor tipografía -->
    <link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <style>
        body {
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            font-family: 'Montserrat', Arial, sans-serif;
            margin: 0;
            padding: 0;
            min-height: 100vh;
            position: relative;
        }
        .premium-bg {
            position: absolute;
            top: -120px;
            left: -120px;
            width: 500px;
            height: 500px;
            background: radial-gradient(circle, #3a6cf6 0%, #1746a2 80%);
            opacity: 0.10;
            border-radius: 50%;
            z-index: 0;
            filter: blur(18px);
        }
        .premium-bg2 {
            position: absolute;
            bottom: -140px;
            right: -140px;
            width: 400px;
            height: 400px;
            background: radial-gradient(circle, #1746a2 0%, #3a6cf6 80%);
            opacity: 0.09;
            border-radius: 50%;
            z-index: 0;
            filter: blur(14px);
        }
        .logo-universidad {
            width: 170px;
            height: 170px;
            margin: 2.5rem auto 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #1746a2 60%, #3a6cf6 100%);
            border-radius: 50%;
            box-shadow: 0 12px 48px rgba(23,70,162,0.22);
            border: 6px solid #fff;
            position: relative;
            z-index: 2;
            animation: logoPop 1.1s cubic-bezier(.23,1.01,.32,1) both;
        }
        @keyframes logoPop {
            0% { transform: scale(0.7); opacity: 0;}
            80% { transform: scale(1.08);}
            100% { transform: scale(1); opacity: 1;}
        }
        .logo-universidad img {
            width: 90%;
            height: 90%;
            object-fit: contain;
            border-radius: 50%;
            background: #fff;
            box-shadow: 0 2px 12px rgba(58,108,246,0.18);
        }
        nav {
            background: rgba(255,255,255,0.98);
            color: #1746a2;
            padding: 2rem 3rem;
            box-shadow: 0 12px 40px rgba(23,70,162,0.13), 0 1.5px 8px rgba(58,108,246,0.08);
            display: flex;
            flex-wrap: wrap;
            justify-content: flex-end;
            align-items: center;
            border-bottom: 5px solid #3a6cf6;
            border-radius: 0 0 32px 32px;
            position: relative;
            z-index: 2;
        }
        nav a {
            color: #1746a2;
            text-decoration: none;
            margin-left: 2.7rem;
            font-weight: 700;
            letter-spacing: 0.8px;
            font-size: 1.18rem;
            transition: color 0.2s, border-bottom 0.2s;
            position: relative;
            padding-bottom: 2px;
        }
        nav a:hover, nav a.active {
            color: #3a6cf6;
            border-bottom: 3px solid #3a6cf6;
        }
        nav span {
            margin-right: auto;
            font-weight: bold;
            color: #1746a2;
            font-size: 1.38rem;
            letter-spacing: 1.2px;
            display: flex;
            align-items: center;
        }
        nav span i {
            margin-right: 0.7rem;
            font-size: 1.3em;
        }
        .panel-container {
            background: rgba(255,255,255,0.98);
            max-width: 1200px;
            margin: 4rem auto 2.5rem auto;
            border-radius: 48px;
            box-shadow: 0 32px 96px rgba(23,70,162,0.22), 0 2px 12px rgba(58,108,246,0.10);
            padding: 4rem 5rem 3rem 5rem;
            position: relative;
            overflow: hidden;
            border: 5px solid #1746a2;
            animation: panelFadeIn 0.7s cubic-bezier(.4,0,.2,1);
            z-index: 2;
        }
        @keyframes panelFadeIn {
            0% { opacity: 0; transform: translateY(60px) scale(0.97);}
            80% { opacity: 0.9; }
            100% { opacity: 1; transform: translateY(0) scale(1);}
        }
        .panel-container::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: -22px;
            transform: translateX(-50%);
            width: 70%;
            height: 22px;
            background: radial-gradient(ellipse at center, rgba(23,70,162,0.13) 0%, rgba(23,70,162,0.01) 100%);
            border-radius: 50%;
            z-index: 1;
            pointer-events: none;
        }
        .section-divider {
            border: none;
            border-top: 3px dashed #3a6cf6;
            margin: 3rem 0 2.5rem 0;
        }
        .retroalimentacion-section, .notificaciones {
            margin-bottom: 2.5rem;
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 2.2rem;
            background: #f7f8fa;
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 4px 24px rgba(23,70,162,0.09);
            position: relative;
        }
        th, td {
            padding: 1.3rem 1.7rem;
            text-align: left;
        }
        th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            border-bottom: 3px solid #3a6cf6;
            letter-spacing: 0.8px;
            position: sticky;
            top: 0;
            z-index: 1;
        }
        tr:nth-child(even) td {
            background: #e0eafc;
        }
        tr:hover td {
            background: #c7d6f7;
            transition: background 0.2s;
        }
        .btn, button[type="submit"] {
            display: inline-block;
            background: linear-gradient(90deg,#1746a2 60%,#3a6cf6 100%);
            color: #fff;
            padding: 1rem 2.5rem;
            border-radius: 18px;
            text-decoration: none;
            font-size: 1.18rem;
            font-weight: 800;
            border: none;
            cursor: pointer;
            box-shadow: 0 4px 18px rgba(23,70,162,0.13);
            transition: background 0.2s, color 0.2s, box-shadow 0.2s, transform 0.15s;
        }
        .btn:hover, button[type="submit"]:hover {
            background: linear-gradient(90deg,#3a6cf6 60%,#1746a2 100%);
            color: #fff;
            box-shadow: 0 8px 32px rgba(58,108,246,0.13);
            transform: translateY(-2px) scale(1.05);
        }
        .btn:active, button[type="submit"]:active {
            transform: scale(0.97);
        }
        form {
            background: #f7f8fa;
            padding: 2.5rem 2rem;
            border-radius: 28px;
            box-shadow: 0 4px 18px rgba(23,70,162,0.09);
            margin-bottom: 2.5rem;
            margin-top: 1.5rem;
        }
        label {
            display: block;
            margin-top: 1.3rem;
            font-weight: 800;
            color: #1746a2;
            letter-spacing: 0.5px;
            font-size: 1.13rem;
        }
        input[type="file"], input[type="text"], select {
            width: 100%;
            padding: 1rem;
            margin-top: 0.4rem;
            border: 2px solid #3a6cf6;
            border-radius: 12px;
            font-size: 1.13rem;
            background: #fff;
            font-family: 'Montserrat', Arial, sans-serif;
            margin-bottom: 1rem;
            transition: border 0.2s, box-shadow 0.2s;
            color: #1746a2;
        }
        input[type="file"]:focus, input[type="text"]:focus, select:focus {
            border: 2px solid #1746a2;
            outline: none;
            box-shadow: 0 2px 8px rgba(23,70,162,0.10);
        }
        .success {
            background: linear-gradient(90deg, #e0f2fe 80%, #e0eafc 100%);
            color: #1746a2;
            border: 2px solid #3a6cf6;
            border-radius: 16px;
            padding: 1.5rem 2rem;
            margin-bottom: 1.7rem;
            font-weight: 800;
            box-shadow: 0 4px 18px rgba(27,94,32,0.08);
            display: flex;
            align-items: center;
            gap: 1rem;
            font-size: 1.18rem;
            transition: box-shadow 0.2s, transform 0.2s;
        }
        .success:hover {
            box-shadow: 0 8px 32px rgba(58,108,246,0.13);
            transform: scale(1.03);
        }
        .notificaciones {
            background: linear-gradient(90deg, #e0eafc 80%, #f7f8fa 100%);
            border-radius: 22px;
            padding: 2.5rem 2rem;
            margin-top: 3rem;
            box-shadow: 0 4px 18px rgba(23,70,162,0.08);
        }
        .notificaciones ul {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .notificaciones li {
            padding: 1.2rem 1rem;
            border-bottom: 2px solid #c7d6f7;
            color: #1746a2;
            font-size: 1.18rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .notificaciones li:last-child {
            border-bottom: none;
        }
        .notificaciones .no-leida {
            color: #e63946;
            font-weight: bold;
            margin-left: 0.7rem;
            background: #ffe5e5;
            border-radius: 8px;
            padding: 0.2rem 0.8rem;
            font-size: 1rem;
        }
        .notificaciones li:before {
            content: "\f0f3";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #3a6cf6;
            margin-right: 0.7rem;
            font-size: 1.25rem;
        }
        .badge {
            display: inline-block;
            padding: 0.45em 1.4em;
            font-size: 1.15em;
            font-weight: 800;
            border-radius: 16px;
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            margin-left: 0.7em;
            vertical-align: middle;
            box-shadow: 0 2px 8px rgba(58,108,246,0.13);
        }
        /* Responsive */
        @media (max-width: 1200px) {
            .panel-container {
                padding: 2rem 1rem;
            }
            table, th, td {
                font-size: 1.05rem;
            }
        }
        @media (max-width: 700px) {
            nav {
                flex-direction: column;
                align-items: flex-start;
                padding: 1rem 0.7rem;
                border-radius: 0 0 18px 18px;
            }
            nav a {
                margin: 0.5rem 0 0 0;
            }
            .panel-container {
                padding: 0.7rem 0.2rem;
            }
            .card {
                padding: 1.2rem 0.5rem;
            }
            table.entregables-seguimiento {
                font-size: 0.88rem;
                margin-bottom: 1.1rem;
            }
            table.entregables-seguimiento th, 
            table.entregables-seguimiento td {
                padding: 0.45rem 0.5rem;
            }
            @media (max-width: 700px) {
                table.entregables-seguimiento th, 
                table.entregables-seguimiento td {
                    padding: 0.35rem 0.3rem;
                    font-size: 0.82rem;
                }
            }
        }
        tr {
            transition: background 0.18s;
        }
        .section-divider {
            border: none;
            border-top: 2px dashed #3a6cf6;
            margin: 3rem 0 2.5rem 0;
        }
        .retroalimentacion-section {
            background: linear-gradient(90deg, #e0eafc 80%, #f7f8fa 100%);
            border-radius: 22px;
            padding: 2.8rem 2rem;
            margin-top: 3rem;
            box-shadow: 0 4px 18px rgba(23,70,162,0.08);
        }
        .retroalimentacion-section h3 {
            margin-bottom: 1.7rem;
        }
        .retro-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            background: #fff;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(23,70,162,0.04);
            margin-bottom: 1.7rem;
        }
        .retro-table th, .retro-table td {
            padding: 1.1rem 1.4rem;
            text-align: left;
        }
        .retro-table th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 800;
        }
        .retro-table tr:nth-child(even) td {
            background: #e0eafc;
        }
        .retro-table tr:hover td {
            background: #c7d6f7;
        }
        .no-retro {
            color: #b91c1c;
            font-weight: 700;
            padding: 1.2rem 0;
        }
        .aprobado-dir {
            font-weight: bold;
            color: #43a047;
        }
        .no-aprobado-dir {
            font-weight: bold;
            color: #e63946;
        }
        table.entregables-seguimiento {
            font-size: 0.88rem;
            margin-bottom: 1.1rem;
        }
        table.entregables-seguimiento th, 
        table.entregables-seguimiento td {
            padding: 0.45rem 0.5rem;
        }
        @media (max-width: 700px) {
            table.entregables-seguimiento th, 
            table.entregables-seguimiento td {
                padding: 0.35rem 0.3rem;
                font-size: 0.82rem;
            }
        }
    </style>
    <script>
    // Scroll automático a la sección de retroalimentación si el hash está presente
    document.addEventListener("DOMContentLoaded", function() {
        if (window.location.hash === "#retroalimentacion") {
            var el = document.getElementById("retroalimentacion");
            if (el) el.scrollIntoView({behavior: "smooth"});
        }
    });
    </script>
</head>
<body>
    <div class="premium-bg"></div>
    <div class="premium-bg2"></div>
    <div class="logo-universidad">
        <img src="https://www.uniajc.edu.co/uniajc/firma/logoUNIAJC.png" alt="Logo UNIAJC">
    </div>
    <nav>
        <span><i class="fa-solid fa-user-graduate"></i><?php echo htmlspecialchars($nombre_estudiante); ?></span>
        <a href="#" class="active"><i class="fa-solid fa-folder-open"></i> Mi Proyecto</a>
        <a href="#subir_entregable" onclick="document.getElementById('subir_entregable').scrollIntoView({behavior:'smooth'}); return false;"><i class="fa-solid fa-upload"></i> Subir Entregables</a>
        <a href="#retroalimentacion" onclick="document.getElementById('retroalimentacion').scrollIntoView({behavior:'smooth'}); return false;"><i class="fa-solid fa-clipboard-check"></i> Notas y Retroalimentación</a>
        <a href="#"><i class="fa-solid fa-calendar-days"></i> Fechas Límite</a>
        <a href="#notificaciones"><i class="fa-solid fa-bell"></i> Mensajes / Notificaciones</a>
        <a href="logout.php"><i class="fa-solid fa-sign-out-alt"></i> Cerrar sesión</a>
    </nav>
    <div class="panel-container">
    <h2><i class="fa-solid fa-folder-open"></i> Mi Proyecto</h2>
    <?php if ($proyecto): ?>
        <p><strong>Título:</strong> <?php echo htmlspecialchars($proyecto['titulo']); ?></p>
        <p><strong>Estado:</strong> <span class="badge"><?php echo htmlspecialchars($proyecto['estado']); ?></span></p>
        <?php if ($sustentacion): ?>
            <div class="success">
                <i class="fa-solid fa-calendar-check"></i>
                <strong>Sustentación programada:</strong>
                Fecha: <?php echo htmlspecialchars($sustentacion['fecha']); ?>,
                Hora: <?php echo htmlspecialchars($sustentacion['hora']); ?>,
                Lugar: <?php echo htmlspecialchars($sustentacion['lugar']); ?>
            </div>
        <?php endif; ?>
        <?php if ($acta): ?>
            <div class="success">
                <i class="fa-solid fa-file-pdf"></i>
                <strong>Acta final disponible:</strong>
                Promedio: <?php echo number_format($acta['promedio_final'],2); ?>,
                <a href="<?php echo htmlspecialchars($acta['archivo_pdf']); ?>" target="_blank" class="btn"><i class="fa-solid fa-download"></i> Descargar Acta PDF</a>
                <?php if ($acta['observaciones']) echo "<br><strong>Observaciones:</strong> " . htmlspecialchars($acta['observaciones']); ?>
            </div>
        <?php endif; ?>
        <!-- Formulario para subir entregables -->
        <form method="post" enctype="multipart/form-data" id="subir_entregable">
            <h3><i class="fa-solid fa-upload"></i> Subir Entregable</h3>
            <label>Tipo de entregable:</label>
            <select name="tipo" required>
                <option value="">Seleccione...</option>
                <option value="Avance">Avance</option>
                <option value="Informe Final">Informe Final</option>
                <option value="Sustentación">Sustentación</option>
                <option value="Otro">Otro</option>
            </select>
            <label>Observaciones / Comentario:</label>
            <input type="text" name="comentario" maxlength="255">
            <label>Archivo (PDF, Word, ZIP, RAR):</label>
            <input type="file" name="archivo" accept=".pdf,.doc,.docx,.zip,.rar" required>
            <button type="submit" name="subir_entregable"><i class="fa-solid fa-upload"></i> Subir Entregable</button>
        </form>
        <hr class="section-divider">
        <h3><i class="fa-solid fa-paperclip"></i> Entregables y Seguimiento</h3>
        <?php if ($mensaje) echo "<div class='success'>$mensaje</div>"; ?>
        <table class="entregables-seguimiento">
            <tr>
                <th>Archivo</th>
                <th>Tipo</th>
                <th>Fecha subida</th>
                <th>Observaciones</th>
                <th>Comentario Director</th>
                <th>Aprobado Director</th>
                <th>Aprobado Jurado</th>
                <th>Calificado</th>
                <th>Nota Jurado</th>
                <th>Comentario Jurado</th>
                <th>Fecha Evaluación</th>
            </tr>
            <?php foreach ($entregables as $e): ?>
            <tr>
                <td><a href="<?php echo htmlspecialchars($e['nombre_archivo']); ?>" target="_blank" class="btn">Descargar</a></td>
                <td><?php echo htmlspecialchars($e['tipo']); ?></td>
                <td><?php echo htmlspecialchars($e['fecha_subida']); ?></td>
                <td><?php echo htmlspecialchars($e['observaciones']); ?></td>
                <td><?php echo htmlspecialchars($e['comentario_director']); ?></td>
                <td><?php echo $e['aprobado_director'] ? '<span class="aprobado-dir">Sí</span>' : '<span class="no-aprobado-dir">No</span>'; ?></td>
                <td><?php echo isset($e['aprobado_jurado']) && $e['aprobado_jurado'] ? '<span class="aprobado-dir">Sí</span>' : '<span class="no-aprobado-dir">No</span>'; ?></td>
                <td><?php echo $e['calificado'] ? '<span style="color:#43a047;">Sí</span>' : '<span style="color:#e63946;">No</span>'; ?></td>
                <td><?php echo is_null($e['nota_jurado']) ? '-' : number_format($e['nota_jurado'],2); ?></td>
                <td><?php echo htmlspecialchars($e['comentario_jurado']); ?></td>
                <td><?php echo htmlspecialchars($e['fecha_evaluacion']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <h4><i class="fa-solid fa-calendar-days"></i> Fechas Límite y Sustentación</h4>
        <table>
            <tr>
                <th>Tipo</th>
                <th>Fecha límite</th>
            </tr>
            <?php foreach ($fechas_limite as $f): ?>
            <tr>
                <td><?php echo htmlspecialchars($f['tipo']); ?></td>
                <td><?php echo htmlspecialchars($f['fecha_limite']); ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if ($sustentacion): ?>
            <tr>
                <td><strong>Sustentación</strong></td>
                <td>
                    <?php echo htmlspecialchars($sustentacion['fecha']); ?>,
                    <?php echo htmlspecialchars($sustentacion['hora']); ?>,
                    <?php echo htmlspecialchars($sustentacion['lugar']); ?>
                </td>
            </tr>
            <?php endif; ?>
        </table>
        <hr class="section-divider">
        <h3><i class="fa-solid fa-magnifying-glass-chart"></i> Historial de Auditoría</h3>
        <table>
            <tr>
                <th>Fecha</th>
                <th>Evento</th>
                <th>Usuario</th>
                <th>Descripción</th>
            </tr>
            <?php foreach ($auditoria_historial as $aud): ?>
            <tr>
                <td><?php echo htmlspecialchars($aud['fecha']); ?></td>
                <td><?php echo htmlspecialchars($aud['evento']); ?></td>
                <td><?php echo htmlspecialchars($aud['nombre_completo'] ?? 'Sistema'); ?></td>
                <td><?php echo htmlspecialchars($aud['descripcion']); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <!-- ...resto del código... -->
        <!-- Sección de Notas y Retroalimentación -->
        <div class="retroalimentacion-section" id="retroalimentacion">
            <h3><i class="fa-solid fa-clipboard-check"></i> Notas y Retroalimentación</h3>
            <?php if (empty($evaluaciones) && empty($entregables)): ?>
                <div class="no-retro"><i class="fa-solid fa-circle-info"></i> Aún no tienes retroalimentación registrada.</div>
            <?php else: ?>
            <table class="retro-table">
                <tr>
                    <th>Evaluador</th>
                    <th>Rol</th>
                    <th>Nota</th>
                    <th>Tipo de entregable</th>
                    <th>Comentario</th>
                    <th>Fecha</th>
                </tr>
                <?php
                // Retroalimentación del director por cada entregable
                foreach ($entregables as $e) {
                    if (!empty($e['comentario_director']) || $e['aprobado_director']) {
                        echo "<tr>
                            <td>" . htmlspecialchars($nombre_director ?: 'Director') . "</td>
                            <td>Director</td>
                            <td>" . ($e['aprobado_director'] ? 'Aprobado' : 'No aprobado') . "</td>
                            <td>" . htmlspecialchars($e['tipo']) . "</td>
                            <td>" . htmlspecialchars($e['comentario_director']) . "</td>
                            <td>" . htmlspecialchars($e['fecha_subida']) . "</td>
                        </tr>";
                    }
                }
                // Retroalimentación del jurado (evaluaciones)
                foreach ($evaluaciones as $ev) {
                    // Buscar el tipo de entregable relacionado
                    $tipo_entregable = '';
                    foreach ($entregables as $e) {
                        if (!empty($e['fecha_evaluacion']) && $e['fecha_evaluacion'] == $ev['fecha']) {
                            $tipo_entregable = $e['tipo'];
                            break;
                        }
                    }
                    echo "<tr>
                        <td>" . htmlspecialchars($ev['evaluador']) . "</td>
                        <td>" . htmlspecialchars($ev['rol']) . "</td>
                        <td>" . (is_null($ev['nota']) ? '-' : number_format($ev['nota'],2)) . "</td>
                        <td>" . htmlspecialchars($tipo_entregable ?: '-') . "</td>
                        <td>" . htmlspecialchars($ev['comentario']) . "</td>
                        <td>" . htmlspecialchars($ev['fecha']) . "</td>
                    </tr>";
                }
                ?>
            </table>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php if ($mensaje_registro) echo "<div class='success'>$mensaje_registro</div>"; ?>
        <form method="post" enctype="multipart/form-data">
            <h3><i class="fa-solid fa-plus-circle"></i> Registrar mi proyecto</h3>
            <label>Título del proyecto:</label>
            <input type="text" name="titulo" required>
            <label>Descripción:</label>
            <input type="text" name="descripcion" required>
            <label>Archivo (Word o PDF):</label>
            <input type="file" name="archivo_proyecto" accept=".pdf,.doc,.docx" required>
            <button type="submit" name="registrar_proyecto"><i class="fa-solid fa-check"></i> Registrar Proyecto</button>
        </form>
    <?php endif; ?>

    <div class="notificaciones" id="notificaciones">
        <h3><i class="fa-solid fa-bell"></i> Notificaciones recientes</h3>
        <ul>
            <?php
            $noti_mostradas = 0;
            foreach ($notificaciones as $n):
                // Filtrar mensajes de error interno
                if (strpos($n['mensaje'], 'Error interno:') !== false) continue;
                $noti_mostradas++;
            ?>
                <li>
                    <span><i class="fa-regular fa-clock"></i> <?php echo htmlspecialchars($n['fecha']); ?>:</span>
                    <?php echo htmlspecialchars($n['mensaje']); ?>
                    <?php if (!$n['leida']) echo "<span class='no-leida'>(No leída)</span>"; ?>
                </li>
            <?php endforeach;
            if ($noti_mostradas === 0) echo "<li>No tienes notificaciones.</li>";
            ?>
        </ul>
    </div>
    </div>
    <!--
    Rol: Estudiante
    Acciones permitidas:
    - Registrar proyecto
    - Subir entregables
    - Ver retroalimentación, comentarios y calificaciones
    -->
</body>
</html>
