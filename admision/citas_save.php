<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

// ================= LOG DE ERRORES =================
ini_set('display_errors', 0);
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . "/php_error.log");

// =============== VALIDACIÓN DE SESIÓN =============
if (empty($_SESSION['usuario'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// ============== CONEXIÓN Y FUNCIONES ==============
include "../conexion.php";

// Log de POST para depurar
file_put_contents(__DIR__ . "/request_log.txt", print_r($_POST, true));

function exec_query($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);
    if (!$stmt) {
        $error = print_r(sqlsrv_errors(), true);
        file_put_contents(__DIR__ . "/debug_sql_error.txt",
            "SQL:\n$sql\nPARAMS:\n" . print_r($params, true) . "\nERROR:\n$error\n\n", FILE_APPEND);
        throw new Exception("Error al ejecutar consulta");
    }
    return $stmt;
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        throw new Exception("Método no permitido");
    }

    $usuarioSis = $_SESSION['usuario'];
    $terminal   = gethostname();
    $userterm   = trim(exec('whoami'));

    $cuentaGenerada = $_POST['ci_cuenta'] ?? '';
    $ci_cuenta = trim($cuentaGenerada);

    if (($ci_cuenta === '' || strtolower($ci_cuenta) === 'null') && isset($_POST['codigo'])) {
        $stmtCuenta = sqlsrv_query($conn, "SELECT RIGHT('0000000000'+CAST(ISNULL(MAX(CAST(dc_cuenta AS BIGINT)),0)+1 AS VARCHAR),10) AS nuevaCuenta FROM detacita");
        $rowCuenta  = sqlsrv_fetch_array($stmtCuenta, SQLSRV_FETCH_ASSOC);
        $ci_cuenta  = $rowCuenta['nuevaCuenta'] ?? '';
        $cuentaGenerada = $ci_cuenta;
    }

    $servicios = [];
    if (isset($_POST['codigo']) && is_array($_POST['codigo'])) {
        $total = count($_POST['codigo']);
        for ($i = 0; $i < $total; $i++) {
            $servicios[] = [
                'codtar'        => $_POST['codigo'][$i] ?? '',
                'descripcion'   => $_POST['descripcion'][$i] ?? '',
                'precio'        => $_POST['precio'][$i] ?? 0,
                'dscto'         => $_POST['dscto'][$i] ?? 0,
                'cant'          => $_POST['cantidad'][$i] ?? 1,
                'monto'         => $_POST['monto'][$i] ?? 0,
                'medico_codigo' => $_POST['medico_codigo'][$i] ?? '',
                'usuario'       => $_POST['usuario'][$i] ?? '',
                'tarifario'     => $_POST['tarifa_codigo'][$i] ?? '',
                'fecha'         => $_POST['ci_fechacita'] ?? '',
                'orden'         => $_POST['ci_orden'] ?? '',
                'cuenta'        => $ci_cuenta,
                'numhis'        => $_POST['ci_numhis'] ?? '',
                'copvar'        => $_POST['copvar'][$i] ?? 0,
                'copfijo'       => $_POST['copfijo'][$i] ?? 0,
                'programacion'  => $_POST['ci_programacion'] ?? '',
            ];
        }
    }

    $tieneServicios = count($servicios) > 0;
    $tieneCabecera  = isset($_POST['ci_numhis'], $_POST['ci_fechacita'], $_POST['ci_orden']);

    if (!$tieneCabecera && !$tieneServicios) {
        throw new Exception("No se recibió información para guardar.");
    }

    $numhist = $fecha = $orden = $programacion = null;

    if ($tieneCabecera) {
        $ci_cuenta        = ($ci_cuenta === 'null') ? '' : $ci_cuenta;
        $numhist          = trim($_POST['ci_numhis']);
        $fechaTexto       = trim($_POST['ci_fechacita']);
        $orden            = trim($_POST['ci_orden']);
        $ci_horatencion   = trim($_POST['ci_horatencion'] ?? null);
        $servicio         = trim($_POST['ci_servicio'] ?? '');
        $programacion     = trim($_POST['ci_programacion'] ?? '');
        $turno            = trim($_POST['ci_turno'] ?? '');
        $medico           = trim($_POST['ci_medico'] ?? '');
        $consultorio      = trim($_POST['ci_consultorio'] ?? '');
        $edad             = intval($_POST['ci_edad'] ?? 0);
        $tipopac          = trim($_POST['ci_tipopac'] ?? '');
        $motivo           = trim($_POST['ci_observa'] ?? '');
        $obs1             = trim($_POST['ci_observa1'] ?? '');
        $obs              = trim($_POST['ci_observaciones'] ?? '');
        $origen           = $_POST['origen'] ?? '';

        $sql_fecha = DateTime::createFromFormat('Y-m-d H:i:s', $fechaTexto . ' 00:00:00');
        $sql_fecha_str = $sql_fecha->format('Y-m-d');
        $sql_hora = $ci_horatencion ? DateTime::createFromFormat('H:i', $ci_horatencion)->format('H:i') : null;

        // 🔍 Buscar cita existente, incluso si está anulada
        $verif = exec_query($conn, "SELECT ci_idcita, ci_cuenta, ci_estado FROM Citas
        WHERE ci_numhist = ? AND CONVERT(DATE, ci_fechacita) = ?
            AND ci_orden = ? AND ci_programacion = ?",
        [$numhist, $sql_fecha_str, (int)$orden, $programacion]
        );

        if ($row = sqlsrv_fetch_array($verif, SQLSRV_FETCH_ASSOC)) {
            if ($row['ci_estado'] === 'E') {
                // 🔄 Reactivar cita anulada
                exec_query($conn, "UPDATE Citas
                SET ci_cuenta = ?, ci_estado = 'A', ci_indicatencion = 'P',
                    ci_fechacita = ?, ci_servicio = ?, ci_turno = ?, ci_medico = ?,
                    ci_consultorio = ?, ci_horatencion = ?, ci_observaciones = ?,
                    ci_edad = ?, ci_tipopac = ?, ci_observa = ?, ci_observa1 = ?,
                    ci_terminal = ?, ci_userterm = ?, ci_usersisa = ?
                WHERE ci_idcita = ?",
                [
                    $ci_cuenta, $sql_fecha, $servicio, $turno, $medico,
                    $consultorio, $sql_hora, $obs, $edad, $tipopac, $motivo, $obs1,
                    $terminal, $userterm, $usuarioSis, $row['ci_idcita']
                ]
                );
                file_put_contents(__DIR__ . "/debug_reactivada.txt", "REACTIVADA: " . $row['ci_idcita'] . "\n", FILE_APPEND);

            } elseif (empty($row['ci_cuenta'])) {
                // 🔁 Actualizar solo cuenta si ya existe pero sin cuenta
                exec_query($conn, "UPDATE Citas SET ci_cuenta = ? WHERE ci_idcita = ?", [
                    $ci_cuenta, $row['ci_idcita']
                ]);
                file_put_contents(__DIR__ . "/debug_actualiza_cita.txt", "CI_IDCITA ACTUALIZADA: " . $row['ci_idcita'] . "\n", FILE_APPEND);
            }
        } else {
            // ➕ Insertar nueva cita
            $sqlInsert = "INSERT INTO Citas (
                ci_cuenta, ci_numhist, ci_fechacita, ci_servicio, ci_programacion,
                ci_turno, ci_medico, ci_consultorio, ci_orden, ci_horatencion, ci_observaciones, 
                ci_indicatencion, ci_edad, ci_tipopac, ci_observa, ci_observa1, ci_actividad,
                ci_estado, ci_atend, ci_terminal, ci_userterm, ci_usersisa,
                ci_tipomov, ci_tarifaExamen, ci_laten, ci_caren, ci_control, ci_ch, ci_cp,
                ci_fecpro
            ) VALUES (?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, ?,
                    ?, ?, ?, ?, ?, 
                    ?, ?, ?, ?, ?, ?, ?,
                    GETDATE())";

            $paramsInsert = [
                $ci_cuenta, $numhist, $sql_fecha, $servicio, $programacion,
                $turno, $medico, $consultorio, (int)$orden, $sql_hora, $obs,
                'P', $edad, $tipopac, $motivo, $obs1, '050',
                'R', 0, $terminal, $userterm, $usuarioSis,
                '111', 'CA', 0, 0, 0, 0, 0
            ];
            exec_query($conn, $sqlInsert, $paramsInsert);
        }
    }

   // actualizar
    if (!$numhist && isset($servicios[0]['numhis'])) $numhist = $servicios[0]['numhis'];
    if (!$fecha && isset($servicios[0]['fecha'])) $fecha = $servicios[0]['fecha'];
    if (!$orden && isset($servicios[0]['orden'])) $orden = $servicios[0]['orden'];
    if (!$programacion && isset($servicios[0]['programacion'])) $programacion = $servicios[0]['programacion'];

    if ($cuentaGenerada && $numhist && $fecha && $orden && $programacion) {
        $fechaSql = DateTime::createFromFormat('Y-m-d H:i:s', $fecha . ' 00:00:00');
        $fechaSql_str = $fechaSql->format('Y-m-d');

        // Capturar flags enviados desde el formulario
        $ci_laten   = isset($_POST['ci_laten'])   ? 1 : 0;
        $ci_caren   = isset($_POST['ci_caren'])   ? 1 : 0;
        $ci_control = isset($_POST['ci_control']) ? 1 : 0;
        $ci_ch      = isset($_POST['ci_ch'])      ? 1 : 0;
        $ci_cp      = isset($_POST['ci_cp'])      ? 1 : 0;

        $paramsUpd = [
        $cuentaGenerada,'', 'A', '2', 1, $ci_laten, $ci_caren, $ci_control, $ci_ch, $ci_cp, $numhist, $fechaSql_str, (int)$orden, $programacion];

        $sqlUpd = "UPDATE Citas SET ci_cuenta = ?, ci_indicatencion = ?, ci_estado = ?, ci_facturada = ?, ci_atend = ?, ci_laten = ?, ci_caren = ?, ci_control = ?, ci_ch = ?, ci_cp = ?
        WHERE ci_numhist = ? AND CONVERT(DATE, ci_fechacita) = ? AND ci_orden = ? AND ci_programacion = ?";

        exec_query($conn, $sqlUpd, $paramsUpd);
        file_put_contents(__DIR__ . "/debug_actualiza_cita.txt", "UPDATE OK:\n" . print_r($paramsUpd, true), FILE_APPEND);
    }

    if ($tieneServicios) {
        foreach ($servicios as $serv) {
            $fecha = DateTime::createFromFormat('Y-m-d H:i:s', trim($serv['fecha']) . ' 00:00:00');
            $cuenta    = $serv['cuenta'];
            $orden     = $serv['orden'];
            $codigo    = $serv['codtar'];
            $tarifa    = $serv['tarifario'];
            $precio    = floatval($serv['precio']);
            $monto     = floatval($serv['monto']);
            $copagov    = floatval($serv['copvar']);
            $copagof    = floatval($serv['copfijo']);
            $dscto     = floatval($serv['dscto']);
            $cant      = floatval($serv['cant']);
            $medico    = $serv['medico_codigo'];
            $dc_codben = '0001';
            $nrocom    = '';

            $check = exec_query($conn, "SELECT 1 FROM detacita WHERE dc_cuenta = ? AND dc_codtar = ? AND dc_orden = ?", [
                $cuenta, $codigo, $orden
            ]);

           if (!sqlsrv_fetch_array($check, SQLSRV_FETCH_ASSOC)) {
                // ➕ INSERTAR si no existe
                $sqlDet = "INSERT INTO detacita (
                    dc_fecha, dc_orden, dc_cuenta, dc_codtar, dc_coaseg,
                    dc_deducible, dc_monto, dc_tarifario, dc_dscto,
                    dc_estado, dc_cantidad, dc_precio, dc_codmed,
                    dc_codben, dc_useractu, dc_nrocom
                ) VALUES (?, ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?, ?,
                        ?, ?, ?)";
                $paramsDet = [
                    $fecha, $orden, $cuenta, $codigo, $copagov,
                    $copagof, $monto, $tarifa, $dscto,
                    'P', $cant, $precio, $medico,
                    $dc_codben, $usuarioSis, $nrocom
                ];
                exec_query($conn, $sqlDet, $paramsDet);
            } else {
                // 🔄 ACTUALIZAR si ya existe
                $sqlUpd = "UPDATE detacita SET 
                    dc_coaseg = ?, dc_deducible = ?, dc_monto = ?, dc_tarifario = ?, dc_dscto = ?,
                    dc_estado = ?, dc_cantidad = ?, dc_precio = ?, dc_codmed = ?,
                    dc_codben = ?, dc_useractu = ?, dc_nrocom = ?
                WHERE dc_cuenta = ? AND dc_codtar = ? AND dc_orden = ?";
                $paramsUpd = [
                    $copagov, $copagof, $monto, $tarifa, $dscto,
                    'P', $cant, $precio, $medico,
                    $dc_codben, $usuarioSis, $nrocom,
                    $cuenta, $codigo, $orden
                ];
                exec_query($conn, $sqlUpd, $paramsUpd);
            }
        }
    }

    echo json_encode([
        'success' => true,
        'message' => ($tieneCabecera && $tieneServicios)
            ? 'Cita y servicios guardados correctamente'
            : ($tieneCabecera ? 'Cita guardada correctamente' : 'Servicios guardados correctamente'),
        'cuenta' => $cuentaGenerada
    ]);

} catch (Exception $ex) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $ex->getMessage()]);
    exit;
}
