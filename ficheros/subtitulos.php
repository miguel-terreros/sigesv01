<?php
// facturacion/subtitulos.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// ——————————————————————
// TÍTULO SELECCIONADO (puede estar vacío)
// ——————————————————————
$selectedTitle = $_GET['titulo'] ?? '';

// ——————————————————————
// GUARDAR / ACTUALIZAR
// ——————————————————————
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $titulo      = $_POST['titulo'];
    $codigo      = $_POST['codigo'];
    $descripcion = $_POST['descripcion'];
    $usuario     = $_SESSION['usuario'];

    $chk = sqlsrv_query($conn,
        "SELECT 1
           FROM tarifario_base_subtitulo
          WHERE ts_titulo = ? AND ts_codigo = ?",
        [$titulo, $codigo]
    );

    if ($chk && sqlsrv_fetch_array($chk)) {
        // UPDATE
        $sql    = "
            UPDATE tarifario_base_subtitulo
               SET ts_descripcion = ?,
                   ts_usuario     = ?,
                   ts_fecpro      = GETDATE()
             WHERE ts_titulo      = ?
               AND ts_codigo      = ?
        ";
        $params = [ $descripcion, $usuario, $titulo, $codigo ];
    } else {
        // INSERT
        $sql    = "
            INSERT INTO tarifario_base_subtitulo
                (ts_titulo, ts_codigo, ts_descripcion, ts_usuario, ts_fecpro)
            VALUES
                (?, ?, ?, ?, GETDATE())
        ";
        $params = [ $titulo, $codigo, $descripcion, $usuario ];
    }

    sqlsrv_query($conn, $sql, $params);
    echo "<script>
            Swal.fire('Guardado','Subtítulo guardado correctamente','success')
                 .then(()=> window.location='subtitulos.php?titulo={$titulo}');
          </script>";
    exit;
}

// ——————————————————————
// ELIMINAR
// ——————————————————————
if (isset($_GET['eliminar'], $_GET['titulo'], $_GET['codigo'])) {
    sqlsrv_query($conn,
        "DELETE FROM tarifario_base_subtitulo
           WHERE ts_titulo = ? AND ts_codigo = ?",
        [$_GET['titulo'], $_GET['codigo']]
    );
    echo "<script>
            Swal.fire('Eliminado','Subtítulo eliminado correctamente','success')
                 .then(()=> window.location='subtitulos.php?titulo={$_GET['titulo']}');
          </script>";
    exit;
}

// ——————————————————————
// LISTAR TÍTULOS PARA EL SELECT
// ——————————————————————
$titulos = [];
$tq      = sqlsrv_query($conn,
    "SELECT tt_codigo, tt_descripcion
       FROM tarifario_base_titulo
      ORDER BY tt_codigo"
);
while ($t = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $titulos[] = $t;
}

// ——————————————————————
// CALCULAR SIGUIENTE CÓDIGO
// ——————————————————————
$nextCode = '';
if ($selectedTitle && !isset($_GET['codigo'])) {
    $mq = sqlsrv_query($conn,
        "SELECT MAX(ts_codigo) AS maxc
           FROM tarifario_base_subtitulo
          WHERE ts_titulo = ?",
        [$selectedTitle]
    );
    $row = sqlsrv_fetch_array($mq, SQLSRV_FETCH_ASSOC);
    $max = $row['maxc'] ?? '';
    $num = intval($max) + 1;
    $nextCode = str_pad($num, strlen($max), '0', STR_PAD_LEFT);
}

// ——————————————————————
// CARGAR PARA EDICIÓN
// ——————————————————————
$edit = false;
$rec  = ['ts_titulo'=>'','ts_codigo'=>'','ts_descripcion'=>''];
if (isset($_GET['titulo'], $_GET['codigo'])) {
    $edit = true;
    $st   = sqlsrv_query($conn,
        "SELECT * FROM tarifario_base_subtitulo
           WHERE ts_titulo = ? AND ts_codigo = ?",
        [ $_GET['titulo'], $_GET['codigo'] ]
    );
    $rec = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
}

// ——————————————————————
// LISTAR SUBTÍTULOS
// ——————————————————————
$params = [];
$where  = '';
if ($selectedTitle) {
    $where    = 'WHERE s.ts_titulo = ?';
    $params[] = $selectedTitle;
}
$sq = sqlsrv_query($conn,
    "SELECT s.ts_titulo, s.ts_codigo, s.ts_descripcion,
            t.tt_descripcion AS titulo_desc
       FROM tarifario_base_subtitulo s
  LEFT JOIN tarifario_base_titulo t
         ON s.ts_titulo = t.tt_codigo
     $where
      ORDER BY s.ts_titulo, s.ts_codigo",
    $params
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Subtítulos Tarifario</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">
  <h3>Subtítulos Tarifario</h3>
  <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="guardar" value="1">
    <div class="row g-3">
      <!-- Título: mostrar código y nombre -->
            <div class="col-md-4">
            <label class="form-label">Título</label>
            <select id="selTitulo" name="titulo" class="form-select" required>
            <option value="">-- Todos --</option>
            <?php foreach ($titulos as $t): ?>
            <option value="<?= $t['tt_codigo'] ?>"
             <?= $t['tt_codigo'] === ($edit ? $rec['ts_titulo'] : $selectedTitle) ? 'selected' : '' ?>>
            <?= htmlspecialchars($t['tt_codigo'] . ' – ' . $t['tt_descripcion']) ?>
        </option>
        <?php endforeach ?>
    </select>
    </div>


      <!-- Código (solo lectura) -->
      <div class="col-md-2">
        <label class="form-label">Código Sub.</label>
        <input name="codigo"
               class="form-control"
               maxlength="4"
               required
               readonly
               value="<?= $edit
                          ? htmlspecialchars($rec['ts_codigo'])
                          : htmlspecialchars($nextCode) ?>">
      </div>

      <!-- Descripción -->
      <div class="col-md-6">
        <label class="form-label">Descripción</label>
        <input name="descripcion"
               class="form-control"
               maxlength="80"
               required
               value="<?= htmlspecialchars($rec['ts_descripcion'] ?? '') ?>">
      </div>

      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
      </div>
    </div>
  </form>

  <div class="card">
    <div class="card-body p-0">
      <table id="tabla" class="table table-striped mb-0">
        <thead class="table-light">
          <tr>
            <th>Título</th>
            <th>Código</th>
            <th>Subtítulo</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php while ($s = sqlsrv_fetch_array($sq, SQLSRV_FETCH_ASSOC)): ?>
            <tr>
              <td><?= htmlspecialchars($s['titulo_desc']) ?></td>
              <td><?= htmlspecialchars($s['ts_codigo']) ?></td>
              <td><?= htmlspecialchars($s['ts_descripcion']) ?></td>
              <td>
                <a href="?titulo=<?= urlencode($s['ts_titulo']) ?>
                              &codigo=<?= urlencode($s['ts_codigo']) ?>"
                   class="btn btn-sm btn-warning">Editar</a>
                <a href="?titulo=<?= urlencode($s['ts_titulo']) ?>
                              &codigo=<?= urlencode($s['ts_codigo']) ?>
                              &eliminar=1"
                   class="btn btn-sm btn-danger"
                   onclick="return confirm('¿Eliminar este Subtítulo?')">
                  Eliminar
                </a>
              </td>
            </tr>
          <?php endwhile ?>
        </tbody>
      </table>
    </div>
  </div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script>
    // Al cambiar el título, recarga y vuelve a calcular el código
    $('#selTitulo').on('change', function(){
      var t = $(this).val();
      window.location = 'subtitulos.php' + (t ? '?titulo=' + t : '');
    });
  </script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    $(function(){
      $('#tabla').DataTable({
        language:{ url:'//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' },
        paging: false, searching: false, info: false
      });
    });
  </script>
</body>
</html>
