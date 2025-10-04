<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Módulo de Seguridad</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        body {
            display: flex;
            min-height: 100vh;
            font-family: Arial, sans-serif;
        }
        .sidebar {
            width: 250px;
            background-color: #0d6efd;
            color: white;
            padding-top: 20px;
        }
        .sidebar a {
            color: white;
            text-decoration: none;
            display: block;
            padding: 15px;
            border-bottom: 1px solid rgba(255,255,255,0.2);
        }
        .sidebar a:hover {
            background-color: #0b5ed7;
        }
        .content {
            flex: 1;
            padding: 30px;
            background-color: #f8f9fa;
        }
        .logo {
            width: 200px;
            margin: 0 auto 20px auto;
            display: block;
        }
    </style>
</head>
<body>
    <div class="sidebar">
        <img src="../assets/img/logo.png" alt="Clínica Zárate" class="logo">
        <h5 class="text-center">Módulo: Seguridad</h5>
        <a href="usuarios.php"><i class="bi bi-person-lines-fill"></i> Usuarios</a>
        <a href="permisos.php"><i class="bi bi-shield-lock"></i> Permisos</a>
        <a href="modulos.php"><i class="bi bi-grid"></i> Módulos</a>
        <a href="niveles.php"><i class="bi bi-diagram-3"></i> Niveles</a>
        <a href="parametros.php"><i class="bi bi-sliders"></i> Parámetros</a>
        <a href="../logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
    </div>
    <div class="content text-center">
        <h2>Bienvenido al Módulo de Seguridad</h2>
        <p>Selecciona una opción del menú lateral.</p>
        <img src="../assets/img/logo.png" alt="Clínica Zárate" width="300">
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
