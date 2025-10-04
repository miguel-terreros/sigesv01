<?php
$serverName = "MIGUELPC";
$connectionInfo = [
  // "Database" => "DBMEDICAZARATE",
    "Database" => "DBMEDICAWEB",
    "UID" => "SA",
    "PWD" => "261988",
    "CharacterSet" => "UTF-8"
];

$conn = sqlsrv_connect($serverName, $connectionInfo);

if (!$conn) {
    die(print_r(sqlsrv_errors(), true));
}
?>