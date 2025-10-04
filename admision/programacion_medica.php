<?php
session_start();
if (!isset($_SESSION['usuario'])) {
  header("Location: ../index.php");
  exit();
}
include "../conexion.php";

// helper para consultas
function exec_query($conn, $sql, $params = []) {
  $st = sqlsrv_query($conn, $sql, $params);
  if (!$st) die(print_r(sqlsrv_errors(), true));
  return $st;
}

// 1) Traer especialidades
$especialidades = [];
$rs = exec_query($conn, "SELECT es_codigo, es_descripcion FROM Especialidades ORDER BY es_descripcion");
while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
  $especialidades[] = $r;
}

// 2) Traer consultorios
$consultorios = [];
$rs = exec_query($conn, "SELECT co_codigo, co_descripcion FROM Consultorios ORDER BY co_descripcion");
while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
  $consultorios[] = $r;
}

// 3) Traer turnos
$turnos = [];
$rs = exec_query($conn, "SELECT tu_codigo, tu_descripcion, tu_horaini, tu_horafin FROM Turnos WHERE tu_flag='1'");
while ($t = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
  $turnos[] = $t;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Programación Médica | Clínica Zárate</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <!-- Bootstrap + SweetAlert2 + FontAwesome -->
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/js/all.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body, html { height:100%; margin:0; background:#f0f2f5; font-family:sans-serif; }
    .container-fluid { padding:1rem; }
    .glass { background: rgba(255,255,255,0.15); backdrop-filter: blur(12px);
             border-radius:12px; box-shadow:0 8px 32px rgba(0,0,0,0.1);
             padding:1.5rem; color:#333; }
    .page-header { margin-bottom:1rem; display:flex; align-items:center; gap:.5rem; }
    .table-wrapper { max-height:300px; overflow-y:auto; }
    .required::after { content:" *"; color:#d00; }
  </style>
</head>
<body>
<div class="container-fluid">
  <div class="page-header">
    <i class="fas fa-calendar-check fa-2x text-success"></i>
    <h2>Programación Médica</h2>
  </div>
  <div class="row g-4">
    <div class="col-lg-4"><div class="glass"><div id="datepicker"></div></div></div>
    <div class="col-lg-8"><div class="glass">
      <form id="progForm" class="needs-validation" novalidate>
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label">Código de Programación</label>
            <input type="text" id="pr_numero" name="pr_numero" class="form-control" readonly>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Fecha</label>
            <input type="date" class="form-control" name="pr_fecha" id="pr_fecha" required>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Tipo de Prog.</label>
            <select class="form-select" name="pr_tipo" id="pr_tipo" required>
              <option value="" disabled selected>-- Seleccione --</option>
              <option value="N">Normal</option>
              <option value="E">Extraordinaria</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Especialidad</label>
            <select class="form-select" name="pr_servicio" id="pr_servicio" required>
              <option value="" disabled selected>-- Seleccione --</option>
              <?php foreach($especialidades as $e): ?>
                <option value="<?= $e['es_codigo'] ?>"><?= htmlspecialchars($e['es_descripcion']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Médico</label>
            <select class="form-select" name="pr_medico" id="pr_medico" required>
              <option value="" disabled selected>-- primero especialidad --</option>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Consultorio</label>
            <select class="form-select" name="pr_consultorio" id="pr_consultorio" required>
              <option value="" disabled selected>-- Seleccione --</option>
              <?php foreach($consultorios as $c): ?>
                <option value="<?= $c['co_codigo'] ?>"><?= htmlspecialchars($c['co_descripcion']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-6">
            <label class="form-label required">Turno</label>
            <select id="pr_turno" name="pr_turno" class="form-select" required>
              <option value="" disabled selected>-- Seleccione --</option>
              <?php foreach($turnos as $t): $hi=substr($t['tu_horaini'],0,5); $hf=substr($t['tu_horafin'],0,5); ?>
                <option value="<?= $t['tu_codigo'] ?>" data-horaini="<?= $hi ?>" data-horafin="<?= $hf ?>"><?= htmlspecialchars($t['tu_descripcion']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="col-md-4">
            <label class="form-label required">Cupos</label>
            <input type="number" id="pr_cupos" name="pr_cupos" class="form-control" readonly required>
          </div>
          <div class="col-md-4">
            <label class="form-label required">Estado</label>
            <select class="form-select" name="pr_estado" id="pr_estado" required>
              <option value="" disabled selected>-- Seleccione --</option>
              <option value="A">Activo</option>
              <option value="I">Inactivo</option>
            </select>
          </div>
          <<div class="col-12 text-end">
          <button type="submit" class="btn btn-success" id="submitBtn">
            <i class="fas fa-save me-1"></i> Guardar
          </button>
          <a href="menu.php" class="btn btn-secondary ms-2">
            <i class="fas fa-arrow-left me-1"></i> Volver al Menú
          </a>
        </div>
      </form>
    </div></div>
  </div>
  <div class="row mt-4"><div class="col-12"><div class="glass table-wrapper">
    <table id="tblProgTable" class="table table-striped mb-0">
      <thead><tr><th>Fecha</th><th>Esp.</th><th>Med.</th><th>Cons.</th><th>Turno</th><th>Cupos</th><th>Estado</th><th>Acciones</th></tr></thead>
      <tbody id="tblProg"></tbody>
    </table>
    <nav><ul id="pagination" class="pagination justify-content-center mt-3"></ul></nav>
  </div></div></div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<link rel="stylesheet" href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css"/>
<script>
$(function(){
  let programList = [];
  let currentPage = 1;
  const rowsPerPage = 10;
  let editingMedicoId = null; // para saber qué médico seleccionar al editar

  // 1) Datepicker
  $("#datepicker").datepicker({
    dateFormat: "yy-mm-dd",
    onSelect(d){
      $("#pr_fecha").val(d);
      loadProgramaciones(d);
    }
  });

  // 2) Carga tabla y siguiente número
  function loadProgramaciones(fecha) {
    if (!fecha) return;
    $.getJSON("programacion_get.php", { fecha }, function(data){
      programList = data.programaciones;
      renderPage(1);
      $("#pr_numero").val(data.nextNum || "");
    })
    .fail(function(){
      Swal.fire({ icon:'error', title:'Error', text:'No se pudieron cargar las programaciones.' });
    });
  }

  // 3) Paginación y render
  function renderPagination() {
    const totalPages = Math.ceil(programList.length / rowsPerPage);
    if (totalPages < 2) return $('#pagination').html('');
    let html = `<li class="page-item ${currentPage===1?'disabled':''}">` +
               `<a class="page-link" href="#" data-page="${currentPage-1}">Anterior</a></li>`;
    for (let p=1; p<=totalPages; p++) {
      html += `<li class="page-item ${p===currentPage?'active':''}">` +
              `<a class="page-link" href="#" data-page="${p}">${p}</a></li>`;
    }
    html += `<li class="page-item ${currentPage===totalPages?'disabled':''}">` +
            `<a class="page-link" href="#" data-page="${currentPage+1}">Siguiente</a></li>`;
    $('#pagination').html(html);
  }

  function renderPage(page) {
    currentPage = page;
    const start = (page-1)*rowsPerPage;
    const slice = programList.slice(start, start + rowsPerPage);
    let rows = "";
    slice.forEach(item => {
      rows += `<tr>
        <td>${item.pr_fecha}</td>
        <td>${item.especialidad}</td>
        <td>${item.medico}</td>
        <td>${item.consultorio}</td>
        <td>${item.turno}</td>
        <td>${item.cupos}</td>
        <td>${item.estado}</td>
        <td><button class="btn btn-sm btn-outline-primary btn-edit" data-num="${item.pr_numero}">Editar</button></td>
      </tr>`;
    });
    $("#tblProg").html(rows);
    renderPagination();
  }

  $('#pagination').on('click', 'a.page-link', function(e){
    e.preventDefault();
    const p = Number($(this).data('page'));
    if (p >= 1 && p <= Math.ceil(programList.length/rowsPerPage)) {
      renderPage(p);
    }
  });

  // 4) Al cambiar especialidad, cargo médicos
  $("#pr_servicio").on("change", function(){
    const esp = $(this).val();
    if (!esp) {
      $("#pr_medico").html("<option>-- primero especialidad --</option>");
      $("#pr_cupos").val("");
      return;
    }
    $.getJSON("get_medicos.php", { es: esp }, function(data){
      let opts = "<option value='' disabled selected>-- Seleccione --</option>";
      data.forEach(m => {
        opts += `<option value="${m.me_codigo}" data-intervalo="${m.me_intervalo}">
                   ${m.me_nombres}
                 </option>`;
      });
      $("#pr_medico").html(opts);
      $("#pr_cupos").val("");
      // Si venimos de editar, seleccionamos el médico correcto
      if (editingMedicoId) {
        $("#pr_medico").val(editingMedicoId);
        editingMedicoId = null;
      }
    });
  });

  // 5) Recalcular cupos cuando cambien médico o turno
  $("#pr_medico, #pr_turno").on("change", function(){
    const intervalo = Number($('#pr_medico option:selected').data('intervalo'));
    if (!intervalo) {
      Swal.fire({ icon:'error', title:'¡Atención!', text:'El médico no tiene intervalo de atención configurado.' });
      return $("#pr_cupos").val("");
    }
    const hi = $('#pr_turno option:selected').data('horaini');
    const hf = $('#pr_turno option:selected').data('horafin');
    if (!hi || !hf) return $("#pr_cupos").val("");
    const toMin = hhmm => {
      const [h,m] = hhmm.split(':').map(Number);
      return h*60 + m;
    };
    const dur = toMin(hf) - toMin(hi);
    if (dur <= 0) return $("#pr_cupos").val("");
    $("#pr_cupos").val(Math.floor(dur / intervalo));
  });

  // 6) Editar: rellenar formulario
  $("#tblProg").on("click", ".btn-edit", function(){
    const num = $(this).data("num");
    const item = programList.find(i => i.pr_numero === num);
    if (!item) return;

    $("#pr_numero").val(item.pr_numero);
    $("#pr_fecha").val(item.pr_fecha);
    $("#pr_tipo").val(item.pr_tipo);
    $("#pr_servicio").val(item.pr_servicio);

    // Guardamos para que el change() siguiente seleccione el médico
    editingMedicoId = item.pr_medico;
    $("#pr_servicio").trigger("change");

    $("#pr_consultorio").val(item.pr_consultorio);
    $("#pr_turno").val(item.pr_turno);
    $("#pr_cupos").val(item.cupos);
    $("#pr_estado").val(item.pr_estado);

    $("#submitBtn")
      .removeClass("btn-success")
      .addClass("btn-primary")
      .text("Actualizar");
  });

  // 7) Si hay fecha inicial, cargamos
  const init = $("#pr_fecha").val();
  if (init) loadProgramaciones(init);

  // 8) Envío AJAX con validación
  $("#progForm").on("submit", function(e){
    e.preventDefault();
    this.classList.add("was-validated");
    if (!this.checkValidity()) return;
    $.post("programacion_save.php", $(this).serialize(), null, "json")
      .done(resp => {
        if (resp.success) {
          Swal.fire({ icon:"success", title:"¡Guardado!", text:resp.message })
            .then(() => window.location.href="menu.php");
        } else {
          Swal.fire({ icon:"error", title:"Error", text:resp.message });
        }
      })
      .fail((jq) => {
        Swal.fire({ icon:"error", title:"Error", text:jq.responseJSON?.message || "Fallo en la petición." });
      });
  });
});
</script>

</body>
</html>
