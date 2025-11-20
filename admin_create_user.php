<?php
// Parámetros de conexión como constantes
define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'nombre_de_tu_base_de_datos');

// Conexión a la base de datos
$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($conn->connect_error) {
    die("Conexión fallida: " . $conn->connect_error);
}

// Validar datos de entrada
if (
    !isset($_POST['username'], $_POST['password'], $_POST['role']) ||
    empty(trim($_POST['username'])) ||
    empty(trim($_POST['password'])) ||
    empty(trim($_POST['role']))
) {
    die("Todos los campos son obligatorios.");
}

$username = trim($_POST['username']);
$password = password_hash($_POST['password'], PASSWORD_DEFAULT);
$role = trim($_POST['role']);

// Preparar y ejecutar la consulta de inserción
$sql = "INSERT INTO usuarios (username, password, rol) VALUES (?, ?, ?)";
$stmt = $conn->prepare($sql);

if (!$stmt) {
    die("Error en la preparación de la consulta: " . $conn->error);
}

$stmt->bind_param("sss", $username, $password, $role);

if ($stmt->execute()) {
    echo "Usuario creado exitosamente. <a href='index.php'>Volver</a>";
} else {
    echo "Error al crear usuario: " . htmlspecialchars($stmt->error);
}

$stmt->close();
$conn->close();
?>
