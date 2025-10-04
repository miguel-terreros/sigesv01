<?php
session_start();
if (!isset($_SESSION['usuario'])) {
  header("Location: ../index.php");
  exit();
}
include "../conexion.php";

// Endpoint AJAX para planes (IAFAS)
if (isset($_GET['action']) && $_GET['action']==='get_iafas') {
    header('Content-Type: application/json; charset=utf-8');
    $numhis = $_GET['numhis'] ?? '';
    $out = [];
    if ($numhis !== '') {
        $sql = "SELECT pl_codaseg, pl_desaseg, pl_codplan, pl_desplan 
                  FROM planes_historia 
                 WHERE pl_numhist = ?";
        $st = sqlsrv_query($conn, $sql, [$numhis]);
        if ($st) {
            while ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
                $out[] = $row;
            }
        }
    }
    echo json_encode($out);
    exit;
}

// recibimos programación
$fecha               = $_GET['fecha']            ?? date('Y-m-d');
$hora                = $_GET['hora']             ?? '';
$orden               = $_GET['numero']           ?? '';
$servicio_codigo     = $_GET['servicio_codigo']  ?? '';
$servicio_desc       = $_GET['servicio_desc']    ?? '';
$medico_codigo       = $_GET['medico_codigo']    ?? '';
$medico_desc         = $_GET['medico_desc']      ?? '';
$consultorio_codigo  = $_GET['consultorio_codigo'] ?? '';
$consultorio_desc    = $_GET['consultorio_desc']   ?? '';
$turno_codigo        = $_GET['turno_codigo']     ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Generar Cita en Consultorio</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
  <style>
    body { padding:1rem; background:#f8f9fa; }
    .form-section { background:#fff; padding:1rem; border-radius:6px; box-shadow:0 2px 6px rgba(0,0,0,0.1); max-width:1000px; margin:auto; }
    .form-header { margin-bottom:1rem; text-align: right; }
    .fieldset { margin-top:1rem; padding:1rem; border:1px solid #ddd; border-radius:4px; }
    .fieldset legend { width:auto; padding:0 .5rem; font-size:1rem; }
    #modalPaciente .modal-dialog { max-width:1200px; }
    #modalPaciente .modal-content { overflow-x:auto; }
  </style>
</head>
<body>
  <div class="form-section">
      <div class="form-header d-flex justify-content-between align-items-center">
        <!-- Etiqueta añadida -->
        <h5 class="mb-0">Generación de Citas</h5>

        <!-- Botón existente -->
        <button type="submit" form="frmCita" class="btn btn-success">
          <i class="fas fa-save"></i> Guardar
        </button>
      </div>

    <form id="frmCita" class="needs-validation" novalidate action="citas_save.php" method="POST">
       <input type="hidden" name="origen" value="agenda">
      <div class="row g-3">
        <div class="col-md-2">
          <label class="form-label">Fecha</label>
          <input type="date" name="ci_fechacita" class="form-control" readonly
                 value="<?= htmlspecialchars($fecha) ?>">
        </div>
        <div class="col-md-1">
          <label class="form-label">Hora</label>
          <input type="hidden" name="ci_horatencion" value="<?= htmlspecialchars($hora) ?>">
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars($hora) ?>">
        </div>
        <div class="col-md-1">
          <label class="form-label">Orden</label>
          <input type="number" name="ci_orden" class="form-control" readonly value="<?= htmlspecialchars($orden) ?>">
        </div>
        <div class="col-md-6">
          <label class="form-label">Médico</label>
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars($medico_desc) ?>">
          <input type="hidden" name="ci_medico" value="<?= htmlspecialchars($medico_codigo) ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">Turno</label>
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars($turno_codigo) ?>">
          <input type="hidden" name="ci_turno" value="<?= htmlspecialchars($turno_codigo) ?>">
        </div>
        <input type="hidden" name="ci_programacion" value="<?= htmlspecialchars($_GET['programacion'] ?? '') ?>">
        <input type="hidden" name="ci_cuenta" value="">
      </div>

      <div class="row g-3">
        <div class="col-md-3">
          <label class="form-label">Servicio Solicitado</label>
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars($servicio_desc) ?>">
          <input type="hidden" name="ci_servicio" value="<?= htmlspecialchars($servicio_codigo) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label">IAFAS</label>
          <select id="ci_iafas" name="ci_iafas" class="form-select">
            <option value="">-- Seleccione IAFAS --</option>
          </select>
        </div>
        <div class="col-md-3">
          <label class="form-label">Tipo de Paciente</label>
          <input type="text" id="ci_tipopac_display" class="form-control" readonly>
          <input type="hidden" name="ci_tipopac" id="ci_tipopac">
        </div>
        <div class="col-md-3">
          <label class="form-label">Consultorio</label>
          <input type="text" class="form-control" readonly value="<?= htmlspecialchars($consultorio_desc) ?>">
          <input type="hidden" name="ci_consultorio" value="<?= htmlspecialchars($consultorio_codigo) ?>">
        </div>
      </div>

      <div class="row g-3 mt-2">
        <div class="col-md-3">
          <label class="form-label">Buscar Paciente</label>
          <div class="input-group">
            <input type="text" id="ci_buscar" name="ci_buscar" class="form-control">
            <button type="button" id="btnBuscarPaciente" class="btn btn-outline-secondary">
              <i class="fas fa-search"></i>
            </button>
          </div>
        </div>
        <div class="col-md-2">
          <label class="form-label">Historia Clínica</label>
          <input type="text" id="ci_numhis" name="ci_numhis" class="form-control" readonly>
        </div>
        <div class="col-md-2">
          <label class="form-label">DNI</label>
          <input type="text" id="ci_numdoc" name="ci_numdoc" class="form-control" readonly>
        </div>
        <div class="col-md-1">
          <label class="form-label">Sexo</label>
          <input type="text" id="ci_sexo" name="ci_sexo" class="form-control" readonly>
        </div>
        <div class="col-md-1">
          <label class="form-label">Edad</label>
          <input type="text" id="ci_edad" name="ci_edad" class="form-control" readonly>
        </div>
        <div class="col-md-3">
          <label class="form-label">Motivo Atención</label>
          <select name="ci_observa" class="form-select" required>
            <option value="" disabled selected>-- Seleccione Motivo --</option>
            <option value="REEVALUACION">REEVALUACIÓN</option>
            <option value="CONSULTAEXTERNA">CONSULTA EXTERNA</option>
            <option value="URGENCIA">URGENCIA</option>
            <option value="INTERCONSULTA">INTERCONSULTA</option>
            <option value="OTROS">OTROS</option>
          </select>
          <div class="invalid-feedback">
            Debes seleccionar un motivo de atención.
          </div>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Apellidos y Nombres</label>
          <input type="text" id="ci_paciente" name="ci_paciente" class="form-control" readonly>
        </div>
        <div class="col-md-6">
          <label class="form-label">Titular</label>
          <input type="text" id="ci_titular" name="ci_titular" class="form-control" readonly>
        </div>
      </div>

      <div class="row g-3">
        <div class="col-md-6">
          <label class="form-label">Observación</label>
          <input type="text" name="ci_observa1" class="form-control">
        </div>
        <div class="col-md-6">
          <label class="form-label">Nº Autogenerado Autorización SITEDS</label>
          <input type="text" name="ci_observaciones" class="form-control">
        </div>
      </div>

      Usuario: <strong><?= htmlspecialchars($_SESSION['usuario']) ?></strong>
    </form>
  </div>

  <!-- Modal de consulta -->
  <div class="modal fade" id="modalPaciente" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-xl">
      <div class="modal-content">
        <div class="modal-header">
          <h5 class="modal-title">Seleccionar Paciente</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body p-0">
          <iframe id="pacientesFrame" class="w-100" style="height:600px;border:none" src=""></iframe>
        </div>
      </div>
    </div>
  </div>

  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
$(function(){
  // 1) Búsqueda de paciente
  $('#btnBuscarPaciente').on('click', function(){
    const q = $('#ci_buscar').val();
    $('#pacientesFrame')
      .attr('src', 'consultapaciente.php?mode=cita&q=' + encodeURIComponent(q));
    new bootstrap.Modal($('#modalPaciente')).show();
  });
  $('#ci_buscar').on('keypress', function(e){
    if (e.which === 13){
      e.preventDefault();
      $('#btnBuscarPaciente').click();
    }
  });

  // 2) Recibir datos del iframe de pacientes
  window.addEventListener('message', e => {
    if (e.data.action !== 'select') return;
    const d = e.data;
    $('#ci_paciente').val(d.paciente);
    $('#ci_sexo').val(d.hc_sexo);
    $('#ci_titular').val(d.hc_titular);
    $('#ci_numhis').val(d.hc_numhis);
    $('#ci_numdoc').val(d.hc_numdoc);

   // —–– DEBUG: ver qué recibes  
  console.log('Fecha de nacimiento recibida:', d.hc_fecnac);

  // —–– DIVIDIR Y PARSEAR  
  const raw = (d.hc_fecnac || '').trim();
  const parts = raw.split('/');
  if (parts.length === 3) {
    const day   = parseInt(parts[0], 10);
    const month = parseInt(parts[1], 10);
    const year  = parseInt(parts[2], 10);

    const today    = new Date();
    let age        = today.getFullYear() - year;
    const monthNow = today.getMonth() + 1;   // JS va 0–11
    const dayNow   = today.getDate();

    // —–– Si aún no ha cumplido este año, resto uno
    if (monthNow < month || (monthNow === month && dayNow < day)) {
      age--;
    }

    $('#ci_edad').val(age);
  } else {
    console.error('Formato inválido de fecha de nacimiento:', raw);
    $('#ci_edad').val('');
  }

    // 3) Cargar IAFAS
    $.getJSON('citas.php',{ action:'get_iafas', numhis:d.hc_numhis })
    .done(list => {
      const $sel = $('#ci_iafas').empty()
        .append('<option value="">-- Seleccione IAFAS --</option>');
      list.forEach(p => {
        $sel.append(`
          <option value="${p.pl_codaseg}"
                  data-desplan="${p.pl_desplan}">
            ${p.pl_desaseg}
          </option>`);
      });
      if (list.length){
        const first = list[0];
        $sel.val(first.pl_codaseg);
        const m = first.pl_desplan.match(/- (\d+)$/);
        const codeWithZeros = m ? m[1] : '';
        $('#ci_tipopac_display').val(first.pl_desplan);
        $('#ci_tipopac').val(codeWithZeros);
      }
    })
    .fail(()=>console.error('Error al cargar IAFAS'));

    bootstrap.Modal.getInstance($('#modalPaciente')).hide();
  });

  // 4) Cambio manual de IAFAS
  $('#ci_iafas').on('change', function(){
    const des = $(this).find('option:selected').data('desplan') || '';
    const m = des.match(/- (\d+)$/);
    const codeWithZeros = m ? m[1] : '';
    $('#ci_tipopac_display').val(des);
    $('#ci_tipopac').val(codeWithZeros);
  });

  // 5) Bootstrap form validation
  (function(){
    'use strict';
    const form = document.querySelector('.needs-validation');
    form.addEventListener('submit', function(event){
      if (!form.checkValidity()){
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
    }, false);
  })();

  // 6) Submit vía AJAX con SweetAlert y recarga parcial
  $('#frmCita').on('submit', function(e){
    e.preventDefault();
    if (!this.checkValidity()) return;

    // ✅ AÑADIR AQUÍ: asegurarse que el campo oculto exista
      if (!$('[name="ci_cuenta"]').length) {
        $('<input type="hidden" name="ci_cuenta" value="">').appendTo('#frmCita');
      }

    $.ajax({
      url: 'citas_save.php',
      type: 'POST',
      data: $(this).serialize(),
      dataType: 'json'
    })
    .done(res => {
      if (res.success){
        Swal.fire({
          icon: 'success',
          title: '¡Guardado exitoso!',
          showConfirmButton: false,
          timer: 800
        }).then(() => {
          // 1) Cerramos el modal de cita
          parent.bootstrap.Modal
            .getInstance(parent.document.getElementById('modalCita'))
            .hide();

          // 2) Averiguamos el progId expuesto por el padre
          const progId = parent.getSelectedProgId();
          console.log('Recargando citas para programacion:', progId);

          // 3) Llamamos a la función del padre para recargar la lista
          parent.loadAppointments(progId);
        });
      } else {
        Swal.fire('Error', res.message, 'error');
      }
    })
    .fail((xhr, status, err) => {
      console.error('AJAX Error:', status, err, xhr.responseText);
      Swal.fire('Error', 'No se pudo contactar al servidor', 'error');
    });
  });


});
</script>
</body>
</html>
