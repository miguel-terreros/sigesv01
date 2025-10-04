<?php
// facturacion/tarifas.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// —————— Helper para errores ——————
function exec_query($conn, $sql, $params) {
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        echo '<pre>'.print_r(sqlsrv_errors(), true).'</pre>';
        exit;
    }
    return $stmt;
}

// —————— 1) NUEVO vs EDITAR ——————
$edit = false;
$rec = [
    'ta_codi'     => '',
    'ta_desc'     => '',
    'ta_case'     => '',
    'ta_acredita' => 0,
    'ta_tbase'    => 0,
    'ta_fact'     => 0,
    'ta_fach'     => 0,
    'ta_dfa'      => 0,
    'ta_dfh'      => 0,
    'ta_pca'      => 0,
    'ta_flag'     => '1',
    'ta_fecc'     => null
];
// calcular nextCode (3 dígitos) si es nuevo
$nextCode = '';
if (empty($_GET['codigo'])) {
    $mx = exec_query($conn,
        "SELECT MAX(CAST(ta_codi AS INT)) AS m
           FROM tarifa
          WHERE ISNUMERIC(ta_codi)=1",
        []
    );
    $mr = sqlsrv_fetch_array($mx, SQLSRV_FETCH_ASSOC);
    $n  = ($mr['m'] !== null ? $mr['m'] + 1 : 1);
    $nextCode = str_pad((string)$n, 3, '0', STR_PAD_LEFT);
} else {
    // editar existente
    $edit = true;
    $st = exec_query($conn,
        "SELECT * FROM tarifa WHERE ta_codi = ?",
        [ $_GET['codigo'] ]
    );
    if ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
        $rec = $row;
    }
}

// —————— 2) GUARDAR / ACTUALIZAR ——————
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['guardar'])) {
    $cod      = $_POST['codigo'];
    $desc     = $_POST['descripcion'];
    $iafas    = $_POST['iafas'];
    $acred    = isset($_POST['acredita']) ? 1 : 0;
    $tbase    = isset($_POST['tbase'])    ? 1 : 0;
    $fact     = $_POST['fact']   ?: 0;
    $honmed   = $_POST['honmed'] ?: 0;
    $dcom     = $_POST['dcom']   ?: 0;
    $dgen     = $_POST['dgen']   ?: 0;
    $pca      = $_POST['pca']    ?: 0;
    $flag     = isset($_POST['flag']) ? '1' : '0';
    $usr      = $_SESSION['usuario'];

    $chk = exec_query($conn,
        "SELECT ta_codi FROM tarifa WHERE ta_codi = ?",
        [ $cod ]
    );

    if (sqlsrv_fetch_array($chk)) {
        // UPDATE
        $sql = "
          UPDATE tarifa SET
            ta_desc     = ?, ta_case     = ?, ta_acredita = ?,
            ta_tbase    = ?, ta_fact     = ?, ta_fach     = ?,
            ta_dfa      = ?, ta_dfh      = ?, ta_pca      = ?,
            ta_flag     = ?, ta_feca     = GETDATE(), ta_usra = ?
          WHERE ta_codi = ?
        ";
        $params = [
            $desc, $iafas, $acred, $tbase,
            $fact, $honmed, $dcom, $dgen,
            $pca, $flag, $usr, $cod
        ];
    } else {
        // INSERT
        $sql = "
          INSERT INTO tarifa (
            ta_codi, ta_desc, ta_case, ta_acredita, ta_tbase,
            ta_fact, ta_fach, ta_dfa, ta_dfh, ta_pca,
            ta_flag, ta_feca, ta_usra
          ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), ?
          )
        ";
        $params = [
            $cod, $desc, $iafas, $acred, $tbase,
            $fact, $honmed, $dcom, $dgen, $pca,
            $flag, $usr
        ];
    }

    exec_query($conn, $sql, $params);
    header("Location: tarifas.php");
    exit;
}

// —————— 3) ELIMINAR ——————
if (isset($_GET['eliminar'])) {
    exec_query($conn,
        "DELETE FROM tarifa WHERE ta_codi = ?",
        [ $_GET['eliminar'] ]
    );
    header("Location: tarifas.php");
    exit;
}

// —————— 4) CARGAR LISTAS ——————
$iafasList = [];
$tq = exec_query($conn,
    "SELECT ae_codi, ae_desc
       FROM Aseguradora
      WHERE ae_flag='1'
      ORDER BY ae_desc",
    []
);
while ($t = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $iafasList[] = $t;
}

$lq = exec_query($conn,
    "SELECT ta_codi, ta_desc
       FROM tarifa
      ORDER BY ta_codi",
    []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mantenimiento de Tarifas</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
</head>
<body class="container py-4">

  <h3>Mantenimiento de Tarifas</h3>
  <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

  <!-- FORMULARIO -->
  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="guardar" value="1">
    <div class="row g-3 align-items-end">
      <div class="col-md-2">
        <label class="form-label">Código</label>
        <input name="codigo" class="form-control" maxlength="3" required
               value="<?= htmlspecialchars($edit ? $rec['ta_codi'] : $nextCode) ?>"
               readonly>
      </div>
      <div class="col-md-1 form-check">
        <input type="checkbox" name="acredita" class="form-check-input" id="acredita"
               <?= $rec['ta_acredita'] ? 'checked':'' ?>>
        <label class="form-check-label" for="acredita">Requiere Acredit.</label>
      </div>
      <div class="col-md-1 form-check">
        <input type="checkbox" name="tbase" class="form-check-input" id="tbase"
               <?= $rec['ta_tbase'] ? 'checked':'' ?>>
        <label class="form-check-label" for="tbase">Tarifa Base</label>
      </div>
      <div class="col-md-8">
        <label class="form-label">Descripción de Tarifa *</label>
        <input name="descripcion" class="form-control" maxlength="75" 
               value="<?= htmlspecialchars($rec['ta_desc']) ?>">
      </div>

      <div class="col-md-4">
        <label class="form-label">IAFAS *</label>
        <select name="iafas" class="form-select" >
          <option value="">-- seleccione --</option>
          <?php foreach ($iafasList as $i): ?>
            <option value="<?= $i['ae_codi'] ?>"
              <?= $i['ae_codi']==$rec['ta_case']?'selected':'' ?>>
              <?= htmlspecialchars($i['ae_desc']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-2">
        <label class="form-label">Factor Serv. Aux.</label>
        <input name="fact" type="number" step="0.01" class="form-control"
               value="<?= htmlspecialchars($rec['ta_fact']) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Factor Hon. Med.</label>
        <input name="honmed" type="number" step="0.01" class="form-control"
               value="<?= htmlspecialchars($rec['ta_fach']) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Dscto. FR Com.</label>
        <input name="dcom" type="number" step="0.01" class="form-control"
               value="<?= htmlspecialchars($rec['ta_dfa']) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Dscto. FR Gen.</label>
        <input name="dgen" type="number" step="0.01" class="form-control"
               value="<?= htmlspecialchars($rec['ta_dfh']) ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Factor Vig. Prod.</label>
        <input name="pca" type="number" step="0.01" class="form-control"
               value="<?= htmlspecialchars($rec['ta_pca']) ?>">
      </div>

      <div class="col-md-2 form-check mt-2">
        <input type="checkbox" name="flag" class="form-check-input" id="flag"
               <?= $rec['ta_flag']=='1'?'checked':'' ?>>
        <label class="form-check-label" for="flag">Activo</label>
      </div>
      <div class="col-md-3">
        <label class="form-label">Fecha Creación</label>
        <?php
          if ($edit) {
            $fecha = $rec['ta_fecc'] instanceof DateTime
                      ? $rec['ta_fecc']->format('Y-m-d')
                      : '';
          } else {
            $fecha = date('Y-m-d');
          }
        ?>
        <input type="text" disabled class="form-control" value="<?= htmlspecialchars($fecha) ?>">
      </div>
      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
      </div>
    </div>
  </form>

  <!-- TABLA -->
  <table id="tabla" class="table table-striped">
    <thead class="table-light">
      <tr>
        <th>Código</th>
        <th>Descripción de Tarifa</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($r = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars(rtrim($r['ta_codi'])) ?></td>
          <td><?= htmlspecialchars($r['ta_desc']) ?></td>
          <td>
            <a href="?codigo=<?= urlencode(rtrim($r['ta_codi'])) ?>"
               class="btn btn-sm btn-warning">Editar</a>
            <a href="?eliminar=<?= urlencode(rtrim($r['ta_codi'])) ?>"
               class="btn btn-sm btn-danger"
               onclick="return confirm('¿Eliminar esta tarifa?')">Eliminar</a>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>

  <!-- Scripts -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    $(function(){
      $('#tabla').DataTable({
        language: { url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });
    });

    document.querySelector('form').addEventListener('submit', function (e) {
    const descripcion = document.querySelector('[name="descripcion"]');
    const iafas = document.querySelector('[name="iafas"]');
    let faltan = [];

    // Limpiar colores previos
    [descripcion, iafas].forEach(el => el.style.backgroundColor = '');

    if (!descripcion.value.trim()) {
      descripcion.style.backgroundColor = '#fff3cd';
      faltan.push('Descripción de Tarifa');
    }

    if (!iafas.value.trim()) {
      iafas.style.backgroundColor = '#fff3cd';
      faltan.push('IAFAS');
    }

    if (faltan.length > 0) {
      e.preventDefault();
      Swal.fire('Campos obligatorios', 'Debe completar: ' + faltan.join(', '), 'warning');
    }
  });

  // Quitar color al escribir
  document.querySelectorAll('input, select').forEach(el => {
    el.addEventListener('input', () => el.style.backgroundColor = '');
  });
    </script>
</body>
</html>
