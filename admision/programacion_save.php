<?php
error_reporting(0);
ini_set('display_errors', 0);
session_start();
header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

include "../conexion.php";

function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) {
        throw new Exception(print_r(sqlsrv_errors(), true));
    }
    return $st;
}

try {
    // 1) Recojo datos del POST
    $numero      = $_POST['pr_numero']       ?? '';
    $fecha_input = $_POST['pr_fecha']        ?? '';
    $tipo        = $_POST['pr_tipo']         ?? '';
    $servicio    = $_POST['pr_servicio']     ?? '';
    $medico      = $_POST['pr_medico']       ?? '';
    $consultorio = $_POST['pr_consultorio']  ?? '';
    $turno       = $_POST['pr_turno']        ?? '';
    $cupos       = $_POST['pr_cupos']        ?? '';
    $estado      = $_POST['pr_estado']       ?? '';
    $usuario     = $_SESSION['usuario'];

    // 1b) Detectar y parsear fecha ISO (YYYY-MM-DD) o española (DD/MM/YYYY)
    if (empty($fecha_input)) {
        throw new Exception('Falta "Fecha"');
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha_input)) {
        $dt = DateTime::createFromFormat('Y-m-d', $fecha_input);
    } elseif (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $fecha_input)) {
        $dt = DateTime::createFromFormat('d/m/Y', $fecha_input);
    } else {
        throw new Exception('Formato de fecha desconocido: ' . htmlspecialchars($fecha_input));
    }
    if (!$dt) {
        throw new Exception('Fecha inválida: ' . htmlspecialchars($fecha_input));
    }
    // Convertimos a DD/MM/YYYY para guardar
    $fecha = $dt->format('d/m/Y');

    // 2) Campos obligatorios
    $required = [
        'Número'      => $numero,
        'Fecha'       => $fecha,
        'Tipo'        => $tipo,
        'Servicio'    => $servicio,
        'Médico'      => $medico,
        'Consultorio' => $consultorio,
        'Turno'       => $turno,
        'Cupos'       => $cupos,
        'Estado'      => $estado
    ];
    foreach ($required as $lbl => $val) {
        if (trim($val) === '') {
            throw new Exception("Falta \"$lbl\"");
        }
    }

    // 3) Compruebo si existe para UPDATE
    $isUpdate  = false;
    $rsExist   = exec_query($conn, "SELECT COUNT(*) AS cnt FROM PROGRAMACION WHERE pr_numero = ?", [$numero]);
    $rowExist  = sqlsrv_fetch_array($rsExist, SQLSRV_FETCH_ASSOC);
    if ($rowExist['cnt'] > 0) {
        $isUpdate = true;
    }

    // 4) Obtengo intervalo del médico
    $r2      = exec_query($conn, "SELECT me_intervalo FROM Medicos WHERE me_codigo = ?", [$medico]);
    $row2    = sqlsrv_fetch_array($r2, SQLSRV_FETCH_ASSOC);
    $minutos = intval($row2['me_intervalo']);
    if ($minutos <= 0) {
        throw new Exception('El médico no tiene intervalo de atención configurado.');
    }

    if ($isUpdate) {
        // 5a) UPDATE
        $sql = "
            UPDATE PROGRAMACION SET
                pr_fecha       = ?,  -- guardamos DD/MM/YYYY
                pr_tipo        = ?,
                pr_servicio    = ?,
                pr_medico      = ?,
                pr_consultorio = ?,
                pr_turno       = ?,
                pr_cupos       = ?,
                pr_minutos     = ?,
                pr_estado      = ?,
                pr_usuario     = ?,
                pr_fechareg    = GETDATE()
            WHERE pr_numero = ?
        ";
        $params = [
            $fecha, $tipo, $servicio, $medico,
            $consultorio, $turno, (int)$cupos,
            $minutos, $estado, $usuario, $numero
        ];
        exec_query($conn, $sql, $params);

        echo json_encode([
            'success' => true,
            'message' => "Programación $numero actualizada correctamente"
        ]);

    } else {
        // 5b) INSERT
        $rsNext   = exec_query($conn, "SELECT ISNULL(MAX(CAST(pr_numero AS INT)),0)+1 AS nextnum FROM PROGRAMACION");
        $rowNext  = sqlsrv_fetch_array($rsNext, SQLSRV_FETCH_ASSOC);
        $newNum   = (int)$rowNext['nextnum'];
        $padded   = str_pad($newNum, 8, '0', STR_PAD_LEFT);

        $sql = "
          INSERT INTO PROGRAMACION (
            pr_numero, pr_fecha, pr_tipo, pr_servicio,
            pr_medico, pr_consultorio, pr_turno,
            pr_cupos, pr_minutos, pr_estado,
            pr_usuario, pr_fechareg
          ) VALUES (?,?,?,?,?,?,?,?,?,?,?,GETDATE())
        ";
        $params = [
            $padded, $fecha, $tipo, $servicio,
            $medico, $consultorio, $turno,
            (int)$cupos, $minutos, $estado,
            $usuario
        ];
        exec_query($conn, $sql, $params);

        echo json_encode([
            'success' => true,
            'message' => "Programación $padded creada correctamente"
        ]);
    }

    exit;

} catch (Exception $ex) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => $ex->getMessage()
    ]);
    exit;



} catch (Exception $ex) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $ex->getMessage()]);
    exit;
}
