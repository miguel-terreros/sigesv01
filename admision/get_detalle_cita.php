<?php
header('Content-Type: application/json');
include "../conexion.php";

$cuenta = $_GET['cuenta'] ?? '';
if (!$cuenta) {
  echo json_encode(['success' => false, 'message' => 'Cuenta no proporcionada']);
  exit;
}
// Obtener datos de la cabecera (Citas)
$sqlCabecera = "
  SELECT 
    ci_laten,
    ci_caren,
    ci_control,
    ci_ch,
    ci_cp
  FROM Citas
  WHERE ci_cuenta = ?
";

$stmtCab = sqlsrv_query($conn, $sqlCabecera, [ $cuenta ]);
$extras = [
  'ci_laten'   => 0,
  'ci_caren'   => 0,
  'ci_control' => 0,
  'ci_ch'      => 0,
  'ci_cp'      => 0
];

if ($stmtCab && ($rowCab = sqlsrv_fetch_array($stmtCab, SQLSRV_FETCH_ASSOC))) {
  $extras = array_map('intval', $rowCab);
}

// Obtener servicios desde detacita

$sql = "
 SELECT 
    d.dc_codtar       AS codigo,
    d.dc_tarifario    AS tarifario,
    t.tf_descripcion  AS descripcion,
    ISNULL(d.dc_precio, 0)      AS precio,
    ISNULL(d.dc_deducible, 0)   AS copfijo,
    ISNULL(d.dc_coaseg, 0)      AS copvar,
    ISNULL(d.dc_dscto, 0)       AS dscto,
    ISNULL(d.dc_cantidad, 1)    AS cantidad,
    ISNULL(d.dc_monto, 0)       AS monto,
    ISNULL(d.dc_codmed, '')     AS medico,
    ISNULL(m.me_nombres, '')    AS nombreMedico,
    ISNULL(d.dc_useractu, '')   AS usuario
  FROM detacita d
  LEFT JOIN tarifario_base t 
    ON d.dc_codtar = t.tf_codigo AND t.tf_codigo_tarifa = d.dc_tarifario
  LEFT JOIN medicos m 
    ON d.dc_codmed = m.me_codigo
  WHERE d.dc_cuenta = ?
";

$stmt = sqlsrv_query($conn, $sql, [ $cuenta ]);
if (!$stmt) {
  echo json_encode(['success' => false, 'message' => 'Error en consulta']);
  exit;
}

$servicios = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
 $servicios[] = [
  'codigo'      => $row['codigo'],
  'descripcion' => $row['descripcion'] ?? '',
  'tarifario'   => $row['tarifario'],
  'precio'      => (float) $row['precio'],
  'copvar'      => (float) $row['copvar'],
  'copfijo'     => (float) $row['copfijo'],
  'dscto'       => (float) $row['dscto'],
  'cantidad'    => (int)   $row['cantidad'],
  'monto'       => (float) $row['monto'],
  'medico'      => $row['medico'],
  'nombreMedico' => $row['nombreMedico'],
  'usuario'     => $row['usuario']
];
}

echo json_encode(['success' => true, 'servicios' => $servicios, 'extras'    => $extras]);
