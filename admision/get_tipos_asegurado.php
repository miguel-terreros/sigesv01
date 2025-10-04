<?php
// get_tipos_asegurado.php
header('Content-Type: application/json; charset=utf-8');
include "../conexion.php";

$sql = "
  SELECT
    ta.ta_codi          AS ta_codi,
    ta.ta_desc          AS ta_desc,
    a.ae_codi           AS ae_codi,       -- CÓDIGO real de la aseguradora
    a.ae_desc           AS iafas,         -- TEXTO de la aseguradora
    c.ct_codigo         AS ct_codigo,     -- CÓDIGO real del contratante
    c.ct_descripcion    AS contratante    -- TEXTO del contratante
  FROM tipo_asegurado ta
  INNER JOIN aseguradora a 
    ON ta.ta_tarifa = a.ae_codi
  INNER JOIN contratante c 
    ON ta.ta_contratante = c.ct_codigo
  ORDER BY ta.ta_desc
";

$stmt = sqlsrv_query($conn, $sql);
if ($stmt === false) {
    echo json_encode([ 'error' => sqlsrv_errors() ]);
    exit;
}

$result = [];
while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $result[] = $row;
}
echo json_encode($result);
