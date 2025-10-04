<?php
// facturacion/items.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
// Para no contaminar el JSON de DataTables
ini_set('display_errors', 0);
error_reporting(E_ALL & ~E_WARNING & ~E_NOTICE);

include "../conexion.php";
function exec_query($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        if (isset($_POST['draw']) || ($_POST['action'] ?? '')==='update_item') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error'=>sqlsrv_errors()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        echo "<pre><b>SQL Error:</b> " . htmlspecialchars($sql) . "\n";
        print_r(sqlsrv_errors());
        echo "</pre>";
        exit;
    }
    return $stmt;
}
// -------------------------------------------------
// AJAX: guardar un nuevo ítem (action=save_item)
// -------------------------------------------------
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='save_item') {
  // campos comunes
  $titulo    = $_POST['titulo'];
  $sub       = $_POST['subtitulo'];
  $prefix    = str_replace('.', '', $_POST['segus_prefix']);
  $descripcion = strtoupper($_POST['descripcion']);
  $unidad    = floatval(str_replace(',', '.', $_POST['unidad']));
  $precio    = floatval(str_replace(',', '.', $_POST['precio']));
  $preant    = floatval(str_replace(',', '.', $_POST['preant']));
  $flag      = intval($_POST['activo'] ?? 0);
  $liberar   = intval($_POST['liberar'] ?? 0);
  $nomen     = $_POST['nomenclador'] ?? '';
  $ca        = intval($_POST['req_ca'] ?? 0);
  $hosp      = intval($_POST['req_hosp'] ?? 0);
  $prest     = intval($_POST['req_prest'] ?? 0);
  $ctacon    = $_POST['ctacon'];
  $grupo     = $_POST['grupo'];
  $usuario   = $_SESSION['usuario'];
  $cloneAll  = intval($_POST['clone_all'] ?? 0);

  // función de inserción, que recalcula secuencia por tarifa
  $insertOne = function($tar) use($conn,$titulo,$sub,$prefix,
      $descripcion,$unidad,$precio,$preant,
      $flag,$liberar,$nomen,$ca,$hosp,$prest,$ctacon,$grupo,$usuario
  ){
    // 1) calculamos next_seq para esta tarifa/sub
    $st = exec_query($conn,
      "SELECT MAX(CAST(RIGHT(tf_codigo,2) AS INT)) AS m
         FROM tarifario_base
        WHERE tf_codigo_tarifa = ? AND tf_subtitulo = ?",
      [$tar, $sub]
    );
    $m = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)['m'];
    $next = ($m !== null ? $m + 1 : 1);
    $seq = str_pad($next, 2, '0', STR_PAD_LEFT);
    $codigo = $prefix . $seq;

    // 2) insert
    exec_query($conn,
      "INSERT INTO tarifario_base (
         tf_titulo, tf_subtitulo, tf_codigo, tf_descripcion,
         tf_codigo_tarifa, tf_tipmon, tf_unidad, tf_precio,
         tf_ctacon, tf_flag, tf_ca, tf_ho, tf_pr,
         tf_nomenc, tf_iberar, tf_usuario, tf_grupo, tf_preant,
         tf_fechacreacion
       ) VALUES (
         ?, ?, ?, ?, ?, '1', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE()
       )",
      [
        $titulo, $sub, $codigo, $descripcion,
        $tar, $unidad, $precio, $ctacon,
        $flag, $ca, $hosp, $prest,
        $nomen, $liberar, $usuario, $grupo, $preant
      ]
    );
  };

  if ($cloneAll) {
    // clonar en todas las tarifas activas
    $all = exec_query($conn, "SELECT ta_codi FROM tarifa WHERE ta_flag='1'", []);
    while ($r = sqlsrv_fetch_array($all, SQLSRV_FETCH_ASSOC)) {
      $insertOne($r['ta_codi']);
    }
  } else {
    // solo en la tarifa seleccionada
    $insertOne($_POST['tarifa']);
  }

  echo json_encode(['success'=>true], JSON_UNESCAPED_UNICODE);
  exit;
}
// -------------------------------------------------
// AJAX: actualizar un ítem
// -------------------------------------------------
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action'] ?? '')==='update_item') {
    $titulo      = $_POST['titulo'];
    $sub         = $_POST['subtitulo'];
    $tarifa      = $_POST['tarifa'];
    $codigo      = $_POST['codigo'];
    $descripcion = strtoupper($_POST['descripcion']);
    $precio      = floatval(str_replace(',', '.', $_POST['precio']));
    $unidad      = floatval(str_replace(',', '.', $_POST['unidad']));
    $preant      = floatval(str_replace(',', '.', $_POST['preant']));
    $activo      = intval($_POST['activo'] ?? 0) === 1 ? 1 : 0;
    $liberar     = intval($_POST['liberar'] ?? 0) === 1 ? 1 : 0;
    $nomen       = $_POST['nomenclador'] ?? '';
    // flags profesionales
    $ca    = intval($_POST['req_ca']   ?? 0) === 1 ? 1 : 0;
    $hosp  = intval($_POST['req_hosp'] ?? 0) === 1 ? 1 : 0;
    $prest = intval($_POST['req_prest']?? 0) === 1 ? 1 : 0;

    exec_query($conn,
      "UPDATE tarifario_base
          SET tf_descripcion = ?, tf_precio = ?, tf_unidad = ?, tf_preant = ?,
              tf_flag = ?, tf_iberar = ?,
              tf_nomenc= ?, tf_ca = ?, tf_ho = ?, tf_pr = ?,tf_ctacon = ?, tf_grupo = ?
        WHERE tf_titulo = ? AND tf_subtitulo = ? AND tf_codigo_tarifa = ? AND tf_codigo = ?",
      [
        $descripcion, $precio, $unidad, $preant,
        $activo, $liberar,
        $nomen, $ca, $hosp, $prest,$_POST['ctacon'],$_POST['grupo'],
        $titulo, $sub, $tarifa, $codigo
      ]
    );
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success'=>true], JSON_UNESCAPED_UNICODE);
    exit;
}

// -------------------------------------------------
// AJAX: siguiente correlativo SEGUS
// -------------------------------------------------
if (isset($_GET['action']) && $_GET['action']==='next_seq') {
    $tar = $_GET['tarifa']; $sub = $_GET['sub'];
    $stmt = exec_query($conn,
      "SELECT MAX(CAST(RIGHT(tf_codigo,2) AS INT)) AS m
         FROM tarifario_base
        WHERE tf_codigo_tarifa = ? AND tf_subtitulo = ?",
      [$tar, $sub]
    );
    $next = 1;
    if ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        if ($r['m']!==null) $next = $r['m']+1;
    }
    echo str_pad($next,2,'0',STR_PAD_LEFT);
    exit;
}

// -------------------------------------------------
// AJAX: DataTables server-side
// -------------------------------------------------
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['draw'])) {
    $draw   = intval($_POST['draw']);
    $start  = intval($_POST['start']);
    $length = intval($_POST['length']);
    $search = trim($_POST['search']['value'] ?? '');

    $fT = $_POST['filter_titulo']    ?? '';
    $fS = $_POST['filter_subtitulo'] ?? '';
    $fR = $_POST['filter_tarifa']    ?? '';

    $cols = [
      0=>'tb.tf_titulo',1=>'tb.tf_subtitulo',2=>'tb.tf_codigo_tarifa',
      3=>'ta.ta_desc',4=>'tb.tf_codigo',5=>'tb.tf_descripcion',
      6=>'tb.tf_precio',7=>'tb.tf_tipmon',8=>'tb.tf_unidad'
    ];
    $oc = intval($_POST['order'][0]['column']);
    $od = $_POST['order'][0]['dir']==='asc'?'ASC':'DESC';
    $orderCol = $cols[$oc] ?? 'tb.tf_codigo';

    $where  = "WHERE ta.ta_flag='1'";
    $params = [];
    if ($fT) { $where.=" AND tb.tf_titulo = ?";    $params[]=$fT; }
    if ($fS) { $where.=" AND tb.tf_subtitulo = ?"; $params[]=$fS; }
    if ($fR) { $where.=" AND tb.tf_codigo_tarifa = ?"; $params[]=$fR; }
    if ($search!=='') {
        $where.=" AND (tb.tf_descripcion LIKE ? OR ta.ta_desc LIKE ?)";
        $like="%{$search}%"; $params[]=$like; $params[]=$like;
    }

    // totales
    $totAll = exec_query($conn,
      "SELECT COUNT(*) AS cnt
         FROM tarifario_base tb
         JOIN tarifa ta ON ta.ta_codi=tb.tf_codigo_tarifa
        WHERE ta.ta_flag='1'", []);
    $recordsTotal = sqlsrv_fetch_array($totAll,SQLSRV_FETCH_ASSOC)['cnt'];

    $cnt = exec_query($conn,
      "SELECT COUNT(*) AS cnt
         FROM tarifario_base tb
         JOIN tarifa ta ON ta.ta_codi=tb.tf_codigo_tarifa
         $where",
      $params);
    $recordsFiltered = sqlsrv_fetch_array($cnt,SQLSRV_FETCH_ASSOC)['cnt'];

    // Datos con paginación
    $dataSql = "
      WITH CTE AS (
        SELECT
          tb.tf_titulo, tb.tf_subtitulo, tb.tf_codigo_tarifa,
          ta.ta_desc      AS plan_desc,
          tb.tf_codigo, tb.tf_descripcion,
          tb.tf_precio, tb.tf_tipmon, tb.tf_unidad,
          tb.tf_preant, tb.tf_flag, tb.tf_iberar,
          tb.tf_nomenc, tb.tf_ca, tb.tf_ho, tb.tf_pr,  tb.tf_ctacon,tb.tf_grupo,
          ROW_NUMBER() OVER (ORDER BY $orderCol $od) AS rn
        FROM tarifario_base tb
        JOIN tarifa ta ON ta.ta_codi = tb.tf_codigo_tarifa
        $where
      )
      SELECT * FROM CTE
       WHERE rn > ? AND rn <= ?";
    $params[] = $start;
    $params[] = $start + $length;

    $r = exec_query($conn, $dataSql, $params);
    $data = [];
    while ($row = sqlsrv_fetch_array($r,SQLSRV_FETCH_ASSOC)) {
        $subf = substr($row['tf_subtitulo'],0,2).'.'.substr($row['tf_subtitulo'],2);
        $codf = substr($row['tf_codigo'],0,2).'.'.
                substr($row['tf_codigo'],2,2).'.'.
                substr($row['tf_codigo'],4,2);
        $mon  = $row['tf_tipmon']==='1'?'Soles':'Dólares';
        $data[] = [
          $row['tf_titulo'],
          $subf,
          $row['tf_codigo_tarifa'],
          $row['plan_desc'],
          $codf,
          $row['tf_descripcion'],
          number_format($row['tf_precio'],2),
          $mon,
          number_format($row['tf_unidad'],2),
          // Acción - Botón editar
          '<button class="btn btn-sm btn-warning edit-btn">Editar</button>',
          // ocultos para el modal
          number_format($row['tf_preant'],2),
          $row['tf_flag'],
          $row['tf_iberar'],
          $row['tf_nomenc'],      
          $row['tf_ca'],
          $row['tf_ho'],
          $row['tf_pr'],
          $row['tf_ctacon'], 
          $row['tf_grupo']        
        ];
    }

    if (ob_get_length()) ob_clean();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'draw'=>$draw,
      'recordsTotal'=>$recordsTotal,
      'recordsFiltered'=>$recordsFiltered,
      'data'=>$data
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

// -------------------------------------------------
// Carga inicial de combos
// -------------------------------------------------
$titulos = []; $tt = exec_query($conn,
    "SELECT tt_codigo, tt_descripcion FROM tarifario_base_titulo ORDER BY tt_codigo", []);
while ($r=sqlsrv_fetch_array($tt,SQLSRV_FETCH_ASSOC)) {
  $titulos[$r['tt_codigo']] = $r['tt_descripcion'];
}
$subtitulos = []; $st = exec_query($conn,
    "SELECT ts_titulo, ts_codigo, ts_descripcion FROM tarifario_base_subtitulo ORDER BY ts_titulo,ts_codigo", []);
while ($r=sqlsrv_fetch_array($st,SQLSRV_FETCH_ASSOC)) {
  $subtitulos[$r['ts_titulo']][] = [
    'code'=>$r['ts_codigo'],
    'desc'=>$r['ts_descripcion']
  ];
}
$tarifas = []; $tq = exec_query($conn,
    "SELECT ta_codi, ta_desc FROM tarifa WHERE ta_flag='1' ORDER BY ta_codi", []);
while ($r=sqlsrv_fetch_array($tq,SQLSRV_FETCH_ASSOC)) {
  $tarifas[$r['ta_codi']] = $r['ta_desc'];
}
// Cuentas contables
$cuentas = [];
$ct = exec_query($conn,
  "SELECT descripcion, codiigo FROM FC_Cuentas ORDER BY descripcion", []
);
while ($r = sqlsrv_fetch_array($ct, SQLSRV_FETCH_ASSOC)) {
    $cuentas[] = $r;
}

// Grupos tarifarios
$grupos = [];
$gr = exec_query($conn,
  "SELECT gc_descripcion, gc_codigo FROM Grupo_Tarifario ORDER BY gc_descripcion", []
);
while ($r = sqlsrv_fetch_array($gr, SQLSRV_FETCH_ASSOC)) {
    $grupos[] = $r;
}



?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Ítems / Tarifario Base</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap & DataTables CSS -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/jquery.dataTables.min.css" rel="stylesheet">
  <style>
    body { padding:1.5rem; }
    th { position:sticky; top:0; background:#f8f9fa; }
    .input-segus { display:flex; gap:.25rem; }
    .input-segus input { width:50%; }
    .form-label { font-weight:500; font-size:.9rem; margin-bottom:.2rem; }
    .form-control, .form-select { font-size:.9rem; padding:.25rem .5rem; }
    .align-end { display:flex; align-items:flex-end; }
  </style>
</head>
<body class="container py-3">

  <h3 class="mb-4">Mantenimiento de Ítems del Tarifario</h3>

  <form id="mainForm" class="row g-3 mb-4">
    <!-- Fila 1 -->
    <div class="col-md-2">
      <label class="form-label">Nomenclador</label>
      <input type="text" id="txt_nomenclador" class="form-control" placeholder="Opcional">
    </div>
    <div class="col-md-2">
      <label class="form-label">Título *</label>
      <select id="cbo_titulo" class="form-select">
        <option value="">-- seleccione título --</option>
        <?php foreach($titulos as $c=>$d): ?>
          <option value="<?=$c?>"><?=htmlspecialchars("$c – $d")?></option>
        <?php endforeach?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">Subtítulo *</label>
      <select id="cbo_subtitulo" class="form-select" disabled>
        <option value="">-- seleccione subtítulo --</option>
      </select>
    </div>
    <div class="col-md-2">
      <label class="form-label">Tarifa *</label>
      <select id="cbo_tarifa" class="form-select">
        <option value="">-- seleccione tarifa --</option>
        <?php foreach($tarifas as $c=>$d): ?>
          <option value="<?=$c?>"><?=htmlspecialchars("$c – $d")?></option>
        <?php endforeach?>
      </select>
    </div>
    <div class="col-md-3">
      <label class="form-label">SEGUS *</label>
      <div class="input-segus">
        <input type="text" id="segus_prefix" class="form-control" readonly placeholder="XX.XX">
        <input type="text" id="segus_seq"    class="form-control" readonly placeholder="NN">
      </div>
    </div>

    <!-- Fila 2 -->
    <div class="col-md-6">
        <label class="form-label">Cuenta Contable *</label>
        <select id="cbo_ctacon" name="ctacon" class="form-select">
        <option value="">-- seleccione cuenta --</option>
        <?php foreach($cuentas as $r): ?>
        <option value="<?=$r['codiigo']?>"><?=htmlspecialchars($r['descripcion'])?></option>
        <?php endforeach ?>
       </select>
    </div>
    <div class="col-md-6">
        <label class="form-label">Grupo Tarifario *</label>
        <select id="cbo_grupo" name="grupo" class="form-select">
        <option value="">-- seleccione grupo --</option>
        <?php foreach($grupos as $r): ?>
        <option value="<?=$r['gc_codigo']?>"><?=htmlspecialchars($r['gc_descripcion'])?></option>
        <?php endforeach ?>
      </select>
    </div>

    <!-- Fila 3 -->
    <div class="col-md-8">
      <label class="form-label">Descripción *</label>
      <input type="text" id="txt_descripcion" class="form-control" placeholder="Descripción del ítem">
    </div>
    <div class="col-md-2 ">
      <label class="form-label">Unidad *</label>
      <input type="number" step="0.01" id="txt_unidad" class="form-control" value="0.00">
    </div>
    <div class="col-md-2 ">
      <label class="form-label">Precio *</label>
      <input type="number" step="0.01" id="txt_precio" class="form-control" value="0.00">
    </div>

    <!-- Fila 4 -->
    <div class="col-md-2 ">
      <label class="form-label">Anterior</label>
      <input type="number" step="0.01" id="txt_preant" class="form-control" value="0.00">
    </div>
    <div class="col-md-3 ">
      <label class="form-label d-block">SIN IGV</label>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="moneda" id="moneda_soles" value="1" checked>
        <label class="form-check-label" for="moneda_soles">Soles</label>
      </div>
      <div class="form-check form-check-inline">
        <input class="form-check-input" type="radio" name="moneda" id="moneda_dolares" value="2">
        <label class="form-check-label" for="moneda_dolares">Dólares</label>
      </div>
    </div>
    
    <div class="col-md-3 ">
      <label class="form-label">Requiere Profesional</label><br>
      <input type="checkbox" id="req_ca"   class="form-check-input">
      <label class="form-check-label">C.A.</label>
      <input type="checkbox" id="req_hosp" class="form-check-input ms-3">
      <label class="form-check-label">HOSP.</label>
      <input type="checkbox" id="req_prest"class="form-check-input ms-3">
      <label class="form-check-label">PREST.</label>
    </div>
    <div class="col-md-2 ">
      <label class="form-label">Activar Item Admision</label><br>
      <input type="checkbox" id="chk_activo" class="form-check-input" checked>
    </div>
    <div class="col-md-2 ">
      <label class="form-label">Liberar Precio</label><br>
      <input type="checkbox" id="chk_liberar" class="form-check-input">
    </div>

    <!-- Botones -->
    <div class="col-6">
    <button type="button" id="btnSaveItem" class="btn btn-success">Guardar Item</button>
      <button type="button" class="btn btn-secondary" onclick="location='menu.php'">Volver al Menú</button>
    </div>
  </form>
  <!-- Tabla con DataTables -->
  <div class="table-responsive" style="max-height:60vh; overflow:auto;">
    <table id="itemsTable" class="display table table-striped" style="width:100%">
      <thead>
        <tr>
          <th>Título</th><th>Subtítulo</th><th>Plan</th><th>Descrip.Plan</th>
          <th>Código</th><th>Descripción</th><th>Precio</th>
          <th>Moneda</th><th>Unidad</th><th>Acciones</th>
        </tr>
      </thead>
    </table>
  </div>

  <!-- Modal de Edición -->
<div class="modal fade" id="editModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <form id="editForm">
        <div class="modal-header">
          <h5 class="modal-title">MODIFICAR ITEM DEL TARIFARIO</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <input type="hidden" id="edit_titulo">
          <input type="hidden" id="edit_subtitulo">
          <input type="hidden" id="edit_tarifa">
          <input type="hidden" id="edit_codigo">
          <div class="row g-3">

            <!-- 1) Nomenclador -->
            <div class="col-md-4">
              <label class="form-label">Nomenclador</label>
              <input type="text" id="edit_nomenclador" class="form-control">
            </div>

            <!-- 2) Descripción -->
            <div class="col-md-8">
              <label class="form-label">Descripción</label>
              <input type="text" id="edit_descripcion" class="form-control">
            </div>

            <!-- 3) Precio, Unidad, Anterior … etc. -->
            <div class="col-md-4">
              <label class="form-label">Precio</label>
              <input type="number" step="0.01" id="edit_precio" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Unidad</label>
              <input type="number" step="0.01" id="edit_unidad" class="form-control">
            </div>
            <div class="col-md-4">
              <label class="form-label">Anterior</label>
              <input type="number" step="0.01" id="edit_preant" class="form-control">
            </div>

            <!-- 4) Cuenta Contable -->
            <div class="col-md-6">
              <label class="form-label">Cuenta Contable</label>
              <select id="edit_ctacon" name="ctacon" class="form-select">
                <option value="">-- seleccione cuenta --</option>
                <?php foreach($cuentas as $r): ?>
                  <option value="<?= $r['codiigo'] ?>"><?= htmlspecialchars($r['descripcion']) ?></option>
                <?php endforeach ?>
              </select>
            </div>

            <!-- 5) Grupo Tarifario -->
            <div class="col-md-6">
              <label class="form-label">Grupo Tarifario</label>
              <select id="edit_grupo" name="grupo" class="form-select">
                <option value="">-- seleccione grupo --</option>
                <?php foreach($grupos as $r): ?>
                  <option value="<?= $r['gc_codigo'] ?>"><?= htmlspecialchars($r['gc_descripcion']) ?></option>
                <?php endforeach ?>
              </select>
            </div>

            <!-- 6) Requiere Profesional -->
            <div class="col-md-12">
              <label class="form-label">Requiere Profesional</label><br>
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" id="edit_req_ca" value="CA">
                <label class="form-check-label" for="edit_req_ca">C.A.</label>
              </div>
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" id="edit_req_hosp" value="HOSP">
                <label class="form-check-label" for="edit_req_hosp">HOSP.</label>
              </div>
              <div class="form-check form-check-inline">
                <input class="form-check-input" type="checkbox" id="edit_req_prest" value="PREST">
                <label class="form-check-label" for="edit_req_prest">PREST.</label>
              </div>
            </div>

            <!-- 7) Activo / Liberar -->
            <div class="col-md-6">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="edit_activo">
                <label class="form-check-label" for="edit_activo">Activo</label>
              </div>
            </div>
            <div class="col-md-6">
              <div class="form-check">
                <input class="form-check-input" type="checkbox" id="edit_liberar">
                <label class="form-check-label" for="edit_liberar">Liberar</label>
              </div>
            </div>

          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
          <button type="submit" class="btn btn-primary">Guardar Cambios</button>
        </div>
      </form>
    </div>
  </div>
</div>

  <!-- JS -->
  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    

    const SUBT = <?= json_encode($subtitulos,JSON_UNESCAPED_UNICODE) ?>;
    $(function(){
      // Inicializa DataTable
      const table = $('#itemsTable').DataTable({
        processing: true,
        serverSide: true,
        ajax:{
          url:'items.php', type:'POST',
          data: d=>{
            d.filter_titulo    = $('#cbo_titulo').val();
            d.filter_subtitulo = $('#cbo_subtitulo').val();
            d.filter_tarifa    = $('#cbo_tarifa').val();
          }
        },
        columns:[
          {data:0},{data:1},{data:2},{data:3},{data:4},
          {data:5},{data:6},{data:7},{data:8},
          {data:9, orderable:false, searchable:false}
        ],
        order:[[4,'asc']],
        lengthMenu:[[10,25,50],[10,25,50]],
        language:{ url:'//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });

      // Recarga al cambiar filtros
      $('#cbo_titulo,#cbo_subtitulo,#cbo_tarifa')
        .on('change',()=>table.ajax.reload());

      // Título → subtítulos
      $('#cbo_titulo').on('change',function(){
        const t=this.value, $s=$('#cbo_subtitulo').empty()
          .append('<option value="">-- seleccione subtítulo --</option>');
        if(t&&SUBT[t]){
          SUBT[t].forEach(it=>$s.append(
            $('<option>').val(it.code)
                         .text(it.code.slice(0,2)+'.'+it.code.slice(2)+' – '+it.desc)
          ));
          $s.prop('disabled',false);
        }else{
          $s.prop('disabled',true);
          $('#segus_prefix,#segus_seq').val('');
        }
      });

      // Subtítulo → prefijo SEGUS
      $('#cbo_subtitulo').on('change',function(){
        const c=this.value;
        $('#segus_prefix').val(c? c.slice(0,2)+'.'+c.slice(2):'');
        $('#segus_seq').val('');
      });

      // Tarifa → siguiente secuencia
      $('#cbo_tarifa').on('change',function(){
        const ta=this.value, sub=$('#cbo_subtitulo').val();
        if(!sub&&ta){
          Swal.fire('Error','Seleccione un subtítulo primero','error');
          $(this).val(''); return;
        }
        if(sub&&ta){
          $.get('items.php',{
            action:'next_seq', tarifa:ta, sub:sub
          }, seq=>$('#segus_seq').val(seq));
        } else {
          $('#segus_seq').val('');
        }
      });

      // Modal de Bootstrap
      const editModal = new bootstrap.Modal($('#editModal'));

      // Click en Editar
      $('#itemsTable').on('click','.edit-btn',function(){
        const data = table.row($(this).closest('tr')).data();
        // data[0]=título, [1]=subtítulo con punto, [2]=plan, [4]=código con puntos
        $('#edit_titulo').val(data[0]);
        $('#edit_subtitulo').val(data[1].replace('.',''));
        $('#edit_tarifa').val(data[2]);
        $('#edit_codigo').val(data[4].replace(/\./g,''));
        $('#edit_descripcion').val(data[5]);
        $('#edit_precio').val(data[6].replace(',','.'));
        $('#edit_unidad').val(data[8].replace(',','.'));
        $('#edit_preant').val(table.row($(this).closest('tr')).data()[10]);
        $('#edit_activo').prop('checked',  data[11] == 1);
        $('#edit_liberar').prop('checked', data[12] == 1);
        $('#edit_nomenclador').val(data[13]||'');
        $('#edit_req_ca').prop('checked', data[14] == 1);
        $('#edit_req_hosp').prop('checked', data[15] == 1);
        $('#edit_req_prest').prop('checked', data[16] == 1);
        $('#edit_ctacon').val(data[17] || '');  
        $('#edit_grupo').val(data[18] || '');   
        editModal.show();
      });

      // Al enviar el formulario de edición:
        $('#editForm').on('submit', function(e){
        e.preventDefault();
        const payload = {
          action:      'update_item',
          titulo:      $('#edit_titulo').val(),
          subtitulo:   $('#edit_subtitulo').val(),
          tarifa:      $('#edit_tarifa').val(),
          codigo:      $('#edit_codigo').val(),
          descripcion: $('#edit_descripcion').val().toUpperCase(),
          precio:      $('#edit_precio').val(),
          unidad:      $('#edit_unidad').val(),
          preant:      $('#edit_preant').val(),
          activo:      $('#edit_activo').is(':checked')?1:0,
          liberar:     $('#edit_liberar').is(':checked')?1:0,
          nomenclador: $('#edit_nomenclador').val(),
          req_ca:      $('#edit_req_ca').is(':checked')?1:0,
          req_hosp:    $('#edit_req_hosp').is(':checked')?1:0,
          req_prest:   $('#edit_req_prest').is(':checked')?1:0,
          ctacon:      $('#edit_ctacon').val(),
          grupo:       $('#edit_grupo').val()
        };
        $.post('items.php', payload, function(resp){
          if (resp.success) {
            Swal.fire('¡Listo!','Ítem actualizado.','success');
            editModal.hide();
            table.ajax.reload(null,false);
          } else {
            Swal.fire('Error','No se pudo guardar.','error');
          }
        }, 'json');
      });

      // ----------------------------
      // BOTÓN GUARDAR ÍTEM
      // ----------------------------
      $('#btnSaveItem').on('click', function(){
        // Validaciones
        if (!$('#cbo_titulo').val())      return Swal.fire('Error','Seleccione un Título','error');
        if (!$('#cbo_subtitulo').val())   return Swal.fire('Error','Seleccione un Subtítulo','error');
        if (!$('#cbo_tarifa').val())      return Swal.fire('Error','Seleccione una Tarifa','error');
        if (!$('#segus_seq').val())       return Swal.fire('Error','No se ha calculado el SEGUS','error');
        if (!$('#txt_descripcion').val().trim())
                                          return Swal.fire('Error','La descripción no puede estar vacía','error');
        if (!$('#txt_unidad').val())      return Swal.fire('Error','La unidad no puede estar vacía','error');
        if (!$('#txt_precio').val())      return Swal.fire('Error','El precio no puede estar vacío','error');
        if (!$('#cbo_ctacon').val())      return Swal.fire('Error','Seleccione una Cuenta Contable','error');
        if (!$('#cbo_grupo').val())       return Swal.fire('Error','Seleccione un Grupo Tarifario','error');

        const tarifa = $('#cbo_tarifa').val();
        // si es base (=001), preguntar clonación
        if (tarifa === '001') {
          Swal.fire({
            title: 'Ha elegido Tarifario Base',
            text: 'Se procederá a actualizar TODOS los tarifarios. ¿Continuar?',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, clonar',
            cancelButtonText: 'No'
          }).then(result => {
            if (result.isConfirmed) {
              postSave({ clone_all:1 });
            } else {
              Swal.fire('Info','Para guardar una tarifa, seleccione una tarifa distinta a tarifario Base (001).','info');
            }
          });
        } else {
          // guardado normal
          postSave({ clone_all:0 });
        }
      });

      function postSave(extra){
        const payload = $.extend({
          action:        'save_item',
          titulo:        $('#cbo_titulo').val(),
          subtitulo:     $('#cbo_subtitulo').val(),
          tarifa:        $('#cbo_tarifa').val(),
          segus_prefix:  $('#segus_prefix').val(),
          segus_seq:     $('#segus_seq').val(),
          descripcion:   $('#txt_descripcion').val(),
          unidad:        $('#txt_unidad').val(),
          precio:        $('#txt_precio').val(),
          preant:        $('#txt_preant').val(),
          moneda:        $('input[name="moneda"]:checked').val(),
          activo:        $('#chk_activo').is(':checked')?1:0,
          liberar:       $('#chk_liberar').is(':checked')?1:0,
          nomenclador:   $('#txt_nomenclador').val(),
          req_ca:        $('#req_ca').is(':checked')?1:0,
          req_hosp:      $('#req_hosp').is(':checked')?1:0,
          req_prest:     $('#req_prest').is(':checked')?1:0,
          ctacon:        $('#cbo_ctacon').val(),
          grupo:         $('#cbo_grupo').val()
        }, extra);

        $.post('items.php', payload, function(res){
          if (res.success) {
            Swal.fire('¡Guardado!','El ítem ha sido insertado.','success')
              .then(()=> {
                // limpiar formulario
                $('#mainForm')[0].reset();
                $('#cbo_subtitulo').prop('disabled',true);
                $('#segus_prefix,#segus_seq').val('');
                table.ajax.reload();
              });
          } else {
            Swal.fire('Error','No se pudo guardar el ítem.','error');
          }
        }, 'json');
      }
    });
  </script>
</body>
</html>
