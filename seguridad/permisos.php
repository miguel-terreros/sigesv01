<?php
// seguridad/permisos.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// Asignar permiso
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['asignar'])) {
    $usuario = $_POST['usuario'];
    $modulo = $_POST['modulo'];

    $stmt = sqlsrv_query($conn, "SELECT * FROM sg_permisos WHERE pe_usuario = ? AND pe_modulo = ?", [$usuario, $modulo]);
    if (!sqlsrv_fetch_array($stmt)) {
        $sql = "INSERT INTO sg_permisos (pe_usuario, pe_modulo, pe_usuact, pe_fecact) VALUES (?, ?, ?, GETDATE())";
        sqlsrv_query($conn, $sql, [$usuario, $modulo, $_SESSION['usuario']]);
    }
    header("Location: permisos.php?usuario=$usuario");
    exit();
}

// Quitar permiso
if (isset($_GET['quitar'])) {
    $usuario = $_GET['usuario'];
    $modulo = $_GET['quitar'];
    sqlsrv_query($conn, "DELETE FROM sg_permisos WHERE pe_usuario = ? AND pe_modulo = ?", [$usuario, $modulo]);
    header("Location: permisos.php?usuario=$usuario");
    exit();
}

$usuarioSel = $_GET['usuario'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Asignar Permisos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">
    <h3>Mantenimiento de Permisos</h3>
    <a href="menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <form method="get" class="mb-3">
        <label for="usuario">Seleccione un usuario:</label>
        <select name="usuario" id="usuario" onchange="this.form.submit()" class="form-select w-50">
            <option value="">-- Seleccionar --</option>
            <?php
            $usuarios = sqlsrv_query($conn, "SELECT us_codigo, us_descripcion FROM sg_usuarios");
            while ($u = sqlsrv_fetch_array($usuarios, SQLSRV_FETCH_ASSOC)) {
                $selected = $usuarioSel == $u['us_codigo'] ? 'selected' : '';
                echo "<option value='{$u['us_codigo']}' $selected>{$u['us_codigo']} - {$u['us_descripcion']}</option>";
            }
            ?>
        </select>
    </form>

    <?php if ($usuarioSel): ?>
        <form method="post" class="mb-3 d-flex gap-3 align-items-end">
            <input type="hidden" name="usuario" value="<?= $usuarioSel ?>">
            <div>
                <label>Módulo a asignar:</label>
                <select name="modulo" class="form-select">
                    <?php
                    $modulos = sqlsrv_query($conn, "SELECT mo_codigo, mo_descripcion FROM sg_modulos");
                    while ($m = sqlsrv_fetch_array($modulos, SQLSRV_FETCH_ASSOC)) {
                        echo "<option value='{$m['mo_codigo']}'>{$m['mo_codigo']} - {$m['mo_descripcion']}</option>";
                    }
                    ?>
                </select>
            </div>
            <button name="asignar" type="submit" class="btn btn-success">Asignar Acceso</button>
        </form>

        <h5>Módulos Asignados:</h5>
        <table class="table table-bordered">
            <thead>
                <tr><th>Código</th><th>Descripción</th><th>Acción</th></tr>
            </thead>
            <tbody>
                <?php
                $asignados = sqlsrv_query($conn, "
                    SELECT m.mo_codigo, m.mo_descripcion
                    FROM sg_permisos p
                    INNER JOIN sg_modulos m ON p.pe_modulo = m.mo_codigo
                    WHERE p.pe_usuario = ?", [$usuarioSel]);
                while ($row = sqlsrv_fetch_array($asignados, SQLSRV_FETCH_ASSOC)) {
                    echo "<tr>
                        <td>{$row['mo_codigo']}</td>
                        <td>{$row['mo_descripcion']}</td>
                        <td><a href='permisos.php?usuario=$usuarioSel&quitar={$row['mo_codigo']}' class='btn btn-sm btn-danger'>Quitar</a></td>
                    </tr>";
                }
                ?>
            </tbody>
        </table>
    <?php endif; ?>
</body>
</html>
