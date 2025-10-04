<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/** Ejecuta una consulta y muere si hay error */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

$isAjax = !empty($_POST['ajax']);

// 1) ALTA / EDICIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'];            // 'add' o 'edit'
    $usuario  = $_SESSION['usuario'];
    $codigo   = $_POST['co_codigo'];
    $abrevia  = $_POST['co_descorta'];
    $descr    = $_POST['co_descripcion'];
    $tipo     = isset($_POST['co_tipo']) ? 1 : 0;  // checkbox

    if ($action === 'add') {
        // Generar siguiente código
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(co_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Consultorios", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Consultorios
          (co_codigo,co_descorta,co_descripcion,co_tipo,co_user,co_fecpro)
         VALUES (?,?,?,?,?,GETDATE())";
        $params = [$codigo, $abrevia, $descr, $tipo, $usuario];
    } else {
        // Editar existente
        $sql = "UPDATE Consultorios SET
            co_descorta    = ?,
            co_descripcion = ?,
            co_tipo        = ?,
            co_user        = ?,
            co_fecpro      = GETDATE()
          WHERE co_codigo  = ?";
        $params = [$abrevia, $descr, $tipo, $usuario, $codigo];
    }

    exec_query($conn, $sql, $params);
    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success'=>true]);
        exit;
    } else {
        header("Location: consultorios_fisicos.php");
        exit;
    }
}

// 2) PREFILL para edición
$edit = false;
$rec = [
  'co_codigo'=>'',
  'co_descorta'=>'',
  'co_descripcion'=>'',
  'co_tipo'=>0
];
if (isset($_GET['edit'])) {
    $edit = true;
    $c = $_GET['edit'];
    $r = exec_query($conn,
      "SELECT co_codigo,co_descorta,co_descripcion,co_tipo
         FROM Consultorios WHERE co_codigo=?",[$c]);
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) LISTADO
$rs = exec_query($conn,
  "SELECT co_codigo,co_descorta,co_descripcion,
          CASE co_tipo WHEN 1 THEN 'Terceros' ELSE 'Interno' END AS tipo,
          co_user, CONVERT(VARCHAR(10),co_fecpro,23) AS fecha
     FROM Consultorios
     ORDER BY co_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Consultorios Físicos</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <h3 class="d-flex justify-content-between mb-4">
      Fichero: Consultorios Físicos
      <a href="../admision/menu.php" class="btn btn-secondary">Volver al Menú</a>
    </h3>

    <form id="frmCons" class="row g-1 align-items-end mb-5">
      <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
      <input type="hidden" name="ajax"  value="1">

      <!-- Fila 1 -->
      <div class="col-md-2">
        <label>Código</label>
        <input type="text" name="co_codigo" class="form-control" readonly
               value="<?= $rec['co_codigo'] ?>">
      </div>
      <div class="col-md-3">
        <label>Abreviatura</label>
        <input type="text" name="co_descorta" class="form-control" maxlength="4"
               value="<?= $rec['co_descorta'] ?>">
      </div>

      <!-- Fila 2 -->
      <div class="col-md-7">
        <label>Descripción del Consultorio</label>
        <input type="text" name="co_descripcion" class="form-control" maxlength="30"
               value="<?= $rec['co_descripcion'] ?>">
      </div>

      <!-- Fila 3 -->
      <div class="col-md-12">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="co_tipo" id="chkTipo"
                 <?= $rec['co_tipo'] ? 'checked' : '' ?>>
          <label class="form-check-label" for="chkTipo">
            Consultorio Terceros
          </label>
        </div>
      </div>

      <!-- Botón Guardar/Modificar -->
      <div class="col-md-2 d-grid">
        <button type="submit" class="btn btn-primary btn-sm py-1">
          <?= $edit ? 'Modificar' : 'Guardar' ?>
        </button>
      </div>
    </form>

    <table id="tblCons" class="table table-striped table-bordered">
      <thead class="table-light">
        <tr>
          <th>Código</th>
          <th>Abrev.</th>
          <th>Descripción</th>
          <th>Tipo</th>
          <th>Usuario</th>
          <th>Fecha</th>
          <th>Acciones</th>
        </tr>
      </thead>
      <tbody>
      <?php while($r=sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= $r['co_codigo'] ?></td>
          <td><?= htmlspecialchars($r['co_descorta']) ?></td>
          <td><?= htmlspecialchars($r['co_descripcion']) ?></td>
          <td><?= $r['tipo'] ?></td>
          <td><?= htmlspecialchars($r['co_user']) ?></td>
          <td><?= $r['fecha'] ?></td>
          <td>
            <button class="btn btn-sm btn-warning btn-edit">Editar</button>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>

  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
  $(function(){
    // Inicializar DataTable
    $('#tblCons').DataTable({
      pageLength: 10,
      lengthChange: false,
      ordering: false,
      language: {
        search:      "Buscar:",
        paginate:    { previous:"Atrás", next:"Siguiente" },
        info:        "Mostrando _START_ a _END_ de _TOTAL_ items",
        zeroRecords: "No se encontró nada"
      }
    });

    // Editar: precargar datos al formulario
    $('#tblCons').on('click','.btn-edit',function(){
      const row  = $(this).closest('tr');
      const data = $('#tblCons').DataTable().row(row).data();
      $('input[name="co_codigo"]').val(data[0]);
      $('input[name="co_descorta"]').val(data[1]);
      $('input[name="co_descripcion"]').val(data[2]);
      $('input[name="co_tipo"]').prop('checked', data[3]==='Terceros');
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Guardar / Modificar con validaciones y mensajes
    $('#frmCons').on('submit', function(e){
      e.preventDefault();
      const abrevia = $('input[name="co_descorta"]').val().trim();
      const descr   = $('input[name="co_descripcion"]').val().trim();

      if (!abrevia) {
        return Swal.fire('Atención','La Abreviatura es obligatoria.','warning');
      }
      if (!descr) {
        return Swal.fire('Atención','La Descripción es obligatoria.','warning');
      }

      const acción = $('input[name="action"]').val()==='add' ? 'guardar' : 'modificar';
      Swal.fire({
        title: `¿Deseas ${acción} este consultorio?`,
        text: `${abrevia} - ${descr}`,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí'
      }).then(res => {
        if (!res.isConfirmed) return;
        $.ajax({
          url: 'consultorios_fisicos.php',
          method: 'POST',
          data: new FormData(this),
          processData: false,
          contentType: false,
          dataType: 'json'
        }).done(json => {
          if (json.success) {
            Swal.fire('¡Listo!', `Consultorio ${acción}do con éxito.`, 'success')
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
