<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";
/** Ejecución de consulta con manejo de errores */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// Ajax flag
$isAjax = !empty($_POST['ajax']);

// 1) Procesar POST (add / edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'];
    $usuario  = $_SESSION['usuario'];
    $cod      = $_POST['es_codigo'];
    $desc     = $_POST['es_descripcion'];

    if ($action === 'add') {
        // Generar siguiente código automático: 001, 002, ...
        $n = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(es_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Especialidades", []
        );
        $cod = sqlsrv_fetch_array($n, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Especialidades
          (es_codigo, es_descripcion, es_usuario, es_fecpro)
         VALUES (?,?,?,GETDATE())";
        $params = [$cod, $desc, $usuario];
    } else {
        // edit
        $sql = "UPDATE Especialidades SET
                  es_descripcion = ?,
                  es_usuario     = ?,
                  es_fecpro      = GETDATE()
                WHERE es_codigo = ?";
        $params = [$desc, $usuario, $cod];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: especialidades.php");
        exit;
    }
}

// 2) Prefill para edición
$edit = false;
$record = [
    'es_codigo'      => '',
    'es_descripcion' => ''
];
if (isset($_GET['edit'])) {
    $edit = true;
    $cod  = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT es_codigo, es_descripcion
           FROM Especialidades
          WHERE es_codigo = ?", [$cod]
    );
    $record = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) Listado completo
$res = exec_query($conn,
    "SELECT
       es_codigo,
       es_descripcion,
       es_usuario,
       CONVERT(VARCHAR(10), es_fecpro, 23) AS es_fecha
     FROM Especialidades
     ORDER BY es_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Especialidades</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <h3 class="d-flex justify-content-between align-items-center mb-4">
      Fichero: Especialidades
      <a href="../admision/menu.php" class="btn btn-secondary">Volver al Menú</a>
    </h3>

    <!-- FORMULARIO DE ALTA / EDICIÓN -->
    <form id="frmEsp" class="row g-3 align-items-end mb-5">
      <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
      <input type="hidden" name="ajax" value="1">

      <div class="col-md-2">
        <label for="es_codigo" class="form-label">Código</label>
        <input type="text" id="es_codigo" name="es_codigo" class="form-control" readonly
               value="<?= htmlspecialchars($record['es_codigo']) ?>">
      </div>
      <div class="col-md-6">
        <label for="es_descripcion" class="form-label">Descripción de Especialidad</label>
        <input type="text" id="es_descripcion" name="es_descripcion" class="form-control" required
               value="<?= htmlspecialchars($record['es_descripcion']) ?>">
      </div>
      <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-primary">
          <?= $edit ? 'Modificar' : 'Guardar' ?>
        </button>
      </div>
    </form>

    <!-- TABLA DE ESPECIALIDADES -->
    <table id="tblEsp" class="table table-striped table-bordered">
      <thead class="table-light">
        <tr>
          <th>Código</th>
          <th>Descripción</th>
          <th>Usuario</th>
          <th>Fecha Registro</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
      <?php while ($row = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars($row['es_codigo']) ?></td>
          <td><?= htmlspecialchars($row['es_descripcion']) ?></td>
          <td><?= htmlspecialchars($row['es_usuario']) ?></td>
          <td><?= $row['es_fecha'] ?></td>
          <td>
            <a href="?edit=<?= urlencode($row['es_codigo']) ?>" class="btn btn-sm btn-warning">
              Editar
            </a>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>

  <!-- Scripts -->
  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    // Inicializa DataTable
    $(document).ready(() => {
      $('#tblEsp').DataTable({
        pageLength: 20,
        lengthChange: false,
        ordering: false,
        language: {
          search:     "Buscar:",
          lengthMenu: "Mostrar _MENU_ registros",
          info:       "Mostrando _START_ a _END_ de _TOTAL_ registros",
          zeroRecords:"No se encontraron registros",
          paginate:   { previous:"Anterior", next:"Siguiente" }
        }
      });
    });

    // Envío AJAX con confirmación y limpieza
    $('#frmEsp').on('submit', function(e) {
      e.preventDefault();
      const desc = $('#es_descripcion').val().trim();
      if (!desc) {
        return Swal.fire('Error','Debe ingresar descripción','error');
      }
      Swal.fire({
        title: `¿${$(this).find('input[name=action]').val()==='add'?'Crear':'Modificar'} especialidad?`,
        text: desc,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí'
      }).then(r => {
        if (!r.isConfirmed) return;
        $.ajax({
          url: 'especialidades.php',
          method: 'POST',
          data: new FormData(this),
          processData: false,
          contentType: false,
          dataType: 'json'
        }).done(json => {
          if (json.success) {
            Swal.fire('¡Listo!','Guardado con éxito.','success')
              .then(()=> window.location.href = 'especialidades.php');
          } else {
            Swal.fire('Error','No se pudo guardar.','error');
          }
        });
      });
    });
  </script>
</body>
</html>
