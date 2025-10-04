<?php
// facturacion/tipo_cliente.php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit();
}
include "../conexion.php";

// —————— GUARDAR / ACTUALIZAR ——————
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar'])) {
    $cod           = $_POST['codigo'];
    $tarifa        = $_POST['tarifa'];
    $iafas         = $_POST['iafas'];         // Código de Aseguradora
    $contratante   = $_POST['contratante'];
    $descripcion   = $_POST['descripcion'];
    $flag          = isset($_POST['flag']) ? '1' : '0';
    $usuario       = $_SESSION['usuario'];

    // ¿Existe ya?
    $chk = sqlsrv_query($conn,
      "SELECT ta_codi FROM tipo_asegurado WHERE ta_codi = ?",
      [$cod]
    );

    if ($chk && sqlsrv_fetch_array($chk)) {
        // UPDATE
        $sql = "
          UPDATE tipo_asegurado SET
            ta_tarifa      = ?,
            ta_aseguradora = ?,
            ta_contratante = ?,
            ta_desc        = ?,
            ta_flag        = ?,
            ta_usra        = ?,
            ta_feca        = GETDATE()
          WHERE ta_codi = ?
        ";
        $params = [
          $tarifa, $iafas, $contratante,
          $descripcion, $flag, $usuario,
          $cod
        ];
    } else {
        // INSERT
        $sql = "
          INSERT INTO tipo_asegurado (
            ta_codi, ta_tarifa, ta_aseguradora,
            ta_contratante, ta_desc, ta_flag,
            ta_usra, ta_feca
          ) VALUES (
            ?, ?, ?, ?, ?, ?, ?, GETDATE()
          )
        ";
        $params = [
          $cod, $tarifa, $iafas,
          $contratante, $descripcion,
          $flag, $usuario
        ];
    }

      sqlsrv_query($conn, $sql, $params);

      // Redirigir conservando el valor de retorno (facturacion o admision)
      $ret = $_POST['return'] ?? 'admision';
      header("Location: tipo_cliente.php?return=$ret");
      exit;
}

// —————— ELIMINAR ——————
if (isset($_GET['eliminar'])) {
    sqlsrv_query(
      $conn,
      "DELETE FROM tipo_asegurado WHERE ta_codi = ?",
      [$_GET['eliminar']]
    );
    header("Location: tipo_cliente.php");
    exit;
}

// —————— CARGAR PARA EDICIÓN ——————
$edit = false;
$rec = [
    'ta_codi'        => '',
    'ta_tarifa'      => '',
    'ta_aseguradora' => '',
    'ta_contratante' => '',
    'ta_desc'        => '',
    'ta_flag'        => '1',
];
if (!empty($_GET['codigo'])) {
    $edit = true;
    $st = sqlsrv_query(
      $conn,
      "SELECT * FROM tipo_asegurado WHERE ta_codi = ?",
      [$_GET['codigo']]
    );
    if ($st && ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC))) {
        $rec = $row;
    }
}

// —————— LISTAR TARIFAS con su IAFAS asociado ——————
$lista_tarifas = [];
$tq = sqlsrv_query($conn,
  "SELECT
     t.ta_codi,
     t.ta_desc,
     t.ta_case      AS iafas_cod,
     a.ae_desc      AS iafas_desc
   FROM tarifa t
   LEFT JOIN Aseguradora a ON a.ae_codi = t.ta_case
   WHERE t.ta_flag='1'
   ORDER BY t.ta_desc"
);
while ($r = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $lista_tarifas[] = $r;
}

// —————— LISTAR CONTRATANTES ——————
$lista_contrat = [];
$cq = sqlsrv_query($conn,
  "SELECT ct_codigo, ct_descripcion
     FROM Contratante
    WHERE ct_flag='1'
    ORDER BY ct_descripcion"
);
while ($c = sqlsrv_fetch_array($cq, SQLSRV_FETCH_ASSOC)) {
    $lista_contrat[] = $c;
}

// —————— LISTAR TIPOS PARA LA TABLA ——————
$lq = sqlsrv_query($conn, "
  SELECT
    t.ta_codi,
    t.ta_desc,
    r.ta_desc        AS tarifa_desc,
    a.ae_desc        AS iafas_desc,
    c.ct_descripcion AS contrat_desc
  FROM tipo_asegurado t
  LEFT JOIN tarifa       r ON r.ta_codi = t.ta_tarifa
  LEFT JOIN Aseguradora  a ON a.ae_codi = t.ta_aseguradora
  LEFT JOIN Contratante  c ON c.ct_codigo = t.ta_contratante
  ORDER BY t.ta_codi
");
// Determinar hacia dónde volver
$from = $_GET['return'] ?? 'admision';
$volver = $from === 'facturacion'
         ? '../facturacion/menu.php'
         : '../admision/menu.php';


?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Tipos de Cliente</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.4/css/dataTables.bootstrap5.min.css" rel="stylesheet">
<style>
  .is-invalid {
    background-color: #fff3cd !important;
    border-color: #ffc107 !important;
  }
</style>
</head>
<body class="container py-4">

  <h3>Fichero: Tipos de Cliente</h3>
   <a href="<?= htmlspecialchars($volver) ?>" class="btn btn-secondary mb-3">&laquo; Volver al menu</a>

  <!-- FORMULARIO -->
  <form method="post" class="card p-4 mb-4">
    <input type="hidden" name="guardar" value="1">
    <input type="hidden" name="return" value="<?= htmlspecialchars($_GET['return'] ?? 'admision') ?>">
    <div class="row g-3">
      <div class="col-md-2">
        <label class="form-label">Código</label>
            <?php
            // Obtener código siguiente solo si es nuevo
            if (!$edit) {
              $st = sqlsrv_query($conn, "SELECT MAX(CAST(ta_codi AS INT)) AS max_cod FROM tipo_asegurado WHERE ISNUMERIC(ta_codi)=1");
              $row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC);
              $rec['ta_codi'] = str_pad(($row['max_cod'] ?? 0) + 1, 5, '0', STR_PAD_LEFT);
            }
            ?>
            <input name="codigo" class="form-control" readonly value="<?= htmlspecialchars($rec['ta_codi']) ?>">
      </div>

      <div class="col-md-3">
        <label class="form-label">Tarifa *</label>
        <select name="tarifa" id="selTarifa" class="form-select" >
          <option value="">-- seleccione --</option>
          <?php foreach ($lista_tarifas as $t): ?>
            <option
              value="<?= htmlspecialchars($t['ta_codi']) ?>"
              <?= $t['ta_codi'] === $rec['ta_tarifa'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($t['ta_desc']) ?>
            </option>
          <?php endforeach ?>
        </select>
      </div>

      <div class="col-md-4">
        <label class="form-label">IAFAS *</label>
        <input type="hidden" name="iafas" id="hdnIafas" value="<?= htmlspecialchars($rec['ta_aseguradora']) ?>">
        <input class="form-control" id="iafas_display" >
      </div>

      <div class="col-md-3">
        <label class="form-label">Contratante *</label>
        <select name="contratante" id="selContratante" class="form-select" >
          <option value="">-- seleccione --</option>
          <?php foreach ($lista_contrat as $c): ?>
            <option
              value="<?= htmlspecialchars($c['ct_codigo']) ?>"
              <?= $c['ct_codigo'] === $rec['ta_contratante'] ? 'selected' : '' ?>>
              <?= htmlspecialchars($c['ct_descripcion']) ?>
            </option>
          <?php endforeach ?>
        </select>
      </div>

      <div class="col-12">
        <label class="form-label">Descripción de Tipo de Cliente</label>
       <input name="descripcion" id="descInput" class="form-control" maxlength="100" readonly value="<?= htmlspecialchars($rec['ta_desc']) ?>">
      </div>

      <div class="col-md-2 form-check">
        <input type="checkbox" name="flag" id="flag" class="form-check-input"
               <?= $rec['ta_flag']==='1'?'checked':'' ?>>
        <label class="form-check-label" for="flag">Activo</label>
      </div>

      <div class="col-12 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
      </div>
    </div>
  </form>

  <!-- TABLA -->
  <table id="tabla" class="table table-striped">
    <thead class="table-light">
      <tr>
        <th>Código</th>
        <th>Tipo de Cliente</th>
        <th>Tarifa</th>
        <th>IAFAS</th>
        <th>Contratante</th>
        <th>Acciones</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($r = sqlsrv_fetch_array($lq, SQLSRV_FETCH_ASSOC)): ?>
        <tr>
          <td><?= htmlspecialchars($r['ta_codi']) ?></td>
          <td><?= htmlspecialchars($r['ta_desc']) ?></td>
          <td><?= htmlspecialchars($r['tarifa_desc']) ?></td>
          <td><?= htmlspecialchars($r['iafas_desc']) ?></td>
          <td><?= htmlspecialchars($r['contrat_desc']) ?></td>
          <td>
            <a href="?codigo=<?= urlencode($r['ta_codi']) ?>&return=<?= urlencode($from) ?>" class="btn btn-sm btn-warning">Editar</a>
            <a href="?eliminar=<?= urlencode($r['ta_codi']) ?>" class="btn btn-sm btn-danger"
               onclick="return confirm('¿Eliminar este tipo de cliente?')">Eliminar</a>
          </td>
        </tr>
      <?php endwhile ?>
    </tbody>
  </table>

  <!-- SCRIPTS -->
  <script>
    // Mapa de tarifa → IAFAS
    const tarifaMap = <?= json_encode($lista_tarifas, JSON_UNESCAPED_UNICODE) ?>;

    function updateIafas(code) {
      const e = tarifaMap.find(t => t.ta_codi === code);
      document.getElementById('hdnIafas').value = e ? e.iafas_cod : '';
      document.getElementById('iafas_display').value = e ? e.iafas_desc : '';
    }

    function updateDescripcion() {
      const selT = document.getElementById('selTarifa');
      const selC = document.getElementById('selContratante');
      const txtT = selT.options[selT.selectedIndex]?.text || '';
      const txtC = selC.options[selC.selectedIndex]?.text || '';
      document.getElementById('descInput').value = `${txtC}/${txtT}`;
    }

    document.getElementById('selTarifa').addEventListener('change', e => {
      updateIafas(e.target.value);
      updateDescripcion();
    });
    document.getElementById('selContratante').addEventListener('change', updateDescripcion);

    window.addEventListener('DOMContentLoaded', () => {
      const sel = document.getElementById('selTarifa');
      if (sel.value) updateIafas(sel.value);
      updateDescripcion();
    });
  </script>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.4/js/dataTables.bootstrap5.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    $(function(){
      $('#tabla').DataTable({
        language:{ url:'//cdn.datatables.net/plug-ins/1.13.4/i18n/es-ES.json' }
      });
    });

      document.querySelector("form").addEventListener("submit", function(e){
      let errores = [];
      const tarifa = document.getElementById("selTarifa");
      const iafas  = document.getElementById("hdnIafas");
      const contr  = document.getElementById("selContratante");
      const desc   = document.getElementById("descInput");

      // Reset estilos
      [tarifa, contr, desc].forEach(el => el.classList.remove("is-invalid"));
      document.getElementById("iafas_display").classList.remove("is-invalid");

      if (tarifa.value === "") {
        errores.push("Tarifa");
        tarifa.classList.add("is-invalid");
      }
      if (iafas.value === "") {
        errores.push("IAFAS");
        document.getElementById("iafas_display").classList.add("is-invalid");
      }
      if (contr.value === "") {
        errores.push("Contratante");
        contr.classList.add("is-invalid");
      }
      if (desc.value.trim() === "") {
        errores.push("Descripción");
        desc.classList.add("is-invalid");
      }

      if (errores.length > 0) {
        e.preventDefault();
        Swal.fire({
          icon: "warning",
          title: "Faltan completar campos",
          html: "Por favor completa los siguientes campos obligatorios:<br><b>" + errores.join(", ") + "</b>",
        });
      }
    });
  </script>
</body>
</html>
