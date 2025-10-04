<?php
// seguridad/usuarios.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}

include("../conexion.php");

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

// Guardar usuario
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $codigo = $_POST['codigo'];
    $nombre = $_POST['nombre'];
    $clave = $_POST['clave'];
    $nivel = $_POST['nivel'];
    $estado = $_POST['estado'];

    $perm = ['us_accfar','us_accfa','us_accimg','us_accfh','us_accfe','us_citas','us_cuentas','us_cpe','us_egreso','us_anucpe'];
    $permisos = [];
    foreach ($perm as $p) $permisos[$p] = isset($_POST[$p]) ? 1 : 0;

    $clave_encriptada = foxpro_chrtran($clave);
    $stmt = sqlsrv_query($conn, "SELECT us_codigo FROM sg_usuarios WHERE us_codigo = ?", [$codigo]);

    if (sqlsrv_fetch_array($stmt)) {
        $sql = "UPDATE sg_usuarios SET us_clave=?, us_descripcion=?, us_nivel=?, us_estado=?, us_fecact=GETDATE(), ";
        $sql .= implode('=?, ', array_keys($permisos)) . '=? WHERE us_codigo=?';
        $params = array_merge([$clave_encriptada, $nombre, $nivel, $estado], array_values($permisos), [$codigo]);
    } else {
        $sql = "INSERT INTO sg_usuarios (us_codigo, us_clave, us_descripcion, us_nivel, us_estado, " .
               implode(', ', array_keys($permisos)) . ") VALUES (?, ?, ?, ?, ?, " .
               rtrim(str_repeat('?, ', count($permisos)), ', ') . ")";
        $params = array_merge([$codigo, $clave_encriptada, $nombre, $nivel, $estado], array_values($permisos));
    }

    sqlsrv_query($conn, $sql, $params);
    echo "<script>Swal.fire('Guardado', 'Usuario guardado correctamente', 'success').then(() => window.location='usuarios.php');</script>";
}

// Eliminar usuario
if (isset($_GET['eliminar'])) {
    $codigo = $_GET['eliminar'];
    sqlsrv_query($conn, "DELETE FROM sg_usuarios WHERE us_codigo = ?", [$codigo]);
    echo "<script>Swal.fire('Eliminado', 'Usuario eliminado correctamente', 'success').then(() => window.location='usuarios.php');</script>";
}

// Cargar usuario para edición
$editando = false;
if (isset($_GET['codigo'])) {
    $editando = true;
    $codigoEditar = $_GET['codigo'];
    $stmt = sqlsrv_query($conn, "SELECT * FROM sg_usuarios WHERE us_codigo = ?", [$codigoEditar]);
    $usuarioEdit = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mantenimiento de Usuarios</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
</head>
<body class="container py-4">
    <h3>Mantenimiento de Usuarios</h3>
    <a href="menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <form method="post" onsubmit="return validarFormulario()" class="card p-4 mb-4">
        <div class="row mb-3">
            <div class="col-md-6">
                <label class="form-label">Usuario</label>
                <input type="text" name="codigo" class="form-control" value="<?= $editando ? $usuarioEdit['us_codigo'] : '' ?>" <?= $editando ? 'readonly' : '' ?> required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Nombre</label>
                <input type="text" name="nombre" class="form-control" value="<?= $editando ? $usuarioEdit['us_descripcion'] : '' ?>" required>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-6">
                <label class="form-label">Contraseña</label>
                <input type="password" name="clave" id="clave" class="form-control" required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Confirmar Contraseña</label>
                <input type="password" id="confirmar" class="form-control" required>
            </div>
        </div>

        <div class="row mb-3">
            <div class="col-md-4">
                <label class="form-label">Nivel</label>
                <select name="nivel" class="form-select" required>
                    <option value="">-- Nivel --</option>
                    <?php
                    $niveles = sqlsrv_query($conn, "SELECT ni_codigo, ni_descripcion FROM sg_niveles");
                    while ($n = sqlsrv_fetch_array($niveles, SQLSRV_FETCH_ASSOC)) {
                        $selected = $editando && $usuarioEdit['us_nivel'] == $n['ni_codigo'] ? 'selected' : '';
                        echo "<option value='{$n['ni_codigo']}' $selected>{$n['ni_descripcion']}</option>";
                    }
                    ?>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label">Estado</label>
                <select name="estado" class="form-select" required>
                    <option value="0" <?= $editando && $usuarioEdit['us_estado'] == 0 ? 'selected' : '' ?>>VIGENTE</option>
                    <option value="1" <?= $editando && $usuarioEdit['us_estado'] == 1 ? 'selected' : '' ?>>INACTIVO</option>
                </select>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label">Permisos</label><br>
            <div class="row">
                <?php
                $checks = ['us_accfar'=>'Farmacia','us_accfa'=>'Facturación','us_accimg'=>'Imagenología','us_accfh'=>'Hospitalización','us_accfe'=>'Emergencia',
                        'us_citas'=>'Citas','us_cuentas'=>'Cuentas','us_cpe'=>'CPE','us_egreso'=>'Egreso','us_anucpe'=>'Anul. CPE'];
                foreach ($checks as $campo => $label) {
                    $checked = $editando && $usuarioEdit[$campo] == 1 ? 'checked' : '';
                    echo "<div class='col-md-3 form-check'>
                            <input type='checkbox' class='form-check-input' name='$campo' id='$campo' $checked>
                            <label class='form-check-label' for='$campo'>$label</label>
                          </div>";
                }
                ?>
            </div>
        </div>
        <button name="guardar" type="submit" class="btn btn-primary">Guardar</button>
    </form>

    <table id="tabla" class="table table-striped">
        <thead>
            <tr><th>Usuario</th><th>Nombre</th><th>Nivel</th><th>Estado</th><th>Acciones</th></tr>
        </thead>
        <tbody>
        <?php
        $usuarios = sqlsrv_query($conn, "SELECT * FROM sg_usuarios");
        while ($u = sqlsrv_fetch_array($usuarios, SQLSRV_FETCH_ASSOC)) {
            echo "<tr>
                <td>{$u['us_codigo']}</td>
                <td>{$u['us_descripcion']}</td>
                <td>{$u['us_nivel']}</td>
                <td>" . ($u['us_estado'] == 0 ? 'VIGENTE' : 'INACTIVO') . "</td>
                <td>
                    <a href='usuarios.php?codigo={$u['us_codigo']}' class='btn btn-sm btn-warning'>Editar</a>
                    <a href='usuarios.php?eliminar={$u['us_codigo']}' onclick=\"return confirm('¿Eliminar usuario?')\" class='btn btn-sm btn-danger'>Eliminar</a>
                </td>
            </tr>";
        }
        ?>
        </tbody>
    </table>

<script>
function validarFormulario() {
    const clave = document.getElementById('clave').value;
    const confirmar = document.getElementById('confirmar').value;
    if (clave !== confirmar) {
        Swal.fire('Error', 'Las contraseñas no coinciden', 'error');
        return false;
    }
    return true;
}
$(document).ready(function() {
    $('#tabla').DataTable();
});
</script>
</body>
</html>
