<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

/**
 * Ejecuta una consulta SQL y detiene si falla.
 */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// Saber si la petición es AJAX
$isAjax = !empty($_POST['ajax']);

// 1) ALTA / EDICIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'];              // 'add' o 'edit'
    $usuario  = $_SESSION['usuario'];
    $codigo   = $_POST['ts_codigo'];
    $grupo    = trim($_POST['ts_grupo']);
    $rh       = $_POST['ts_rh'];               // + ahora es select

    // Validaciones servidor
    if ($grupo === '') {
        if ($isAjax) {
            echo json_encode(['success'=>false,'msg'=>'El Grupo Sanguíneo es obligatorio.']);
            exit;
        } else {
            die('Falta Grupo Sanguíneo');
        }
    }
    if ($rh === '') {
        if ($isAjax) {
            echo json_encode(['success'=>false,'msg'=>'El Factor Rh es obligatorio.']);
            exit;
        } else {
            die('Falta Factor Rh');
        }
    }

    if ($action === 'add') {
        // Generar próximo código
        $r = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(ts_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Tipos_de_Sangre", []);
        $codigo = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Tipos_de_Sangre
          (ts_codigo, ts_grupo, ts_rh, ts_usuario, ts_fecpro)
         VALUES (?,?,?,?,GETDATE())";
        $params = [$codigo, $grupo, $rh, $usuario];
    } else {
        // Edición
        $sql = "UPDATE Tipos_de_Sangre SET
                    ts_grupo   = ?,
                    ts_rh      = ?,
                    ts_usuario = ?,
                    ts_fecpro  = GETDATE()
                 WHERE ts_codigo = ?";
        $params = [$grupo, $rh, $usuario, $codigo];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        echo json_encode(['success'=>true]);
        exit;
    } else {
        header("Location: tipo_sangre.php");
        exit;
    }
}

// 2) PREFILL para edición
$edit = false;
$rec = ['ts_codigo'=>'','ts_grupo'=>'','ts_rh'=>''];
if (isset($_GET['edit'])) {
    $edit = true;
    $c = $_GET['edit'];
    $r = exec_query($conn,
        "SELECT ts_codigo, ts_grupo, ts_rh
           FROM Tipos_de_Sangre
          WHERE ts_codigo = ?", [$c]
    );
    $rec = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) LISTAR
$rs = exec_query($conn,
    "SELECT ts_codigo,
            ts_grupo,
            ts_rh,
            ts_usuario,
            CONVERT(VARCHAR(10),ts_fecpro,23) AS fecha
       FROM Tipos_de_Sangre
       ORDER BY ts_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Tipos de Sangre</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <div class="mx-auto" style="max-width:800px;">
      <h3 class="d-flex justify-content-between mb-4">
        Fichero: Tipos de Sangre
        <a href="../admision/menu.php" class="btn btn-secondary btn-sm">Volver al Menú</a>
      </h3>

      <form id="frmTs" class="row g-1 align-items-end mb-5">
        <input type="hidden" name="action" value="<?= $edit?'edit':'add' ?>">
        <input type="hidden" name="ajax"  value="1">

        <!-- Código -->
        <div class="col-md-2">
          <label>Código</label>
          <input type="text" name="ts_codigo" class="form-control" readonly
                 value="<?= $rec['ts_codigo'] ?>">
        </div>
        <!-- Grupo Sanguíneo -->
        <div class="col-md-5">
          <label>Grupo Sanguíneo</label>
          <input type="text" name="ts_grupo" class="form-control" maxlength="25"
                 value="<?= htmlspecialchars($rec['ts_grupo']) ?>">
        </div>
        <!-- Factor Rh (select) -->
        <div class="col-md-5">
          <label>Factor Rh</label>
          <select name="ts_rh" class="form-select">
            <option value="">--</option>
            <option value="POSITIVO" <?= $rec['ts_rh']==='POSITIVO'?'selected':'' ?>>POSITIVO</option>
            <option value="NEGATIVO" <?= $rec['ts_rh']==='NEGATIVO'?'selected':'' ?>>NEGATIVO</option>
          </select>
        </div>
        <!-- Botón -->
        <div class="col-md-2 d-grid">
          <button type="submit" class="btn btn-primary btn-sm py-1">
            <?= $edit?'Modificar':'Guardar' ?>
          </button>
        </div>
      </form>

      <table id="tblTs" class="table table-striped table-bordered">
        <thead class="table-light">
          <tr>
            <th>Código</th>
            <th>Grupo</th>
            <th>Factor Rh</th>
            <th>Usuario</th>
            <th>Fecha</th>
            <th>Acciones</th>
          </tr>
        </thead>
        <tbody>
        <?php while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC)): ?>
          <tr>
            <td><?= $r['ts_codigo'] ?></td>
            <td><?= htmlspecialchars($r['ts_grupo']) ?></td>
            <td><?= htmlspecialchars($r['ts_rh']) ?></td>
            <td><?= htmlspecialchars($r['ts_usuario']) ?></td>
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
    $('#tblTs').DataTable({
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
    $('#tblTs').on('click','.btn-edit',function(){
      let data = $('#tblTs').DataTable().row($(this).closest('tr')).data();
      $('input[name="ts_codigo"]').val(data[0]);
      $('input[name="ts_grupo"]').val(data[1]);
      $('select[name="ts_rh"]').val(data[2]);
      $('input[name="action"]').val('edit');
      $('button[type="submit"]').text('Modificar');
    });

    // Validaciones + AJAX
    $('#frmTs').on('submit',function(e){
      e.preventDefault();
      const grp = $('input[name="ts_grupo"]').val().trim(),
            rh  = $('select[name="ts_rh"]').val();
      if(!grp) {
        return Swal.fire('Atención','El Grupo Sanguíneo es obligatorio.','warning');
      }
      if(!rh) {
        return Swal.fire('Atención','El Factor Rh es obligatorio.','warning');
      }
      const acc = $('input[name="action"]').val()==='add'?'guardar':'modificar';
      Swal.fire({
        title: `¿Deseas ${acc} este tipo de sangre?`,
        text: `${grp} — ${rh}`,
        icon:'question',
        showCancelButton:true,
        confirmButtonText:'Sí'
      }).then(r=>{
        if(!r.isConfirmed) return;
        $.ajax({
          url:'tipo_sangre.php',
          method:'POST',
          data:new FormData(this),
          processData:false,
          contentType:false,
          dataType:'json'
        }).done(json=>{
          if(json.success) {
            Swal.fire('¡Listo!',`Tipo de sangre ${acc}do con éxito.`,'success')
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
