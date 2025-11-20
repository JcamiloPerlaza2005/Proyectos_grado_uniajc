<?php
session_start();
// Elimina la redirección automática basada en el rol
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Sistema de Gestión de Proyectos de Grado y Jurados – UNIAJC</title>
    <link rel="stylesheet" href="assets/main.css">
    <!-- Iconos de FontAwesome y Google Fonts mejoradas -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css">
    <link href="https://fonts.googleapis.com/css?family=Montserrat:700,800|Roboto:400,500,700&display=swap" rel="stylesheet">
    <style>
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
        }
        body {
            min-height: 100vh;
            background: linear-gradient(135deg, #1746a2 0%, #3a6cf6 100%);
            display: flex;
            flex-direction: column;
            justify-content: center;
            font-family: 'Montserrat', 'Roboto', Arial, sans-serif;
            position: relative;
            overflow-x: hidden;
        }
        .container {
            max-width: 560px;
            margin: 60px auto 0 auto;
            background: #fff;
            border-radius: 40px;
            box-shadow: 0 24px 64px rgba(23,70,162,0.22), 0 4px 16px rgba(58,108,246,0.13);
            padding: 70px 48px 48px 48px;
            text-align: center;
            position: relative;
            z-index: 2;
            border: 3px solid #3a6cf6;
            transition: box-shadow 0.3s, border 0.3s;
            animation: fadeIn 1.2s;
        }
        .container::after {
            content: "";
            position: absolute;
            top: 18px; left: 18px; right: 18px; bottom: 18px;
            border-radius: 36px;
            pointer-events: none;
            box-shadow: 0 2px 24px rgba(23,70,162,0.07);
            z-index: 1;
        }
        .logo {
            width: 180px;
            height: 180px;
            margin-bottom: 36px;
            border-radius: 50%;
            background: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            box-shadow: 0 8px 32px rgba(23,70,162,0.22);
            margin-left: auto;
            margin-right: auto;
            border: 5px solid #3a6cf6;
            transition: box-shadow 0.3s;
            overflow: hidden;
            position: relative;
        }
        .logo img {
            width: 150px;
            height: 150px;
            object-fit: contain;
            display: block;
        }
        h1 {
            color: #1746a2;
            font-size: 2.7rem;
            font-family: 'Montserrat', 'Segoe UI', Arial, sans-serif;
            font-weight: 900;
            margin-bottom: 0.6em;
            letter-spacing: 1.2px;
            text-shadow: 0 2px 12px #e3eafc;
        }
        h3 {
            color: #3a6cf6;
            font-weight: 600;
            margin-bottom: 2.5em;
            font-size: 1.28em;
            font-family: 'Roboto', Arial, sans-serif;
            text-shadow: 0 1px 6px #e3eafc;
        }
        .btn-group {
            margin: 2.5em 0 2em 0;
            display: flex;
            justify-content: center;
            gap: 1.5em;
        }
        .btn-group a {
            text-decoration: none;
        }
        button {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            border: none;
            border-radius: 22px;
            padding: 1.2em 3.2em;
            font-size: 1.28em;
            font-weight: 900;
            margin: 0;
            cursor: pointer;
            box-shadow: 0 4px 24px rgba(23,70,162,0.16);
            transition: background 0.2s, transform 0.2s, box-shadow 0.2s;
            letter-spacing: 0.8px;
            display: flex;
            align-items: center;
            gap: 0.9em;
            outline: none;
            position: relative;
        }
        button i {
            font-size: 1.18em;
        }
        button:hover, .btn-group a:hover button {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            transform: translateY(-4px) scale(1.06);
            box-shadow: 0 12px 36px rgba(58,108,246,0.22);
        }
        .admin-panel {
            margin-top: 2.5em;
            text-align: left;
            background: #f7f8fa;
            border-radius: 18px;
            box-shadow: 0 2px 12px rgba(58,108,246,0.10);
            padding: 1.5em 1em 1em 1em;
        }
        .admin-panel button {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            border: none;
            border-radius: 16px;
            padding: 1em 2em;
            font-size: 1.15em;
            font-weight: 800;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
            display: inline-block;
            margin: 0 auto;
            box-shadow: 0 2px 8px rgba(58,108,246,0.10);
        }
        .admin-panel button:hover {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            transform: translateY(-2px);
        }
        .admin-panel div {
            background: #e3eafc;
            border-radius: 16px;
            padding: 1.5em;
            margin-top: 1em;
            display: flex;
            flex-direction: column;
            gap: 1em;
            box-shadow: 0 2px 8px rgba(58,108,246,0.10);
        }
        .admin-panel label {
            font-weight: 800;
            margin-bottom: 0.5em;
            display: block;
            color: #1746a2;
            font-size: 1.08em;
        }
        .admin-panel input {
            padding: 1em;
            border: 2px solid #3a6cf6;
            border-radius: 11px;
            font-size: 1.08em;
            width: 100%;
            box-sizing: border-box;
            background: #fff;
            margin-bottom: 0.6em;
            font-family: 'Montserrat', Arial, sans-serif;
            transition: border 0.2s;
        }
        .admin-panel input:focus {
            border: 2px solid #1746a2;
            outline: none;
        }
        .admin-panel button[type="submit"] {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            transition: background 0.2s, transform 0.2s;
        }
        .admin-panel button[type="submit"]:hover {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            transform: translateY(-2px);
        }
        .admin-panel small {
            color: #3a6cf6;
            margin-top: 0.7em;
            display: block;
            font-size: 1em;
        }
        .links {
            margin-bottom: 2.2em;
            display: flex;
            justify-content: center;
            gap: 1.3em;
        }
        .links a {
            color: #1746a2;
            text-decoration: none;
            font-size: 1.13em;
            font-weight: 800;
            transition: color 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5em;
        }
        .links a:hover {
            color: #3a6cf6;
            text-decoration: underline;
        }
        footer {
            margin-top: 70px;
            background: #fff;
            border-top: 3px solid #3a6cf6;
            padding: 28px 0 16px 0;
            border-radius: 0 0 28px 28px;
            box-shadow: 0 2px 16px rgba(23,70,162,0.10);
            text-align: center;
            font-size: 1.13em;
            z-index: 2;
            position: relative;
        }
        footer small {
            color: #1746a2;
            font-size: 1.08em;
            font-weight: 700;
        }
        footer a {
            color: #3a6cf6;
            text-decoration: none;
            margin: 0 0.7em;
            font-weight: 800;
            transition: color 0.2s;
        }
        footer a:hover {
            text-decoration: underline;
            color: #1746a2;
        }
        @media (max-width: 600px) {
            .container {
                padding: 18px 2vw 18px 2vw;
            }
            h1 { font-size: 1.25rem; }
            .btn-group { flex-direction: column; gap: 1em; }
            .links { flex-direction: column; gap: 0.7em; }
            .logo {
                width: 120px;
                height: 120px;
            }
            .logo img {
                width: 90px;
                height: 90px;
            }
        }
        .admin-panel {
            margin-top: 2.5em;
            text-align: left;
            background: #f7f8fa;
            border-radius: 18px;
            box-shadow: 0 2px 12px rgba(58,108,246,0.10);
            padding: 1.5em 1em 1em 1em;
        }
        .admin-panel button {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            border: none;
            border-radius: 16px;
            padding: 1em 2em;
            font-size: 1.15em;
            font-weight: 800;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
            display: inline-block;
            margin: 0 auto;
            box-shadow: 0 2px 8px rgba(58,108,246,0.10);
        }
        .admin-panel button:hover {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            transform: translateY(-2px);
        }
        .admin-panel div {
            background: #e3eafc;
            border-radius: 16px;
            padding: 1.5em;
            margin-top: 1em;
            display: flex;
            flex-direction: column;
            gap: 1em;
            box-shadow: 0 2px 8px rgba(58,108,246,0.10);
        }
        .admin-panel label {
            font-weight: 800;
            margin-bottom: 0.5em;
            display: block;
            color: #1746a2;
            font-size: 1.08em;
        }
        .admin-panel input {
            padding: 1em;
            border: 2px solid #3a6cf6;
            border-radius: 11px;
            font-size: 1.08em;
            width: 100%;
            box-sizing: border-box;
            background: #fff;
            margin-bottom: 0.6em;
            font-family: 'Montserrat', Arial, sans-serif;
            transition: border 0.2s;
        }
        .admin-panel input:focus {
            border: 2px solid #1746a2;
            outline: none;
        }
        .admin-panel button[type="submit"] {
            background: linear-gradient(90deg, #1746a2 60%, #3a6cf6 100%);
            color: #fff;
            font-weight: 900;
            transition: background 0.2s, transform 0.2s;
        }
        .admin-panel button[type="submit"]:hover {
            background: linear-gradient(90deg, #3a6cf6 60%, #1746a2 100%);
            color: #fff;
            transform: translateY(-2px);
        }
        .admin-panel small {
            color: #3a6cf6;
            margin-top: 0.7em;
            display: block;
            font-size: 1em;
        }
        .links {
            margin-bottom: 2.2em;
            display: flex;
            justify-content: center;
            gap: 1.3em;
        }
        .links a {
            color: #1746a2;
            text-decoration: none;
            font-size: 1.13em;
            font-weight: 800;
            transition: color 0.2s;
            display: flex;
            align-items: center;
            gap: 0.5em;
        }
        .links a:hover {
            color: #3a6cf6;
            text-decoration: underline;
        }
        footer {
            margin-top: 70px;
            background: #fff;
            border-top: 3px solid #3a6cf6;
            padding: 28px 0 16px 0;
            border-radius: 0 0 28px 28px;
            box-shadow: 0 2px 16px rgba(23,70,162,0.10);
            text-align: center;
            font-size: 1.13em;
            z-index: 2;
            position: relative;
        }
        footer small {
            color: #1746a2;
            font-size: 1.08em;
            font-weight: 700;
        }
        footer a {
            color: #3a6cf6;
            text-decoration: none;
            margin: 0 0.7em;
            font-weight: 800;
            transition: color 0.2s;
        }
        footer a:hover {
            text-decoration: underline;
            color: #1746a2;
        }
        @media (max-width: 600px) {
            .container {
                padding: 18px 2vw 18px 2vw;
            }
            h1 { font-size: 1.25rem; }
            .btn-group { flex-direction: column; gap: 1em; }
            .links { flex-direction: column; gap: 0.7em; }
            .logo {
                width: 120px;
                height: 120px;
            }
            .logo img {
                width: 90px;
                height: 90px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="logo">
            <img src="https://www.uniajc.edu.co/uniajc/firma/logoUNIAJC.png" alt="Logo UNIAJC">
        </div>
        <h1>Sistema de Gestión de Proyectos de Grado y Jurados – UNIAJC</h1>
        <h3>Plataforma para la administración académica de proyectos de grado, directores y jurados.</h3>
        <div class="btn-group">
            <a href="login.php?rol=estudiante"><button><i class="fa-solid fa-right-to-bracket"></i> Iniciar Sesión</button></a>
            <a href="registro_estudiante.php"><button><i class="fa-solid fa-user-plus"></i> Registrarse (Estudiantes)</button></a>
        </div>
        <div class="admin-panel">
            <button id="adminBtn" type="button"><i class="fa-solid fa-user-shield"></i> Administrador</button>
            <div id="adminOptions" style="display:none; margin-top:10px;">
                <button type="button" onclick="showAdminLogin('jurado')"><i class="fa-solid fa-gavel"></i> Jurados</button>
                <button type="button" onclick="showAdminLogin('director')"><i class="fa-solid fa-chalkboard-user"></i> Directores</button>
                <button type="button" onclick="showCoordinacionLogin()"><i class="fa-solid fa-user-gear"></i> Coordinación Admin Página</button>
            </div>
            <div id="adminFormContainer"></div>
        </div>
        <div class="links">
            <a href="ayuda.php"><i class="fa-solid fa-circle-question"></i> Ayuda / Soporte técnico</a>
        </div>
    </div>
    <footer>
        <small>
            Sistema de Gestión de Proyectos de Grado — UNIAJC © 2025 |
            <a href="#"><i class="fa-solid fa-shield-halved"></i> Política de privacidad</a> |
            <a href="#"><i class="fa-solid fa-envelope"></i> Contacto</a> |
            <a href="#"><i class="fa-solid fa-book"></i> Manual de usuario</a>
        </small>
    </footer>
    <script>
    document.getElementById('adminBtn').onclick = function() {
        const options = document.getElementById('adminOptions');
        options.style.display = (options.style.display === 'none' || options.style.display === '') ? 'block' : 'none';
    };

    function showAdminLogin(role) {
        const allowedRoles = ['jurado', 'director'];
        if (!allowedRoles.includes(role)) return;
        const roleLabel = role.charAt(0).toUpperCase() + role.slice(1);
        const formHtml = `
            <form method="POST" action="login.php?rol=${role}" autocomplete="off">
                <input type="hidden" name="rol" value="${role}">
                <label for="correo_${role}"><i class="fa-solid fa-envelope"></i> Correo electrónico:</label>
                <input type="email" id="correo_${role}" name="correo" required>
                <label for="contrasena_${role}"><i class="fa-solid fa-lock"></i> Contraseña:</label>
                <input type="password" id="contrasena_${role}" name="contrasena" required>
                <button type="submit"><i class="fa-solid fa-right-to-bracket"></i> Ingresar como ${roleLabel}</button>
            </form>
        `;
        document.getElementById('adminFormContainer').innerHTML = formHtml;
    }

    function showCoordinacionLogin() {
        const formHtml = `
            <form method="POST" action="login.php?rol=coordinacion" autocomplete="off">
                <input type="hidden" name="rol" value="coordinacion">
                <label for="correo_coordinacion"><i class="fa-solid fa-envelope"></i> Correo electrónico:</label>
                <input type="email" id="correo_coordinacion" name="correo" required>
                <label for="contrasena_coordinacion"><i class="fa-solid fa-lock"></i> Contraseña:</label>
                <input type="password" id="contrasena_coordinacion" name="contrasena" required>
                <button type="submit"><i class="fa-solid fa-right-to-bracket"></i> Ingresar como Coordinación</button>
            </form>
            <small><i class="fa-solid fa-circle-info"></i> Solo usuarios de coordinación registrados pueden ingresar.</small>
        `;
        document.getElementById('adminFormContainer').innerHTML = formHtml;
    }
    </script>
</body>
</html>
