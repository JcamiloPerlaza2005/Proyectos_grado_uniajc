<?php
include 'db_connect.php';

// Validar conexión
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

// Definir constantes para datos del usuario admin
define('ADMIN_CORREO', 'admincoordinacion@uniajc.edu.co');
define('ADMIN_CONTRASENA', 'admincoordinacion');
define('ADMIN_NOMBRE', 'Administrador Coordinación');
define('ADMIN_ROL', 'coordinacion');

// Generar hash seguro de la contraseña
$hash = password_hash(ADMIN_CONTRASENA, PASSWORD_DEFAULT);

// Verificar si el usuario ya existe
$q = "SELECT id_usuario FROM usuarios WHERE correo = $1";
$r = pg_query_params($conn, $q, [ADMIN_CORREO]);

if ($r === false) {
    die("Error al consultar usuario: " . pg_last_error($conn));
}

$user = pg_fetch_assoc($r);

if ($user) {
    // Usuario existe: actualizar datos relevantes
    $q2 = "UPDATE usuarios SET contraseña = $1, nombre_completo = $2, rol = $3, estado = 'activo' WHERE correo = $4";
    $params2 = [$hash, ADMIN_NOMBRE, ADMIN_ROL, ADMIN_CORREO];
    $r2 = pg_query_params($conn, $q2, $params2);

    if ($r2) {
        echo "Usuario de coordinación actualizado correctamente.<br>";
    } else {
        echo "Error al actualizar usuario: " . pg_last_error($conn) . "<br>";
    }
} else {
    // Usuario no existe: crear nuevo registro
    $q3 = "INSERT INTO usuarios (nombre_completo, correo, contraseña, rol, estado) VALUES ($1, $2, $3, $4, 'activo')";
    $params3 = [ADMIN_NOMBRE, ADMIN_CORREO, $hash, ADMIN_ROL];
    $r3 = pg_query_params($conn, $q3, $params3);

    if ($r3) {
        echo "Usuario de coordinación creado correctamente.<br>";
    } else {
        echo "Error al crear usuario: " . pg_last_error($conn) . "<br>";
    }
}

// Cerrar conexión
pg_close($conn);
?>
