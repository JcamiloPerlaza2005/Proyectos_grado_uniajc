<?php
include 'db_connect.php';

// Validar conexión a la base de datos
if (!$conn) {
    die("Error de conexión a la base de datos.");
}

$result = pg_query($conn, "SELECT id_usuario, nombre_completo, correo, rol, estado FROM usuarios");

if (!$result) {
    echo "Error en la consulta.";
    exit;
}

echo "<style>
    body {
        font-family: 'Segoe UI', Arial, sans-serif;
        background: linear-gradient(120deg, #f5f7fa 0%, #c3cfe2 100%);
        margin: 0;
        padding: 0;
    }
    .usuarios-container {
        max-width: 900px;
        margin: 3.5rem auto 0 auto;
        background: #fff;
        border-radius: 18px;
        box-shadow: 0 8px 32px rgba(40,62,81,0.10);
        padding: 2.5rem 2.2rem 2rem 2.2rem;
    }
    h2 {
        color: #283e51;
        margin-bottom: 1.5rem;
        letter-spacing: 1px;
        text-align: center;
    }
    table {
        border-collapse: separate;
        border-spacing: 0;
        margin: 0 auto 1.5rem auto;
        background: #f9fafb;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 2px 8px rgba(40,62,81,0.04);
        min-width: 600px;
        width: 100%;
    }
    th, td {
        padding: 1rem 1.2rem;
        text-align: left;
    }
    th {
        background: #283e51;
        color: #fff;
        font-weight: 600;
        border-bottom: 2px solid #c3cfe2;
    }
    tr:nth-child(even) td {
        background: #f1f5fa;
    }
    tr:hover td {
        background: #e6ecf5;
        transition: background 0.2s;
    }
    @media (max-width: 700px) {
        .usuarios-container {
            padding: 1rem 0.5rem;
        }
        table, th, td {
            font-size: 0.95rem;
            min-width: unset;
        }
    }
</style>";
echo "<div class='usuarios-container'>";
echo "<h2>Lista de Usuarios</h2>";
echo "<table>";
echo "<tr><th>ID</th><th>Nombre</th><th>Correo</th><th>Rol</th><th>Estado</th></tr>";
while ($row = pg_fetch_assoc($result)) {
    echo "<tr>";
    echo "<td>" . htmlspecialchars($row['id_usuario']) . "</td>";
    echo "<td>" . htmlspecialchars($row['nombre_completo']) . "</td>";
    echo "<td>" . htmlspecialchars($row['correo']) . "</td>";
    echo "<td>" . htmlspecialchars($row['rol']) . "</td>";
    echo "<td>" . htmlspecialchars($row['estado']) . "</td>";
    echo "</tr>";
}
echo "</table>";
echo "</div>";

pg_close($conn);
?>
