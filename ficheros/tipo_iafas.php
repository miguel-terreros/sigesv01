<?php
// facturacion/tipo_iafas.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include("../conexion.php");

// Guardar o actualizar
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $codigo = $_POST['ts_codi'];
    $descripcion = $_POST['ts_desc'];
    $estado = $_POST['ts_flag'];
    $usuario = $_SESSION['usuario'];

    $stmt = sqlsrv_query($conn, "SELECT ts_codi FROM tipo_aseguradora WHERE ts_codi = ?", [$codigo]);

    if (sqlsrv_fetch_array($stmt)) {
        $sql = "UPDATE tipo_aseguradora SET ts_desc=?, ts_flag=?, ts_feca=GETDATE(), ts_usra=? WHERE ts_codi=?";
        $params = [$descripcion, $estado, $usuario, $codigo];
    } else {
        $sql = "INSERT INTO tipo_aseguradora (ts_codi, ts_desc, ts_flag, ts_feca, ts_usra) VALUES (?, ?, ?, GETDATE(), ?)";
        $params = [$codigo, $descripcion, $estado, $usuario];
    }

    $resultado = sqlsrv_query($conn, $sql, $params);
    if (!$resultado) {
        die("<pre>Error al guardar:\n" . print_r(sqlsrv_errors(), true) . "</pre>");
    }

    $_SESSION['mensaje'] = 'guardado';
    header("Location: tipo_iafas.php");
    exit;
}

// Eliminar
if (isset($_GET['eliminar'])) {
    $codigo = $_GET['eliminar'];
    $resultado = sqlsrv_query($conn, "DELETE FROM tipo_aseguradora WHERE ts_codi = ?", [$codigo]);
    if (!$resultado) {
        die("<pre>Error al eliminar:\n" . print_r(sqlsrv_errors(), true) . "</pre>");
    }

    $_SESSION['mensaje'] = 'eliminado';
    header("Location: tipo_iafas.php");
    exit;
}

// Editar
$editando = false;
if (isset($_GET['codigo'])) {
    $editando = true;
    $stmt = sqlsrv_query($conn, "SELECT * FROM tipo_aseguradora WHERE ts_codi = ?", [$_GET['codigo']]);
    $rowEdit = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
}

// Generar nuevo código correlativo si no se está editando
if (!$editando) {
    $stmt = sqlsrv_query($conn, "SELECT MAX(CAST(ts_codi AS INT)) AS max_codigo FROM tipo_aseguradora");
    $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
    $nuevo_codigo = str_pad((int)$row['max_codigo'] + 1, 3, '0', STR_PAD_LEFT);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Tipo de IAFAS</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="container py-4">
    <h4>Mantenimiento de Tipo de IAFAS</h4>
    <a href="../facturacion/menu.php" class="btn btn-secondary mb-3">&laquo; Volver</a>

    <?php if (isset($_SESSION['mensaje'])): ?>
        <script>
            Swal.fire(
                '<?= $_SESSION['mensaje'] === 'guardado' ? 'Guardado' : 'Eliminado' ?>',
                'Registro <?= $_SESSION['mensaje'] ?> correctamente',
                'success'
            );
        </script>
        <?php unset($_SESSION['mensaje']); ?>
    <?php endif; ?>

    <form method="post" class="card p-3 mb-4">
        <div class="row">
            <div class="col-md-2">
                <label>Código</label>
                <input type="text" name="ts_codi" class="form-control" maxlength="3" required readonly
                    value="<?= $editando ? $rowEdit['ts_codi'] : $nuevo_codigo ?>">
            </div>
            <div class="col-md-6">
                <label>Descripción</label>
                <input type="text" name="ts_desc" class="form-control" maxlength="50" required value="<?= $editando ? $rowEdit['ts_desc'] : '' ?>">
            </div>
            <div class="col-md-2">
                <label>Estado</label>
                <select name="ts_flag" class="form-select" required>
                    <option value="1" <?= $editando && $rowEdit['ts_flag'] == 1 ? 'selected' : '' ?>>Activo</option>
                    <option value="0" <?= $editando && $rowEdit['ts_flag'] == 0 ? 'selected' : '' ?>>Inactivo</option>
                </select>
            </div>
            <div class="col-md-2 align-self-end">
                <button type="submit" name="guardar" class="btn btn-primary">Guardar</button>
            </div>
        </div>
    </form>

    <table class="table table-bordered table-hover">
        <thead class="table-light">
            <tr><th>Código</th><th>Descripción</th><th>Estado</th><th>Usuario</th><th>Fecha</th><th>Acciones</th></tr>
        </thead>
        <tbody>
            <?php
            $stmt = sqlsrv_query($conn, "SELECT * FROM tipo_aseguradora ORDER BY ts_codi");
            while ($r = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
                $estado = $r['ts_flag'] == 1 ? 'Activo' : 'Inactivo';
                $fecha = $r['ts_feca'] instanceof DateTime ? $r['ts_feca']->format('Y-m-d') : '';
                echo "<tr>
                    <td>{$r['ts_codi']}</td>
                    <td>{$r['ts_desc']}</td>
                    <td>{$estado}</td>
                    <td>{$r['ts_usra']}</td>
                    <td>{$fecha}</td>
                    <td>
                        <a href='tipo_iafas.php?codigo={$r['ts_codi']}' class='btn btn-sm btn-warning'>Editar</a>
                        <a href='tipo_iafas.php?eliminar={$r['ts_codi']}' onclick=\"return confirm('¿Eliminar?')\" class='btn btn-sm btn-danger'>Eliminar</a>
                    </td>
                </tr>";
            }
            ?>
        </tbody>
    </table>
</body>
</html>
