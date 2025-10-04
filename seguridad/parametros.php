<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");



// Guardar o actualizar parámetro
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST["guardar"])) {
    $codigo = $_POST["codigo"];
    $descripcion = $_POST["descripcion"];
    $valor = $_POST["valor"];
    $usuario = $_SESSION["usuario"];

    $stmt = sqlsrv_query($conn, "SELECT pr_codpar FROM parametros WHERE pr_codpar = ?", [$codigo]);
    if (sqlsrv_fetch_array($stmt)) {
        $sql = "UPDATE parametros SET pr_despar=?, pr_valpar=?, pr_uspar=?, pr_fecpar=GETDATE() WHERE pr_codpar=?";
        $params = [$descripcion, $valor, $usuario, $codigo];
    } else {
        $sql = "INSERT INTO parametros (pr_codpar, pr_despar, pr_valpar, pr_uspar, pr_fecpar) VALUES (?, ?, ?, ?, GETDATE())";
        $params = [$codigo, $descripcion, $valor, $usuario];
    }

    sqlsrv_query($conn, $sql, $params);
    echo "<script>Swal.fire('Guardado', 'Parámetro guardado correctamente', 'success').then(() => window.location='parametros.php');</script>";
}

// Eliminar
if (isset($_GET["eliminar"])) {
    $codigo = $_GET["eliminar"];
    sqlsrv_query($conn, "DELETE FROM parametros WHERE pr_codpar = ?", [$codigo]);
    echo "<script>Swal.fire('Eliminado', 'Parámetro eliminado correctamente', 'success').then(() => window.location='parametros.php');</script>";
}

// Editar
$editando = false;
if (isset($_GET["codigo"])) {
    $editando = true;
    $stmt = sqlsrv_query($conn, "SELECT * FROM parametros WHERE pr_codpar = ?", [$_GET["codigo"]]);
    $paramEdit = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mantenimiento de Parámetros</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
</head>
<body class="container py-4">
    <h3>Mantenimiento de Parámetros del Sistema</h3>
    <a href="menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <form method="post" class="card p-4 mb-4">
        <div class="row mb-3">
            <div class="col-md-3">
                <label class="form-label">Código</label>
                <input type="text" name="codigo" class="form-control" value="<?= $editando ? $paramEdit['pr_codpar'] : '' ?>" <?= $editando ? 'readonly' : '' ?> required>
            </div>
            <div class="col-md-6">
                <label class="form-label">Descripción</label>
                <input type="text" name="descripcion" class="form-control" value="<?= $editando ? $paramEdit['pr_despar'] : '' ?>" required>
            </div>
            <div class="col-md-3">
                <label class="form-label">Valor</label>
                <input type="text" name="valor" class="form-control" value="<?= $editando ? $paramEdit['pr_valpar'] : '' ?>" required>
            </div>
        </div>
        <button type="submit" name="guardar" class="btn btn-primary">Guardar</button>
    </form>

    <table class="table table-striped">
        <thead>
            <tr>
                <th>Código</th>
                <th>Descripción</th>
                <th>Valor</th>
                <th>Modificado por</th>
                <th>Fecha</th>
                <th>Acciones</th>
            </tr>
        </thead>
        <tbody>
        <?php
$params = sqlsrv_query($conn, "SELECT * FROM parametros");
while ($row = sqlsrv_fetch_array($params, SQLSRV_FETCH_ASSOC)) {
    $fecha = (isset($row['pr_fecpar']) && $row['pr_fecpar'] instanceof DateTime)
        ? $row['pr_fecpar']->format('Y-m-d H:i:s')
        : '';

    $usuario = isset($row['pr_uspar']) ? $row['pr_uspar'] : '';

    echo "<tr>
        <td>{$row['pr_codpar']}</td>
        <td>{$row['pr_despar']}</td>
        <td>{$row['pr_valpar']}</td>
        <td>{$usuario}</td>
        <td>{$fecha}</td>
        <td>
            <a href='parametros.php?codigo={$row['pr_codpar']}' class='btn btn-sm btn-warning'>Editar</a>
            <a href='parametros.php?eliminar={$row['pr_codpar']}' onclick=\"return confirm('¿Eliminar parámetro?')\" class='btn btn-sm btn-danger'>Eliminar</a>
        </td>
    </tr>";
}
?>

        </tbody>
    </table>
</body>
</html>
