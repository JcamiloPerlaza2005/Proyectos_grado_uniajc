<?php
session_start();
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

// Obtener fases y observaciones de cada proyecto
$fases_proyectos = [];
// Verificar si la tabla fases_proyecto existe antes de consultar
$tabla_fases = pg_query($conn, "SELECT to_regclass('fases_proyecto') AS existe");
$existe_fases = $tabla_fases && ($row = pg_fetch_assoc($tabla_fases)) && $row['existe'];

foreach ($proyectos as $p) {
    $idp = $p['id_proyecto'];
    $fases_proyectos[$idp] = [];
    if ($existe_fases) {
        $q_fases = "SELECT nombre_fase, estado, fecha_inicio, fecha_fin, observaciones FROM fases_proyecto WHERE id_proyecto = $1 ORDER BY fecha_inicio";
        $r_fases = pg_query_params($conn, $q_fases, [$idp]);
        while ($r_fases && ($row = pg_fetch_assoc($r_fases))) {
            $fases_proyectos[$idp][] = $row;
        }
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

// --- Crear tabla de auditoría de eventos ---
$q_create_auditoria = "CREATE TABLE IF NOT EXISTS auditoria_proyectos (
    id_auditoria SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL,
    id_usuario INTEGER,
    evento VARCHAR(100) NOT NULL,
    descripcion TEXT,
    fecha TIMESTAMP DEFAULT NOW()
)";
pg_query($conn, $q_create_auditoria);

// --- Trigger para registrar entregas de archivos ---
$q_create_trigger_entregable = "
CREATE OR REPLACE FUNCTION auditoria_entregable()
RETURNS TRIGGER AS $$
BEGIN
    INSERT INTO auditoria_proyectos (id_proyecto, id_usuario, evento, descripcion)
    VALUES (NEW.id_proyecto, NULL, 'Entrega de archivo', CONCAT('Entregable: ', NEW.tipo, ', Archivo: ', NEW.nombre_archivo));
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS tr_auditoria_entregable ON entregables;
CREATE TRIGGER tr_auditoria_entregable
AFTER INSERT ON entregables
FOR EACH ROW EXECUTE PROCEDURE auditoria_entregable();
";
pg_query($conn, $q_create_trigger_entregable);

// --- Trigger para registrar evaluaciones ---
$q_create_trigger_evaluacion = "
CREATE OR REPLACE FUNCTION auditoria_evaluacion()
RETURNS TRIGGER AS $$
BEGIN
    INSERT INTO auditoria_proyectos (id_proyecto, id_usuario, evento, descripcion)
    VALUES (NEW.id_proyecto, NEW.id_jurado, 'Evaluación', CONCAT('Nota: ', NEW.nota, ', Comentario: ', NEW.comentario));
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS tr_auditoria_evaluacion ON evaluaciones;
CREATE TRIGGER tr_auditoria_evaluacion
AFTER INSERT ON evaluaciones
FOR EACH ROW EXECUTE PROCEDURE auditoria_evaluacion();
";
pg_query($conn, $q_create_trigger_evaluacion);

// --- Trigger para registrar asignaciones ---
$q_create_trigger_asignacion = "
CREATE OR REPLACE FUNCTION auditoria_asignacion()
RETURNS TRIGGER AS $$
BEGIN
    INSERT INTO auditoria_proyectos (id_proyecto, id_usuario, evento, descripcion)
    VALUES (NEW.id_proyecto, NULL, 'Asignación', CONCAT('Director: ', NEW.id_director, ', Jurado1: ', NEW.id_jurado1, ', Jurado2: ', COALESCE(NEW.id_jurado2::text, 'N/A')));
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS tr_auditoria_asignacion ON asignaciones;
CREATE TRIGGER tr_auditoria_asignacion
AFTER INSERT ON asignaciones
FOR EACH ROW EXECUTE PROCEDURE auditoria_asignacion();
";
pg_query($conn, $q_create_trigger_asignacion);

// --- Trigger para registrar cambios de estado en proyectos ---
$q_create_trigger_estado = "
CREATE OR REPLACE FUNCTION auditoria_estado_proyecto()
RETURNS TRIGGER AS $$
BEGIN
    IF NEW.estado <> OLD.estado THEN
        INSERT INTO auditoria_proyectos (id_proyecto, id_usuario, evento, descripcion)
        VALUES (NEW.id_proyecto, NULL, 'Cambio de estado', CONCAT('De: ', OLD.estado, ' a: ', NEW.estado));
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

DROP TRIGGER IF EXISTS tr_auditoria_estado_proyecto ON proyectos;
CREATE TRIGGER tr_auditoria_estado_proyecto
AFTER UPDATE ON proyectos
FOR EACH ROW EXECUTE PROCEDURE auditoria_estado_proyecto();
";
pg_query($conn, $q_create_trigger_estado);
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
            background: #1746a2;
            font-family: 'Roboto', 'Montserrat', Arial, sans-serif;
            margin: 0;
            position: relative;
            overflow-x: hidden;
        }
        .logo-universidad {
            width: 160px;
            height: 160px;
            margin: 2.5rem auto 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff; /* Fondo blanco */
            border-radius: 50%;
            box-shadow: 0 4px 24px rgba(23,70,162,0.18);
        }
        .logo-universidad img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
            background: #fff; /* Fondo blanco */
            border: 4px solid #1746a2;
        }
        #particles-js {
            display: none; /* Oculta partículas */
        }
        nav {
            background: #fff;
            box-shadow: 0 2px 12px rgba(23,70,162,0.07);
            border-radius: 0 0 18px 18px;
            padding: 18px 0 12px 0;
            display: flex;
            justify-content: center;
            gap: 2em;
            font-size: 1.08em;
            font-family: 'Montserrat', Arial, sans-serif;
            font-weight: 700;
            margin-bottom: 32px;
            z-index: 2;
            position: relative;
            border-bottom: 2px solid #1746a2;
        }
        nav a {
            color: #1746a2;
            text-decoration: none;
            transition: color 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.4em;
        }
        nav a:hover {
            color: #3a6cf6;
            text-decoration: underline;
        }
        .panel-container {
            background: #fff;
            border-radius: 28px;
            box-shadow: 0 12px 40px rgba(23,70,162,0.13), 0 1.5px 8px rgba(58,108,246,0.08);
            padding: 48px 38px 38px 38px;
            max-width: 900px;
            margin: 40px auto 40px auto;
            position: relative;
            z-index: 2;
            border: 2px solid #1746a2;
        }
        .logo {
            width: 90px;
            height: 90px;
            margin-bottom: 22px;
            border-radius: 50%;
            background: #1746a2;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 4px 24px rgba(23,70,162,0.13);
            margin-left: auto;
            margin-right: auto;
        }
        .logo i {
            color: #fff;
            font-size: 2.7rem;
        }
        h2, h3 {
            color: #1746a2;
            font-family: 'Montserrat', Arial, sans-serif;
            font-weight: 800;
            margin-bottom: 1.2em;
            letter-spacing: 0.5px;
        }
        h2 {
            font-size: 1.7rem;
        }
        h3 {
            font-size: 1.18rem;
            margin-top: 2.5em;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 2em;
            background: #f8fafc;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 2px 12px rgba(23,70,162,0.06);
        }
        th, td {
            padding: 0.85em 1em;
            text-align: left;
        }
        th {
            background: #1746a2;
            color: #fff;
            font-weight: 700;
            font-size: 1.05em;
        }
        tr:nth-child(even) {
            background: #e0eafc;
        }
        tr:nth-child(odd) {
            background: #f8fafc;
        }
        form {
            display: flex;
            flex-direction: column;
            gap: 1.1em;
            margin-bottom: 1.8em;
            margin-top: 1em;
        }
        label {
            color: #1746a2;
            font-weight: 600;
            margin-bottom: 0.2em;
            font-size: 1.05em;
        }
        select, input[type="text"], input[type="number"], input[type="date"], input[type="time"], input[type="file"] {
            padding: 0.7em 1em;
            border: 1.5px solid #1746a2;
            border-radius: 9px;
            font-size: 1.07em;
            background: #f8fafc;
            color: #1746a2;
            outline: none;
            transition: border 0.2s;
        }
        select:focus, input:focus {
            border: 1.5px solid #3a6cf6;
            background: #fff;
        }
        button[type="submit"], button[name] {
            background: #1746a2;
            color: #fff;
            border: none;
            border-radius: 13px;
            padding: 0.85em 0;
            font-size: 1.13em;
            font-weight: 700;
            margin-top: 0.5em;
            cursor: pointer;
            box-shadow: 0 2px 12px rgba(23,70,162,0.10);
            transition: background 0.2s, transform 0.2s;
            display: inline-block;
            margin: 0 auto;
        }
        button[type="submit"]:hover, button[name]:hover {
            background: #3a6cf6;
            color: #fff;
            transform: translateY(-2px);
        }
        .success {
            background: #e0f2fe;
            color: #1746a2;
            border: 1.5px solid #3a6cf6;
            border-radius: 9px;
            padding: 0.9em 1.2em;
            margin-bottom: 1.2em;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.7em;
            justify-content: center;
        }
        .success:before {
            content: "\f058";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #3a6cf6;
            font-size: 1.2rem;
        }
        .error {
            background: #f8d7da;
            color: #b71c1c;
            border: 1.5px solid #f5c6cb;
            border-radius: 9px;
            padding: 0.9em 1.2em;
            margin-bottom: 1.2em;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 0.7em;
            justify-content: center;
        }
        .error:before {
            content: "\f06a";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #e63946;
            font-size: 1.2rem;
        }
        @media (max-width: 900px) {
            .panel-container {
                padding: 18px 4vw 18px 4vw;
            }
            table, th, td {
                font-size: 0.98em;
            }
        }
        @media (max-width: 600px) {
            nav {
                flex-direction: column;
                gap: 1em;
                font-size: 1em;
                padding: 12px 0 8px 0;
            }
            .panel-container {
                padding: 10px 2vw 10px 2vw;
            }
            h2 { font-size: 1.15rem; }
            h3 { font-size: 1.05rem; }
            .logo {
                width: 60px;
                height: 60px;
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
            <td><?php echo $p['id_proyecto']; ?></td>
            <td><?php echo htmlspecialchars($p['titulo']); ?></td>
            <td><?php echo htmlspecialchars($p['estudiante']); ?></td>
            <td><?php echo htmlspecialchars($p['estado']); ?></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <hr id="asignar">
    <h3><i class="fa-solid fa-user-plus"></i> Asignar Director y Jurados</h3>
    <?php if ($asignar_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $asignar_msg</div>"; ?>
    <form method="post">
        <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
        <select name="id_proyecto" required>
            <?php foreach ($proyectos as $p): ?>
                <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
            <?php endforeach; ?>
        </select>
        <label><i class="fa-solid fa-chalkboard-user"></i> Director:</label>
        <select name="id_director" required>
            <?php foreach ($directores as $d): ?>
                <option value="<?php echo $d['id_director']; ?>"><?php echo $d['nombre_completo']; ?></option>
            <?php endforeach; ?>
        </select>
        <label><i class="fa-solid fa-user-tie"></i> Jurado 1:</label>
        <select name="id_jurado1" required>
            <?php foreach ($jurados as $j): ?>
                <option value="<?php echo $j['id_jurado']; ?>"><?php echo $j['nombre_completo']; ?></option>
            <?php endforeach; ?>
        </select>
        <label><i class="fa-solid fa-user-tie"></i> Jurado 2 (opcional):</label>
        <select name="id_jurado2">
            <option value="">-- Ninguno --</option>
            <?php foreach ($jurados as $j): ?>
                <option value="<?php echo $j['id_jurado']; ?>"><?php echo $j['nombre_completo']; ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" name="asignar"><i class="fa-solid fa-user-plus"></i> Asignar</button>
    </form>

    <hr id="sustentar">
    <h3><i class="fa-solid fa-calendar-check"></i> Programar Sustentación</h3>
    <?php if ($sustentar_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $sustentar_msg</div>"; ?>
    <form method="post">
        <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
        <select name="id_proyecto_sus" required>
            <?php foreach ($proyectos as $p): ?>
                <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
            <?php endforeach; ?>
        </select>
        <label><i class="fa-solid fa-calendar-day"></i> Fecha:</label>
        <input type="date" name="fecha" required>
        <label><i class="fa-solid fa-clock"></i> Hora:</label>
        <input type="time" name="hora" required>
        <label><i class="fa-solid fa-location-dot"></i> Lugar:</label>
        <input type="text" name="lugar" required>
        <button type="submit" name="sustentar"><i class="fa-solid fa-calendar-check"></i> Programar</button>
    </form>

    <hr id="actas">
    <h3><i class="fa-solid fa-file-pdf"></i> Generar/Subir Acta Final</h3>
    <?php if ($acta_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $acta_msg</div>"; ?>
    <form method="post" enctype="multipart/form-data">
        <label><i class="fa-solid fa-file-lines"></i> Proyecto:</label>
        <select name="id_proyecto_acta" required>
            <?php foreach ($proyectos as $p): ?>
                <option value="<?php echo $p['id_proyecto']; ?>"><?php echo $p['titulo']; ?></option>
            <?php endforeach; ?>
        </select>
        <label><i class="fa-solid fa-star"></i> Promedio Final:</label>
        <input type="number" name="promedio_final" min="0" max="5" step="0.01" required>
        <label><i class="fa-solid fa-file-pdf"></i> Archivo PDF:</label>
        <input type="file" name="archivo_pdf" accept="application/pdf" required>
        <label><i class="fa-solid fa-comment-dots"></i> Observaciones:</label>
        <input type="text" name="observaciones">
        <button type="submit" name="acta"><i class="fa-solid fa-upload"></i> Subir Acta</button>
    </form>

    <hr>
    <h3><i class="fa-solid fa-user-plus"></i> Crear Usuario Jurado/Director</h3>
    <?php if ($crear_usuario_msg) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $crear_usuario_msg</div>"; ?>
    <form method="post">
        <label>Nombre:</label>
        <input type="text" name="nombre" required>
        <label>Apellido:</label>
        <input type="text" name="apellido" required>
        <label>Correo:</label>
        <input type="email" name="correo" required>
        <label>Contraseña:</label>
        <input type="password" name="contrasena" required>
        <label>Rol:</label>
        <select name="rol_usuario" required onchange="mostrarExtra(this.value)">
            <option value="">Seleccione...</option>
            <option value="director">Director</option>
            <option value="jurado">Jurado</option>
        </select>
        <label id="label_extra" style="display:none;"></label>
        <input type="text" name="extra" id="input_extra" style="display:none;">
        <label>Teléfono:</label>
        <input type="text" name="telefono">
        <button type="submit" name="crear_usuario"><i class="fa-solid fa-user-plus"></i> Crear Usuario</button>
    </form>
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
            </details>
        <?php endforeach; ?>
    </div>
    </div>
</body>
</html>