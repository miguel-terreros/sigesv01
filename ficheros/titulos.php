<?php
// facturacion/titulos.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// ————————————————
// GUARDAR / ACTUALIZAR
// ————————————————
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $codigo     = $_POST['codigo'];
    $descripcion= $_POST['descripcion'];
    $grupo      = $_POST['grupo'];
    $usuario    = $_SESSION['usuario'];

    // ¿Existe ya?
    $chk = sqlsrv_query($conn,
        "SELECT tt_codigo FROM tarifario_base_titulo WHERE tt_codigo = ?",
        [$codigo]
    );

    if ($chk && sqlsrv_fetch_array($chk)) {
        // UPDATE
        $sql = "
            UPDATE tarifario_base_titulo
               SET tt_descripcion = ?,
                   tt_grupocont   = ?,
                   tt_fecpro      = GETDATE(),
                   tt_usuario     = ?
             WHERE tt_codigo      = ?
        ";
        $params = [ $descripcion, $grupo, $usuario, $codigo ];
    } else {
        // INSERT
        $sql = "
            INSERT INTO tarifario_base_titulo
                (tt_codigo, tt_descripcion, tt_grupocont, tt_fecpro, tt_usuario)
            VALUES
                (?, ?, ?, GETDATE(), ?)
        ";
        $params = [ $codigo, $descripcion, $grupo, $usuario ];
    }

    sqlsrv_query($conn, $sql, $params);

    echo "<script>
            Swal.fire('Guardado','Título guardado correctamente','success')
                 .then(()=> window.location='titulos.php');
          </script>";
    exit;
}

// ————————————————
// ELIMINAR
// ————————————————
if (isset($_GET['eliminar'])) {
    $cod = $_GET['eliminar'];
    sqlsrv_query($conn,
        "DELETE FROM tarifario_base_titulo WHERE tt_codigo = ?",
        [$cod]
    );
    echo "<script>
            Swal.fire('Eliminado','Título eliminado correctamente','success')
                 .then(()=> window.location='titulos.php');
          </script>";
    exit;
}

// ————————————————
// CARGAR PARA EDICIÓN
// ————————————————
$edit        = false;
$rowEdit     = ['tt_codigo'=>'','tt_descripcion'=>'','tt_grupocont'=>''];
if (isset($_GET['codigo'])) {
    $edit    = true;
    $st      = sqlsrv_query($conn,
                 "SELECT * FROM tarifario_base_titulo WHERE tt_codigo = ?",
                 [$_GET['codigo']]);
    $rowEdit = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
}

// ————————————————
// LISTAR GRUPOS
// ————————————————
$grupos = [];
$gq     = sqlsrv_query($conn,
    "SELECT gc_codigo, gc_descripcion
       FROM Grupo_Tarifario
      ORDER BY gc_descripcion"
);
while ($g = sqlsrv_fetch_array($gq, SQLSRV_FETCH_ASSOC)) {
    $grupos[] = $g;
}

// ————————————————
// LISTAR TÍTULOS
// ————————————————
$titulos = [];
$tq      = sqlsrv_query($conn,
    "SELECT t.tt_codigo, t.tt_descripcion, t.tt_grupocont,
            g.gc_descripcion AS grupo_desc
       FROM tarifario_base_titulo t
  LEFT JOIN Grupo_Tarifario g
         ON t.tt_grupocont = g.gc_codigo
      ORDER BY t.tt_codigo"
);
while ($t = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $titulos[] = $t;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Mantenimiento de Títulos Tarifario</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">
  <h3>Mantenimiento de Títulos Tarifario</h3>
  <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver al Menú</a>

  <!-- FORMULARIO -->
  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="guardar" value="1">

    <div class="row g-3">
      <!-- Código -->
      <div class="col-md-2">
        <label class="form-label">Código</label>
        <input name="codigo" class="form-control" maxlength="3" required
               value="<?= htmlspecialchars($rowEdit['tt_codigo']) ?>"
               <?= $edit ? 'readonly' : '' ?>>
      </div>

      <!-- Grupo -->
      <div class="col-md-3">
        <label class="form-label">Grupo</label>
        <select name="grupo" class="form-select" required>
          <option value="">-- seleccione --</option>
          <?php foreach ($grupos as $g): ?>
            <option value="<?= $g['gc_codigo'] ?>"
              <?= $g['gc_codigo']==$rowEdit['tt_grupocont']?'selected':''?>>
              <?= htmlspecialchars($g['gc_descripcion']) ?>
            </option>
          <?php endforeach ?>
        </select>
      </div>

      <!-- Descripción -->
      <div class="col-md-7">
        <label class="form-label">Descripción</label>
        <input name="descripcion" class="form-control" maxlength="80" required
               value="<?= htmlspecialchars($rowEdit['tt_descripcion']) ?>">
      </div>

      <!-- Botones adicionales -->
      <div class="col-12">
        <button type="button" id="btnAsignaCuenta" class="btn btn-info me-2">
          <i class="bi bi-journal-plus"></i> Asigna Cuenta a Título
        </button>
        <button type="button" id="btnAsignaGrupo" class="btn btn-secondary">
          <i class="bi bi-diagram-3"></i> Asigna Grupo a Título
        </button>
      </div>

      <!-- Botón Guardar -->
      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">
          <i class="bi bi-save"></i> Guardar
        </button>
      </div>
    </div>
  </form>

  <!-- TABLA -->
  <div class="card">
    <div class="card-body p-0">
      <table id="tabla" class="table table-striped mb-0">
        <thead class="table-light">
          <tr>
            <th>Código</th>
            <th>Descripción</th>
            <th>Grupo</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($titulos as $t): ?>
            <tr>
              <td><?= htmlspecialchars($t['tt_codigo']) ?></td>
              <td><?= htmlspecialchars($t['tt_descripcion']) ?></td>
              <td><?= htmlspecialchars($t['grupo_desc']) ?></td>
              <td>
                <a href="?codigo=<?= urlencode($t['tt_codigo']) ?>"
                   class="btn btn-sm btn-warning">
                  <i class="bi bi-pencil"></i> Editar
                </a>
                <a href="?eliminar=<?= urlencode($t['tt_codigo']) ?>"
                   class="btn btn-sm btn-danger"
                   onclick="return confirm('¿Eliminar este Título?')">
                  <i class="bi bi-trash"></i> Eliminar
                </a>
              </td>
            </tr>
          <?php endforeach ?>
        </tbody>
      </table>
    </div>
  </div>

  <!-- SCRIPTS -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    $(function(){
      $('#tabla').DataTable({
        language: { url: '//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });
    });

    // TODO: vincular #btnAsignaCuenta y #btnAsignaGrupo
    $('#btnAsignaCuenta').on('click', function(){
      // aquí irá la lógica para "Asignar Cuenta a Título"
      alert('Asignar Cuenta a Título — función pendiente');
    });
    $('#btnAsignaGrupo').on('click', function(){
      // aquí irá la lógica para "Asignar Grupo a Título"
      alert('Asignar Grupo a Título — función pendiente');
    });
  </script>
</body>
</html>
