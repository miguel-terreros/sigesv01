<?php
// agregar_emergencia.php
session_start();
if (empty($_SESSION['usuario'])) { header("Location: ../index.php"); exit; }
date_default_timezone_set('America/Lima');
include "../conexion.php";

/* ----------------------- Helpers ----------------------- */
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function toDMY($ymd){ $t = strtotime($ymd); return $t ? date('d/m/Y', $t) : $ymd; } // YYYY-MM-DD -> DD/MM/YYYY
function toYMD($dmy){ $p = explode('/', $dmy); return (count($p)==3) ? sprintf('%04d-%02d-%02d', $p[2], $p[1], $p[0]) : $dmy; }
function sqlval($arr,$k,$def=''){ return isset($arr[$k]) ? trim((string)$arr[$k]) : $def; }

/* ------------------ Router AJAX mínimo ----------------- */
if (isset($_GET['action'])) {
  header('Content-Type: application/json; charset=utf-8');
  $act = $_GET['action'];

  if ($act === 'historia') {
    $num = trim((string)($_GET['numhis'] ?? ''));
    $out = [];

    if ($num !== '') {
      $sql = "
        SELECT TOP 1
        h.hc_numhis,
        RTRIM(h.hc_apepat)+' '+RTRIM(h.hc_apemat)+' '+RTRIM(h.hc_nombre) AS paciente,
        h.hc_sexo,
        h.hc_numdoc,
        h.hc_direccion,
        h.hc_telefono1 AS hc_telef,
        h.hc_ubnacim   AS hc_lugnac,
        h.hc_fecnac,
        h.hc_EstCivil  AS hc_estciv,
        h.hc_titular,
        LTRIM(RTRIM(h.hc_condicion))              AS hc_condicion,   -- CHAR(2) de Historias (limpio)
        LTRIM(RTRIM(c.cd_codi))                   AS cond_cod,       -- CHAR(2) de Condicion_asegurado (limpio)
        LTRIM(RTRIM(c.cd_descrip))                AS cond_descri,    -- Descripción limpia
        DATEDIFF(year, h.hc_fecnac, GETDATE())    AS edad
      FROM Historias h
      LEFT JOIN Condicion_asegurado c
        ON h.hc_condicion = c.cd_codi
      WHERE RTRIM(LTRIM(h.hc_numhis)) = RTRIM(LTRIM(?))
        OR RTRIM(LTRIM(h.hc_numdoc)) = RTRIM(LTRIM(?))
      ";
      $st = sqlsrv_query($conn, $sql, [$num, $num]);
      if ($st) $out = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC) ?: [];
      if (!empty($out['hc_fecnac'])) {
        if ($out['hc_fecnac'] instanceof DateTimeInterface) {
          $out['hc_fecnac'] = $out['hc_fecnac']->format('Y-m-d');
        } else {
          $s = trim((string)$out['hc_fecnac']);
          if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $s)) {
            // viene como 26/11/1988
            $out['hc_fecnac'] = toYMD($s);              // -> 1988-11-26
          } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            // ya está OK
          } elseif (($t = strtotime($s))) {
            $out['hc_fecnac'] = date('Y-m-d', $t);
          } else {
            unset($out['hc_fecnac']); // valor inválido
          }
        }
      }
    }
    echo json_encode($out); exit;
  }

  // Planes por historia para llenar "Tipo de Cliente" y conocer parentesco (código y texto)
  if ($act === 'planes') {
    $num = trim((string)($_GET['numhis'] ?? ''));
    $r = [];
    if ($num !== '') {
      $sql = "
        SELECT 
           pl_codaseg, pl_desaseg,
           pl_codplan, pl_desplan,
           pl_codparen, pl_desparen
        FROM planes_historia
        WHERE RTRIM(LTRIM(pl_numhist)) = RTRIM(LTRIM(?))
        ORDER BY pl_desaseg, pl_desplan
      ";
      $st = sqlsrv_query($conn, $sql, [$num]);
      while ($st && ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) $r[] = $row;
    }
    echo json_encode($r); exit;
  }

  if ($act === 'medicos') {
    $q = '%'.($_GET['q'] ?? '').'%';
    $r=[]; $st = sqlsrv_query($conn,"SELECT TOP 20 me_codigo, RTRIM(me_nombres) AS me_nombres
                                     FROM medicos
                                     WHERE me_codigo LIKE ? OR me_nombres LIKE ?
                                     ORDER BY me_nombres", [$q,$q]);
    while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $r[] = $row;
    echo json_encode($r); exit;
  }

  if ($act === 'cie10') {
    $q = '%'.($_GET['q'] ?? '').'%';
    $r=[]; $st = sqlsrv_query($conn,"SELECT TOP 20 codigo, descripcion
                                     FROM cie10
                                     WHERE codigo LIKE ? OR descripcion LIKE ?
                                     ORDER BY codigo", [$q,$q]);
    while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $r[] = $row;
    echo json_encode($r); exit;
  }

  if ($act === 'condiciones') {
    $r = [];
    $st = sqlsrv_query($conn,
      "SELECT cd_codi, cd_descrip
         FROM Condicion_asegurado
        WHERE cd_estado = 1
        ORDER BY cd_descrip");
    while ($st && ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) $r[] = $row;
    echo json_encode($r); exit;
  }

  echo json_encode([]); exit;
}

/* ----------------- Parámetros de fecha ----------------- */
$editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$paramYMD = $_GET['date'] ?? date('Y-m-d');           // llega desde la lista
$fechaDMY = toDMY($paramYMD);                          // DD/MM/YYYY
$fechaYMD = toYMD($fechaDMY);                          // YYYY-MM-DD

/* --------- Siguiente orden del día (nuevo) ------------- */
$nextOrden = 1;
$st = sqlsrv_query(
  $conn,
  "SELECT ISNULL(MAX(ce_orden),0)+1 AS sig
     FROM citas_emergencia
    WHERE CONVERT(datetime, ce_fecha, 103) >= CONVERT(datetime, ?, 103)
      AND CONVERT(datetime, ce_fecha, 103) <  DATEADD(day,1, CONVERT(datetime, ?, 103))",
  [$fechaDMY, $fechaDMY]
);
if ($st && ($r = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) $nextOrden = (int)$r['sig'];

/* --------------- Estado inicial del formulario --------- */
$form = [
  'fecha'       => $fechaDMY,
  'hora'        => date('H:i'),
  'orden'       => $nextOrden,
  'numhis'      => '',
  'paciente'    => '',
  'sexo'        => '',
  'dni'         => '',
  'direccion'   => '',
  'telefono'    => '',
  'lugnac'      => '',
  'fecnac'      => '',
  'edad'        => '',
  'ecivil'      => '',
  'tipo_emerg'  => '',
  'consultorio' => '',
  'codmed'      => '',
  'medico'      => '',
  'tipocl'      => '',          // (select) Tipo de Cliente
  'condicion'   => '',   // (select) Condición asegurado
  'titular'     => '',          // (textbox) Nombre del titular (solo vista)
  'dxtexto'     => '',
  'codmed2'     => '',
  'medico2'     => '',
  'cie1'        => '',
  'cie1_desc'   => '',
  'cie2'        => '',
  'cie2_desc'   => '',
  'destino'     => '',
  'aut_siteds'  => '',
  'observ'      => '',
  'cuenta'      => ''
];

/* ------------------ Cargar para edición ---------------- */
if ($editId > 0) {
  $sql = "SELECT TOP 1 e.*, 
                 RTRIM(h.hc_apepat)+' '+RTRIM(h.hc_apemat)+' '+RTRIM(h.hc_nombre) AS paciente,
                 h.hc_sexo, h.hc_numdoc, h.hc_direccion, h.hc_telefono1 AS hc_telef, 
                 h.hc_ubnacim AS hc_lugnac, h.hc_fecnac,
                 DATEDIFF(year, h.hc_fecnac, GETDATE()) AS edad, 
                 h.hc_EstCivil AS hc_estciv,
                 h.hc_titular
          FROM citas_emergencia e
          LEFT JOIN Historias h ON e.ce_numhis = h.hc_numhis
          WHERE ce_id = ?";
  $st = sqlsrv_query($conn,$sql,[$editId]);
  if ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
    $form['fecha']  = ($row['ce_fecha'] instanceof DateTimeInterface) ? $row['ce_fecha']->format('d/m/Y')
                    : (preg_match('/\d{2}\/\d{2}\/\d{4}/',(string)$row['ce_fecha']) ? $row['ce_fecha'] : toDMY((string)$row['ce_fecha']));
    $form['hora']   = ($row['ce_hora'] instanceof DateTimeInterface) ? $row['ce_hora']->format('H:i') : substr((string)$row['ce_hora'],0,5);
    $form['orden']  = (int)$row['ce_orden'];
    $form['numhis'] = $row['ce_numhis'];
    $form['paciente']= $row['paciente'] ?? '';
    $form['sexo']    = $row['hc_sexo'] ?? $row['ce_sexo'];
    $form['dni']     = $row['hc_numdoc'] ?? $row['ce_dni'];
    $form['direccion']= $row['hc_direccion'] ?? '';
    $form['telefono']= $row['hc_telef'] ?? '';
    $form['lugnac']  = $row['hc_lugnac'] ?? '';
    if ($row['hc_fecnac'] instanceof DateTimeInterface) {
      $form['fecnac'] = $row['hc_fecnac']->format('Y-m-d');
    } else {
      $s = trim((string)$row['hc_fecnac']);
      $form['fecnac'] = preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $s) ? toYMD($s)
                    : (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s
                        : (strtotime($s) ? date('Y-m-d', strtotime($s)) : ''));
    }
    $form['edad']    = $row['edad'] ?? $row['ce_edad'];
    $form['ecivil']  = $row['hc_estciv'] ?? '';
    $form['consultorio'] = $row['ce_consultorio'];
    $form['codmed']  = $row['ce_codmed'];
    $form['medico']  = '';
    $form['tipocl']  = $row['ce_tipocl'];                  // lo que se guardó
    $form['condicion']= $row['ce_condicion'] ?: ''; // compatibilidad
    $form['titular']  = $row['hc_titular'] ?: '';
    $form['dxtexto'] = $row['ce_dxtexto'];
    $form['codmed2'] = $row['ce_codmed2'];
    $form['cie1']    = $row['ce_coddiag'];
    $form['cie2']    = $row['ce_coddia2'];
    $form['destino'] = $row['ce_coddes'];
    $form['observ']  = $row['ce_observ'];
    $form['cuenta']  = $row['ce_cuenta'];
  }
}

/* ------------------- Guardar (POST) -------------------- */
$msg = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
  $id   = (int)($_POST['id'] ?? 0);
  $fec  = sqlval($_POST,'fecha', $form['fecha']);    // DD/MM/YYYY
  $hora = sqlval($_POST,'hora',  date('H:i'));
  $ord  = (int)sqlval($_POST,'orden', $form['orden']);
  $numh = sqlval($_POST,'numhis');
  $sexo = sqlval($_POST,'sexo');
  $cons = sqlval($_POST,'consultorio');
  $tipocl = sqlval($_POST,'tipocl');         // del combo
  $condi = sqlval($_POST,'condicion');       // del combo (texto exacto de tabla)
  $codm = sqlval($_POST,'codmed');
  $codm2= sqlval($_POST,'codmed2');
  $cie1 = sqlval($_POST,'cie1');
  $cie2 = sqlval($_POST,'cie2');
  $dx   = sqlval($_POST,'dxtexto');
  $des  = sqlval($_POST,'destino');
  $obs  = sqlval($_POST,'observ');
  $dni  = sqlval($_POST,'dni');
  $fecnacY = sqlval($_POST,'fecnac');   // YYYY-MM-DD
  $edad = (int)sqlval($_POST,'edad');

  if ($numh==='')      { $msg = 'Ingrese N° de Historia Clínica.'; }
  elseif ($cons==='')  { $msg = 'Seleccione Tópico (consultorio).'; }
  elseif ($codm==='')  { $msg = 'Seleccione Médico de Emergencia.'; }

  if ($msg==='') {
    if ($id>0) {
      $sqlU = "UPDATE citas_emergencia SET
                 ce_fecha=?, ce_hora=?, ce_orden=?, ce_numhis=?, ce_sexo=?, ce_consultorio=?,
                 ce_tipocl=?, ce_condicion=?, ce_codmed=?, ce_codmed2=?,
                 ce_coddiag=?, ce_coddia2=?, ce_dxtexto=?, ce_coddes=?,
                 ce_observ=?, ce_dni=?, ce_fecnac=?, ce_edad=?
               WHERE ce_id=?";
      $ok = sqlsrv_query($conn, $sqlU, [
        $fec, $hora, $ord, $numh, $sexo, $cons,
        $tipocl, $condi, $codm, $codm2, $cie1, $cie2, $dx, $des,
        $obs, $dni, ($fecnacY ?: null), $edad, $id
      ]);
      $msg = $ok ? 'Registro actualizado.' : 'Error al actualizar: '.print_r(sqlsrv_errors(),true);
      if ($ok) $editId = $id;
    } else {
      $sqlI = "INSERT INTO citas_emergencia
               (ce_fecha, ce_hora, ce_orden, ce_numhis, ce_sexo, ce_consultorio,
                ce_tipocl, ce_condicion, ce_codmed, ce_codmed2,
                ce_coddiag, ce_coddia2, ce_dxtexto, ce_coddes,
                ce_observ, ce_dni, ce_fecnac, ce_edad, ce_estado, ce_usuario)
               VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,0,?)";
      $ok = sqlsrv_query($conn, $sqlI, [
        $fec, $hora, $ord, $numh, $sexo, $cons,
        $tipocl, $condi, $codm, $codm2, $cie1, $cie2, $dx, $des,
        $obs, $dni, ($fecnacY ?: null), $edad, $_SESSION['usuario']
      ]);
      if ($ok) {
        $st = sqlsrv_query($conn,"SELECT SCOPE_IDENTITY() AS id");
        $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
        $editId = (int)$row['id'];
        $msg = 'Registro guardado.';
        if (!empty($_POST['gen_cuenta'])) {
          $st2 = sqlsrv_query($conn,"
              SELECT MAX(CASE WHEN ISNUMERIC(ce_cuenta)=1 THEN CAST(ce_cuenta AS BIGINT) ELSE 0 END) AS m
              FROM citas_emergencia");
          $mx = ($st2 && ($r2 = sqlsrv_fetch_array($st2,SQLSRV_FETCH_ASSOC))) ? (int)$r2['m'] : 0;
          $cuenta = str_pad($mx+1, 10, '0', STR_PAD_LEFT);
          sqlsrv_query($conn,"UPDATE citas_emergencia SET ce_cuenta=? WHERE ce_id=?",[$cuenta,$editId]);
          $form['cuenta'] = $cuenta;
          $msg .= " Cuenta generada: $cuenta";
        }
      } else {
        $msg = 'Error al guardar: '.print_r(sqlsrv_errors(),true);
      }
    }
  }
  foreach ($form as $k=>$_) if (isset($_POST[$k])) $form[$k] = $_POST[$k];
  if ($id>0) $form['fecha'] = $fec;
}

/* ---------- Combos base (server-side; sin AJAX) -------- */
// Tipo de Emergencia
$tipoEmerg = [];
$st = sqlsrv_query($conn, "SELECT tpe_codigo, tpe_descripcion FROM Tipo_Emergencia ORDER BY tpe_descripcion");
while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $tipoEmerg[] = $row;

// Consultorios
$consultorios = [];
$st = sqlsrv_query($conn,"SELECT co_codigo, co_descripcion FROM consultorios ORDER BY co_descripcion");
while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $consultorios[] = $row;

// Destinos
$destinos = [];
$st = sqlsrv_query($conn,"SELECT em_codigo, em_descripcion FROM destinos_emergencia ORDER BY em_descripcion");
while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $destinos[] = $row;

// Condiciones (para primer render server-side)
$condiciones = [];
$st = sqlsrv_query($conn,"SELECT cd_codi, cd_descrip FROM Condicion_asegurado WHERE cd_estado = 1 ORDER BY cd_descrip");
while ($st && $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) $condiciones[] = $row;
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1" />
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css">
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<title>Ingreso de Registros para Emergencia</title>
<style>
  body{font-family:Arial, sans-serif;background:#f2f2f2;margin:16px;color:#333}
  .box{max-width:1100px;margin:0 auto;background:#fff;border:1px solid #e7e7e7;border-radius:10px;box-shadow:0 6px 16px rgba(33,37,41,.06)}
  .hdr{display:flex;justify-content:space-between;align-items:center;padding:10px 14px;border-bottom:1px solid #eee;background:linear-gradient(180deg,#fafafa,#f5f5f5)}
  .hdr h2{margin:0;font-size:18px;color:#2b7dbc}
  .pills{display:flex;gap:10px;align-items:center}
  .pill{padding:2px 8px;border-radius:12px;background:#ffefef;border:1px solid #e0b4b4;font-size:.8rem}
  .sec{padding:12px 14px}
  .sec h3{margin:0 0 8px;color:#c0392b;font-size:13px;font-weight:700;letter-spacing:.2px}
  .grid{display:grid;grid-template-columns:150px 1fr 120px 1fr;gap:6px 10px;align-items:center}
  .grid .lbl{font-weight:bold}
  .compact .form-control,.compact input[type=text],.compact input[type=time],.compact input[type=date],.compact select,.compact textarea{font-size:.875rem;padding:.25rem .5rem}
  .btn-icon{display:inline-flex;align-items:center;justify-content:center;padding:.25rem .45rem}
  .btn-icon i{font-size:1rem;line-height:1}
  .btn-sm{padding:.25rem .5rem;font-size:.85rem}
  textarea{min-height:70px;resize:vertical}
  .footer{display:flex;justify-content:space-between;align-items:center;padding:10px 12px;border-top:1px solid #eee;background:#fafafa}
  .cuenta{padding:6px 10px;border:1px dashed #c9c9c9;border-radius:8px;min-width:280px;background:#FFFFF5;font-size:.9rem}
  .input-group-text{background:#f4f6f8;border-color:#cfd8dc}
  .bi-lg{ font-size:1.35rem; line-height:1; }
  .ico-blue{ color:#0d6efd!important; }
  .ico-teal{ color:#20c997!important; }
</style>
</head>
<body>

<?php if ($msg): ?>
<script>
Swal.fire({ icon: <?= strpos($msg,'Error')!==false ? "'error'" : "'success'" ?>, title: <?= json_encode($msg) ?>, timer: 2500, showConfirmButton:false });
</script>
<?php endif; ?>

<div class="box">
  <div class="hdr">
    <h2>Ingreso de Registros para Emergencia</h2>
    <div class="pills"><div><strong><?= h($form['fecha']) ?></strong></div><div class="pill">INGRESO</div></div>
  </div>

  <form method="post" class="needs-validation compact" novalidate>
    <input type="hidden" name="id" value="<?= (int)$editId ?>">

    <!-- DATOS PERSONALES -->
    <div class="sec">
      <h3>DATOS PERSONALES:</h3>
      <div class="grid">
        <div class="lbl">N° de Historia Clínica</div>
        <div>
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-person-vcard bi-lg ico-teal"></i></span>
            <input type="text" name="numhis" id="numhis" value="<?= h($form['numhis']) ?>" class="form-control" required>
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Buscar Historia" onclick="openHCModal()">
              <i class="bi bi-search bi-lg ico-blue"></i>
            </button>
          </div>
        </div>

        <div class="lbl">Hora</div>
        <div>
          <div class="input-group input-group-sm">
            <input type="time" name="hora" value="<?= h($form['hora']) ?>" class="form-control">
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Hora actual"
              onclick="document.querySelector('input[name=hora]').value=new Date().toTimeString().slice(0,5)">
              <i class="bi bi-clock-history"></i>
            </button>
          </div>
        </div>

        <div class="lbl">Paciente</div>
        <div><input type="text" id="paciente" value="<?= h($form['paciente']) ?>" class="form-control" readonly></div>
        <div class="lbl">Orden</div>
        <div><input type="text" name="orden" value="<?= (int)$form['orden'] ?>" class="form-control" readonly></div>

        <div class="lbl">Fecha Nac.</div>
        <div><input type="date" id="fecnac" name="fecnac" value="<?= h($form['fecnac']) ?>" class="form-control" readonly></div>
        <div class="lbl">Edad</div>
        <div><input type="text" id="edad" name="edad" value="<?= h($form['edad']) ?>" class="form-control" readonly></div>

        <div class="lbl">Estado Civil</div>
        <div><input type="text" id="ecivil" value="<?= h($form['ecivil']) ?>" class="form-control" readonly></div>
        <div class="lbl">DNI</div>
        <div><input type="text" id="dni" name="dni" value="<?= h($form['dni']) ?>" class="form-control" readonly></div>

        <div class="lbl">Dirección</div>
        <div><input type="text" id="direccion" value="<?= h($form['direccion']) ?>" class="form-control" readonly></div>
        <div class="lbl">Sexo</div>
        <div><input type="text" id="sexo" name="sexo" value="<?= h($form['sexo']) ?>" class="form-control" readonly></div>

        <div class="lbl">Teléfono</div>
        <div><input type="text" id="telefono" value="<?= h($form['telefono']) ?>" class="form-control" readonly></div>
        <div class="lbl">Lugar Nac.</div>
        <div><input type="text" id="lugnac" value="<?= h($form['lugnac']) ?>" class="form-control" readonly></div>

        <div class="lbl">Nombre del Titular</div>
        <div><input type="text" id="titular" value="<?= h($form['titular']) ?>" class="form-control" readonly></div>

        <!-- Condición: opciones con data-cod y required -->
        <div class="lbl">Condición</div>
        <div>
          <select name="condicion" id="condicion" class="form-select form-select-sm" required>
            <option value="" <?= (trim((string)$form['condicion'])===''?'selected':'') ?>>-- Seleccione --</option>
            <?php foreach ($condiciones as $c): 
              $val = rtrim($c['cd_descrip']); // texto tal cual en la BD
              $cod = rtrim($c['cd_codi']);    // código (01, 02, ...)
            ?>
              <option value="<?= h($val) ?>" data-cod="<?= h($cod) ?>"
                <?= (strcasecmp(trim((string)$form['condicion']), $val)===0 ? 'selected' : '') ?>>
                <?= h($val) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>


        <div></div><div></div>
      </div>
    </div>

    <!-- DATOS MÉDICOS -->
    <div class="sec">
      <h3>DATOS MÉDICOS DE EMERGENCIA:</h3>
      <div class="grid" style="grid-template-columns:150px 1fr 120px 1fr;">
        <div class="lbl">Tipo.Emergencia</div>
        <div>
          <select name="tipo_emerg" id="tipo_emerg" class="form-select form-select-sm">
            <option value="">-- Seleccione --</option>
            <?php foreach ($tipoEmerg as $t): 
              $sel = ($form['tipo_emerg'] === $t['tpe_codigo']) || (strcasecmp($form['tipo_emerg'], $t['tpe_descripcion']) === 0);
            ?>
              <option value="<?= h($t['tpe_codigo']) ?>" <?= $sel ? 'selected' : '' ?>>
                <?= h($t['tpe_descripcion']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="lbl">Tópico</div>
        <div>
          <select name="consultorio" id="consultorio" class="form-select form-select-sm" required>
            <option value="">-- Seleccione --</option>
            <?php foreach($consultorios as $c): ?>
              <option value="<?= h($c['co_codigo']) ?>" <?= ($form['consultorio']==$c['co_codigo']?'selected':'') ?>">
                <?= h($c['co_descripcion']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="lbl">Médico Emergencia</div>
        <div>
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-person-badge"></i></span>
            <input type="text" name="codmed" id="codmed" placeholder="Código" value="<?= h($form['codmed']) ?>" class="form-control" required>
            <input type="text" id="medico" placeholder="Nombre" value="<?= h($form['medico']) ?>" class="form-control">
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Buscar médico" onclick="buscarMedico('codmed','medico')">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

        <!-- Tipo de Cliente -->
        <div class="lbl">Tipo de Cliente</div>
        <div>
          <select name="tipocl" id="tipocl" class="form-select form-select-sm">
            <?php if ($form['tipocl']): ?>
              <option value="<?= h($form['tipocl']) ?>" selected><?= h($form['tipocl']) ?></option>
            <?php else: ?>
              <option value="">-- Seleccione (busque historia) --</option>
            <?php endif; ?>
          </select>
        </div>

        <div class="lbl">Dx. Ingreso</div>
        <div><input type="text" name="dxtexto" value="<?= h($form['dxtexto']) ?>" class="form-control"></div>
      </div>

 <!-- DATOS MÉDICOS -->
      
      <h3 class="mt-3 mb-2" >DATOS MÉDICOS DE EMERGENCIA TRATANTE:</h3>
      <div class="grid" style="grid-template-columns:150px 1fr 120px 1fr;">

        <div class="lbl">Méd. Tratante</div>
        <div>
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-person-lines-fill"></i></span>
            <input type="text" name="codmed2" id="codmed2" placeholder="Código" value="<?= h($form['codmed2']) ?>" class="form-control">
            <input type="text" id="medico2" placeholder="Nombre" class="form-control">
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Buscar médico" onclick="buscarMedico('codmed2','medico2')">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

        <div class="lbl">Dg. CIE-X (1)</div>
        <div>
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-journal-medical"></i></span>
            <input type="text" name="cie1" id="cie1" placeholder="Código" value="<?= h($form['cie1']) ?>" class="form-control">
            <input type="text" id="cie1_desc" placeholder="Descripción" value="<?= h($form['cie1_desc']) ?>" class="form-control">
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Buscar CIE-10" onclick="buscarCIE('cie1','cie1_desc')">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

        <div class="lbl">Dg. CIE-X (2)</div>
        <div>
          <div class="input-group input-group-sm">
            <span class="input-group-text"><i class="bi bi-journal-medical"></i></span>
            <input type="text" name="cie2" id="cie2" placeholder="Código" value="<?= h($form['cie2']) ?>" class="form-control">
            <input type="text" id="cie2_desc" placeholder="Descripción" value="<?= h($form['cie2_desc']) ?>" class="form-control">
            <button type="button" class="btn btn-outline-secondary btn-icon" data-bs-toggle="tooltip" title="Buscar CIE-10" onclick="buscarCIE('cie2','cie2_desc')">
              <i class="bi bi-search"></i>
            </button>
          </div>
        </div>

        <div class="lbl">Destino</div>
        <div>
          <select name="destino" id="destino" class="form-select form-select-sm">
            <option value="">-- Seleccione --</option>
            <?php foreach($destinos as $d): ?>
              <option value="<?= h($d['em_codigo']) ?>" <?= ($form['destino']==$d['em_codigo']?'selected':'') ?>">
                <?= h($d['em_descripcion']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="lbl">N° Autorización SITEDs</div>
        <div><input type="text" name="aut_siteds" value="<?= h($form['aut_siteds']) ?>" class="form-control"></div>

        <div class="lbl">Observaciones</div>
        <div style="grid-column: span 3"><textarea name="observ" class="form-control"><?= h($form['observ']) ?></textarea></div>
      </div>
    

    <div class="footer">
      <div class="d-flex gap-2">
        <button class="btn btn-success btn-sm" type="submit" name="save" value="1"><i class="bi bi-save me-1"></i>Guardar</button>
        <a class="btn btn-secondary btn-sm" href="cita_emergencia.php?year=<?= date('Y',strtotime($fechaYMD)) ?>&month=<?= date('n',strtotime($fechaYMD)) ?>&day=<?= date('j',strtotime($fechaYMD)) ?>">
          <i class="bi bi-x-circle me-1"></i>Cancelar
        </a>
        <?php if ($editId): ?>
        <a class="btn btn-danger btn-sm" href="eliminar_emergencia.php?id=<?= (int)$editId ?>" onclick="return confirm('¿Eliminar registro?')">
          <i class="bi bi-trash me-1"></i>Eliminar
        </a>
        <?php endif; ?>
      </div>

      <div class="d-flex align-items-center gap-3">
        <div class="form-check form-check-inline m-0">
          <input class="form-check-input" type="checkbox" name="gen_cuenta" id="gen_cuenta" value="1">
          <label class="form-check-label" for="gen_cuenta">Generar cuenta</label>
        </div>
        <div class="cuenta"><i class="bi bi-receipt me-1"></i> LA CUENTA CREADA PARA EMERGENCIA ES: <strong><?= h($form['cuenta']) ?></strong></div>
      </div>
    </div>
  </form>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
// ========= UTILITARIA ÚNICA =========
function normalizeTxt(s){ return (s||'')
    .toString()
    .normalize('NFD')                    // separa acentos
    .replace(/[\u0300-\u036f]/g,'')     // elimina acentos
    .toUpperCase()
    .replace(/\s+/g,' ')
    .trim();
}

// Autocompletar por historia (endpoint interno) + cargar planes
function cargarHistoria(num){
  num = (num || '').trim();
  if(!num) return;
  fetch('?action=historia&numhis='+encodeURIComponent(num))
    .then(r=>r.json())
    .then(d=>{
      if(!d || !d.hc_numhis) return;

      setVal('paciente',  d.paciente || '');
      setVal('sexo',      d.hc_sexo || '');
      setVal('dni',       d.hc_numdoc || '');
      setVal('direccion', d.hc_direccion || '');
      setVal('telefono',  d.hc_telef || '');
      setVal('lugnac',    d.hc_lugnac || '');
      setVal('ecivil',    d.hc_estciv || '');
      setVal('titular',   d.hc_titular || '');
      if (d.hc_fecnac) {
        const ymd = /^\d{2}\/\d{2}\/\d{4}$/.test(d.hc_fecnac) ? dmyToYmd(d.hc_fecnac) : d.hc_fecnac;
        setVal('fecnac', ymd);
      }
      if (d.edad)      setVal('edad', d.edad);

      // 1) Selección inicial por HISTORIAS (código CHAR(2))
      ensureCondicionesLoaded(()=>{
        const codDesdeJoin = (d.cond_cod     || '').toString(); // de Condicion_asegurado
        const codDesdeHist = (d.hc_condicion || '').toString(); // de Historias (fallback)
        const descri       = (d.cond_descri  || '');

        if (!selectCondicionByCodigo(codDesdeJoin || codDesdeHist)) {
          if (!selectCondicionByTexto(descri)) {
            selectCondicionByTexto('TITULAR'); // último recurso
          }
        }
      });

      // 2) Luego carga planes: si trae pl_codparen, sobre-escribe la selección
      cargarPlanes(num);
    })
    .catch(()=>{});
}
document.getElementById('numhis').addEventListener('change', e=>cargarHistoria(e.target.value));

// Llenar combo Tipo de Cliente y seleccionar Condición (primero por código)
function cargarPlanes(num){
  const sel = document.getElementById('tipocl');
  if (!sel) return;
  sel.innerHTML = '<option value="">Cargando...</option>';

  fetch('?action=planes&numhis='+encodeURIComponent(num))
    .then(r=>r.json())
    .then(arr=>{
      sel.innerHTML = '';
      if(!arr || !arr.length){
        sel.innerHTML = '<option value="">-- Sin planes para la historia --</option>';
        return; // ya quedó lo de Historias
      }

      // Poblar "Tipo de Cliente"
      arr.forEach(p=>{
        const desc = [p.pl_desaseg, p.pl_desplan].filter(Boolean).join(' - ') || 'PARTICULAR';
        const opt  = document.createElement('option');
        opt.value = desc;
        opt.textContent = desc;
        sel.appendChild(opt);
      });
      if (sel.options.length>0) sel.selectedIndex = 0;

      // ====== PUNTO 2: NO sobre-escribir si ya hay condición seleccionada por Historia ======
      const codParen = (arr[0].pl_codparen || '').toString(); // '01', '02', ...
      const desParen = (arr[0].pl_desparen || '').toString();

      const selCond = document.getElementById('condicion');
      const codSel  = (selCond && selCond.selectedOptions.length)
        ? normCod2(selCond.selectedOptions[0].dataset.cod || '')
        : '';

      // Solo si NO hay selección previa (por Historia) dejamos que el plan fije la condición
      if (!codSel){
        if (codParen && codParen.length === 2){
          ensureCondicionesLoaded(()=>{ selectCondicionByCodigo(codParen); });
        } else if (desParen){
          ensureCondicionesLoaded(()=>{ selectCondicionByTexto(desParen); });
        }
      }
      // ====== FIN PUNTO 2 ================================================================
    })
    .catch(()=>{});
}


// Cargar combo Condición por AJAX sólo si está vacío; conserva selección
function ensureCondicionesLoaded(cb){
  const sel = document.getElementById('condicion');
  if (!sel){ if(cb) cb(); return; }
  if (sel.options.length > 1){ if(cb) cb(); return; } // ya poblado por el server

  const current = sel.value;
  fetch('?action=condiciones')
    .then(r=>r.json())
    .then(rows=>{
      sel.innerHTML = '<option value="">-- Seleccione --</option>';
      rows.forEach(x=>{
        const txt = (x.cd_descrip || '').trim();   // <-- nombre correcto
        const cod = (x.cd_codi    || '').toString().trim(); // <-- nombre correcto
        const opt = document.createElement('option');
        opt.value = txt;           // envías TEXTO (compatibilidad con tu POST)
        opt.textContent = txt;
        opt.dataset.cod = cod;     // guardas CÓDIGO '01', '02', ...
        sel.appendChild(opt);
      });
      // restaura valor previo si lo había
      if (current){
        for (let i=0;i<sel.options.length;i++){
          if (normalizeTxt(sel.options[i].value) === normalizeTxt(current)){
            sel.selectedIndex = i; break;
          }
        }
      }
      if (sel.selectedIndex < 0 && sel.options.length) sel.selectedIndex = 0;
      if (cb) cb();
    })
    .catch(()=>{ if(cb) cb(); });
}

function normCod2(s){
  s = (s ?? '').toString().trim();
  if (s === '') return '';
  s = s.replace(/^0+/, '');
  return s.padStart(2, '0');
}

// Selección por CÓDIGO (exacto)
function selectCondicionByCodigo(cod){
  const sel = document.getElementById('condicion');
  if (!sel || !cod) return false;
  const tgt = normCod2(cod);
  for (let i=0;i<sel.options.length;i++){
    const cur = normCod2(sel.options[i].dataset.cod);
    if (cur && cur === tgt){
      sel.selectedIndex = i;
      return true;
    }
  }
  return false;
}
// Selección por TEXTO exacto; sin alias
function selectCondicionByTexto(txt){
  const sel = document.getElementById('condicion');
  if (!sel || !txt) return false;
  const tgt = normalizeTxt(txt);
  for (let i=0;i<sel.options.length;i++){
    if (normalizeTxt(sel.options[i].text) === tgt){
      sel.selectedIndex = i;
      return true;
    }
  }
  return false;
}

// Buscadores rápidos (prompt) para Médico y CIE
function buscarMedico(idCod, idNom){
  const q = prompt('Buscar médico (código o nombre):','');
  if(!q) return;
  fetch('?action=medicos&q='+encodeURIComponent(q)).then(r=>r.json()).then(arr=>{
    if(!arr.length){ Swal.fire('Sin resultados','','info'); return; }
    const m = arr[0];
    setVal(idCod, m.me_codigo); setVal(idNom, m.me_nombres);
  });
}
function buscarCIE(idCod, idDesc){
  const q = prompt('Buscar CIE-10 (código o texto):','');
  if(!q) return;
  fetch('?action=cie10&q='+encodeURIComponent(q)).then(r=>r.json()).then(arr=>{
    if(!arr.length){ Swal.fire('Sin resultados','','info'); return; }
    const c = arr[0];
    setVal(idCod, c.codigo); setVal(idDesc, c.descripcion);
  });
}

// Validación Bootstrap + alerta
(() => {
  'use strict';
  const forms = document.querySelectorAll('.needs-validation');
  Array.from(forms).forEach(form => {
    form.addEventListener('submit', e => {
      if (!form.checkValidity()) {
        e.preventDefault(); e.stopPropagation();
        Swal.fire('Campos requeridos', 'Completa los campos marcados', 'warning');
      }
      form.classList.add('was-validated');
    }, false);
  });
})();

// Tooltips
[...document.querySelectorAll('[data-bs-toggle="tooltip"]')].forEach(el => new bootstrap.Tooltip(el));

// -------- Modal: Consultar Paciente (consultapaciente.php) --------
function openHCModal(){
  const url = new URL('../admision/consultapaciente.php', location.href);
  url.searchParams.set('mode','cita');        // muestra botón Seleccionar
  document.getElementById('hcIframe').src = url.toString();
  new bootstrap.Modal(document.getElementById('buscarHCModal'), {backdrop:'static'}).show();
}
window.addEventListener('message', (ev) => {
  const d = ev.data || {};
  if (d.action !== 'select') return;

  setVal('numhis',  d.hc_numhis);
  setVal('dni',     d.hc_numdoc);
  setVal('paciente',d.paciente);
  setVal('sexo',    d.hc_sexo);

  setVal('direccion', d.hc_direccion || '');
  setVal('telefono',  d.hc_telef     || '');
  setVal('lugnac',    d.hc_lugnac    || '');
  setVal('ecivil',    d.hc_estciv    || '');
  setVal('titular',   d.hc_titular   || '');

  const fYMD = dmyToYmd(d.hc_fecnac);
  setVal('fecnac', fYMD);
  if (fYMD) setVal('edad', calcAge(fYMD));

  const modalEl = document.getElementById('buscarHCModal');
  const inst = bootstrap.Modal.getInstance(modalEl); if (inst) inst.hide();

  if (d.hc_numhis) cargarHistoria(d.hc_numhis); // llena combos ligados a la historia
});

// Helpers UI
function setVal(id, val){ const el=document.getElementById(id); if(el) el.value = (val ?? ''); }
function dmyToYmd(s){ const m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(s || ''); return m ? `${m[3]}-${m[2]}-${m[1]}` : ''; }
function calcAge(ymd){
  const b = new Date(ymd+'T00:00:00'), t = new Date();
  let a = t.getFullYear()-b.getFullYear();
  const m = t.getMonth()-b.getMonth();
  if (m<0 || (m===0 && t.getDate()<b.getDate())) a--;
  return isFinite(a) ? a : '';
}

document.addEventListener('DOMContentLoaded', ()=> {
  ensureCondicionesLoaded(); // no recarga si el server ya las pintó
});
</script>

<!-- Modal de Búsqueda de Paciente -->
<div class="modal fade" id="buscarHCModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-scrollable">
    <div class="modal-content">
      <div class="modal-header py-2">
        <h5 class="modal-title"><i class="bi bi-search me-2"></i>Seleccionar Paciente</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
      </div>
      <div class="modal-body p-0" style="height:78vh">
        <iframe id="hcIframe" src="" style="border:0;width:100%;height:100%;" loading="lazy"></iframe>
      </div>
      <div class="modal-footer py-2">
        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
          <i class="bi bi-x-circle me-1"></i> Cerrar
        </button>
      </div>
    </div>
  </div>
</div>

<?php if (!empty($form['numhis'])): ?>
<script>
// Si entras en modo edición con historia, carga planes al abrir
cargarPlanes(<?= json_encode($form['numhis']) ?>);
</script>
<?php endif; ?>

</body>
</html>
