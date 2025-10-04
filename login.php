<?php
session_start();
include("conexion.php");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Acceso | Clínica Internacional</title>
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

  <!-- Bootstrap, Animate.css, FontAwesome -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/animate.css/4.1.1/animate.min.css" rel="stylesheet"/>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>

  <style>
    /* ─── SLIDESHOW BACKGROUND ─── */
    @keyframes bgSlide {
      0%   { background-image: url('images/bg1.jpg'); }
      33%  { background-image: url('images/bg2.jpg'); }
      66%  { background-image: url('images/bg3.jpg'); }
      100% { background-image: url('images/bg1.jpg'); }
    }
    body, html {
      height: 100%;
      margin: 0;
      overflow: hidden;
    }
    .bg-slider {
      position: fixed;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: url('assets/img/fondo.jpg') no-repeat center center fixed;
      background-size: cover;
      z-index: -2;
    }
    .bg-overlay {
      position: fixed;
      top: 0; left: 0;
      width: 100%; height: 100%;
      background: rgba(0,0,0,0.5);
      z-index: -1;
    }

    /* ─── LOGIN CARD (glassmorphism) ─── */
    .login-card {
      backdrop-filter: blur(12px);
      background: rgba(255,255,255,0.15);
      border-radius: 16px;
      box-shadow: 0 8px 32px rgba(0,0,0,0.2);
      padding: 2rem;
      color: #fff;
    }
    .login-card h2 {
      font-weight: 300;
      margin-bottom: 1.5rem;
      text-shadow: 0 2px 4px rgba(0,0,0,0.4);
    }
    .login-card .form-control {
      background: rgba(255,255,255,0.25);
      border: none;
      border-radius: 8px;
      color: #fff;
    }
    .login-card .form-control::placeholder {
      color: rgba(255,255,255,0.7);
    }
    .login-card .form-control:focus {
      background: rgba(255,255,255,0.35);
      box-shadow: none;
      color: #fff;
    }

    /* ─── MODULES CAROUSEL ─── */
    .modules-carousel {
      display: flex;
      overflow-x: auto;
      gap: 1rem;
      padding-bottom: 1rem;
      margin-bottom: 1.5rem;
    }
    .modules-carousel::-webkit-scrollbar { height:6px; }
    .modules-carousel::-webkit-scrollbar-thumb {
      background: rgba(255,255,255,0.3);
      border-radius: 3px;
    }
    .module-card {
      min-width: 100px;
      flex: 0 0 auto;
      background: rgba(255,255,255,0.2);
      border-radius: 8px;
      text-align: center;
      padding: .75rem;
      cursor: pointer;
      transition: background .3s, transform .2s;
    }
    .module-card:hover {
      background: rgba(255,255,255,0.3);
      transform: translateY(-3px);
    }
    .module-card.active {
      background: #28a745;
    }
    .module-card.active i,
    .module-card.active span {
      color: #fff;
    }
    .module-card i {
      font-size: 1.5rem;
      margin-bottom: .5rem;
      color: #eee;
    }
    .module-card span {
      display: block;
      font-size: .9rem;
      color: #eee;
    }

    .btn-login {
      background: #28a745;
      border: none;
      border-radius: 8px;
      padding: .75rem;
      width: 100%;
      font-weight: 500;
      transition: background .3s;
      color: #fff;
    }
    .btn-login:hover {
      background: #20c13a;
    }

    .required::after {
      content: " *";
      color: #ff6b6b;
    }
  </style>
</head>
<body>

  <!-- Slideshow and overlay -->
  <div class="bg-slider"></div>
  <div class="bg-overlay"></div>

  <div class="container h-100">
    <div class="row h-100 justify-content-center align-items-center">
      <div class="col-11 col-sm-9 col-md-7 col-lg-5 col-xl-4 animate__animated animate__fadeInDown">
        <div class="login-card">
          <h2 class="text-center text-white">
            <i class="fas fa-clinic-medical me-2"></i>Clínica Internacional San Rafael
          </h2>
          <form id="loginForm" method="POST" action="validar_login.php">
            <div class="mb-3">
              <label class="form-label required">Usuario</label>
              <input type="text" name="usuario" class="form-control" placeholder="tu usuario" required>
            </div>
            <div class="mb-3">
              <label class="form-label required">Contraseña</label>
              <input type="password" name="clave" class="form-control" placeholder="••••••••" required>
            </div>

            <label class="form-label required">Selecciona Módulo</label>
            <div class="modules-carousel">
              <?php
                $mods = [
                  ['001','Admisión','fa-user-plus'],
                  ['002','Caja','fa-cash-register'],
                  ['003','Facturación','fa-file-invoice-dollar'],
                  ['004','Farmacia','fa-pills'],
                  ['005','Hospital','fa-hospital'],
                  ['007','SIG','fa-chart-line'],
                  ['010','Seguridad','fa-shield-alt'],
                  ['012','Laboratorio','fa-vials'],
                  ['013','Imagenología','fa-x-ray'],
                  ['014','Patología','fa-microscope']
                ];
                foreach($mods as $m) {
                  echo "<div class='module-card' data-code='{$m[0]}'>
                          <i class='fas {$m[2]}'></i>
                          <span>{$m[1]}</span>
                        </div>";
                }
              ?>
            </div>
            <input type="hidden" name="modulo" id="moduloField" required>

            <button type="submit" class="btn btn-login">
              <i class="fas fa-sign-in-alt me-1"></i> Ingresar
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- Bootstrap JS -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
    // módulo seleccionado
    document.querySelectorAll('.module-card').forEach(card => {
      card.addEventListener('click', () => {
        document.querySelectorAll('.module-card.active')
                .forEach(c => c.classList.remove('active'));
        card.classList.add('active');
        document.getElementById('moduloField').value = card.dataset.code;
      });
    });

    // validación front-end
    document.getElementById('loginForm').addEventListener('submit', function(e) {
      let ok = true;
      this.querySelectorAll('[required]').forEach(f => {
        if (!f.value.trim()) {
          f.classList.add('is-invalid');
          ok = false;
        } else {
          f.classList.remove('is-invalid');
        }
      });
      if (!ok) e.preventDefault();
    });
  </script>
</body>
</html>
