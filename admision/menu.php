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
  <title>Módulo de Admisión | Clínica Internacional</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">

  <!-- Bootstrap & Icons -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet"/>

  <style>
    body, html {
      margin: 0;
      padding: 0;
      display: flex;
      height: 100vh;
      font-family: 'Segoe UI', sans-serif;
      background: url('../assets/img/bg-admision.png') no-repeat center center fixed;
      background-size: cover;
      overflow: hidden;
    }

    .sidebar {
      width: 260px;
      background-color: rgba(2, 72, 177, 0.95);
      color: white;
      display: flex;
      flex-direction: column;
      box-shadow: 2px 0 8px rgba(0,0,0,0.2);
      backdrop-filter: blur(4px);
      height: 100vh;
      transition: left 0.3s ease;
    }

    .sidebar .logo {
      width: 180px;
      margin: 1.2rem auto 0.5rem auto;
      display: block;
    }

    .logo1 {
      width: 50px;
      margin: 1.2rem auto 0.5rem auto;
      display: block;
    }

    .sidebar h5 {
      text-align: center;
      margin-bottom: 1.2rem;
      font-size: 1rem;
      font-weight: normal;
    }

    .sidebar .submenu-btn,
    .sidebar .nav-link {
      color: white;
      display: flex;
      align-items: center;
      gap: .6rem;
      padding: .75rem 1rem;
      text-decoration: none;
      font-weight: 500;
      cursor: pointer;
      transition: all .2s ease-in-out;
    }

    .sidebar .submenu-btn:hover,
    .sidebar .nav-link:hover {
      background-color: rgba(255,255,255,0.1);
      padding-left: 1.2rem;
    }

    .sidebar .submenu {
      display: none;
      flex-direction: column;
      background-color: rgba(255,255,255,0.05);
    }

    .sidebar .submenu a {
      padding: .5rem 2rem;
      font-size: .92rem;
      color: #fff;
      text-decoration: none;
      transition: background .2s;
    }

    .sidebar .submenu a:hover {
      background-color: rgba(255,255,255,0.15);
    }

    .sidebar .logout {
      margin-top: auto;
      padding: 1rem;
    }

    .content {
      flex: 1;
      padding: 2rem;
      display: flex;
      flex-direction: column;
      justify-content: center;
      align-items: center;
      text-align: center;
      overflow-y: auto;
    }

    .toggle-menu-btn {
      display: none;
    }

    @media (max-width: 768px) {
      body {
        flex-direction: column;
      }

      .toggle-menu-btn {
        display: block;
        position: fixed;
        top: 10px;
        left: 10px;
        background: rgba(13, 110, 253, 0.95);
        color: white;
        border: none;
        padding: 8px 12px;
        border-radius: 5px;
        z-index: 1001;
      }

      .sidebar {
        position: fixed;
        top: 0;
        left: -100%;
        height: 100vh;
        z-index: 1000;
        width: 260px;
      }

      .sidebar.show {
        left: 0;
      }

      .content {
        padding: 1rem;
      }
    }
  </style>
</head>
<body>

  <!-- BOTÓN HAMBURGUESA -->
  <button class="toggle-menu-btn" onclick="toggleMenu()">
    <i class="bi bi-list" style="font-size: 1.5rem;"></i>
  </button>

  <!-- MENÚ LATERAL -->
  <nav class="sidebar">
    <img src="../assets/img/logo1.jpg" alt="Clínica Internacional San Rafael" class="logo1">
    <h5>Módulo: Admisión</h5>

    <!-- Historias Clínicas -->
    <div class="submenu-btn" onclick="toggleSubmenu('historias')">
      <i class="bi bi-file-medical"></i> Historias Clínicas
    </div>
    <div class="submenu" id="submenu-historias">
      <a class="nav-link" href="Filiacion.php"><i class="bi bi-person-plus"></i> Registrar Paciente</a>
      <a class="nav-link" href="consultapaciente.php"><i class="bi bi-journal-text"></i> Consulta HC</a>
      <a class="nav-link" href="busqueda_paciente.php"><i class="bi bi-search"></i> Buscar Paciente</a>
      <a class="nav-link" href="prestaciones.php"><i class="bi bi-heart-pulse"></i> Prestaciones</a>
      <a class="nav-link" href="prefacturacion_ambulatoria.php"><i class="bi bi-receipt-cutoff"></i> Prefacturación</a>
    </div>

    <!-- Citas -->
    <div class="submenu-btn" onclick="toggleSubmenu('citas')">
      <i class="bi bi-calendar-check"></i> Citas
    </div>
    <div class="submenu" id="submenu-citas">
      <a class="nav-link" href="programacion_medica.php"><i class="bi bi-calendar-plus"></i> Programación Médica</a>
      <a class="nav-link" href="agenda_citas.php"><i class="bi bi-calendar-week"></i> Agenda Médica</a>
    </div>

    <!-- Emergencia -->
    <div class="submenu-btn" onclick="toggleSubmenu('emergencia')">
      <i class="bi bi-folder"></i> Emergencia
    </div>
    <div class="submenu" id="submenu-emergencia">
      <a class="nav-link" href="../emergencia/cita_emergencia.php"><i class="bi bi-calendar-plus"></i> Emergencia</a>
    </div>

    <!-- Ficheros -->
    <div class="submenu-btn" onclick="toggleSubmenu('ficheros')">
      <i class="bi bi-folder"></i> Ficheros
    </div>
    <div class="submenu" id="submenu-ficheros">
      <a class="nav-link" href="../ficheros/consulta_cie10.php"><i class="bi bi-code-slash"></i> CIE10</a>
      <a class="nav-link" href="../ficheros/condicion_paciente.php"><i class="bi bi-clipboard-check"></i> Condición</a>
      <a class="nav-link" href="../ficheros/turnos.php"><i class="bi bi-clock-history"></i> Turnos</a>
      <a class="nav-link" href="../ficheros/medicos.php"><i class="bi bi-person-badge"></i> Médicos</a>
    </div>

    <div class="logout">
      <a class="nav-link" href="../logout.php"><i class="bi bi-box-arrow-right"></i> Cerrar sesión</a>
    </div>
  </nav>

  <!-- CONTENIDO PRINCIPAL -->
  <div class="content">
    <h2>Bienvenido al Módulo de Admisión</h2>
    <p>Selecciona una opción del menú lateral.</p>
    <img src="../assets/img/logo.jpg" alt="Clínica Internacional San Rafael" width="200">
  </div>

  <!-- JS: Submenús + Menú móvil -->
  <script>
    function toggleSubmenu(id) {
      const target = document.getElementById('submenu-' + id);
      document.querySelectorAll('.submenu').forEach(el => {
        if (el !== target) el.style.display = 'none';
      });
      target.style.display = (target.style.display === 'block' ? 'none' : 'block');
    }

    function toggleMenu() {
      document.querySelector('.sidebar').classList.toggle('show');
    }
  </script>

</body>
</html>
