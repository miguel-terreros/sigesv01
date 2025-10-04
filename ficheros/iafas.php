<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

function check_sqlsrv($res) {
    if ($res === false) {
        echo '<pre>' . print_r(sqlsrv_errors(), true) . '</pre>';
        exit;
    }
    return $res;
}

$edit = false;
$rec = [
    'ae_codi' => '', 'ae_tipo' => '', 'ae_desc' => '', 'ae_dcorta' => '',
    'ae_ruc' => '', 'ae_direcc' => '', 'ae_rele' => '', 'ae_tele' => '',
    'ae_www' => '', 'ae_feci' => null, 'ae_fecf' => null
];
$nextCode = '';

if (!empty($_GET['codigo'])) {
    $edit = true;
    $code = rtrim($_GET['codigo']);
    $st = check_sqlsrv(sqlsrv_query($conn, "SELECT * FROM Aseguradora WHERE ae_codi = ?", [$code]));
    $rec = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC) ?: $rec;
} else {
    $mx = check_sqlsrv(sqlsrv_query($conn, "SELECT MAX(CAST(ae_codi AS INT)) AS m FROM Aseguradora WHERE ISNUMERIC(ae_codi)=1"));
    $mr = sqlsrv_fetch_array($mx, SQLSRV_FETCH_ASSOC);
    $next = ($mr['m'] !== null ? $mr['m'] + 1 : 1);
    $nextCode = str_pad($next, 3, '0', STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $cod = $_POST['codigo'];
    $tipo = $_POST['tipo'];
    $rs = $_POST['rsocial'];
    $dc = $_POST['dcorta'];
    $ruc = $_POST['ruc'];
    $dir = $_POST['direcc'];
    $rep = $_POST['rele'];
    $tel = $_POST['tele'];
    $web = $_POST['web'];
    $feci = !empty($_POST['feci']) ? DateTime::createFromFormat('Y-m-d', $_POST['feci'])->format('Ymd') . " 00:00:00" : null;
    $fecf = !empty($_POST['fecf']) ? DateTime::createFromFormat('Y-m-d', $_POST['fecf'])->format('Ymd') . " 00:00:00" : null;

    $flag = '1';
    $usr = $_SESSION['usuario'];

    $chk = check_sqlsrv(sqlsrv_query($conn, "SELECT ae_codi FROM Aseguradora WHERE ae_codi = ?", [$cod]));

    if (sqlsrv_fetch_array($chk)) {
        $sql = "UPDATE Aseguradora SET ae_tipo=?, ae_desc=?, ae_dcorta=?, ae_ruc=?, ae_direcc=?, ae_rele=?, ae_tele=?, ae_www=?, ae_feci=?, ae_fecf=?, ae_flag=?, ae_feca=GETDATE(), ae_usra=? WHERE ae_codi=?";
        $params = [$tipo, $rs, $dc, $ruc, $dir, $rep, $tel, $web, $feci, $fecf, $flag, $usr, $cod];
    } else {
        $sql = "INSERT INTO Aseguradora(ae_codi, ae_tipo, ae_desc, ae_dcorta, ae_ruc, ae_direcc, ae_rele, ae_tele, ae_www, ae_feci, ae_fecf, ae_flag, ae_feca, ae_usra)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE(), ?)";
        $params = [$cod, $tipo, $rs, $dc, $ruc, $dir, $rep, $tel, $web, $feci, $fecf, $flag, $usr];
    }

    check_sqlsrv(sqlsrv_query($conn, $sql, $params));
    $_SESSION['msg'] = 'Registro guardado correctamente';
    header("Location: iafas.php");
    exit;
}

if (isset($_GET['eliminar'])) {
    $c = rtrim($_GET['eliminar']);
    check_sqlsrv(sqlsrv_query($conn, "DELETE FROM Aseguradora WHERE ae_codi = ?", [$c]));
    $_SESSION['msg'] = 'Registro eliminado correctamente';
    header("Location: iafas.php");
    exit;
}

$tipos = [];
$tq = check_sqlsrv(sqlsrv_query($conn, "SELECT ts_codi, ts_desc FROM tipo_aseguradora WHERE ts_flag='1' ORDER BY ts_desc"));
while ($t = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $tipos[] = $t;
}

$lq = check_sqlsrv(sqlsrv_query($conn, "SELECT ae_codi, ae_desc, ae_dcorta, ae_ruc, ae_tele FROM Aseguradora ORDER BY ae_codi"));
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mantenimiento de IAFAS</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">

  <h3>Mantenimiento de IAFAS</h3>
  <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

  <?php if (isset($_SESSION['msg'])): ?>
    <script>
      Swal.fire({ icon: 'success', title: 'Correcto', text: '<?= $_SESSION['msg'] ?>', timer: 2000, showConfirmButton: false });
    </script>
    <?php unset($_SESSION['msg']); ?>
  <?php endif; ?>

  <form method="post" class="card p-4 mb-4">
    <div class="row g-3">
      <div class="col-md-2">
        <label class="form-label">Código</label>
        <input name="codigo" class="form-control" maxlength="3" value="<?= htmlspecialchars($edit ? $rec['ae_codi'] : $nextCode) ?>" readonly>
      </div>
      <div class="col-md-3">
        <label class="form-label">Tipo *</label>
        <select name="tipo" class="form-select" required>
          <option value="">-- seleccione --</option>
          <?php foreach ($tipos as $t): ?>
            <option value="<?= $t['ts_codi'] ?>" <?= $t['ts_codi'] == $rec['ae_tipo'] ? 'selected' : '' ?>><?= htmlspecialchars($t['ts_desc']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-7">
        <label class="form-label">Razón Social *</label>
        <input name="rsocial" class="form-control" value="<?= htmlspecialchars($rec['ae_desc']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Desc. Corta *</label>
        <input name="dcorta" class="form-control" value="<?= htmlspecialchars($rec['ae_dcorta']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">RUC *</label>
        <input name="ruc" class="form-control" value="<?= htmlspecialchars($rec['ae_ruc']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Teléfono</label>
        <input name="tele" class="form-control" value="<?= htmlspecialchars($rec['ae_tele']) ?>">
      </div>
      <div class="col-12">
        <label class="form-label">Dirección *</label>
        <input name="direcc" class="form-control" value="<?= htmlspecialchars($rec['ae_direcc']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Representante Legal</label>
        <input name="rele" class="form-control" value="<?= htmlspecialchars($rec['ae_rele']) ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Página Web</label>
        <input name="web" class="form-control" value="<?= htmlspecialchars($rec['ae_www'] ?? '') ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Fecha Inicio Cob. *</label>
        <input type="date" name="feci" class="form-control" value="<?= $rec['ae_feci'] instanceof DateTime ? $rec['ae_feci']->format('Y-m-d') : '' ?>">
      </div>
      <div class="col-md-6">
        <label class="form-label">Fecha Fin Cob. *</label>
        <input type="date" name="fecf" class="form-control" value="<?= $rec['ae_fecf'] instanceof DateTime ? $rec['ae_fecf']->format('Y-m-d') : '' ?>">
      </div>
      <div class="col-12 text-end">
        <button type="button" id="btnGuardar" class="btn btn-primary">Guardar</button>
      </div>
    </div>
  </form>

  <table id="tabla" class="table table-striped">
    <thead>
      <tr>
        <th>Código</th>
        <th>Razón Social</th>
        <th>Desc. Corta</th>
        <th>RUC</th>
        <th>Teléfono</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($r = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars(rtrim($r['ae_codi'])) ?></td>
          <td><?= htmlspecialchars($r['ae_desc']) ?></td>
          <td><?= htmlspecialchars($r['ae_dcorta']) ?></td>
          <td><?= htmlspecialchars($r['ae_ruc']) ?></td>
          <td><?= htmlspecialchars($r['ae_tele']) ?></td>
          <td>
            <a href="?codigo=<?= rtrim($r['ae_codi']) ?>" class="btn btn-sm btn-warning">Editar</a>
            <a href="?eliminar=<?= rtrim($r['ae_codi']) ?>" class="btn btn-sm btn-danger" onclick="return confirm('¿Eliminar este registro?')">Eliminar</a>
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

    document.getElementById('btnGuardar').addEventListener('click', function () {
      const tipo = document.querySelector('[name="tipo"]').value.trim();
      const rs = document.querySelector('[name="rsocial"]').value.trim();
      const dc = document.querySelector('[name="dcorta"]').value.trim();
      const ruc = document.querySelector('[name="ruc"]').value.trim();
      const feci = document.querySelector('[name="feci"]').value.trim();
      const fecf = document.querySelector('[name="fecf"]').value.trim();

      if (!tipo || !rs || !dc || !ruc || !feci || !fecf) {
        Swal.fire('Faltan campos obligatorios', 'Por favor complete todos los campos requeridos.', 'warning');
        return;
      }

      if (feci > fecf) {
        Swal.fire('Fechas inválidas', 'La fecha de inicio no puede ser mayor que la de fin.', 'error');
        return;
      }

      this.closest('form').submit();
    });

      document.getElementById('btnGuardar').addEventListener('click', function () {
      const campos = {
        tipo:     document.querySelector('[name="tipo"]'),
        rsocial:  document.querySelector('[name="rsocial"]'),
        dcorta:   document.querySelector('[name="dcorta"]'),
        ruc:      document.querySelector('[name="ruc"]'),
        direcc:   document.querySelector('[name="direcc"]'),
        feci:     document.querySelector('[name="feci"]'),
        fecf:     document.querySelector('[name="fecf"]')
      };

      let faltantes = [];

      // Reiniciar estilos
      Object.values(campos).forEach(c => c.style.backgroundColor = '');

      for (let [key, campo] of Object.entries(campos)) {
        if (!campo.value.trim()) {
          campo.style.backgroundColor = '#fff3cd'; // Amarillo claro
          let label = campo.previousElementSibling?.innerText ?? key;
          faltantes.push(label);
        }
      }

      if (campos.feci.value && campos.fecf.value && campos.feci.value > campos.fecf.value) {
        campos.feci.style.backgroundColor = '#fff3cd';
        campos.fecf.style.backgroundColor = '#fff3cd';
        Swal.fire('Fechas inválidas', 'La fecha de inicio no puede ser mayor que la de fin.', 'error');
        return;
      }

      if (faltantes.length > 0) {
        Swal.fire('Campos obligatorios', 'Faltan completar los siguientes campos:\n' + faltantes.join(', '), 'warning');
        return;
      }

      this.closest('form').submit();
    });

    // Al escribir, quitar el fondo suave automáticamente
    document.querySelectorAll('input, select').forEach(el => {
      el.addEventListener('input', () => {
        el.style.backgroundColor = '';
      });
    });
  </script>
</body>
</html>
