<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/**
 * Ejecuta una consulta SQL y termina si falla.
 */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// Detecta si la petición viene por AJAX
$isAjax = !empty($_POST['ajax']);

// 1) ALTA / EDICIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'];           // 'add' o 'edit'
    $usuario     = $_SESSION['usuario'];
    $codigo      = $_POST['Ps_codigo'];
    $descripcion = trim($_POST['Ps_descripcion']);
    $abreviatura = trim($_POST['Ps_abv']);

    if ($action === 'add') {
        // Genera próximo código (3 dígitos)
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(Ps_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Parentescos", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Parentescos
          (Ps_codigo, Ps_descripcion, Ps_abv, Ps_usuario, Ps_fehareg)
         VALUES (?,?,?,?,GETDATE())";
        $params = [$codigo, $descripcion, $abreviatura, $usuario];

    } else {
        // Edición
        $sql = "UPDATE Parentescos SET
                    Ps_descripcion = ?,
                    Ps_abv         = ?,
                    Ps_usuario     = ?,
                    Ps_fehareg     = GETDATE()
                 WHERE Ps_codigo      = ?";
        $params = [$descripcion, $abreviatura, $usuario, $codigo];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: parentesco.php");
        exit;
    }
}

// 2) PREFILL para edición
$edit = false;
$rec = ['Ps_codigo'=>'','Ps_descripcion'=>'','Ps_abv'=>''];
if (isset($_GET['edit'])) {
    $edit = true;
    $c    = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT Ps_codigo, Ps_descripcion, Ps_abv
           FROM Parentescos
          WHERE Ps_codigo = ?", [$c]);
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) LISTADO
$rs = exec_query($conn,
    "SELECT Ps_codigo,
            Ps_descripcion,
            Ps_abv,
            Ps_usuario,
            CONVERT(VARCHAR(10),Ps_fehareg,23) AS fecha
       FROM Parentescos
       ORDER BY Ps_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Parentesco</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <div class="mx-auto" style="max-width:800px;">
      <h3 class="d-flex justify-content-between mb-4">
        Fichero: Parentesco
        <a href="../admision/menu.php" class="btn btn-secondary btn-sm">Volver al Menú</a>
      </h3>

      <form id="frmPs" class="row g-1 align-items-end mb-5">
        <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
        <input type="hidden" name="ajax"  value="1">

        <!-- Fila -->
        <div class="col-md-2">
          <label>Código</label>
          <input type="text" name="Ps_codigo" class="form-control" readonly
                 value="<?= $rec['Ps_codigo'] ?>">
        </div>
        <div class="col-md-6">
          <label>Descripción</label>
          <input type="text" name="Ps_descripcion" class="form-control" maxlength="25"
                 value="<?= htmlspecialchars($rec['Ps_descripcion']) ?>">
        </div>
        <div class="col-md-2">
          <label>Abreviatura</label>
          <input type="text" name="Ps_abv" class="form-control" maxlength="3"
                 value="<?= htmlspecialchars($rec['Ps_abv']) ?>">
        </div>
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary btn-sm py-1">
            <?= $edit ? 'Modificar' : 'Guardar' ?>
          </button>
        </div>
      </form>

      <table id="tblPs" class="table table-striped table-bordered">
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
        <?php while($r = sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= $r['Ps_codigo'] ?></td>
            <td><?= htmlspecialchars($r['Ps_descripcion']) ?></td>
            <td><?= htmlspecialchars($r['Ps_abv']) ?></td>
            <td><?= htmlspecialchars($r['Ps_usuario']) ?></td>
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
    $('#tblPs').DataTable({
      pageLength:10,
      lengthChange:false,
      ordering:false,
      language:{
        search:"Buscar:",
        paginate:{ previous:"Atrás", next:"Siguiente" },
        info:"Mostrando _START_ a _END_ de _TOTAL_ registros",
        zeroRecords:"No se encontró nada"
      }
    });

    // Precarga editar
    $('#tblPs').on('click','.btn-edit',function(){
      const data = $('#tblPs').DataTable().row($(this).closest('tr')).data();
      $('input[name="Ps_codigo"]').val(data[0]);
      $('input[name="Ps_descripcion"]').val(data[1]);
      $('input[name="Ps_abv"]').val(data[2]);
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Validaciones + AJAX
    $('#frmPs').on('submit',function(e){
      e.preventDefault();
      const desc = $('input[name="Ps_descripcion"]').val().trim(),
            abv  = $('input[name="Ps_abv"]').val().trim();
      if (!desc) {
        return Swal.fire('Atención','La Descripción es obligatoria.','warning');
      }
      if (!abv) {
        return Swal.fire('Atención','La Abreviatura es obligatoria.','warning');
      }
      const acc = $('input[name="action"]').val()==='add'?'guardar':'modificar';
      Swal.fire({
        title: `¿Deseas ${acc} este parentesco?`,
        text: `${abv} – ${desc}`,
        icon:'question',
        showCancelButton:true,
        confirmButtonText:'Sí'
      }).then(r=>{
        if(!r.isConfirmed) return;
        $.ajax({
          url:'parentesco.php',
          method:'POST',
          data:new FormData(this),
          processData:false,
          contentType:false,
          dataType:'json'
        }).done(json=>{
          if(json.success) {
            Swal.fire('¡Listo!',`Parentesco ${acc}do con éxito.`,'success')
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
