<?php
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$q = "SELECT id_usuario, correo, contraseña, rol, estado FROM usuarios";
$r = pg_query($conn, $q);

echo "<table border='1' cellpadding='6'>";
echo "<tr><th>ID</th><th>Correo</th><th>Contraseña (hash)</th><th>Rol</th><th>Estado</th></tr>";
while ($r && ($row = pg_fetch_assoc($r))) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($row['id_usuario']) . "</td>";
    echo "<td>" . htmlspecialchars($row['correo']) . "</td>";
    echo "<td style='font-size:10px;max-width:350px;word-break:break-all'>" . htmlspecialchars($row['contraseña']) . "</td>";
    echo "<td>" . htmlspecialchars($row['rol']) . "</td>";
    echo "<td>" . htmlspecialchars($row['estado']) . "</td>";
    echo "</tr>";
}
echo "</table>";

pg_close($conn);
?>
