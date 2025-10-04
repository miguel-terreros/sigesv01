<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/**
 * Ejecuta una consulta SQL y detiene la ejecución si hay error.
 */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

$isAjax = !empty($_POST['ajax']);

// 1) PROCESO DE ALTA / EDICIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'];        // 'add' o 'edit'
    $usuario     = $_SESSION['usuario'];
    $codigo      = $_POST['ec_codigo'];
    $descripcion = trim($_POST['ec_descripcion']);
    $abreviatura = trim($_POST['ec_abv']);

    if ($action === 'add') {
        // Generar siguiente código de 3 dígitos
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(ec_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Estados_Civiles", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Estados_Civiles
                 (ec_codigo, ec_descripcion, ec_abv, ec_usuario, ec_fechareg)
                VALUES (?,?,?,?,GETDATE())";
        $params = [$codigo, $descripcion, $abreviatura, $usuario];
    } else {
        // Edición existente
        $sql = "UPDATE Estados_Civiles SET
                    ec_descripcion = ?,
                    ec_abv         = ?,
                    ec_usuario     = ?,
                    ec_fechareg    = GETDATE()
                 WHERE ec_codigo    = ?";
        $params = [$descripcion, $abreviatura, $usuario, $codigo];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: estado_civil.php");
        exit;
    }
}

// 2) CARGAR DATOS PARA EDICIÓN
$edit = false;
$rec = [
    'ec_codigo'      => '',
    'ec_descripcion' => '',
    'ec_abv'         => ''
];
if (isset($_GET['edit'])) {
    $edit = true;
    $c    = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT ec_codigo, ec_descripcion, ec_abv
           FROM Estados_Civiles
          WHERE ec_codigo = ?", [$c]);
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) LISTAR TODOS
$rs = exec_query($conn,
    "SELECT ec_codigo,
            ec_descripcion,
            ec_abv,
            ec_usuario,
            CONVERT(VARCHAR(10),ec_fechareg,23) AS fecha
       FROM Estados_Civiles
       ORDER BY ec_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Estado Civil</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <div class="mx-auto" style="max-width:800px;">
      <h3 class="d-flex justify-content-between mb-4">
        Fichero: Estado Civil
        <a href="../admision/menu.php" class="btn btn-secondary btn-sm">Volver al Menú</a>
      </h3>

      <form id="frmEc" class="row g-1 align-items-end mb-5">
        <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
        <input type="hidden" name="ajax"  value="1">

        <!-- Código (readonly) -->
        <div class="col-md-2">
          <label>Código</label>
          <input type="text" name="ec_codigo" class="form-control" readonly
                 value="<?= $rec['ec_codigo'] ?>">
        </div>

        <!-- Descripción obligatoria -->
        <div class="col-md-5">
          <label>Descripción</label>
          <input type="text" name="ec_descripcion" class="form-control"
                 maxlength="25" value="<?= htmlspecialchars($rec['ec_descripcion']) ?>">
        </div>

        <!-- Abreviatura obligatoria -->
        <div class="col-md-3">
          <label>Abreviatura</label>
          <input type="text" name="ec_abv" class="form-control"
                 maxlength="3" value="<?= htmlspecialchars($rec['ec_abv']) ?>">
        </div>

        <!-- Botón Guardar / Modificar -->
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary btn-sm py-1">
            <?= $edit ? 'Modificar' : 'Guardar' ?>
          </button>
        </div>
      </form>

      <table id="tblEc" class="table table-striped table-bordered">
        <thead class="table-light">
          <tr>
            <th>Código</th>
            <th>Descripción</th>
            <th>Abrev.</th>
            <th>Usuario</th>
            <th>Fecha</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
          <?php while($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= $r['ec_codigo'] ?></td>
            <td><?= htmlspecialchars($r['ec_descripcion']) ?></td>
            <td><?= htmlspecialchars($r['ec_abv']) ?></td>
            <td><?= htmlspecialchars($r['ec_usuario']) ?></td>
            <td><?= $r['fecha'] ?></td>
            <td>
              <button class="btn btn-sm btn-warning btn-edit">Editar</button>
            </td>
          </tr>
          <?php endwhile; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
  $(function(){
    // Inicializar DataTable
    $('#tblEc').DataTable({
      pageLength: 10,
      lengthChange: false,
      ordering: false,
      language: {
        search:      "Buscar:",
        paginate:    { previous:"Atrás", next:"Siguiente" },
        info:        "Mostrando _START_ a _END_ de _TOTAL_ registros",
        zeroRecords: "No se encontró nada"
      }
    });

    // Precargar datos para editar
    $('#tblEc').on('click','.btn-edit', function(){
      let data = $('#tblEc').DataTable().row($(this).closest('tr')).data();
      $('input[name="ec_codigo"]').val(data[0]);
      $('input[name="ec_descripcion"]').val(data[1]);
      $('input[name="ec_abv"]').val(data[2]);
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Validaciones y guardado AJAX
    $('#frmEc').on('submit', function(e){
      e.preventDefault();
      let desc = $('input[name="ec_descripcion"]').val().trim();
      let abv  = $('input[name="ec_abv"]').val().trim();
      if (!desc) {
        return Swal.fire('Atención','La Descripción es obligatoria.','warning');
      }
      if (!abv) {
        return Swal.fire('Atención','La Abreviatura es obligatoria.','warning');
      }
      let acción = $('input[name="action"]').val() === 'add' ? 'guardar' : 'modificar';
      Swal.fire({
        title: `¿Deseas ${acción} este estado civil?`,
        text: `${abv} – ${desc}`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí'
      }).then(res => {
        if (!res.isConfirmed) return;
        $.ajax({
          url: 'estado_civil.php',
          method: 'POST',
          data: new FormData(this),
          processData: false,
          contentType: false,
          dataType: 'json'
        }).done(json => {
          if (json.success) {
            Swal.fire('¡Listo!', `Estado civil ${acción}do con éxito.`, 'success')
              .then(() => location.reload());
          } else {
            Swal.fire('Error','No se pudo guardar.','error');
          }
        });
      });
    });
  });
  </script>
</body>
</html>
