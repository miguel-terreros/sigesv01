<?php
session_start();
include "../conexion.php";
$esp = $_GET['es'] ?? '';
if (!$esp) exit('[]');
$rs = sqlsrv_query($conn,
  "SELECT me_codigo, me_nombres, me_intervalo 
     FROM Medicos 
    WHERE me_especialidad = ? AND me_estado='A'
    ORDER BY me_nombres", [$esp]
);
$out = [];
while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC)) $out[]=$r;
header('Content-Type: application/json');
echo json_encode($out);



