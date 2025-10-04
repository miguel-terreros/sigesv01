<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/**
 * Ejecuta una consulta SQL y muestra error si falla.
 */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// Detectar si viene por AJAX
$isAjax = !empty($_POST['ajax']);

// 1) Alta / Edición
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action      = $_POST['action'];           // 'add' o 'edit'
    $usuario     = $_SESSION['usuario'];
    $codigo      = $_POST['Pa_Codigo'];
    $descripcion = trim($_POST['Pa_Descripcion']);
    $nacionalidad= trim($_POST['Pa_Nacionalidad']);

    if ($action === 'add') {
        // Generar próximo código de 3 dígitos
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(Pa_Codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Paises", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Paises
          (Pa_Codigo, Pa_Descripcion, Pa_Usuario, Pa_Nacionalidad, Pa_Fechareg)
         VALUES (?,?,?,?,GETDATE())";
        $params = [$codigo, $descripcion, $usuario, $nacionalidad];
    } else {
        // Edición
        $sql = "UPDATE Paises SET
                    Pa_Descripcion   = ?,
                    Pa_Usuario       = ?,
                    Pa_Nacionalidad  = ?,
                    Pa_Fechareg      = GETDATE()
                 WHERE Pa_Codigo     = ?";
        $params = [$descripcion, $usuario, $nacionalidad, $codigo];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: nacionalidad.php");
        exit;
    }
}

// 2) Cargar para editar
$edit = false;
$rec = ['Pa_Codigo'=>'','Pa_Descripcion'=>'','Pa_Nacionalidad'=>''];
if (isset($_GET['edit'])) {
    $edit = true;
    $c    = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT Pa_Codigo,Pa_Descripcion,Pa_Nacionalidad
           FROM Paises
          WHERE Pa_Codigo = ?", [$c]);
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) Listado completo
$rs = exec_query($conn,
    "SELECT Pa_Codigo,
            Pa_Descripcion,
            Pa_Nacionalidad,
            Pa_Usuario,
            CONVERT(VARCHAR(10),Pa_Fechareg,23) AS Fecha
       FROM Paises
       ORDER BY Pa_Codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Nacionalidad (Países)</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <div class="mx-auto" style="max-width:800px;">
      <h3 class="d-flex justify-content-between mb-4">
        Fichero: Nacionalidad (Países)
        <a href="../admision/menu.php" class="btn btn-secondary btn-sm">Volver al Menú</a>
      </h3>

      <form id="frmPa" class="row g-1 align-items-end mb-5">
        <input type="hidden" name="action" value="<?= $edit?'edit':'add' ?>">
        <input type="hidden" name="ajax"  value="1">

        <!-- Fila 1: Código -->
        <div class="col-md-2">
          <label>Código</label>
          <input type="text" name="Pa_Codigo" class="form-control" readonly
                 value="<?= $rec['Pa_Codigo'] ?>">
        </div>

        <!-- Fila 1: Descripción -->
        <div class="col-md-5">
          <label>País</label>
          <input type="text" name="Pa_Descripcion" class="form-control" maxlength="25"
                 value="<?= htmlspecialchars($rec['Pa_Descripcion']) ?>">
        </div>

        <!-- Fila 1: Nacionalidad -->
        <div class="col-md-5">
          <label>Nacionalidad</label>
          <input type="text" name="Pa_Nacionalidad" class="form-control" maxlength="50"
                 value="<?= htmlspecialchars($rec['Pa_Nacionalidad']) ?>">
        </div>

        <!-- Botón Guardar / Modificar -->
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary btn-sm py-1">
            <?= $edit?'Modificar':'Guardar' ?>
          </button>
        </div>
      </form>

      <table id="tblPa" class="table table-striped table-bordered">
        <thead class="table-light">
          <tr>
            <th>Código</th>
            <th>País</th>
            <th>Nacionalidad</th>
            <th>Usuario</th>
            <th>Fecha</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php while($r = sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= $r['Pa_Codigo'] ?></td>
            <td><?= htmlspecialchars($r['Pa_Descripcion']) ?></td>
            <td><?= htmlspecialchars($r['Pa_Nacionalidad']) ?></td>
            <td><?= htmlspecialchars($r['Pa_Usuario']) ?></td>
            <td><?= $r['Fecha'] ?></td>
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
    $('#tblPa').DataTable({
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

    // Precargar editar
    $('#tblPa').on('click','.btn-edit',function(){
      const data = $('#tblPa').DataTable().row($(this).closest('tr')).data();
      $('input[name="Pa_Codigo"]').val(data[0]);
      $('input[name="Pa_Descripcion"]').val(data[1]);
      $('input[name="Pa_Nacionalidad"]').val(data[2]);
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Validaciones + AJAX
    $('#frmPa').on('submit',function(e){
      e.preventDefault();
      const desc = $('input[name="Pa_Descripcion"]').val().trim(),
            nac  = $('input[name="Pa_Nacionalidad"]').val().trim();
      if(!desc) {
        return Swal.fire('Atención','El campo País es obligatorio.','warning');
      }
      if(!nac) {
        return Swal.fire('Atención','El campo Nacionalidad es obligatorio.','warning');
      }
      const acc = $('input[name="action"]').val()==='add'?'guardar':'modificar';
      Swal.fire({
        title: `¿Deseas ${acc} este país?`,
        text: `${desc} – ${nac}`,
        icon:'question',
        showCancelButton:true,
        confirmButtonText:'Sí'
      }).then(r=>{
        if(!r.isConfirmed) return;
        $.ajax({
          url:'nacionalidad.php',
          method:'POST',
          data:new FormData(this),
          processData:false,
          contentType:false,
          dataType:'json'
        }).done(json=>{
          if(json.success) {
            Swal.fire('¡Listo!',`País ${acc}do con éxito.`,'success')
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
