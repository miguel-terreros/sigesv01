<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

// Definimos exec_query para usarla más abajo
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if ($st === false) {
        die("SQL error:\n" . print_r(sqlsrv_errors(), true));
    }
    return $st;
}

// 1) Sólo POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: filiacion.php");
    exit;
}

// 2) Detectar modo edición
$editing    = false;
$idpaciente = null;
if (isset($_GET['idpaciente']) && is_numeric($_GET['idpaciente'])) {
    $editing    = true;
    $idpaciente = (int) $_GET['idpaciente'];
}

// 3) Recoger y sanear
function get_post($key) {
    return trim($_POST[$key] ?? '');
}
$numhis    = get_post('hc_numhis');
$numdoc    = get_post('hc_numdoc');
$estado    = get_post('hc_estado');
$tipodoc   = get_post('hc_tipodoc');
$nombre    = get_post('hc_nombre');
$apepat    = get_post('hc_apepat');
$apemat    = get_post('hc_apemat');
$estcivil  = get_post('hc_EstCivil');
$condicion = get_post('hc_condicion');
$titular   = get_post('hc_titular');
$sexo      = get_post('hc_sexo');
$fecnac_in = get_post('hc_fecnac');
$nacional  = get_post('hc_Nacionalidad'); if ($nacional==='') $nacional=null;
$ubnac     = get_post('hc_ubnacim');
$domicilio = get_post('hc_direccion');
$ubdom     = get_post('hc_ubdirec');
$celular   = get_post('hc_telefono1');
$telefono  = get_post('hc_telefono2');
$medico    = get_post('hc_medicotrat'); if ($medico==='') $medico=null;
$ocupacion = get_post('hc_Ocupacion');   if ($ocupacion==='') $ocupacion=null;
$estser    = isset($_POST['hc_estser']) ? 'N' : 'R';
$fam_resp  = get_post('hc_famnom');
$parent    = get_post('hc_famparen');  if ($parent==='') $parent=null;
$tel_resp  = get_post('hc_famtel');
$observac  = get_post('hc_famdir');
$email     = get_post('hc_email');
$ubarch    = get_post('hc_ubarch');
$fechaA_in = get_post('hc_fecfiliacion');
$tipohc    = '000';
$usuario   = $_SESSION['usuario'];

// 4) Función para parsear fecha ISO o española y devolver DD/MM/YYYY
function parseFecha($input, $label) {
    if (trim($input) === '') {
        throw new Exception("Falta \"$label\"");
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $input)) {
        $dt = DateTime::createFromFormat('Y-m-d', $input);
    } elseif (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $input)) {
        $dt = DateTime::createFromFormat('d/m/Y', $input);
    } else {
        throw new Exception("Formato de fecha desconocido para \"$label\": $input");
    }
    if (!$dt) {
        throw new Exception("Fecha inválida para \"$label\": $input");
    }
    return $dt->format('d/m/Y');
}

try {
    // 5) Validaciones
    $errors = [];
    $required = [
        'Nro. Historia'=>$numhis,
        'Nro. Ref (DNI)'=>$numdoc,
        'Estado'=>$estado,
        'Tipo Documento'=>$tipodoc,
        'Nombre(s)'=>$nombre,
        'Apellido Paterno'=>$apepat,
        'Apellido Materno'=>$apemat,
        'Estado Civil'=>$estcivil,
        'Sexo'=>$sexo,
        'Fecha Nacimiento'=>$fecnac_in,
        'Fecha Filiación'=>$fechaA_in,
        'Condición'=> $condicion,
        'Titular'=> $titular
    ];
    foreach($required as $lbl=>$v) {
        if ($v === '') {
            $errors[] = $lbl;
        }
    }

    // Parsear fechas
    try {
        $fecnac = parseFecha($fecnac_in, 'Fecha Nacimiento');
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }
    try {
        $fechaA = parseFecha($fechaA_in, 'Fecha Filiación');
    } catch (Exception $e) {
        $errors[] = $e->getMessage();
    }

    if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Correo inválido';
    }

    if ($errors) {
        $msg = 'Corrige:<br>- ' . implode('<br>- ', $errors);
        echo "<html><head><script src='https://cdn.jsdelivr.net/npm/sweetalert2@11'></script></head><body>";
        echo "<script>Swal.fire({icon:'error',title:'Error',html:'$msg'}).then(()=>history.back());</script>";
        echo "</body></html>";
        exit;
    }

    // 6) Parámetros comunes para Historias (usamos $fecnac y $fechaA ya en DD/MM/YYYY)
    $params = [
      $numhis,$numdoc,$estado,
      $tipodoc,$tipohc,
      $nombre,$apepat,$apemat,
      $estcivil,$condicion,$titular,
      $sexo,$fecnac,
      $nacional,$ubnac,
      $domicilio,$ubdom,
      $celular,$telefono,
      $medico,$ocupacion,
      $estser,
      $fam_resp,$parent,$tel_resp,
      $observac,$email,$ubarch,
      $fechaA,$usuario
    ];

    // 7) INSERT vs UPDATE Historias
    if ($editing) {
      $paramsUp = [
        $numdoc,$estado,$tipodoc,$tipohc,
        $nombre,$apepat,$apemat,
        $estcivil,$condicion,$titular,
        $sexo,$fecnac,
        $nacional,$ubnac,
        $domicilio,$ubdom,
        $celular,$telefono,
        $medico,$ocupacion,
        $estser,
        $fam_resp,$parent,$tel_resp,
        $observac,$email,$ubarch,
        $fechaA,$usuario,
        $idpaciente
      ];
      $sql = "UPDATE Historias SET
        hc_numdoc=?,hc_estado=?,hc_tipodoc=?,hc_tipohc=?,hc_nombre=?,hc_apepat=?,hc_apemat=?,
        hc_EstCivil=?,hc_condicion=?,hc_titular=?,hc_sexo=?,hc_fecnac=?,hc_Nacionalidad=?,hc_ubnacim=?,
        hc_direccion=?,hc_ubdirec=?,hc_telefono1=?,hc_telefono2=?,hc_medicotrat=?,hc_Ocupacion=?,
        hc_estser=?,hc_famnom=?,hc_famparen=?,hc_famtel=?,hc_famdir=?,hc_email=?,hc_ubarch=?,hc_fecfiliacion=?,
        hc_usuario=?,hc_fecreg=GETDATE()
      WHERE idpaciente=?";
      $stmt = sqlsrv_prepare($conn, $sql, $paramsUp);
    } else {
      $sql = "
      INSERT INTO Historias (
        hc_numhis, hc_numdoc, hc_estado,
        hc_tipodoc, hc_tipohc,
        hc_nombre, hc_apepat, hc_apemat,
        hc_EstCivil, hc_condicion, hc_titular,
        hc_sexo, hc_fecnac,
        hc_Nacionalidad, hc_ubnacim,
        hc_direccion, hc_ubdirec,
        hc_telefono1, hc_telefono2,
        hc_medicotrat, hc_ocupacion,
        hc_estser,
        hc_famnom, hc_famparen, hc_famtel,
        hc_famdir, hc_email, hc_ubarch,
        hc_fecfiliacion,
        hc_usuario, hc_fecreg
      ) VALUES (
        ?, ?, ?, ?, ?,    -- 5
        ?, ?, ?, ?, ?, ?, -- +6=11
        ?, ?, ?, ?, ?, ?, -- +6=17
        ?, ?, ?, ?, ?, ?, -- +6=23
        ?, ?, ?, ?, ?,    -- +5=28
        ?, ?,             -- +2=30
        GETDATE()         -- hc_fecreg
      )
      ";
      $stmt = sqlsrv_prepare($conn, $sql, $params);
    }

    if (!$stmt || !sqlsrv_execute($stmt)) {
      die("Error guardar historia:" . print_r(sqlsrv_errors(), true));
    }

    // 8) Planes Historia (igual que antes) …
    if ($editing) {
      sqlsrv_query($conn, "DELETE FROM planes_historia WHERE pl_numhist = ?", [$numhis]);
    }
    if (!empty($_POST['planes']) && is_array($_POST['planes'])) {
      $sql2 = "
        INSERT INTO planes_historia (
          pl_numhist, pl_codaseg, pl_desaseg, pl_rucaseg, pl_telaseg,
          pl_codplan, pl_desplan, pl_codcont, pl_descont,
          pl_codparen, pl_desparen, pl_user
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
      ";
      foreach ($_POST['planes'] as $plan) {
        $params2 = [
          $numhis,
          (int)$plan['pl_codaseg'], trim($plan['pl_desaseg']), '', '',
          (int)$plan['pl_codplan'], trim($plan['pl_desplan']),
          (int)$plan['pl_codcont'], trim($plan['pl_descont']),
          (int)$plan['pl_codparen'], trim($plan['pl_desparen']),
          $usuario
        ];
        $st2 = sqlsrv_prepare($conn, $sql2, $params2);
        if (!$st2 || !sqlsrv_execute($st2)) {
          die("Error al guardar plan: " . print_r(sqlsrv_errors(), true));
        }
      }
    }

    // 9) Responder JSON OK
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'success' => true,
      'message' => $editing
                    ? "Historia actualizada correctamente"
                    : "Historia registrada correctamente"
    ]);
    exit;

} catch (Exception $e) {
    http_response_code(400);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
      'success' => false,
      'message' => $e->getMessage()
    ]);
    exit;
}
