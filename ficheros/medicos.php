<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) {
        if (!empty($_POST['ajax'])) {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => sqlsrv_errors()]);
            exit;
        } else {
            die(print_r(sqlsrv_errors(), true));
        }
    }
    return $st;
}

$isAjax = !empty($_POST['ajax']);

// 1) ALTA/EDICIÓN
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action       = $_POST['action'];
    $usuario      = $_SESSION['usuario'];

    $cod          = $_POST['me_codigo'];
    $colegio      = $_POST['me_colegio'];
    $rne          = $_POST['me_rne'];
    $tipo_medico  = $_POST['me_tipomedico'];
    $centro       = $_POST['me_domicilio'];
    $nombres      = $_POST['me_nombres'];
    $dni          = $_POST['me_docid'];
    $fecnac       = $_POST['me_fecnac'];
    $especialidad = $_POST['me_especialidad'];
    $direccion    = $_POST['me_direccion'];
    $ruc          = $_POST['me_ruc'];
    $tel1         = $_POST['me_telefonofijo'];
    $tel2         = $_POST['me_telefonocelular'];
    $correo       = $_POST['me_correo'];
    $intervalo    = intval($_POST['me_intervalo']);
    $adicionales  = intval($_POST['me_adicionales']);
    $extras       = intval($_POST['me_extras']);
    $estado       = $_POST['me_estado'];

    // Validación de duplicado por DNI
    $valid = exec_query($conn, "SELECT 1 FROM Medicos WHERE me_docid = ? AND me_codigo <> ?", [$dni, $cod]);
    if (sqlsrv_fetch_array($valid)) {
        if ($isAjax) {
            ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'DNI DEL MÉDICO YA FUE REGISTRADO ANTERIORMENTE']);
            exit;
        } else {
            die("DNI DEL MÉDICO YA FUE REGISTRADO ANTERIORMENTE");
        }
    }

    if ($action === 'add') {
        $n = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(me_codigo AS INT)),0)+1 AS VARCHAR),3) AS next FROM Medicos", []
        );
        $cod = sqlsrv_fetch_array($n, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Medicos
            (me_codigo, me_colegio, me_rne, me_tipomedico, me_domicilio,
             me_nombres, me_docid, me_fecnac, me_especialidad, me_direccion,
             me_ruc, me_telefonofijo, me_telefonocelular, me_correo,
             me_intervalo, me_adicionales, me_extras, me_estado,
             me_usuario, me_fechareg)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,GETDATE())";
        $params = [
            $cod, $colegio, $rne, $tipo_medico, $centro,
            $nombres, $dni, $fecnac, $especialidad, $direccion,
            $ruc, $tel1, $tel2, $correo,
            $intervalo, $adicionales, $extras, $estado, $usuario
        ];
    } else {
        $sql = "UPDATE Medicos SET
            me_colegio = ?, me_rne = ?, me_tipomedico  = ?, me_domicilio = ?, me_nombres  = ?, me_docid  = ?,
            me_fecnac  = ?, me_especialidad  = ?, me_direccion  = ?, me_ruc  = ?, me_telefonofijo  = ?,
            me_telefonocelular = ?, me_correo   = ?, me_intervalo   = ?, me_adicionales   = ?,
            me_extras   = ?, me_estado  = ?,  me_usuario   = ?, me_fechareg      = GETDATE()
          WHERE me_codigo     = ?";
        $params = [
            $colegio, $rne, $tipo_medico, $centro,
            $nombres, $dni, $fecnac, $especialidad,
            $direccion, $ruc, $tel1, $tel2,
            $correo, $intervalo, $adicionales, $extras,
            $estado, $usuario, $cod
        ];
    }

    exec_query($conn, $sql, $params);
    if ($isAjax) {
        ob_clean();
        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: medicos.php");
        exit;
    }
}

// 2) PREFILL
$edit = false;
$record = array_fill_keys([
    'me_codigo','me_colegio','me_rne','me_tipomedico','me_domicilio',
    'me_nombres','me_docid','me_fecnac','me_especialidad','me_direccion',
    'me_ruc','me_telefonofijo','me_telefonocelular','me_correo',
    'me_intervalo','me_adicionales','me_extras','me_estado'
], '');

if (isset($_GET['edit'])) {
    $edit = true;
    $cod  = $_GET['edit'];
    $r = exec_query($conn,
        "SELECT me_codigo, me_colegio, me_rne, me_tipomedico, me_domicilio,
                me_nombres, me_docid, me_fecnac, me_especialidad, me_direccion,
                me_ruc, me_telefonofijo, me_telefonocelular, me_correo,
                me_intervalo, me_adicionales, me_extras, me_estado
           FROM Medicos WHERE me_codigo = ?", [$cod]
    );
    $record = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) Listados
$esp = exec_query($conn, "SELECT es_codigo, es_descripcion FROM Especialidades ORDER BY es_codigo", []);
$res = exec_query($conn,
  "SELECT m.me_codigo, m.me_colegio, m.me_rne, m.me_nombres,
          CASE m.me_tipomedico WHEN 'INT' THEN 'Interno' ELSE 'Externo' END AS tipo_med,
          m.me_domicilio, m.me_docid, m.me_fecnac,
          e.es_descripcion AS especialidad,
          m.me_direccion, m.me_ruc, m.me_telefonofijo, m.me_telefonocelular,
          m.me_correo, m.me_intervalo, m.me_adicionales, m.me_extras,
          CASE m.me_estado WHEN 'A' THEN 'Activo' ELSE 'Inactivo' END AS estado,
          CONVERT(VARCHAR(10), m.me_fechareg, 23) AS fecha, m.me_usuario
     FROM Medicos m
     LEFT JOIN Especialidades e ON m.me_especialidad = e.es_codigo
     ORDER BY m.me_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Médicos | Clínica Zárate</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body, html { height:100%; margin:0; background:#f0f2f5; font-family:sans-serif; }
    .container-fluid { padding:1rem; }
    .glass {
      background: rgba(255,255,255,0.15);
      backdrop-filter: blur(12px);
      border-radius:12px;
      box-shadow:0 8px 32px rgba(0,0,0,0.1);
      padding:1.5rem;
      margin-bottom:1.5rem;
      color:#333;
    }
    .page-header { margin-bottom:1rem; display:flex; align-items:center; gap:.5rem; }
    .page-header h2 { margin:0; }
    .required::after { content:" *"; color:#d00; }
  </style>
</head>
<body class="p-4">
<div class="container-fluid">
  <div class="page-header">
    <i class="fas fa-user-md fa-2x text-success"></i>
    <h2>Médicos</h2>
    <a href="../admision/menu.php" class="btn btn-secondary ms-auto">
      <i class="fas fa-arrow-left me-1"></i> Volver al Menú
    </a>
  </div>

  <div class="glass">
    <form id="frmMed" class="row g-3 needs-validation" novalidate>
      <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
      <input type="hidden" name="ajax" value="1">

      <div class="col-md-2">
        <label class="form-label">Código</label>
        <input name="me_codigo" readonly class="form-control" value="<?= $record['me_codigo'] ?>">
      </div>
      <div class="col-md-3">
        <label class="form-label required">№ CMP</label>
        <input name="me_colegio" required class="form-control" value="<?= $record['me_colegio'] ?>">
        <div class="invalid-feedback">Ingrese № CMP</div>
      </div>
      <div class="col-md-3">
        <label class="form-label required">№ RNE</label>
        <input name="me_rne" required class="form-control" value="<?= $record['me_rne'] ?>">
        <div class="invalid-feedback">Ingrese № RNE</div>
      </div>
      <div class="col-md-4">
        <label class="form-label required">Tipo Prof.</label>
        <select name="me_tipomedico" required class="form-select">
          <option value="INT" <?= $record['me_tipomedico']=='INT'?'selected':'' ?>>Interno</option>
          <option value="EXT" <?= $record['me_tipomedico']=='EXT'?'selected':'' ?>>Externo</option>
        </select>
        <div class="invalid-feedback">Seleccione tipo</div>
      </div>

      <div class="col-md-6">
        <label class="form-label required">Apellidos y Nombres</label>
        <input name="me_nombres" required class="form-control" value="<?= htmlspecialchars($record['me_nombres']) ?>">
        <div class="invalid-feedback">Ingrese nombres</div>
      </div>
      <div class="col-md-2">
        <label class="form-label required">DNI</label>
        <input name="me_docid" required class="form-control" value="<?= $record['me_docid'] ?>">
        <div class="invalid-feedback">Ingrese DNI</div>
      </div>
      <div class="col-md-2">
        <label class="form-label required">Fecha Nac.</label>
        <input type="date" name="me_fecnac" required class="form-control" value="<?= $record['me_fecnac'] ?>">
        <div class="invalid-feedback">Ingrese fecha</div>
      </div>
      <div class="col-md-2">
        <label class="form-label required">Especialidad</label>
        <select name="me_especialidad" required class="form-select">
          <option value="">--</option>
          <?php while($e=sqlsrv_fetch_array($esp,SQLSRV_FETCH_ASSOC)): ?>
            <option value="<?= $e['es_codigo'] ?>" <?= $e['es_codigo']==$record['me_especialidad']?'selected':'' ?>>
              <?= htmlspecialchars($e['es_descripcion']) ?>
            </option>
          <?php endwhile; ?>
        </select>
        <div class="invalid-feedback">Seleccione especialidad</div>
      </div>

      <div class="col-md-6">
        <label class="form-label required">Dirección</label>
        <input name="me_direccion" required class="form-control" value="<?= htmlspecialchars($record['me_direccion']) ?>">
        <div class="invalid-feedback">Ingrese dirección</div>
      </div>
      <div class="col-md-2">
        <label class="form-label">RUC</label>
        <input name="me_ruc" class="form-control" value="<?= $record['me_ruc'] ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Teléfono Fijo</label>
        <input name="me_telefonofijo" class="form-control" value="<?= $record['me_telefonofijo'] ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Celular</label>
        <input name="me_telefonocelular" class="form-control" value="<?= $record['me_telefonocelular'] ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label">Correo</label>
        <input name="me_correo" class="form-control" value="<?= htmlspecialchars($record['me_correo']) ?>">
      </div>

      <div class="col-12"><p><strong>Tiempo promedio de atención (min)</strong></p></div>
      <div class="col-md-2">
        <label class="form-label required">Intervalo</label>
        <input type="number" name="me_intervalo" required class="form-control" value="<?= $record['me_intervalo'] ?>">
        <div class="invalid-feedback">Ingrese intervalo</div>
      </div>
      <div class="col-md-1">
        <label class="form-label">Adic.</label>
        <input type="number" name="me_adicionales" class="form-control" value="<?= $record['me_adicionales'] ?>">
      </div>
      <div class="col-md-1">
        <label class="form-label">Extras</label>
        <input type="number" name="me_extras" class="form-control" value="<?= $record['me_extras'] ?>">
      </div>
      <div class="col-md-2">
        <label class="form-label required">Estado</label>
        <select name="me_estado" required class="form-select">
          <option value="A" <?= $record['me_estado']=='A'?'selected':'' ?>>Activo</option>
          <option value="I" <?= $record['me_estado']=='I'?'selected':'' ?>>Inactivo</option>
        </select>
        <div class="invalid-feedback">Seleccione estado</div>
      </div>
      <div class="col-md-1 d-grid">
        <button type="submit" class="btn btn-success">
          <i class="fas fa-save me-1"></i> <?= $edit?'Modificar':'Guardar' ?>
        </button>
      </div>
    </form>
  </div>

  <div class="glass">
    <table id="tblMed" class="table table-striped table-bordered">
      <thead class="table-light">
        <tr>
          <th>Código</th><th>CMP</th><th>RNE</th><th>Nombre</th>
          <th>Tipo</th><th>Especialidad</th><th>Centro</th><th>Fec Nac</th>
          <th>Estado</th><th>Usuario</th><th>Fecha</th><th>Acciones</th><th>Imprimir</th>
        </tr>
      </thead>
      <tbody>
        <?php while($m=sqlsrv_fetch_array($res,SQLSRV_FETCH_ASSOC)): ?>
        <tr data-codigo="<?= $m['me_codigo'] ?>"
            data-cmp="<?= $m['me_colegio'] ?>"
            data-rne="<?= $m['me_rne'] ?>"
            data-nombre="<?= htmlspecialchars($m['me_nombres']) ?>"
            data-centro="<?= htmlspecialchars($m['me_domicilio']) ?>"
            data-dni="<?= $m['me_docid'] ?>"
            data-fecnac="<?= $m['me_fecnac'] ?>"
            data-esp="<?= htmlspecialchars($m['especialidad']) ?>"
            data-direccion="<?= htmlspecialchars($m['me_direccion']) ?>"
            data-ruc="<?= $m['me_ruc'] ?>"
            data-tel1="<?= $m['me_telefonofijo'] ?>"
            data-tel2="<?= $m['me_telefonocelular'] ?>"
            data-correo="<?= htmlspecialchars($m['me_correo']) ?>"
            data-intervalo="<?= $m['me_intervalo'] ?>"
            data-adicionales="<?= $m['me_adicionales'] ?>"
            data-extras="<?= $m['me_extras'] ?>"
            data-estado="<?= $m['estado'] ?>">
          <td><?= $m['me_codigo'] ?></td>
          <td><?= $m['me_colegio'] ?></td>
          <td><?= $m['me_rne'] ?></td>
          <td><?= htmlspecialchars($m['me_nombres']) ?></td>
          <td><?= $m['tipo_med'] ?></td>
          <td><?= htmlspecialchars($m['especialidad']) ?></td>
          <td><?= htmlspecialchars($m['me_domicilio']) ?></td>
          <td><?= $m['me_fecnac'] ?></td>
          <td><?= $m['estado'] ?></td>
          <td><?= htmlspecialchars($m['me_usuario']) ?></td>
          <td><?= $m['fecha'] ?></td>
          <td class="text-center">
            <a href="?edit=<?= $m['me_codigo'] ?>" class="btn btn-sm btn-warning">
              <i class="fas fa-pencil-alt"></i>
            </a>
          </td>
          <td class="text-center">
            <button class="btn btn-sm btn-info btn-print">
              <i class="fas fa-print"></i>
            </button>
          </td>
        </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  </div>
</div>

<div id="printSection" style="display:none;"></div>

<script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
<script>
$(function(){
  // AJAX submit
  $('#frmMed').on('submit', function(e){
    e.preventDefault();
    var $f = $(this);
    if (!$f[0].checkValidity()) {
      $f[0].classList.add('was-validated');
      return;
    }
    $.post('medicos.php', $f.serialize(), function(resp){
      if (resp.success) {
        Swal.fire({ icon:'success', title:'¡Guardado!', timer:1200, showConfirmButton:false })
          .then(()=> location.reload());
      } else {
        Swal.fire({
          icon: 'warning',
          title: 'Advertencia',
          text: resp.error || 'No se pudo guardar'
        });
      }
    }, 'json')
    .fail((jq)=>{
      console.error(jq.responseText);
      Swal.fire({
        icon:'error',
        title:'Error sistema',
        text: jq.responseJSON?.error || 'Fallo al conectar con el servidor'
      });
    });
  });

  // DataTable
  $('#tblMed').DataTable({
    pageLength:10,
    lengthChange:false,
    ordering:false,
    language:{
      search:'Buscar:',
      lengthMenu:'Mostrar _MENU_ registros',
      info:'Mostrando _START_ a _END_ de _TOTAL_ registros',
      zeroRecords:'No hay registros',
      paginate:{previous:'Anterior',next:'Siguiente'}
    }
  });

  // Print ficha
  $('.btn-print').on('click', function(){
    var d = $(this).closest('tr').data();
    var html = '<div><h2 class="text-center">Ficha Médico</h2><table class="table table-borderless">' +
      '<tr><th>Código:</th><td>'+d.codigo+'</td></tr>' +
      '<tr><th>CMP:</th><td>'+d.cmp+'</td></tr>' +
      '<tr><th>RNE:</th><td>'+d.rne+'</td></tr>' +
      '<tr><th>Nombre:</th><td>'+d.nombre+'</td></tr>' +
      '<tr><th>DNI:</th><td>'+d.dni+'</td></tr>' +
      '<tr><th>Especialidad:</th><td>'+d.esp+'</td></tr>' +
      '<tr><th>Intervalo:</th><td>'+d.intervalo+' min</td></tr>' +
      '<tr><th>Estado:</th><td>'+d.estado+'</td></tr>' +
      '</table></div>';
    $('#printSection').html(html).show();
    window.print();
    $('#printSection').hide();
  });
});
</script>

</body>
</html>