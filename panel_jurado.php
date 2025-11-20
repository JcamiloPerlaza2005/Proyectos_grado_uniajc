<?php
session_start();
if (!isset($_SESSION['rol']) || $_SESSION['rol'] !== 'jurado') {
    header('Location: login.php');
    exit;
}
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$id_jurado = $_SESSION['id_usuario'];

// Obtener proyectos asignados al jurado
$q = "SELECT p.id_proyecto, p.titulo, p.estado, u.nombre_completo AS estudiante
      FROM proyectos p
      JOIN estudiantes es ON p.id_estudiante = es.id_estudiante
      JOIN usuarios u ON es.id_estudiante = u.id_usuario
      JOIN asignaciones a ON a.id_proyecto = p.id_proyecto
      WHERE a.id_jurado1 = $1 OR a.id_jurado2 = $1";
$r = pg_query_params($conn, $q, [$id_jurado]);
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

$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['calificar_entregable']) && $proyecto_sel) {
    $id_entregable = intval($_POST['id_entregable']);
    $nota = floatval($_POST['nota']);
    $comentario = trim($_POST['comentario']);
    $aprobado_jurado = isset($_POST['aprobado_jurado']) ? 1 : 0;

    if ($nota < 0 || $nota > 5) {
        $mensaje = "La nota debe estar entre 0 y 5.";
    } elseif (strlen($comentario) < 3) {
        $mensaje = "El comentario es obligatorio y debe ser más descriptivo.";
    } else {
        // Registrar evaluación en la tabla evaluaciones
        $q2 = "INSERT INTO evaluaciones (id_proyecto, id_entregable, id_jurado, nota, comentario, fecha) VALUES ($1, $2, $3, $4, $5, NOW())";
        $params2 = [$proyecto_sel, $id_entregable, $id_jurado, $nota, $comentario];
        $r2 = pg_query_params($conn, $q2, $params2);

        // Actualizar entregable con nota, comentario y aprobación del jurado
        $q_upd = "UPDATE entregables SET nota_jurado = $1, comentario_jurado = $2, fecha_evaluacion = NOW(), calificado = true, aprobado_jurado = $3 WHERE id_entregable = $4";
        $params_upd = [$nota, $comentario, $aprobado_jurado, $id_entregable];
        $r_upd = pg_query_params($conn, $q_upd, $params_upd);

        if ($r2 && $r_upd) {
            $mensaje = "Calificación y comentario enviados.";
            // Notificar al estudiante
            $noti_msg = "El jurado ha calificado y comentado tu entregable.";
            notificar_estudiante($conn, $proyecto_sel, $noti_msg);
        } else {
            $mensaje = "Error al guardar la calificación.";
        }
    }
}

// El jurado solo puede calificar y comentar en la sección "Evaluar Proyecto".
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

function notificar_estudiante($conn, $id_proyecto, $mensaje) {
    $q = "SELECT id_estudiante FROM proyectos WHERE id_proyecto = $1";
    $r = pg_query_params($conn, $q, [$id_proyecto]);
    if ($r && ($row = pg_fetch_assoc($r))) {
        $id_estudiante = $row['id_estudiante'];
        $q2 = "INSERT INTO notificaciones (id_usuario, mensaje, fecha, leido) VALUES ($1, $2, NOW(), false)";
        pg_query_params($conn, $q2, [$id_estudiante, $mensaje]);
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Panel Jurado</title>
    <link rel="stylesheet" href="assets/main.css">
    <style>
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            font-family: 'Montserrat', Arial, sans-serif;
            margin: 0;
            padding: 0;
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
            filter: blur(14px);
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
        .panel-container {
            background: rgba(255,255,255,0.98);
            max-width: 1600px;
            margin: 4rem auto 2.5rem auto;
            border-radius: 70px;
            box-shadow: 0 64px 180px rgba(23,70,162,0.28), 0 8px 32px rgba(58,108,246,0.13);
            padding: 110px 140px 80px 140px;
            position: relative;
            overflow: hidden;
            border: 6px solid #1746a2;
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
        h2, h3 {
            color: #1746a2;
            margin-bottom: 1.2rem;
            letter-spacing: 1px;
            font-weight: 800;
        }
        h2 {
            font-size: 2.1rem;
            text-shadow: 0 1px 0 #fff, 0 2px 8px rgba(23,70,162,0.07);
        }
        h3 {
            font-size: 1.18rem;
            margin-top: 2.5em;
        }
        table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            margin-bottom: 2rem;
            background: #f7f8fa;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 4px 24px rgba(23,70,162,0.09);
            position: relative;
            border: 2px solid #e0eafc;
        }
        th, td {
            padding: 1.2rem 1.5rem;
            text-align: left;
        }
        th {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            border-bottom: 3px solid #3a6cf6;
            letter-spacing: 0.8px;
            font-size: 1.13rem;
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
        input[type="number"], input[type="text"] {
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
        input[type="number"]:focus, input[type="text"]:focus {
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
        .success i {
            font-size: 1.1em;
        }
        @media (max-width: 1200px) {
            .panel-container {
                padding: 2rem 1rem;
            }
            table, th, td {
                font-size: 1.05rem;
            }
        }
        @media (max-width: 1600px) {
            .panel-container {
                padding: 60px 4vw 60px 4vw;
                border-radius: 48px;
            }
        }
        @media (max-width: 900px) {
            .panel-container {
                padding: 32px 3vw 32px 3vw;
                border-radius: 32px;
                max-width: 98vw;
            }
        }
        @media (max-width: 600px) {
            .panel-container {
                padding: 10px 2vw 10px 2vw;
                border-radius: 18px;
            }
        }
        tr {
            transition: background 0.18s;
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
        <a href="panel_jurado.php">Proyectos Asignados</a>
        <a href="logout.php">Cerrar sesión</a>
    </nav>
    <div class="panel-container">
    <h2>Proyectos Asignados</h2>
    <table>
        <tr>
            <th>Título</th>
            <th>Estudiante</th>
            <th>Estado</th>
            <th>Evaluar</th>
        </tr>
        <?php foreach ($proyectos as $p): ?>
        <tr>
            <td><?php echo htmlspecialchars($p['titulo']); ?></td>
            <td><?php echo htmlspecialchars($p['estudiante']); ?></td>
            <td><?php echo htmlspecialchars($p['estado']); ?></td>
            <td><a href="?proyecto=<?php echo $p['id_proyecto']; ?>" class="btn">Evaluar</a></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php if ($proyecto_sel): ?>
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
        <h3>Entregables del Proyecto</h3>
        <table>
            <tr>
                <th>Archivo</th>
                <th>Tipo</th>
                <th>Fecha subida</th>
                <th>Observaciones</th>
                <th>Comentario Director</th>
                <th>Aprobado Director</th>
                <th>Nota Jurado</th>
                <th>Comentario Jurado</th>
                <th>Fecha Evaluación</th>
                <th>Acción</th>
            </tr>
            <?php if ($archivo_principal && file_exists($archivo_principal)): ?>
            <tr>
                <td>
                    <a href="<?php echo htmlspecialchars($archivo_principal); ?>" download class="btn">
                        Descargar Proyecto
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
                <form method="post" style="margin:0;">
                <td>
                    <?php if (file_exists($e['nombre_archivo'])): ?>
                    <a href="<?php echo htmlspecialchars($e['nombre_archivo']); ?>" download class="btn">
                        Descargar
                    </a>
                    <?php else: ?>
                    <span style="color:#b91c1c;">Archivo no encontrado</span>
                    <?php endif; ?>
                </td>
                <td><?php echo htmlspecialchars($e['tipo']); ?></td>
                <td><?php echo htmlspecialchars($e['fecha_subida']); ?></td>
                <td><?php echo htmlspecialchars($e['observaciones']); ?></td>
                <td><?php echo htmlspecialchars($e['comentario_director']); ?></td>
                <td><?php echo $e['aprobado_director'] ? '<span style="color:#43a047;">Sí</span>' : '<span style="color:#e63946;">No</span>'; ?></td>
                <td>
                    <input type="number" name="nota" min="0" max="5" step="0.01" value="<?php echo is_null($e['nota_jurado']) ? '' : $e['nota_jurado']; ?>" required>
                </td>
                <td>
                    <input type="text" name="comentario" value="<?php echo htmlspecialchars($e['comentario_jurado']); ?>" required>
                </td>
                <td><?php echo htmlspecialchars($e['fecha_evaluacion']); ?></td>
                <td>
                    <input type="hidden" name="id_entregable" value="<?php echo $e['id_entregable']; ?>">
                    <label>
                        <input type="checkbox" name="aprobado_jurado" value="1" <?php if (!empty($e['aprobado_jurado'])) echo 'checked'; ?>> Aprobado
                    </label>
                    <button type="submit" name="calificar_entregable" class="btn"><i class="fa-solid fa-save"></i> Guardar</button>
                </td>
                </form>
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
        <h3>Evaluar Proyecto</h3>
        <?php if ($mensaje) echo "<div class='success'>$mensaje</div>"; ?>
        <form method="post">
            <label>Nota (0-5):</label>
            <input type="number" name="nota" min="0" max="5" step="0.01" required><br>
            <label>Comentario:</label>
            <input type="text" name="comentario" required><br>
            <button type="submit">Enviar Calificación Final</button>
        </form>
    <?php endif; ?>
    </div>
</body>
</html>
