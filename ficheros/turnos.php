<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";
/** Ejecuta una consulta y muere si hay error */
function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// ¿Petición AJAX?
$isAjax = !empty($_POST['ajax']);

// 1) Procesar POST (add / edit)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action    = $_POST['action'];
    $usuario   = $_SESSION['usuario'];
    $hi        = $_POST['tu_horaini'];    // "HH:MM"
    $hf        = $_POST['tu_horafin'];    // "HH:MM"
    // Cálculo interno: horas decimales
    list($h1, $m1) = explode(':', $hi);
    list($h2, $m2) = explode(':', $hf);
    $nhini = round($h1 + $m1/60, 2);
    $nhfin = round($h2 + $m2/60, 2);

    $dur       = $_POST['tu_horas'];
    $desc      = $_POST['tu_descripcion'];
    $tipo      = $_POST['tu_tipoturno'];
    $horario   = intval($_POST['tu_horario']);
    $flag      = intval($_POST['tu_flag']);

    if ($action === 'add') {
        $n = exec_query($conn,
            "SELECT RIGHT('000'+CAST(ISNULL(MAX(CAST(tu_codigo AS INT)),0)+1 AS VARCHAR),3) AS next
               FROM Turnos", []
        );
        $cod = sqlsrv_fetch_array($n, SQLSRV_FETCH_ASSOC)['next'];

        $sql = "INSERT INTO Turnos
            (tu_codigo, tu_horaini, tu_horafin, tu_nhoraini, tu_nhorafin,
             tu_horas, tu_descripcion, tu_tipoturno, tu_horario,
             tu_flag, tu_usuario, tu_fechareg)
         VALUES (?,?,?,?,?,?,?,?,?,?,?,GETDATE())";
        $params = [
            $cod,
            $hi, $hf,
            $nhini, $nhfin,
            $dur, $desc,
            $tipo, $horario,
            $flag, $usuario
        ];
    } else {
        $cod = $_POST['tu_codigo'];
        $sql = "UPDATE Turnos SET
                  tu_horaini    = ?,
                  tu_horafin    = ?,
                  tu_nhoraini   = ?,
                  tu_nhorafin   = ?,
                  tu_horas      = ?,
                  tu_descripcion= ?,
                  tu_tipoturno  = ?,
                  tu_horario    = ?,
                  tu_flag       = ?,
                  tu_usuario    = ?,
                  tu_fechareg   = GETDATE()
                WHERE tu_codigo = ?";
        $params = [
            $hi, $hf,
            $nhini, $nhfin,
            $dur, $desc,
            $tipo, $horario,
            $flag, $usuario,
            $cod
        ];
    }

    exec_query($conn, $sql, $params);

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => true]);
        exit;
    } else {
        header("Location: turnos.php");
        exit;
    }
}

// 2) Preparar edición (prefill)
$edit = false;
$record = [
    'tu_codigo'      => '',
    'tu_horaini'     => '',
    'tu_horafin'     => '',
    'tu_horas'       => '00:00',
    'tu_descripcion' => '',
    'tu_tipoturno'   => 'N',
    'tu_horario'     => 1,
    'tu_flag'        => 1
];
if (isset($_GET['edit'])) {
    $edit = true;
    $cod  = $_GET['edit'];
    $r    = exec_query($conn,
        "SELECT 
           tu_codigo, tu_horaini, tu_horafin, tu_horas, tu_descripcion,
           tu_tipoturno, tu_horario, tu_flag
         FROM Turnos
         WHERE tu_codigo = ?", [$cod]
    );
    $record = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
}

// 3) Cargar todos los turnos para la tabla
$res = exec_query($conn,
    "SELECT
       tu_codigo,
       tu_horaini,
       tu_horafin,
       tu_horas,
       tu_descripcion,
       CASE tu_tipoturno WHEN 'N' THEN 'Normal'
                         WHEN 'A' THEN 'Adicional'
                         WHEN 'E' THEN 'Exclusiva' END AS tipo,
       CASE tu_horario  WHEN 1 THEN 'Mañana'
                        WHEN 2 THEN 'Tarde' END AS horario,
       CASE tu_flag     WHEN 1 THEN 'Activo' ELSE 'Inactivo' END AS estado,
       tu_usuario,
       CONVERT(VARCHAR(10), tu_fechareg, 23) AS tu_fecha
     FROM Turnos
     ORDER BY tu_codigo", []
);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Fichero: Turnos</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet"/>
  <script src="//cdn.jsdelivr.net/npm/sweetalert2@11"></script>
</head>
<body class="p-4">
  <div class="container">
    <h3 class="d-flex justify-content-between align-items-center mb-4">
      Fichero: Turnos
      <a href="../admision/menu.php" class="btn btn-secondary">Volver al Menú</a>
    </h3>

    <!-- FORMULARIO -->
    <form id="frmTurno" class="row g-3 align-items-end mb-5">
      <input type="hidden" name="action" value="<?= $edit ? 'edit' : 'add' ?>">
      <input type="hidden" name="ajax" value="1">

      <div class="col-md-2">
        <label for="tu_codigo" class="form-label">Código</label>
        <input type="text" id="tu_codigo" name="tu_codigo" class="form-control"
               value="<?= htmlspecialchars($record['tu_codigo']) ?>" readonly>
      </div>
      <div class="col-md-2">
        <label for="tu_horaini" class="form-label">Hora de Inicio</label>
        <input type="time" id="tu_horaini" name="tu_horaini" class="form-control"
               value="<?= htmlspecialchars($record['tu_horaini']) ?>">
      </div>
      <div class="col-md-2">
        <label for="tu_horafin" class="form-label">Hora de Término</label>
        <input type="time" id="tu_horafin" name="tu_horafin" class="form-control"
               value="<?= htmlspecialchars($record['tu_horafin']) ?>">
      </div>
      <div class="col-md-2">
        <label for="tu_horas" class="form-label">Horas/Minutos</label>
        <input type="text" id="tu_horas" name="tu_horas" class="form-control" readonly
               value="<?= htmlspecialchars($record['tu_horas']) ?>">
      </div>
      <div class="col-md-4">
        <label for="tu_descripcion" class="form-label">Descripción del Turno</label>
        <input type="text" id="tu_descripcion" name="tu_descripcion" class="form-control" readonly
               value="<?= htmlspecialchars($record['tu_descripcion']) ?>">
      </div>
      <div class="col-md-2">
        <label for="tu_tipoturno" class="form-label">Tipo de Turno</label>
        <select id="tu_tipoturno" name="tu_tipoturno" class="form-select">
          <option value="N" <?= $record['tu_tipoturno']==='N'?'selected':'' ?>>Normal</option>
          <option value="A" <?= $record['tu_tipoturno']==='A'?'selected':'' ?>>Adicional</option>
          <option value="E" <?= $record['tu_tipoturno']==='E'?'selected':'' ?>>Exclusiva</option>
        </select>
      </div>
      <div class="col-md-2">
        <label for="tu_horario" class="form-label">Horario</label>
        <select id="tu_horario" name="tu_horario" class="form-select">
          <option value="1" <?= $record['tu_horario']==1?'selected':'' ?>>Mañana</option>
          <option value="2" <?= $record['tu_horario']==2?'selected':'' ?>>Tarde</option>
        </select>
      </div>
      <div class="col-md-2">
        <label for="tu_flag" class="form-label">Estado</label>
        <select id="tu_flag" name="tu_flag" class="form-select">
          <option value="1" <?= $record['tu_flag']==1?'selected':'' ?>>Activo</option>
          <option value="0" <?= $record['tu_flag']==0?'selected':'' ?>>Inactivo</option>
        </select>
      </div>
      <div class="col-md-1 d-grid">
        <button type="submit" class="btn btn-primary"><?= $edit ? 'Modificar' : 'Guardar' ?></button>
      </div>
    </form>

    <!-- TABLA -->
    <table id="tblTurnos" class="table table-striped table-bordered">
      <thead class="table-light">
        <tr>
          <th>Código</th><th>Inicio</th><th>Fin</th><th>Duración</th>
          <th>Descripción</th><th>Tipo</th><th>Horario</th>
          <th>Estado</th><th>Usuario</th><th>Fecha Registro</th><th>Acciones</th>
        </tr>
      </thead>
      <tbody>
      <?php while ($row = sqlsrv_fetch_array($res, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars($row['tu_codigo']) ?></td>
          <td><?= $row['tu_horaini'] ?></td>
          <td><?= $row['tu_horafin'] ?></td>
          <td><?= $row['tu_horas'] ?></td>
          <td><?= htmlspecialchars($row['tu_descripcion']) ?></td>
          <td><?= $row['tipo'] ?></td>
          <td><?= $row['horario'] ?></td>
          <td><?= $row['estado'] ?></td>
          <td><?= htmlspecialchars($row['tu_usuario']) ?></td>
          <td><?= $row['tu_fecha'] ?></td>
          <td>
            <a href="?edit=<?= urlencode($row['tu_codigo']) ?>" class="btn btn-sm btn-warning">Editar</a>
          </td>
        </tr>
      <?php endwhile; ?>
      </tbody>
    </table>
  </div>

  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script>
    // Recalcula duración y descripción con parseInt para evitar concatenaciones
    function actualizar() {
      const hi = $('#tu_horaini').val(),
            hf = $('#tu_horafin').val(),
            cod= $('#tu_codigo').val();
      if (!hi || !hf) return;
      // parseInt en base 10
      const [h1, m1] = hi.split(':').map(x => parseInt(x, 10)),
            [h2, m2] = hf.split(':').map(x => parseInt(x, 10));
      let diff = (h2 * 60 + m2) - (h1 * 60 + m1);
      if (diff < 0) diff += 24 * 60;
      const hh = String(Math.floor(diff / 60)).padStart(2, '0'),
            mm = String(diff % 60).padStart(2, '0');
      $('#tu_horas').val(`${hh}:${mm}`);
      $('#tu_descripcion').val(`TURNO: ${cod} - DE ${hi} A ${hf}`);
    }
    $('#tu_horaini, #tu_horafin').on('change', actualizar);

   // DataTable con paginación de 10 y textos en español
$(document).ready(() => {
  $('#tblTurnos').DataTable({
    pageLength: 10,
    lengthChange: false,
    ordering: false,
    language: {
      search:      "Buscar:",
      lengthMenu:  "Mostrar _MENU_ registros",
      info:        "Mostrando _START_ a _END_ de _TOTAL_ registros",
      infoEmpty:   "Mostrando 0 a 0 de 0 registros",
      zeroRecords: "No se encontraron registros",
      paginate: {
        previous: "Anterior",
        next:     "Siguiente"
      }
    }
  });
});

    // Envío AJAX con validaciones y post-guardado limpio
    $('#frmTurno').on('submit', function(e) {
      e.preventDefault();
      const hi   = $('#tu_horaini').val(),
            hf   = $('#tu_horafin').val(),
            desc = $('#tu_descripcion').val();
      if (!hi || !hf) {
        return Swal.fire('Error','DEBE INGRESAR UNA HORA VÁLIDA','error');
      }
      if (hi > hf) {
        return Swal.fire('Error','La Hora de Inicio no puede ser mayor que la de Término.','error');
      }
      Swal.fire({
        title: '¿Guardar turno?',
        text: desc,
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Sí, guardar'
      }).then(r => {
        if (!r.isConfirmed) return;
        const form = this;
        $.ajax({
          url: 'turnos.php',
          method: 'POST',
          data: new FormData(form),
          processData: false,
          contentType: false,
          dataType: 'json'
        }).done(json => {
          if (json.success) {
            Swal.fire('¡Guardado!','Turno guardado con éxito.','success')
              .then(() => window.location.href = 'turnos.php');
          } else {
            Swal.fire('Error','No se pudo guardar.','error');
          }
        });
      });
    });
  </script>
</body>
</html>
