<?php
// seguridad/modulos.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// Guardar o actualizar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $codigo = $_POST['codigo'];
    $descripcion = $_POST['descripcion'];
    $corta = $_POST['corta'];
    $nivel_sup = $_POST['nivel_sup'];

    $stmt = sqlsrv_query($conn, "SELECT mo_codigo FROM sg_modulos WHERE mo_codigo = ?", [$codigo]);
    if (sqlsrv_fetch_array($stmt)) {
        $sql = "UPDATE sg_modulos SET mo_descripcion = ?, mo_descorta = ?, mo_antes = ?, mo_usuact = ?, mo_fecact = GETDATE() WHERE mo_codigo = ?";
        $params = [$descripcion, $corta, $nivel_sup, $_SESSION['usuario'], $codigo];
    } else {
        $sql = "INSERT INTO sg_modulos (mo_codigo, mo_descripcion, mo_descorta, mo_antes, mo_usuact, mo_fecact) VALUES (?, ?, ?, ?, ?, GETDATE())";
        $params = [$codigo, $descripcion, $corta, $nivel_sup, $_SESSION['usuario']];
    }
    sqlsrv_query($conn, $sql, $params);
    echo "<script>Swal.fire('Guardado', 'Módulo guardado correctamente', 'success').then(() => window.location='modulos.php');</script>";
}

// Eliminar
if (isset($_GET['eliminar'])) {
    $codigo = $_GET['eliminar'];
    sqlsrv_query($conn, "DELETE FROM sg_modulos WHERE mo_codigo = ?", [$codigo]);
    echo "<script>Swal.fire('Eliminado', 'Módulo eliminado correctamente', 'success').then(() => window.location='modulos.php');</script>";
}

// Cargar para editar
$editando = false;
if (isset($_GET['codigo'])) {
    $editando = true;
    $stmt = sqlsrv_query($conn, "SELECT * FROM sg_modulos WHERE mo_codigo = ?", [$_GET['codigo']]);
    $modEdit = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mantenimiento de Módulos</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">
    <h3>Mantenimiento de Módulos del Sistema</h3>
    <a href="menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <form method="post" class="card p-3 mb-4">
        <div class="mb-2">
            <label for="codigo" class="form-label">Código</label>
            <input type="text" name="codigo" id="codigo" class="form-control" value="<?= $editando ? $modEdit['mo_codigo'] : '' ?>" <?= $editando ? 'readonly' : '' ?> required>
        </div>
        <div class="mb-2">
            <label for="descripcion" class="form-label">Descripción</label>
            <input type="text" name="descripcion" id="descripcion" class="form-control" value="<?= $editando ? $modEdit['mo_descripcion'] : '' ?>" required>
        </div>
        <div class="mb-2">
            <label for="corta" class="form-label">Desc. Corta</label>
            <input type="text" name="corta" id="corta" class="form-control" value="<?= $editando ? $modEdit['mo_descorta'] : '' ?>" required>
        </div>
        <div class="mb-2">
            <label for="nivel_sup" class="form-label">Nivel Superior</label>
            <input type="text" name="nivel_sup" id="nivel_sup" class="form-control" value="<?= $editando ? $modEdit['mo_antes'] : '' ?>" required>
        </div>
        <button type="submit" name="guardar" class="btn btn-primary">Guardar</button>
    </form>

    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Código</th>
                <th>Módulo</th>
                <th>Abreviatura</th>
                <th>Nivel Superior</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $modulos = sqlsrv_query($conn, "SELECT * FROM sg_modulos");
            while ($m = sqlsrv_fetch_array($modulos, SQLSRV_FETCH_ASSOC)) {
                echo "<tr>
                    <td>{$m['mo_codigo']}</td>
                    <td>{$m['mo_descripcion']}</td>
                    <td>{$m['mo_descorta']}</td>
                    <td>{$m['mo_antes']}</td>
                    <td>
                        <a href='modulos.php?codigo={$m['mo_codigo']}' class='btn btn-sm btn-warning'>Editar</a>
                        <a href='modulos.php?eliminar={$m['mo_codigo']}' onclick='return confirm(\"¿Eliminar módulo?\")' class='btn btn-sm btn-danger'>Eliminar</a>
                    </td>
                </tr>";
            }
            ?>
        </tbody>
    </table>
</body>
</html>
