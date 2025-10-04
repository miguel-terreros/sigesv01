<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

$edit = false;
$rec = [
    'ct_codigo' => '',
    'ct_descripcion' => '',
    'ct_ruc' => '',
    'ct_telefono' => '',
    'ct_direccion' => '',
    'ct_diasven' => '',
    'ct_retencion' => '0',
];
$nextCode = '';

$from = $_GET['return'] ?? 'admision';
$volver = $from === 'facturacion' ? '../facturacion/menu.php' : '../admision/menu.php';

if (!empty($_GET['codigo'])) {
    $edit = true;
    $code = rtrim($_GET['codigo']);
    $st = sqlsrv_query($conn, "SELECT * FROM Contratante WHERE ct_codigo = ?", [$code]);
    if ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
        $rec = $row;
    }
} else {
    $mx = sqlsrv_query($conn, "SELECT MAX(CAST(ct_codigo AS INT)) AS m FROM Contratante WHERE ISNUMERIC(ct_codigo)=1");
    if ($mx && $mr = sqlsrv_fetch_array($mx, SQLSRV_FETCH_ASSOC)) {
        $n = ($mr['m'] !== null ? $mr['m'] + 1 : 1);
        $nextCode = str_pad((string)$n, 6, '0', STR_PAD_LEFT);
    } else {
        $nextCode = '000001';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cod = $_POST['codigo'];
    $razon = $_POST['descripcion'];
    $ruc = $_POST['ruc'] ?: null;
    $telefono = $_POST['telefono'] ?: null;
    $direccion = $_POST['direccion'] ?: null;
    $diasVen = $_POST['diasven'] ?: 0;
    $ret = $_POST['retencion'] ?: '0';
    $flag = '1';
    $usr = $_SESSION['usuario'];
    $return = $_POST['return'] ?? 'admision';

    $chk = sqlsrv_query($conn, "SELECT ct_codigo FROM Contratante WHERE ct_codigo = ?", [$cod]);

    if ($chk && sqlsrv_fetch_array($chk)) {
        $sql = "UPDATE Contratante SET ct_descripcion = ?, ct_ruc = ?, ct_telefono = ?, ct_direccion = ?, ct_diasven = ?, ct_retencion = ?, ct_flag = ?, ct_fecpro = GETDATE(), ct_usuario = ? WHERE ct_codigo = ?";
        $params = [$razon, $ruc, $telefono, $direccion, $diasVen, $ret, $flag, $usr, $cod];
    } else {
        $sql = "INSERT INTO Contratante (ct_codigo, ct_descripcion, ct_ruc, ct_telefono, ct_direccion, ct_diasven, ct_retencion, ct_flag, ct_fecpro, ct_usuario) VALUES (?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), ?)";
        $params = [$cod, $razon, $ruc, $telefono, $direccion, $diasVen, $ret, $flag, $usr];
    }

    sqlsrv_query($conn, $sql, $params);
    header("Location: contratantes.php?return=$return");
    exit;
}

if (isset($_GET['eliminar'])) {
    $c = rtrim($_GET['eliminar']);
    sqlsrv_query($conn, "DELETE FROM Contratante WHERE ct_codigo = ?", [$c]);
    header("Location: contratantes.php?return=$from");
    exit;
}

$lq = sqlsrv_query($conn, "SELECT ct_codigo, ct_descripcion, ct_ruc, ct_telefono, ct_diasven, ct_retencion FROM Contratante WHERE ct_flag = '1' ORDER BY ct_codigo");
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mantenimiento de Contratantes</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">

  <h3>Mantenimiento de Contratantes</h3>
  <a href="<?= htmlspecialchars($volver) ?>" class="btn btn-secondary mb-3">&laquo; Volver al menú</a>

  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="return" value="<?= htmlspecialchars($from) ?>">
    <div class="row g-3">
      <div class="col-md-3">
        <label class="form-label">Código</label>
        <input name="codigo" class="form-control" maxlength="6" readonly
               value="<?= htmlspecialchars($edit ? $rec['ct_codigo'] : $nextCode) ?>">
      </div>
      <div class="col-md-9">
        <label class="form-label">Razón Social *</label>
        <input name="descripcion" class="form-control"
               value="<?= htmlspecialchars($rec['ct_descripcion']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">RUC *</label>
        <input name="ruc" class="form-control"
               value="<?= htmlspecialchars($rec['ct_ruc']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Teléfono</label>
        <input name="telefono" class="form-control"
               value="<?= htmlspecialchars($rec['ct_telefono']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Días Vencimiento</label>
        <input name="diasven" type="number" class="form-control"
               value="<?= htmlspecialchars($rec['ct_diasven']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Agente Retención</label>
        <input name="retencion" class="form-control"
               value="<?= htmlspecialchars($rec['ct_retencion']) ?>">
      </div>
      <div class="col-md-12">
        <label class="form-label">Dirección</label>
        <input name="direccion" class="form-control"
               value="<?= htmlspecialchars($rec['ct_direccion']) ?>">
      </div>
      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
      </div>
    </div>
  </form>

  <table id="tabla" class="table table-striped">
    <thead class="table-light">
      <tr>
        <th>Código</th>
        <th>Razón Social</th>
        <th>RUC</th>
        <th>Teléfono</th>
        <th>Días Ven.</th>
        <th>Retención</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($r = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars(rtrim($r['ct_codigo'])) ?></td>
          <td><?= htmlspecialchars($r['ct_descripcion']) ?></td>
          <td><?= htmlspecialchars($r['ct_ruc']) ?></td>
          <td><?= htmlspecialchars($r['ct_telefono']) ?></td>
          <td><?= htmlspecialchars($r['ct_diasven']) ?></td>
          <td><?= $r['ct_retencion']=='1' ? 'Sí' : 'No' ?></td>
          <td>
            <a href="?codigo=<?= urlencode($r['ct_codigo']) ?>&return=<?= urlencode($from) ?>" class="btn btn-sm btn-warning">Editar</a>
            <a href="?eliminar=<?= urlencode($r['ct_codigo']) ?>&return=<?= urlencode($from) ?>" class="btn btn-sm btn-danger" onclick="return confirm('¿Eliminar este registro?')">Eliminar</a>
          </td>
        </tr>
      <?php endwhile; ?>
    </tbody>
  </table>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    $(function() {
      $('#tabla').DataTable({
        language: { url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });
    });

    document.querySelector('form').addEventListener('submit', function (e) {
      const razon = document.querySelector('[name="descripcion"]');
      const ruc = document.querySelector('[name="ruc"]');
      let faltan = [];

      [razon, ruc].forEach(el => el.style.backgroundColor = '');

      if (!razon.value.trim()) {
        razon.style.backgroundColor = '#fff3cd';
        faltan.push('Razón Social');
      }

      if (!ruc.value.trim()) {
        ruc.style.backgroundColor = '#fff3cd';
        faltan.push('RUC');
      }

      if (faltan.length > 0) {
        e.preventDefault();
        Swal.fire('Campos obligatorios', 'Debe completar: ' + faltan.join(', '), 'warning');
      }
    });

    document.querySelectorAll('input').forEach(el => {
      el.addEventListener('input', () => el.style.backgroundColor = '');
    });
  </script>
</body>
</html>