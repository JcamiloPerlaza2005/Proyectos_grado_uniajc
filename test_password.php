<?php
// Script profesional para verificar un hash de contraseña

$hash = '$2y$10$F7Bcho5NO5WeNGrVIj7qwuy1kUbfMlzBbX3MIM88DiqoklGJ1G37q'; // Hash de ejemplo
$password = 'admin2025'; // Contraseña a verificar

if (password_verify($password, $hash)) {
    echo "La contraseña es válida.";
} else {
    echo "La contraseña es incorrecta.";
}
?>
