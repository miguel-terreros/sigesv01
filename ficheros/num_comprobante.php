<?php
// facturacion/num_comprobante.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include "../conexion.php";

// —————— GUARDAR / ACTUALIZAR ——————
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $tipo     = $_POST['tipo_doc'];
    $serie    = $_POST['serie'];
    $numero   = $_POST['numero'];
    $lineas   = $_POST['cnt_item'];
    $user     = $_SESSION['usuario'];

    // ¿Existe registro para este tipo+serie?
    $chk = sqlsrv_query(
        $conn,
        "SELECT Nm_Tipo_Doc FROM Numeracion WHERE Nm_Tipo_Doc = ? AND Nm_serie = ?",
        [$tipo, $serie]
    );

    if ($chk && sqlsrv_fetch_array($chk)) {
        // UPDATE
        $sql = "
          UPDATE Numeracion SET
            Nm_numero   = ?,
            Nm_Cnt_Item = ?,
            Nm_UserAct  = ?,
            Nm_FecReg   = GETDATE()
          WHERE Nm_Tipo_Doc = ? AND Nm_serie = ?
        ";
        $params = [
          $numero, $lineas, $user,
          $tipo, $serie
        ];
    } else {
        // INSERT
        $sql = "
          INSERT INTO Numeracion(
            Nm_Tipo_Doc, Nm_serie,
            Nm_numero, Nm_Cnt_Item,
            Nm_Usuario, Nm_FecReg
          ) VALUES (
            ?, ?, ?, ?, ?, GETDATE()
          )
        ";
        $params = [
          $tipo, $serie,
          $numero, $lineas,
          $user
        ];
    }

    sqlsrv_query($conn, $sql, $params);
    header("Location: num_comprobante.php");
    exit;
}

// —————— ELIMINAR ——————
if (isset($_GET['eliminar'])) {
    $t = $_GET['tipo'];
    $s = $_GET['serie'];
    sqlsrv_query(
      $conn,
      "DELETE FROM Numeracion WHERE Nm_Tipo_Doc = ? AND Nm_serie = ?",
      [$t, $s]
    );
    header("Location: num_comprobante.php");
    exit;
}

// —————— CARGAR PARA EDICIÓN ——————
$edit = false;
$rec = [
    'Nm_Tipo_Doc' => '',
    'Nm_serie'    => '',
    'Nm_numero'   => '',
    'Nm_Cnt_Item' => ''
];
if (isset($_GET['tipo'], $_GET['serie'])) {
    $edit = true;
    $st = sqlsrv_query(
      $conn,
      "SELECT * FROM Numeracion WHERE Nm_Tipo_Doc = ? AND Nm_serie = ?",
      [$_GET['tipo'], $_GET['serie']]
    );
    if ($st) {
        $rec = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
    }
}

// —————— LISTAR TIPOS DE DOCUMENTO ——————
$docs = [];
$dq = sqlsrv_query($conn,
  "SELECT Dge_codigo, Dge_descripcion
     FROM Datos_Generales
    ORDER BY Dge_descripcion"
);
while ($d = sqlsrv_fetch_array($dq, SQLSRV_FETCH_ASSOC)) {
    $docs[] = $d;
}

// —————— LISTAR NUMERACIÓN ——————
$lq = sqlsrv_query($conn,
  "SELECT
     n.Nm_Tipo_Doc,
     g.Dge_descripcion AS documento,
     n.Nm_serie,
     n.Nm_numero,
     n.Nm_Cnt_Item
   FROM Numeracion n
   LEFT JOIN Datos_Generales g
     ON g.Dge_codigo = n.Nm_Tipo_Doc
   ORDER BY n.Nm_Tipo_Doc, n.Nm_serie"
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Control de Numeración de Comprobantes</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
</head>
<body class="container py-4">

  <h3>Fichero: Control de Numeración de Comprobantes</h3>
  <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="guardar" value="1">
    <div class="row g-3">
      <div class="col-md-4">
        <label class="form-label">Tipo de Documento</label>
        <select name="tipo_doc" class="form-select" required <?= $edit?'disabled':''?>>
          <option value="">-- seleccione --</option>
          <?php foreach($docs as $d): ?>
            <option value="<?= htmlspecialchars($d['Dge_codigo']) ?>"
              <?= $d['Dge_codigo']===$rec['Nm_Tipo_Doc']?'selected':''?>>
              <?= htmlspecialchars($d['Dge_descripcion']) ?>
            </option>
          <?php endforeach ?>
        </select>
        <?php if($edit): ?>
          <input type="hidden" name="tipo_doc" value="<?= htmlspecialchars($rec['Nm_Tipo_Doc']) ?>">
        <?php endif ?>
      </div>
      <div class="col-md-2">
        <label class="form-label">Serie</label>
        <input name="serie" class="form-control" maxlength="3" required
               value="<?= htmlspecialchars($rec['Nm_serie']) ?>"
               <?= $edit?'readonly':''?>>
      </div>
      <div class="col-md-3">
        <label class="form-label">Número</label>
        <input name="numero" class="form-control" maxlength="8" required
               value="<?= htmlspecialchars($rec['Nm_numero']) ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label">Nº Líneas X Comprobante</label>
        <input name="cnt_item" type="number" class="form-control" required
               value="<?= htmlspecialchars($rec['Nm_Cnt_Item']) ?>">
      </div>
      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
        <button type="reset" class="btn btn-secondary ms-2">Deshacer</button>
      </div>
    </div>
  </form>

  <div class="card">
    <div class="card-body p-0">
      <table id="tabla" class="table table-striped mb-0">
        <thead class="table-light">
          <tr>
            <th>Documento</th>
            <th>Serie</th>
            <th>Número</th>
            <th>Nº Líneas</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php while($r = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= htmlspecialchars($r['documento']) ?></td>
            <td><?= htmlspecialchars($r['Nm_serie']) ?></td>
            <td><?= htmlspecialchars($r['Nm_numero']) ?></td>
            <td><?= htmlspecialchars($r['Nm_Cnt_Item']) ?></td>
            <td>
              <a href="?tipo=<?= urlencode($r['Nm_Tipo_Doc']) ?>
                           &serie=<?= urlencode($r['Nm_serie']) ?>"
                 class="btn btn-sm btn-warning">Editar</a>
              <a href="?eliminar=1
                           &tipo=<?= urlencode($r['Nm_Tipo_Doc']) ?>
                           &serie=<?= urlencode($r['Nm_serie']) ?>"
                 class="btn btn-sm btn-danger"
                 onclick="return confirm('¿Eliminar este registro?')">
               Eliminar
              </a>
            </td>
          </tr>
          <?php endwhile?>
        </tbody>
      </table>
    </div>
  </div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    $(function(){
      $('#tabla').DataTable({
        language:{ url:'//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });
    });
  </script>
</body>
</html>
