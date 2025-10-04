<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}

include "../conexion.php";

// 1) Defino modo: 'edit' o 'cita'
$mode = $_GET['mode'] ?? 'edit';

function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

$q = trim($_GET['q'] ?? '');
$results = [];
if ($q !== '') {
    // 2) Traigo los datos con alias 'paciente'
    $sql = "
      SELECT 
        idpaciente,
        hc_numhis,
        hc_numdoc,
        LTRIM(hc_apepat)+' '+LTRIM(hc_apemat)+' '+LTRIM(hc_nombre) AS paciente,
        hc_sexo,
        hc_fecnac,
        hc_titular,
        hc_direccion,
        hc_telefono1 AS hc_telef,
        hc_ubnacim   AS hc_lugnac,
        hc_EstCivil  AS hc_estciv
      FROM Historias
      WHERE 
        hc_numhis LIKE ? OR
        hc_numdoc LIKE ? OR
        (hc_nombre + ' ' + hc_apepat + ' ' + hc_apemat) LIKE ?
      ORDER BY hc_numhis DESC
    ";
    $params = ["%{$q}%","%{$q}%","%{$q}%"];
    $rs = exec_query($conn, $sql, $params);
    while ($row = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
        $results[] = $row;

   }
}

  // 3) Helper para formatear fecha SQLServer -> DD/MM/YYYY (acepta DD/MM/YYYY o YYYY‑MM‑DD)
      function formatFecha($val) {
      $raw = trim((string)$val);
      if ($raw === '') {
          return '';
      }
      // 1) Si ya está en formato DD/MM/YYYY
      if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $raw)) {
          return $raw;
      }
      // 2) Si viene en YYYY-MM-DD
      if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
          $dt = DateTime::createFromFormat('Y-m-d', $raw);
          return $dt ? $dt->format('d/m/Y') : '';
      }
      // 3) Intentamos otros parseos (por si viene con hora u otro formato)
      $dateOnly = strstr($raw, ' ', true) ?: $raw;
      $dt = DateTime::createFromFormat('Y-m-d H:i:s', $raw)
        ?: DateTime::createFromFormat('Y-m-d',    $dateOnly)
        ?: DateTime::createFromFormat('d/m/Y',    $dateOnly);
      if ($dt) {
          return $dt->format('d/m/Y');
      }
      // 4) Fallback a strtotime
      $ts = strtotime($raw);
      return $ts ? date('d/m/Y', $ts) : '';
      }
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Consulta de Pacientes | Clínica Zárate</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <!-- Bootstrap & FontAwesome -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body, html { height:100%; margin:0; background:#f0f2f5; font-family:sans-serif;}
    .container-fluid { padding:1rem; }
    .glass {
      background: rgba(255,255,255,0.15);
      backdrop-filter: blur(12px);
      border-radius:12px;
      box-shadow:0 8px 32px rgba(0,0,0,0.1);
      padding:1.5rem;
      margin-bottom:1.5rem;
      color:#333;
    }
    .page-header { margin-bottom:1rem; display:flex; align-items:center; gap:.5rem; }
    .page-header h2 { margin:0; }
  </style>
  <!-- jQuery -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body>
  <div class="container-fluid">
    <div class="page-header">
      <i class="fas fa-search fa-2x text-success"></i>
      <h2>Consulta de Pacientes</h2>
    </div>

    <div class="glass">
      <!-- 4) Form de búsqueda; incluyo hidden mode -->
      <form class="row g-2 align-items-center mb-4" method="GET">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
        <div class="col-md-6">
          <input 
            type="text" 
            name="q" 
            class="form-control" 
            placeholder="Historia, DNI o Nombre" 
            value="<?= htmlspecialchars($q) ?>"
          >
        </div>
        <div class="col-auto">
          <button class="btn btn-primary">
            <i class="fas fa-search me-1"></i> Buscar
          </button>
        </div>
        <?php if ($mode === 'edit'): ?>
          <div class="col-auto">
            <a href="filiacion.php" class="btn btn-success">
              <i class="fas fa-user-plus me-1"></i> Registrar Nuevo
            </a>
          </div>
          <div class="col-auto">
            <a href="menu.php" class="btn btn-secondary">
              <i class="fas fa-arrow-left me-1"></i> Volver al Menú
            </a>
          </div>
        <?php endif; ?>
      </form>

      <?php if (!empty($results)): ?>
        <div class="table-responsive">
          <table class="table table-striped mb-0">
            <thead class="table-light">
              <tr>
                <th>N° Historia</th>
                <th>DNI</th>
                <th>Nombre Completo</th>
                <th>Sexo</th>
                <th>Fecha Nac.</th>
                <th>Titular</th>
                <th>Acción</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($results as $r): 
                $fecnac_fmt = formatFecha($r['hc_fecnac']);
              ?>
                <tr>
                  <td><?= htmlspecialchars($r['hc_numhis']) ?></td>
                  <td><?= htmlspecialchars($r['hc_numdoc']) ?></td>
                  <td><?= htmlspecialchars($r['paciente']) ?></td>
                  <td><?= htmlspecialchars($r['hc_sexo']) ?></td>
                  <td><?= htmlspecialchars($fecnac_fmt) ?></td>
                  <td><?= htmlspecialchars($r['hc_titular']) ?></td>
                  <td>
                    <?php if ($mode === 'edit'): ?>
                      <!-- 5a) Botón Editar -->
                      <a 
                        href="filiacion.php?idpaciente=<?= $r['idpaciente'] ?>" 
                        class="btn btn-sm btn-warning"
                      >
                        <i class="fas fa-edit me-1"></i>Editar
                      </a>
                    <?php else: /* modo cita */ ?>
                      <!-- 5b) Botón Seleccionar -->
                      <button 
                        type="button" 
                        class="btn btn-sm btn-primary select-paciente"
                        data-numhis="<?= htmlspecialchars($r['hc_numhis']) ?>"
                        data-numdoc="<?= htmlspecialchars($r['hc_numdoc']) ?>"
                        data-paciente="<?= htmlspecialchars($r['paciente']) ?>"
                        data-sexo="<?= htmlspecialchars($r['hc_sexo']) ?>"
                        data-fecnac="<?= htmlspecialchars($fecnac_fmt) ?>"
                        data-titular="<?= htmlspecialchars($r['hc_titular']) ?>"
                        data-direccion="<?= htmlspecialchars($r['hc_direccion']) ?>"
                        data-telef="<?= htmlspecialchars($r['hc_telef']) ?>"
                        data-lugnac="<?= htmlspecialchars($r['hc_lugnac']) ?>"
                        data-estciv="<?= htmlspecialchars($r['hc_estciv']) ?>"
                      >
                        <i class="fas fa-check me-1"></i>Seleccionar
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
          <?php elseif ($q !== ''): ?>
            <script>
            <?php if ($mode === 'edit'): ?>
              // En modo edición seguimos preguntando si quiere registrar
              Swal.fire({
                title: 'Paciente no encontrado',
                text: '¿Desea registrarlo?',
                icon: 'info',
                showCancelButton: true,
                confirmButtonText: 'Sí, registrar',
                cancelButtonText: 'No'
              }).then((result) => {
                if (result.isConfirmed) {
                  window.location = 'filiacion.php';
                }
              });
            <?php else: /* modo cita */ ?>
              // En modo cita solo mostramos el aviso
              Swal.fire({
                title: 'Paciente no encontrado',
                icon: 'warning'
              });
            <?php endif; ?>
            </script>
          <?php endif; ?>

    </div>
  </div>

  

  <?php if ($mode !== 'edit'): ?>
<script>
  $(document).on('click', '.select-paciente', function(){
    const btn = $(this);
    parent.postMessage({
      action:      'select',
      hc_numhis:   btn.data('numhis'),
      hc_numdoc:   btn.data('numdoc'),
      paciente:    btn.data('paciente'),
      hc_sexo:     btn.data('sexo'),
      hc_fecnac:   btn.data('fecnac'),
      hc_titular:  btn.data('titular'),
      // ------ extras que espera agregar_emergencia.php ------
      hc_direccion: btn.data('direccion') ?? '',
      hc_telef:     btn.data('telef') ?? '',
      hc_lugnac:    btn.data('lugnac') ?? '',
      hc_estciv:    btn.data('estciv') ?? ''
    }, '*');
  });
</script>
<?php endif; ?>
</body>
</html>
