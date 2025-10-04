<?php
// condicion_paciente.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include "../conexion.php";

// Helper para ejecutar y verificar consultas SQL Server
function exec_query($conn, $sql, $params = []) {
    $stmt = sqlsrv_query($conn, $sql, $params);
    if ($stmt === false) {
        echo "<pre><b>SQL Error:</b> " . htmlspecialchars($sql) . "\n";
        print_r(sqlsrv_errors());
        echo "</pre>";
        exit;
    }
    return $stmt;
}

// 1) Procesar acciones (Add / Edit / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $act    = $_POST['action'];
    $code   = $_POST['codigo'] ?? '';
    $desc   = trim($_POST['descripcion'] ?? '');
    $estado = (isset($_POST['estado']) && $_POST['estado'] === '1') ? 1 : 0;

    if ($act === 'add') {
        exec_query($conn,
            "INSERT INTO Condicion_asegurado (cd_descrip, cd_estado, cd_feca, cd_user)
             VALUES (?, ?, GETDATE(), ?)",
            [$desc, $estado, $_SESSION['usuario']]
        );
    } elseif ($act === 'edit' && $code !== '') {
        exec_query($conn,
            "UPDATE Condicion_asegurado
                SET cd_descrip = ?, cd_estado = ?, cd_feca = GETDATE(), cd_user = ?
              WHERE cd_codi      = ?",
            [$desc, $estado, $_SESSION['usuario'], $code]
        );
    } elseif ($act === 'delete' && $code !== '') {
        exec_query($conn,
            "DELETE FROM Condicion_asegurado WHERE cd_codi = ?",
            [$code]
        );
    }

    header("Location: condicion_paciente.php");
    exit();
}

// 2) Carga de datos para la tabla
$rows = [];
$rs = exec_query($conn,
    "SELECT 
        cd_codi,
        cd_descrip,
        cd_estado,
        cd_user,
        CONVERT(VARCHAR(10), cd_feca, 23) AS fecha
     FROM Condicion_asegurado
     ORDER BY cd_codi",
    []
);
while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
    $rows[] = $r;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Condiciones – Paciente</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .form-inline .form-control { width: auto; display: inline-block; }
    .table-responsive {
      max-height: 400px;
      overflow-y: auto;
      margin-bottom: 1rem;
    }
    /* Encabezado fijo */
    .table-responsive thead th {
      position: sticky;
      top: 0;
      background-color: #f8f9fa; /* coincide con .table-light */
      z-index: 5;
    }
  </style>
</head>
<body class="container py-4">
  <div class="d-flex align-items-center mb-4">
    <h3 class="me-auto">Fichero: Condiciones – Paciente</h3>
    <a href="../admision/menu.php" class="btn btn-secondary">← Volver</a>
  </div>

  <!-- Formulario de alta / edición -->
  <form method="post" class="row g-3 align-items-end mb-4 form-inline">
    <input type="hidden" name="action" id="action" value="add">
    <div class="col-auto">
      <label for="codigo" class="form-label">Código</label>
      <input type="text" name="codigo" id="codigo" class="form-control" readonly>
    </div>
    <div class="col-auto">
      <label for="descripcion" class="form-label">Descripción</label>
      <input type="text" name="descripcion" id="descripcion" class="form-control" required>
    </div>
    <div class="col-auto">
      <label for="estado" class="form-label">Estado</label>
      <select name="estado" id="estado" class="form-select">
        <option value="1">Activo</option>
        <option value="0">Inactivo</option>
      </select>
    </div>
    <div class="col-auto">
      <button type="submit" class="btn btn-primary" id="btnGuardar">Guardar</button>
      <button type="button" class="btn btn-secondary" id="btnCancelar">Cancelar</button>
    </div>
  </form>

  <!-- Tabla de consulta -->
  <div class="table-responsive">
    <table class="table table-striped table-bordered align-middle mb-0">
      <thead class="table-light">
        <tr>
          <th>Código</th>
          <th>Descripción</th>
          <th>Estado</th>
          <th>Usuario</th>
          <th>Fecha</th>
          <th style="width:120px">Acciones</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['cd_codi']) ?></td>
          <td><?= htmlspecialchars($r['cd_descrip']) ?></td>
          <td><?= $r['cd_estado'] ? 'Activo' : 'Inactivo' ?></td>
          <td><?= htmlspecialchars($r['cd_user']) ?></td>
          <td><?= htmlspecialchars($r['fecha']) ?></td>
          <td>
            <button class="btn btn-sm btn-warning btn-edit"
                    data-code="<?= $r['cd_codi'] ?>"
                    data-desc="<?= htmlspecialchars($r['cd_descrip'], ENT_QUOTES) ?>"
                    data-estado="<?= $r['cd_estado'] ?>">
              Editar
            </button>
            <button class="btn btn-sm btn-danger btn-delete"
                    data-code="<?= $r['cd_codi'] ?>">
              Eliminar
            </button>
          </td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>

  <script>
    // Referencias
    const form        = document.querySelector('form');
    const fldAction   = document.getElementById('action');
    const fldCode     = document.getElementById('codigo');
    const fldDesc     = document.getElementById('descripcion');
    const fldEstado   = document.getElementById('estado');
    const btnCancelar = document.getElementById('btnCancelar');
    const editBtns    = document.querySelectorAll('.btn-edit');
    const delBtns     = document.querySelectorAll('.btn-delete');

    // Reset form
    function resetForm() {
      fldAction.value = 'add';
      fldCode.value   = '';
      fldDesc.value   = '';
      fldEstado.value = '1';
    }

    // Click Editar
    editBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        fldAction.value = 'edit';
        fldCode.value   = btn.dataset.code;
        fldDesc.value   = btn.dataset.desc;
        fldEstado.value = btn.dataset.estado;
        fldDesc.focus();
      });
    });

    // Click Eliminar
    delBtns.forEach(btn => {
      btn.addEventListener('click', () => {
        if (confirm('¿Confirma que desea eliminar esta condición?')) {
          fldAction.value = 'delete';
          fldCode.value   = btn.dataset.code;
          form.submit();
        }
      });
    });

    // Cancelar limpia el formulario
    btnCancelar.addEventListener('click', resetForm);
  </script>
</body>
</html>
