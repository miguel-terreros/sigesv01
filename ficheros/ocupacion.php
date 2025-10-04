<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/**
 * Ejecuta una consulta SQL y muere si hay error.
 */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// Detectar si la petición viene vía AJAX
$isAjax = !empty($_POST['ajax']);

// 1) Alta / Edición
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'];          // 'add' o 'edit'
    $usuario     = $_SESSION['usuario'];
    $codigo      = $_POST['op_codigo'];
    $descripcion = trim($_POST['op_descripcion']);
    $abreviatura = trim($_POST['op_abv']);

    if ($action === 'add') {
        // Generar siguiente código (000,001,...)
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(op_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Ocupaciones", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Ocupaciones
          (op_codigo, op_descripcion, op_abv, op_usuario, op_fechareg)
         VALUES (?,?,?,?,GETDATE())";
        $params = [$codigo, $descripcion, $abreviatura, $usuario];
    } else {
        // Edición
        $sql = "UPDATE Ocupaciones SET
                    op_descripcion = ?,
                    op_abv         = ?,
                    op_usuario     = ?,
                    op_fechareg    = GETDATE()
                 WHERE op_codigo    = ?";
        $params = [$descripcion, $abreviatura, $usuario, $codigo];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: ocupacion.php");
        exit;
    }
}

// 2) Prefill para edición
$edit = false;
$rec = ['op_codigo'=>'','op_descripcion'=>'','op_abv'=>''];
if (isset($_GET['edit'])) {
    $edit = true;
    $c    = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT op_codigo, op_descripcion, op_abv
           FROM Ocupaciones
          WHERE op_codigo = ?", [$c]);
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) Listado
$rs = exec_query($conn,
    "SELECT op_codigo,
            op_descripcion,
            op_abv,
            op_usuario,
            CONVERT(VARCHAR(10),op_fechareg,23) AS fecha
       FROM Ocupaciones
       ORDER BY op_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Ocupaciones</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body { padding:1rem; }
  </style>
</head>
<body>
  <div class="container">
    <div class="mx-auto" style="max-width:800px;">
      <h3 class="d-flex justify-content-between mb-4">
        Fichero: Ocupaciones
        <a href="../admision/menu.php" class="btn btn-secondary btn-sm">Volver al Menú</a>
      </h3>

      <form id="frmOp" class="row g-1 align-items-end mb-5">
        <input type="hidden" name="action" value="<?= $edit?'edit':'add' ?>">
        <input type="hidden" name="ajax"  value="1">

        <!-- Fila 1 -->
        <div class="col-md-2">
          <label>Código</label>
          <input type="text" name="op_codigo" class="form-control" readonly
                 value="<?= $rec['op_codigo'] ?>">
        </div>
        <div class="col-md-5">
          <label>Descripción</label>
          <input type="text" name="op_descripcion" class="form-control" maxlength="50"
                 value="<?= htmlspecialchars($rec['op_descripcion']) ?>">
        </div>
        <div class="col-md-3">
          <label>Abreviatura</label>
          <input type="text" name="op_abv" class="form-control" maxlength="3"
                 value="<?= htmlspecialchars($rec['op_abv']) ?>">
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary btn-sm py-1">
            <?= $edit?'Modificar':'Guardar' ?>
          </button>
        </div>
      </form>

      <table id="tblOp" class="table table-striped table-bordered">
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
        <?php while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= $r['op_codigo'] ?></td>
            <td><?= htmlspecialchars($r['op_descripcion']) ?></td>
            <td><?= htmlspecialchars($r['op_abv']) ?></td>
            <td><?= htmlspecialchars($r['op_usuario']) ?></td>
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
    // DataTable
    $('#tblOp').DataTable({
      pageLength:10,
      lengthChange:false,
      ordering:false,
      language:{
        search:"Buscar:",
        paginate:{previous:"Atrás",next:"Siguiente"},
        info:"Mostrando _START_ a _END_ de _TOTAL_ registros",
        zeroRecords:"No se encontró nada"
      }
    });

    // Precargar editar
    $('#tblOp').on('click','.btn-edit',function(){
      const data = $('#tblOp').DataTable().row($(this).closest('tr')).data();
      $('input[name="op_codigo"]').val(data[0]);
      $('input[name="op_descripcion"]').val(data[1]);
      $('input[name="op_abv"]').val(data[2]);
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Validaciones + AJAX
    $('#frmOp').on('submit',function(e){
      e.preventDefault();
      let desc = $('input[name="op_descripcion"]').val().trim(),
          abv  = $('input[name="op_abv"]').val().trim();
      if(!desc) return Swal.fire('Atención','La Descripción es obligatoria.','warning');
      if(!abv)  return Swal.fire('Atención','La Abreviatura es obligatoria.','warning');
      let acc = $('input[name="action"]').val()==='add'?'guardar':'modificar';
      Swal.fire({
        title: `¿Deseas ${acc} esta ocupación?`,
        text: `${abv} – ${desc}`,
        icon:'question',
        showCancelButton:true,
        confirmButtonText:'Sí'
      }).then(r=>{
        if(!r.isConfirmed) return;
        $.ajax({
          url:'ocupacion.php',
          method:'POST',
          data:new FormData(this),
          processData:false,
          contentType:false,
          dataType:'json'
        }).done(json=>{
          if(json.success) {
            Swal.fire('¡Listo!',`Ocupación ${acc}da con éxito.`,'success')
              .then(()=>location.reload());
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
