<?php
session_start();
include("conexion.php");

// Encriptar al estilo FoxPro
function foxpro_chrtran($input) {
    $chr1 = 'ABCDEFGHIJKLMNÑOPQRSTUVWXYZ1234567890 ';
    $chr2 = 'U0VW1XYZ2NOP3QRST4HIJ5KLM6AB7CDE8FGÑ9 ';
    $output = '';
    for ($i = 0; $i < strlen($input); $i++) {
        $char = strtoupper($input[$i]);
        $pos = mb_strpos($chr1, $char, 0, 'UTF-8');
        $output .= $pos !== false ? mb_substr($chr2, $pos, 1, 'UTF-8') : $char;
    }
    return $output;
}

$usuario = strtoupper(trim($_POST['usuario']));
$clave = foxpro_chrtran(trim($_POST['clave']));
$modulo = $_POST['modulo']; // mo_codigo

// Verificar usuario
$sql = "SELECT * FROM sg_usuarios WHERE us_codigo = ? AND us_clave = ?";
$params = [$usuario, $clave];
$stmt = sqlsrv_query($conn, $sql, $params);
$user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);

if (!$user) {
    echo "<script>alert('❌ Usuario o contraseña incorrectos'); history.back();</script>";
    exit();
}

if ($user['us_estado'] == 1) {
    echo "<script>alert('⚠️ Usuario inactivo'); history.back();</script>";
    exit();
}

// Verificar permisos del usuario al módulo
$sql_perm = "SELECT * FROM sg_permisos WHERE pe_usuario = ? AND pe_modulo = ?";
$stmt_perm = sqlsrv_query($conn, $sql_perm, [$usuario, $modulo]);
$perm = sqlsrv_fetch_array($stmt_perm, SQLSRV_FETCH_ASSOC);

if (!$perm) {
    echo "<script>alert('🚫 No tiene permiso para acceder al módulo seleccionado'); history.back();</script>";
    exit();
}

// Guardar sesión
$_SESSION['usuario'] = $usuario;
$_SESSION['modulo'] = $modulo;

// Registrar log de acceso
$host = gethostname();
$ip = gethostbyname($host);
$fecha_ini = date("Y-m-d H:i:s");

sqlsrv_query($conn, "INSERT INTO sg_log (lg_users, lg_pc, lg_ip, lg_mod, lg_ini) VALUES (?, ?, ?, ?, ?)", [
    $usuario, $host, $ip, $modulo, $fecha_ini
]);

// Redireccionar según el código del módulo
switch ($modulo) {
    case '001': header("Location: admision/menu.php"); break;
    case '002': header("Location: caja/menu.php"); break;
    case '003': header("Location: facturacion/menu.php"); break;
    case '004': header("Location: farmacia/menu.php"); break;
    case '005': header("Location: hospital/menu.php"); break;
    case '007': header("Location: sig/menu.php"); break;
    case '010': header("Location: seguridad/menu.php"); break;
    case '011': header("Location: interfaces/menu.php"); break;
    case '012': header("Location: laboratorio/menu.php"); break;
    case '013': header("Location: imagenologia/menu.php"); break;
    case '014': header("Location: patologia/menu.php"); break;
    default:
        echo "<script>alert('⚠️ Módulo no reconocido.'); history.back();</script>";
}
exit();
?>
