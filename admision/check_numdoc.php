<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    http_response_code(403);
    exit;
}

include "../conexion.php";
header('Content-Type: application/json; charset=utf-8');

// Recogemos el documento a verificar
$q = trim($_GET['q'] ?? '');
if ($q === '') {
    echo json_encode(['exists' => false]);
    exit;
}

// Consulta rápida
$sql = "SELECT COUNT(*) AS cnt FROM Historias WHERE hc_numdoc = ?";
$params = [$q];

$stmt = sqlsrv_prepare($conn, $sql, $params);
sqlsrv_execute($stmt);
$row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

// devolvemos JSON
echo json_encode([
    'exists' => ((int)$row['cnt'] > 0)
]);
