<?php
// seguridad/niveles.php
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

    $stmt = sqlsrv_query($conn, "SELECT ni_codigo FROM sg_niveles WHERE ni_codigo = ?", [$codigo]);
    if (sqlsrv_fetch_array($stmt)) {
        $sql = "UPDATE sg_niveles SET ni_descripcion = ?, ni_usuact = ?, ni_fecact = GETDATE() WHERE ni_codigo = ?";
        $params = [$descripcion, $_SESSION['usuario'], $codigo];
    } else {
        $sql = "INSERT INTO sg_niveles (ni_codigo, ni_descripcion, ni_usuact, ni_fecact) VALUES (?, ?, ?, GETDATE())";
        $params = [$codigo, $descripcion, $_SESSION['usuario']];
    }
    sqlsrv_query($conn, $sql, $params);
    echo "<script>Swal.fire('Guardado', 'Nivel guardado correctamente', 'success').then(() => window.location='niveles.php');</script>";
}

// Eliminar
if (isset($_GET['eliminar'])) {
    $codigo = $_GET['eliminar'];
    sqlsrv_query($conn, "DELETE FROM sg_niveles WHERE ni_codigo = ?", [$codigo]);
    echo "<script>Swal.fire('Eliminado', 'Nivel eliminado correctamente', 'success').then(() => window.location='niveles.php');</script>";
}

// Cargar nivel para editar
$editando = false;
if (isset($_GET['codigo'])) {
    $editando = true;
    $stmt = sqlsrv_query($conn, "SELECT * FROM sg_niveles WHERE ni_codigo = ?", [$_GET['codigo']]);
    $nivelEdit = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mantenimiento de Niveles</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body class="container py-4">
    <h3>Mantenimiento de Niveles</h3>
    <a href="menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <form method="post" class="card p-3 mb-4">
        <div class="mb-2">
            <label for="codigo" class="form-label">Código</label>
            <input type="text" name="codigo" id="codigo" class="form-control" 
                   value="<?= $editando ? $nivelEdit['ni_codigo'] : '' ?>" 
                   <?= $editando ? 'readonly' : '' ?> required>
        </div>
        <div class="mb-2">
            <label for="descripcion" class="form-label">Descripción</label>
            <input type="text" name="descripcion" id="descripcion" class="form-control" 
                   value="<?= $editando ? $nivelEdit['ni_descripcion'] : '' ?>" required>
        </div>
        <button type="submit" name="guardar" class="btn btn-primary">Guardar</button>
    </form>

    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Código</th>
                <th>Descripción</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
            <?php
            $niveles = sqlsrv_query($conn, "SELECT * FROM sg_niveles");
            while ($n = sqlsrv_fetch_array($niveles, SQLSRV_FETCH_ASSOC)) {
                echo "<tr>
                    <td>{$n['ni_codigo']}</td>
                    <td>{$n['ni_descripcion']}</td>
                    <td>
                        <a href='niveles.php?codigo={$n['ni_codigo']}' class='btn btn-sm btn-warning'>Editar</a>
                        <a href='niveles.php?eliminar={$n['ni_codigo']}' onclick='return confirm(\"Eliminar nivel?\")' class='btn btn-sm btn-danger'>Eliminar</a>
                    </td>
                </tr>";
            }
            ?>
        </tbody>
    </table>
</body>
</html>
