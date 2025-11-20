<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'director') {
    header('Location: login.php');
    exit;
}
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$id_director = $_SESSION['id_usuario'];

// Obtener proyectos asignados al director
$q = "SELECT p.id_proyecto, p.titulo, p.estado, u.nombre_completo AS estudiante
      FROM proyectos p
      JOIN estudiantes es ON p.id_estudiante = es.id_estudiante
      JOIN usuarios u ON es.id_estudiante = u.id_usuario
      JOIN asignaciones a ON a.id_proyecto = p.id_proyecto
      WHERE a.id_director = $1";
$r = pg_query_params($conn, $q, [$id_director]);
$proyectos = [];
$proyectos_ids = [];
while ($r && ($row = pg_fetch_assoc($r))) {
    $proyectos[] = $row;
    $proyectos_ids[] = $row['id_proyecto'];
}

// Validar acceso solo a proyectos asignados
$proyecto_sel = $_GET['proyecto'] ?? null;
if ($proyecto_sel && !in_array($proyecto_sel, $proyectos_ids)) {
    $proyecto_sel = null;
}

// Procesar comentarios y aprobación de entregables
$mensaje_entregable = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_entregable']) && $proyecto_sel) {
    $id_entregable = intval($_POST['id_entregable']);
    $comentario_dir = trim($_POST['comentario_dir'] ?? '');
    $aprobado_dir = isset($_POST['aprobado_dir']) ? 1 : 0;

    // Actualizar entregable with comentario y aprobación del director
    $q_upd = "UPDATE entregables SET comentario_director = $1, aprobado_director = $2 WHERE id_entregable = $3";
    $params_upd = [$comentario_dir, $aprobado_dir, $id_entregable];
    $r_upd = pg_query_params($conn, $q_upd, $params_upd);

    // Registrar historial de aprobación
    $q_hist = "INSERT INTO aprobaciones_entregable (id_entregable, id_director, aprobado, comentario, fecha) VALUES ($1, $2, $3, $4, NOW())";
    $params_hist = [$id_entregable, $id_director, $aprobado_dir, $comentario_dir];
    pg_query_params($conn, $q_hist, $params_hist);

    if ($r_upd) {
        $mensaje_entregable = "Entregable actualizado correctamente.";
        // Notificar al estudiante
        $noti_msg = "El director ha comentado o aprobado tu entregable.";
        notificar_estudiante($conn, $proyecto_sel, $noti_msg);
    } else {
        $mensaje_entregable = "Error al actualizar el entregable.";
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

// Obtener historial de entregables con versiones y retroalimentación
$entregables = [];
if ($proyecto_sel) {
    $q2 = "SELECT e.*, 
                  COALESCE(e.comentario_director,'') AS comentario_director, 
                  COALESCE(e.aprobado_director,false) AS aprobado_director
           FROM entregables e
           WHERE e.id_proyecto = $1
           ORDER BY e.fecha_subida DESC";
    $r2 = pg_query_params($conn, $q2, [$proyecto_sel]);
    while ($r2 && ($row2 = pg_fetch_assoc($r2))) {
        // Obtener la última evaluación del jurado para este entregable
        $q_eval = "SELECT nota, comentario, fecha FROM evaluaciones WHERE id_entregable = $1 ORDER BY fecha DESC LIMIT 1";
        $r_eval = pg_query_params($conn, $q_eval, [$row2['id_entregable']]);
        if ($r_eval && ($row_eval = pg_fetch_assoc($r_eval))) {
            $row2['nota_jurado'] = $row_eval['nota'];
            $row2['comentario_jurado'] = $row_eval['comentario'];
            $row2['fecha_evaluacion'] = $row_eval['fecha'];
        } else {
            $row2['nota_jurado'] = null;
            $row2['comentario_jurado'] = '';
            $row2['fecha_evaluacion'] = '';
        }
        $entregables[] = $row2;
    }
}

// Obtener fechas límite y sustentación
$fechas_limite = [];
if ($proyecto_sel) {
    $q_fechas = "SELECT tipo, fecha_limite FROM fechas_limite WHERE id_proyecto = $1 ORDER BY fecha_limite ASC";
    $r_fechas = pg_query_params($conn, $q_fechas, [$proyecto_sel]);
    while ($r_fechas && ($row = pg_fetch_assoc($r_fechas))) {
        $fechas_limite[] = $row;
    }
}

// Obtener sustentación del proyecto seleccionado
$sustentacion = null;
if ($proyecto_sel) {
    $q_sus = "SELECT fecha, hora, lugar FROM sustentaciones WHERE id_proyecto = $1 ORDER BY fecha DESC LIMIT 1";
    $r_sus = pg_query_params($conn, $q_sus, [$proyecto_sel]);
    $sustentacion = $r_sus ? pg_fetch_assoc($r_sus) : null;
}

// Obtener acta final del proyecto seleccionado
$acta = null;
if ($proyecto_sel) {
    $q_acta = "SELECT promedio_final, archivo_pdf, observaciones FROM actas WHERE id_proyecto = $1 ORDER BY id_acta DESC LIMIT 1";
    $r_acta = pg_query_params($conn, $q_acta, [$proyecto_sel]);
    $acta = $r_acta ? pg_fetch_assoc($r_acta) : null;
}

// Obtener historial de aprobaciones por entregable
function obtener_historial_aprobaciones($conn, $id_entregable) {
    $historial = [];
    $q = "SELECT aprobado, comentario, fecha FROM aprobaciones_entregable WHERE id_entregable = $1 ORDER BY fecha DESC";
    $r = pg_query_params($conn, $q, [$id_entregable]);
    while ($r && ($row = pg_fetch_assoc($r))) {
        $historial[] = $row;
    }
    return $historial;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel Director</title>
    <link rel="stylesheet" href="assets/main.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css?family=Montserrat:700,800|Roboto:400,500,700&display=swap" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            font-family: 'Roboto', 'Montserrat', Arial, sans-serif;
            margin: 0;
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
        .logo-universidad {
            width: 160px;
            height: 160px;
            margin: 2.5rem auto 1.5rem auto;
            display: flex;
            align-items: center;
            justify-content: center;
            background: linear-gradient(135deg, #1746a2 60%, #3a6cf6 100%);
            border-radius: 50%;
            box-shadow: 0 8px 32px rgba(23,70,162,0.18);
            border: 5px solid #fff;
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
            width: 100%;
            height: 100%;
            object-fit: contain;
            border-radius: 50%;
            background: #fff;
            border: 4px solid #1746a2;
            box-shadow: 0 2px 12px rgba(58,108,246,0.18);
        }
        nav {
            background: rgba(255,255,255,0.98);
            box-shadow: 0 8px 32px rgba(23,70,162,0.13);
            border-radius: 0 0 24px 24px;
            padding: 22px 0 16px 0;
            display: flex;
            justify-content: center;
            gap: 2em;
            font-size: 1.13em;
            font-family: 'Montserrat', Arial, sans-serif;
            font-weight: 700;
            margin-bottom: 38px;
            z-index: 2;
            position: relative;
            border-bottom: 3px solid #1746a2;
        }
        nav a {
            color: #1746a2;
            text-decoration: none;
            transition: color 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 0.4em;
            font-size: 1.09em;
            font-weight: 700;
            letter-spacing: 0.5px;
            padding-bottom: 2px;
        }
        nav a:hover {
            color: #3a6cf6;
            text-decoration: underline;
        }
        .panel-container {
            background: rgba(255,255,255,0.92);
            border-radius: 54px;
            box-shadow: 0 48px 128px rgba(23,70,162,0.32), 0 4px 24px rgba(58,108,246,0.15);
            padding: 90px 110px 70px 110px;
            max-width: 1500px;
            margin: 56px auto 56px auto;
            position: relative;
            z-index: 2;
            border: 4px solid #1746a2;
            animation: panelFadeIn 1.1s cubic-bezier(.23,1.01,.32,1) both;
            overflow: hidden;
            backdrop-filter: blur(2px);
        }
        .panel-container::before {
            content: "";
            position: absolute;
            top: -80px; left: -80px;
            width: 420px; height: 420px;
            background: radial-gradient(circle, #3a6cf6 0%, #1746a2 80%);
            opacity: 0.10;
            border-radius: 50%;
            z-index: 0;
            filter: blur(22px);
        }
        .panel-container::after {
            content: "";
            position: absolute;
            left: 50%;
            bottom: -38px;
            transform: translateX(-50%);
            width: 85%;
            height: 38px;
            background: radial-gradient(ellipse at center, rgba(23,70,162,0.22) 0%, rgba(23,70,162,0.01) 100%);
            border-radius: 50%;
            z-index: 1;
            pointer-events: none;
        }
        .panel-header {
            background: rgba(224,234,252,0.85);
            border-radius: 38px;
            box-shadow: 0 8px 32px rgba(23,70,162,0.13);
            padding: 3em 2.5em 1.5em 2.5em;
            margin-bottom: 2.7em;
            text-align: center;
            position: relative;
            z-index: 2;
            border: 2px solid #3a6cf6;
        }
        .panel-header h2 {
            font-size: 2.7rem;
            font-weight: 900;
            color: #1746a2;
            margin-bottom: 0.5em;
            letter-spacing: 1.5px;
            text-shadow: 0 2px 12px rgba(23,70,162,0.07);
        }
        .panel-header .logo {
            margin-bottom: 0.7em;
            box-shadow: 0 4px 24px rgba(23,70,162,0.13);
        }
        .section-divider {
            border: none;
            border-top: 3px dotted #3a6cf6;
            margin: 2.7em 0 2.2em 0;
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 2em;
            background: rgba(248,250,252,0.97);
            border-radius: 22px;
            overflow: hidden;
            box-shadow: 0 8px 32px rgba(23,70,162,0.13);
            position: relative;
            border: 2px solid #e0eafc;
        }
        th, td {
            padding: 1.1em 1.4em;
            text-align: left;
        }
        th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            font-size: 1.13em;
            border-bottom: 2px solid #3a6cf6;
            letter-spacing: 0.7px;
        }
        tr:nth-child(even) td {
            background: #e0eafc;
        }
        tr:nth-child(odd) td {
            background: #f8fafc;
        }
        table.entregables-director {
            font-size: 0.93rem;
            margin-bottom: 1.1rem;
        }
        table.entregables-director th, 
        table.entregables-director td {
            padding: 0.55rem 0.8rem;
        }
        @media (max-width: 700px) {
            .panel-container {
                padding: 10px 2vw 10px 2vw;
                border-radius: 18px;
            }
            table.entregables-director th, 
            table.entregables-director td {
                padding: 0.28rem 0.2rem;
                font-size: 0.75rem;
            }
        }
        .aprobacion-card {
            display: inline-block;
            background: linear-gradient(90deg, #e0eafc 80%, #f8fafc 100%);
            border-radius: 15px;
            box-shadow: 0 2px 12px rgba(23,70,162,0.09);
            margin: 0.25em 0.7em 0.25em 0;
            padding: 0.75em 1.3em;
            font-size: 1.09em;
            color: #1746a2;
            vertical-align: middle;
            font-family: 'Montserrat', Arial, sans-serif;
            border: 1.5px solid #3a6cf6;
        }
        .aprobacion-card .estado {
            font-weight: bold;
            margin-right: 0.7em;
            font-size: 1.13em;
        }
        .aprobacion-card .comentario {
            color: #1746a2;
            margin-right: 0.7em;
            font-style: italic;
        }
        .aprobacion-card .fecha {
            color: #3a6cf6;
            font-size: 0.97em;
        }
        .success {
            background: linear-gradient(90deg, #e0f2fe 80%, #e0eafc 100%);
            color: #1746a2;
            border: 2px solid #3a6cf6;
            border-radius: 18px;
            padding: 1.5em 2.2em;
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
        .btn {
            display: inline-block;
            background: linear-gradient(90deg,#1746a2 60%,#3a6cf6 100%);
            color: #fff;
            padding: 0.7rem 1.5rem;
            border-radius: 12px;
            text-decoration: none;
            font-size: 1.08rem;
            font-weight: 700;
            box-shadow: 0 2px 8px rgba(23,70,162,0.10);
            transition: background 0.2s, color 0.2s, transform 0.15s;
            border: none;
            cursor: pointer;
            letter-spacing: 0.5px;
        }
        .btn:hover {
            background: linear-gradient(90deg,#3a6cf6 60%,#1746a2 100%);
            color: #fff;
            transform: scale(1.06);
        }
        .tabla-aprobaciones {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin: 1em 0 1em 0;
            background: rgba(248,250,252,0.97);
            border-radius: 18px;
            box-shadow: 0 4px 18px rgba(23,70,162,0.09);
            border: 2px solid #e0eafc;
            font-size: 1.05em;
            overflow: hidden;
        }
        .tabla-aprobaciones th, .tabla-aprobaciones td {
            padding: 0.85em 1.2em;
            text-align: left;
            border-bottom: 1.5px solid #e0eafc;
        }
        .tabla-aprobaciones th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 800;
            font-size: 1.08em;
            border-bottom: 2px solid #3a6cf6;
            letter-spacing: 0.7px;
        }
        .tabla-aprobaciones tr:last-child td {
            border-bottom: none;
        }
        .tabla-aprobaciones tr:nth-child(even) td {
            background: #e0eafc;
        }
        .tabla-aprobaciones tr:nth-child(odd) td {
            background: #f8fafc;
        }
        .tabla-aprobaciones .estado-aprobado {
            color: #43a047;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 0.5em;
        }
        .tabla-aprobaciones .estado-aprobado:before {
            content: "\f058";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #43a047;
            font-size: 1.1em;
        }
        .tabla-aprobaciones .estado-no {
            color: #e63946;
            font-weight: bold;
            display: flex;
            align-items: center;
            gap: 0.5em;
        }
        .tabla-aprobaciones .estado-no:before {
            content: "\f057";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            color: #e63946;
            font-size: 1.1em;
        }
        .tabla-aprobaciones .comentario {
            font-style: italic;
            color: #1746a2;
        }
        .tabla-aprobaciones .fecha {
            color: #3a6cf6;
            font-size: 0.97em;
        }
    </style>
</head>
<body>
    <div class="premium-bg"></div>
    <div class="premium-bg2"></div>
    <div class="logo-universidad">
        <img src="https://www.uniajc.edu.co/uniajc/firma/logoUNIAJC.png" alt="Logo UNIAJC">
    </div>
    <nav>
        <a href="panel_director.php"><i class="fa-solid fa-table-columns"></i> Proyectos Asignados</a>
        <a href="logout.php"><i class="fa-solid fa-right-from-bracket"></i> Cerrar sesión</a>
    </nav>
    <div class="panel-container">
        <div class="panel-header">
            <div class="logo">
                <i class="fa-solid fa-graduation-cap"></i>
            </div>
            <h2>Proyectos Asignados</h2>
        </div>
        <table>
            <tr>
                <th>Título</th>
                <th>Estudiante</th>
                <th>Estado</th>
                <th>Ver Entregables</th>
            </tr>
            <?php foreach ($proyectos as $p): ?>
            <tr>
                <td><?php echo htmlspecialchars($p['titulo']); ?></td>
                <td><?php echo htmlspecialchars($p['estudiante']); ?></td>
                <td><?php echo htmlspecialchars($p['estado']); ?></td>
                <td><a href="?proyecto=<?php echo $p['id_proyecto']; ?>" class="btn"><i class="fa-solid fa-eye"></i> Ver</a></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php if ($proyecto_sel): ?>
            <hr class="section-divider">
            <?php if ($sustentacion): ?>
                <div class="success">
                    <i class="fa-solid fa-calendar-check"></i>
                    <strong>Sustentación:</strong>
                    Fecha: <?php echo htmlspecialchars($sustentacion['fecha']); ?>,
                    Hora: <?php echo htmlspecialchars($sustentacion['hora']); ?>,
                    Lugar: <?php echo htmlspecialchars($sustentacion['lugar']); ?>
                </div>
            <?php endif; ?>
            <?php if ($acta): ?>
                <div class="success">
                    <i class="fa-solid fa-file-pdf"></i>
                    <strong>Acta final:</strong>
                    Promedio: <?php echo number_format($acta['promedio_final'],2); ?>,
                    <a href="<?php echo htmlspecialchars($acta['archivo_pdf']); ?>" target="_blank" class="btn"><i class="fa-solid fa-download"></i> Descargar Acta PDF</a>
                    <?php if ($acta['observaciones']) echo "<br><strong>Observaciones:</strong> " . htmlspecialchars($acta['observaciones']); ?>
                </div>
            <?php endif; ?>
            <?php
            // Obtener datos del proyecto principal
            $q_proy = "SELECT archivo FROM proyectos WHERE id_proyecto = $1";
            $r_proy = pg_query_params($conn, $q_proy, [$proyecto_sel]);
            $archivo_principal = '';
            if ($r_proy && ($rowp = pg_fetch_assoc($r_proy))) {
                $archivo_principal = $rowp['archivo'];
            }
            ?>
            <h3><i class="fa-solid fa-file-lines"></i> Entregables del Proyecto</h3>
            <?php if ($mensaje_entregable) echo "<div class='success'><i class='fa-solid fa-circle-check'></i> $mensaje_entregable</div>"; ?>
            <table class="entregables-director">
                <tr>
                    <th>Archivo</th>
                    <th>Tipo</th>
                    <th>Fecha subida</th>
                    <th>Observaciones</th>
                    <th>Comentario Director</th>
                    <th>Aprobado</th>
                    <th>Nota Jurado</th>
                    <th>Comentario Jurado</th>
                    <th>Fecha Evaluación</th>
                    <th>Acción</th>
                </tr>
                <?php if ($archivo_principal && file_exists($archivo_principal)): ?>
                <tr>
                    <td>
                        <a href="<?php echo htmlspecialchars($archivo_principal); ?>" download class="btn">
                            <i class="fa-solid fa-download"></i> Descargar Proyecto
                        </a>
                    </td>
                    <td><strong>Proyecto Principal</strong></td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>-</td>
                </tr>
                <?php endif; ?>
                <?php foreach ($entregables as $e): ?>
                <tr>
                    <td>
                        <?php if (file_exists($e['nombre_archivo'])): ?>
                        <a href="<?php echo htmlspecialchars($e['nombre_archivo']); ?>" download class="btn">
                            <i class="fa-solid fa-download"></i> Descargar
                        </a>
                        <?php else: ?>
                        <span style="color:#b91c1c;">Archivo no encontrado</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($e['tipo']); ?></td>
                    <td><?php echo htmlspecialchars($e['fecha_subida']); ?></td>
                    <td><?php echo htmlspecialchars($e['observaciones']); ?></td>
                    <td>
                        <form method="post" style="display:inline;">
                            <input type="hidden" name="id_entregable" value="<?php echo $e['id_entregable']; ?>">
                            <input type="text" name="comentario_dir" value="<?php echo htmlspecialchars($e['comentario_director']); ?>" placeholder="Comentario del director" style="width:140px;">
                    </td>
                    <td>
                            <input type="checkbox" name="aprobado_dir" value="1" <?php if ($e['aprobado_director']) echo 'checked'; ?>> Aprobado
                    </td>
                    <td><?php echo is_null($e['nota_jurado']) ? '-' : number_format($e['nota_jurado'],2); ?></td>
                    <td><?php echo htmlspecialchars($e['comentario_jurado']); ?></td>
                    <td><?php echo htmlspecialchars($e['fecha_evaluacion']); ?></td>
                    <td>
                            <button type="submit" name="actualizar_entregable" class="btn"><i class="fa-solid fa-save"></i> Guardar</button>
                        </form>
                    </td>
                </tr>
                <tr>
                    <td colspan="10" style="background:#f1f5fa;">
                        <strong>Historial de aprobaciones:</strong>
                        <?php
                        $historial = obtener_historial_aprobaciones($conn, $e['id_entregable']);
                        if (empty($historial)) {
                            echo "<span style='color:#b91c1c; margin-left:0.7em;'>Sin historial</span>";
                        } else {
                            echo '<table class="tabla-aprobaciones">';
                            echo '<tr><th>Estado</th><th>Comentario</th><th>Fecha</th></tr>';
                            foreach ($historial as $h) {
                                $estado = $h['aprobado']
                                    ? "<span class='estado-aprobado'>Aprobado</span>"
                                    : "<span class='estado-no'>No aprobado</span>";
                                echo "<tr>
                                    <td>$estado</td>
                                    <td class='comentario'>" . htmlspecialchars($h['comentario']) . "</td>
                                    <td class='fecha'>" . htmlspecialchars($h['fecha']) . "</td>
                                </tr>";
                            }
                            echo '</table>';
                        }
                        ?>
                    </td>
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
        <?php endif; ?>
    </div>
    <!-- Elimina el script de partículas -->
</body>
</html>
