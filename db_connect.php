<?php
$host = "localhost";
$port = "5432";
$dbname = "sgpg_uniajc";
$user = "postgres";
$password = "Jeocla0315";

$conn = pg_connect("host=$host port=$port dbname=$dbname user=$user password=$password");

if (!$conn) {
    die("Error al conectar con la base de datos PostgreSQL.");
}
?>
