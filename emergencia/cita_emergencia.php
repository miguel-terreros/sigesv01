<?php
// cita_emergencia.php

// --- Iniciar sesión y verificar autenticación ---
session_start();
if (empty($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}

// Zona horaria Lima
date_default_timezone_set('America/Lima');

// Conexión a SQL Server
include "../conexion.php";

// ==== Utilidades ====
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function fmtHora($h){
  if ($h instanceof DateTime) return $h->format('H:i');
  if (is_object($h) && method_exists($h,'format')) return $h->format('H:i');
  $s = substr((string)$h,0,5);
  return preg_match('/^\d{2}:\d{2}$/',$s) ? $s : h($h);
}

// ==== Fecha seleccionada (como en tu UI) ====
$nowYear  = (int)date('Y');
$nowMonth = (int)date('n');
$nowDay   = (int)date('j');

if (!isset($_GET['year'], $_GET['month'], $_GET['day'])) {
  header("Location: ?year={$nowYear}&month={$nowMonth}&day={$nowDay}");
  exit;
}

$year  = max(1900, (int)($_GET['year']  ?? $nowYear));
$month = min(12, max(1, (int)($_GET['month'] ?? $nowMonth)));
$day   = (int)($_GET['day'] ?? $nowDay);

$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
if ($day < 1) $day = 1;
if ($day > $daysInMonth) $day = $daysInMonth;

$dateYMD = sprintf('%04d-%02d-%02d', $year, $month, $day);   // 2025-07-18
$dateDMY = sprintf('%02d/%02d/%04d', $day, $month, $year);   // 18/07/2025

// ==== (1) Reindexar ce_orden del día en un solo UPDATE (opcional, seguro) ====
$reindexSql = "
;WITH S AS (
  SELECT ce_id,
         ROW_NUMBER() OVER (ORDER BY ce_orden, ce_hora) AS rn
  FROM citas_emergencia
  WHERE ce_fecha = ? AND ce_estado NOT IN ('2')
)
UPDATE e SET e.ce_orden = S.rn
FROM citas_emergencia e
JOIN S ON S.ce_id = e.ce_id;
";
sqlsrv_query($conn, $reindexSql, [$dateDMY]);

// ==== (2) Consulta principal (equivalente a tu VFP, con joins y alias) ====
$sql = "
SELECT
    e.ce_orden                                   AS orden,
    e.ce_hora                                    AS hora,
    RTRIM(h.hc_apepat)+' '+RTRIM(h.hc_apemat)+' '+RTRIM(h.hc_nombre) AS paciente,
    e.ce_numhis                                  AS numhc,
    e.ce_sexo                                    AS sexo,
    c.co_descripcion                             AS topico,
    ISNULL('CUENTA:'+e.ce_cuenta,'') + ' ' + ISNULL(e.ce_observ,'')   AS observaciones,
    e.ce_estado                                  AS atendido,
    e.ce_id                                      AS idec,
    m.me_codigo                                  AS codmed,
    RTRIM(m.me_nombres)                          AS medico,
    ISNULL(RTRIM(x.codigo)+' '+RTRIM(x.descripcion),'') AS diag,
    ISNULL(x.codigo,'')                          AS coddiag,
    ISNULL(RTRIM(y.codigo)+' '+RTRIM(y.descripcion),'') AS diag2,
    ISNULL(y.codigo,'')                          AS coddiag2,
    e.ce_dxtexto                                 AS dxtexto,
    ISNULL(m2.me_codigo,'')                      AS codmed2,
    ISNULL(RTRIM(m2.me_nombres),'')              AS medico2,
    ISNULL(d.em_codigo,'')                       AS coddes,
    e.ce_tipocl                                  AS tipopac,
    ISNULL(e.ce_cuenta,'')                       AS ctaemer,
    ISNULL(e.ce_codben,'')                       AS codben,
    h.hc_condicion                               AS codcon,
    h.hc_titular                                 AS titular,
    ISNULL(h.hc_numdoc,'')                       AS documento,
    e.ce_usuario                                 AS usuario,
    ISNULL(co.ct_descripcion,'')                 AS contratante,
    ISNULL(p.pr_direccion,'')                    AS direccion,
    ISNULL(ase.ae_desc,'')                       AS aseguradora,
    e.ce_dni                                     AS dni,
    e.ce_tef                                     AS tef,
    e.ce_lunac                                   AS lunac,
    e.ce_estadoci                                AS estado,
    e.ce_fecnac                                  AS fecnac,
    e.ce_edad                                    AS edad,
    e.ce_hc                                      AS hcc
FROM  citas_emergencia e
JOIN  historias      h  ON e.ce_numhis      = h.hc_numhis
JOIN  consultorios   c  ON e.ce_consultorio = c.co_codigo
LEFT  JOIN cie10     x  ON e.ce_coddiag     = x.codigo
LEFT  JOIN cie10     y  ON e.ce_coddia2     = y.codigo
LEFT  JOIN destinos_emergencia d ON e.ce_coddes = d.em_codigo
JOIN  medicos        m  ON e.ce_codmed      = m.me_codigo
JOIN  prestaciones   p  ON e.ce_cuenta      = p.pr_cuenta AND p.pr_item = 1 AND p.pr_codcli <> 'PU'
LEFT  JOIN tipo_asegurado t ON p.pr_tipocl   = t.ta_codi
LEFT  JOIN contratante  co ON t.ta_contratante = co.ct_codigo
LEFT  JOIN tarifa       ta ON t.ta_tarifa    = ta.ta_codi
LEFT  JOIN aseguradora  ase ON ta.ta_case    = ase.ae_codi
LEFT  JOIN medicos      m2 ON e.ce_codmed2   = m2.me_codigo
WHERE e.ce_fecha=? AND e.ce_estado NOT IN ('2') ORDER BY e.ce_orden, e.ce_hora";
$params = [$dateDMY];

$stmt = sqlsrv_query($conn, $sql, $params);
$records = [];
if ($stmt) {
  while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) $records[] = $row;
}

// ==== (3) Totales para la leyenda ====
$totAtendidos = 0;
$totIngresados = 0;
foreach ($records as $r) {
  if (in_array((int)$r['atendido'], [1,3], true)) $totAtendidos++; else $totIngresados++;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.5/css/jquery.dataTables.min.css" rel="stylesheet"/>

  <title>Registro de Pacientes de Emergencia - <?= h($dateDMY) ?></title>
  <style>
    body { font-family: Arial, sans-serif; background:#f5f5f5; margin:20px; color:#333; }
    .container { max-width:1200px; margin:0 auto; background:#fff; padding:20px; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,.1); }
    .header { display:flex; align-items:center; justify-content:center; gap:10px; margin-bottom:12px; }
    .logo { width:50px; height:auto; }
    h1 { margin:0; color:#0288d1; font-size:22px; }
    .subinfo { display:flex; gap:24px; align-items:center; justify-content:center; margin-bottom:6px; font-weight:bold; }
    .filters { display:flex; align-items:center; gap:10px; margin-bottom:14px; }
    .filters label { font-weight:bold; }
    .filters select { padding:4px 8px; border:1px solid #bbb; border-radius:4px; }
    .quick-actions { display:flex; gap:8px; margin-left:auto; }
    .quick-actions button { padding:6px 10px; border:none; border-radius:4px; background:#0288d1; color:#fff; cursor:pointer; }
    .quick-actions button:hover { background:#0277bd; }
    .day-grid { display:flex; flex-wrap:wrap; gap:6px; margin:8px 0 16px; }
    .day-btn { width:40px; height:40px; line-height:40px; text-align:center; border:1px solid #ccc; border-radius:4px; text-decoration:none; color:#333; background:#fafafa; }
    .day-btn:hover { background:#e1f5fe; }
    .day-btn.active { background:#0288d1; color:#fff; border-color:#0277bd; }
    table { width:100%; border-collapse:collapse; }
    th, td { padding:8px; border:1px solid #ddd; text-align:left; }
    th { background:#0288d1; color:#fff; position:sticky; top:0; }
    tbody tr:hover { filter:brightness(0.98); }
    /* Colores por estado: iguales a VFP */
    /* Fuerza el color por CELDA, para que no lo sobrescriba .table-striped */
    #tablaEmergencias tbody tr.row-ingresado > td { background-color:#d2f2ff !important; } /* Ingresado */
    #tablaEmergencias tbody tr.row-atendido  > td { background-color:#ffffd2 !important; } /* Atendido */

    /* Hover suave manteniendo el color */
    #tablaEmergencias tbody tr.row-ingresado:hover > td,
    #tablaEmergencias tbody tr.row-atendido:hover  > td { filter:brightness(0.98); }
    .legend { margin-top:10px; display:flex; gap:18px; align-items:center; }
    .legend span { display:inline-block; width:16px; height:16px; border:1px solid #666; vertical-align:middle; margin-right:6px; }
    .legend .ingresado { background:#d2f2ff; }
    .legend .atendido  { background:#ffffd2; }
    .legend .tot { font-weight:bold; }
    .note { font-size:12px; color:#555; margin-top:6px; }
  </style>
</head>
<body>
<div class="container">
  <div class="header">
    <img src="../assets/img/logo.jpg" alt="Logo" class="logo">
    <h1>REGISTRO DE PACIENTES DE EMERGENCIA</h1>
  </div>

  <div class="subinfo">
    <div>DÍA SELECCIONADO ES: <span><?= h($dateDMY) ?></span></div>
    <div>DÍA ACTUAL ES: <span><?= date('d/m/Y') ?></span></div>
  </div>

  <form method="get" action="">
    <div class="filters">
      <label>AÑO:</label>
      <select name="year" onchange="this.form.submit()">
        <?php for ($y = $nowYear - 1; $y <= $nowYear + 1; $y++): ?>
          <option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= $y ?></option>
        <?php endfor; ?>
      </select>

      <label>MES:</label>
      <select name="month" onchange="this.form.submit()">
        <?php
          $months = [1=>'Enero',2=>'Febrero',3=>'Marzo',4=>'Abril',5=>'Mayo',6=>'Junio',7=>'Julio',8=>'Agosto',9=>'Septiembre',10=>'Octubre',11=>'Noviembre',12=>'Diciembre'];
          foreach ($months as $m => $n):
        ?>
          <option value="<?= $m ?>" <?= $m === $month ? 'selected' : '' ?>><?= $n ?></option>
        <?php endforeach; ?>
      </select>

      <input type="hidden" name="day" value="<?= $day ?>">

      <div class="quick-actions">
        <button type="button" class="btn btn-primary btn-sm" onclick="location.href='agregar_emergencia.php?date=<?= $dateYMD ?>'">Agregar</button>
        <button type="button" class="btn btn-secondary btn-sm" onclick="location.href='../admision/menu.php'">Volver</button>


      </div>
    </div>

    <div class="day-grid">
      <?php for ($d = 1; $d <= $daysInMonth; $d++): ?>
        <a href="?year=<?= $year ?>&month=<?= $month ?>&day=<?= $d ?>" class="day-btn <?= $d === $day ? 'active' : '' ?>"><?= $d ?></a>
      <?php endfor; ?>
    </div>

    <table id="tablaEmergencias" >
      <thead>
        <tr>
          <th>Orden</th>
          <th>Hora</th>
          <th>Paciente</th>
          <th>N° H.C.</th>
          <th>Sexo</th>
          <th>Tópico</th>
          <th>Nro. Cta./Obs.</th>
        </tr>
      </thead>

      <tbody>
      <?php if ($records): ?>
        <?php foreach ($records as $r):
          $cls = (intval($r['atendido']) === 1 || intval($r['atendido']) === 3) ? 'row-atendido' : 'row-ingresado';
          $tt  = trim(
                  (isset($r['diag'])  ? $r['diag']  : '') .
                  (isset($r['diag2']) && $r['diag2'] !== '' ? ' | '.$r['diag2'] : '') .
                  (isset($r['medico']) && $r['medico'] !== '' ? '  —  Médico: '.$r['medico'] : '')
                );
        ?>
          <tr class="<?= $cls ?>" data-id="<?= (int)$r['idec'] ?>" title="<?= h($tt) ?>" ondblclick="editar(this)">
            <td><?= (int)$r['orden'] ?></td>
            <td><?= fmtHora($r['hora']) ?></td>
            <td><?= h($r['paciente']) ?></td>
            <td><?= h($r['numhc']) ?></td>
            <td><?= h($r['sexo']) ?></td>
            <td><?= h($r['topico']) ?></td>
            <td><?= h($r['observaciones']) ?></td>
          </tr>
        <?php endforeach; ?>
      <?php endif; ?>
      </tbody>

    </table>
    <div class="legend">
      <div><span class="atendido"></span> Atendidos</div>
      <div><span class="ingresado"></span> Ingresados</div>
      <div class="tot">Atendidos: <?= $totAtendidos ?></div>
      <div class="tot">Ingresados: <?= $totIngresados ?></div>
      <div class="tot">Total: <?= $totAtendidos + $totIngresados ?></div>
    </div>
    <div class="note">Doble clic en una fila para editarla.</div>
  </form>
</div>

<script>
function editar(tr){
  var id = tr && tr.dataset ? tr.dataset.id : '';
  if(!id) return;
  location.href = 'agregar_emergencia.php?edit=' + encodeURIComponent(id);
}
</script>

<!-- jQuery (requerido por DataTables) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<!-- Bootstrap bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<!-- DataTables (JS) -->
<script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>

<script>
$(function(){
  $('#tablaEmergencias').DataTable({
    paging: false,
    searching: true,
    info: true,
    order: [[0, 'asc']],
    stateSave: true,
    language: {
      url: 'https://cdn.datatables.net/plug-ins/1.13.5/i18n/es-ES.json',
      emptyTable: 'No hay registros para esta fecha.'
    }
  });
});
</script>

</body>
</html>
