<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();

if (empty($_SESSION['usuario'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['nextNum' => null, 'programaciones' => []]);
    exit;
}

include "../conexion.php";
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) {
        http_response_code(500);
        die(json_encode(['error' => print_r(sqlsrv_errors(), true)]));
    }
    return $st;
}

// recojo la fecha (yyyy-mm-dd)
$fecha = isset($_GET['fecha']) ? trim($_GET['fecha']) : '';
if (!$fecha) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['nextNum' => null, 'programaciones' => []]);
    exit;
}

// 1) Datos de programaciones, incluyendo campos clave
$sqlProg = "
  SELECT
    p.pr_numero,
    p.pr_tipo,
    p.pr_servicio,
    p.pr_medico,
    p.pr_consultorio,
    p.pr_turno,
    CONVERT(VARCHAR(10), p.pr_fecha, 103)       AS pr_fecha,
    e.es_descripcion      AS especialidad,
    m.me_nombres          AS medico,
    c.co_descripcion      AS consultorio,
    t.tu_descripcion      AS turno,
    p.pr_cupos            AS cupos,
    p.pr_estado           AS estado
  FROM Programacion p
  INNER JOIN Especialidades e ON p.pr_servicio    = e.es_codigo
  INNER JOIN Medicos       m ON p.pr_medico       = m.me_codigo
  INNER JOIN Consultorios  c ON p.pr_consultorio  = c.co_codigo
  INNER JOIN Turnos        t ON p.pr_turno        = t.tu_codigo
  WHERE CAST(p.pr_fecha AS DATE) = CAST(? AS DATE)
  ORDER BY p.pr_turno
";
$rsProg = exec_query($conn, $sqlProg, [$fecha]);

$programaciones = [];
while ($row = sqlsrv_fetch_array($rsProg, SQLSRV_FETCH_ASSOC)) {
    // Devolvemos pr_numero como string, front-end es readonly
    $programaciones[] = $row;
}

// 2) siguiente número disponible
$sqlNext = "SELECT ISNULL(MAX(CAST(pr_numero AS INT)),0)+1 AS nextNum FROM Programacion";
$rsNext  = exec_query($conn, $sqlNext);
$rowNext = sqlsrv_fetch_array($rsNext, SQLSRV_FETCH_ASSOC);
$nextNum = str_pad((int)$rowNext['nextNum'], 8, '0', STR_PAD_LEFT);

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'nextNum'        => $nextNum,
    'programaciones' => $programaciones
]);
exit;
