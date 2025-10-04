<?php
session_start();
if (!isset($_SESSION['usuario'])) {
  header("Location: ../index.php");
  exit();
}

// Router AJAX en la misma página
if (isset($_GET['action'])) {
  header('Content-Type: application/json; charset=utf-8');
  include "../conexion.php";
  function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) {
      http_response_code(500);
      die(json_encode(['error'=>print_r(sqlsrv_errors(),true)]));
    }
    return $st;
  }

  $action = $_GET['action'];
  switch ($action) {
    case 'get_services':
      $fecha = $_GET['fecha'] ?? null;
      $out = [];
      $rs = exec_query($conn,
        "SELECT DISTINCT p.pr_servicio AS servicio_id, e.es_descripcion AS descripcion
           FROM Programacion p
           JOIN Especialidades e ON p.pr_servicio = e.es_codigo
          WHERE CAST(p.pr_fecha AS DATE)=CAST(? AS DATE)",
        [$fecha]
      );
      while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
        $out[] = $r;
      }
      echo json_encode($out);
      break;

    case 'get_doctors':
      $fecha = $_GET['fecha'] ?? null;
      $serv  = $_GET['servicio'] ?? '';
      $out = [];
      $rs = exec_query($conn,
        "SELECT DISTINCT
           p.pr_numero       AS programacion_id,
           p.pr_medico       AS medico_id,
           m.me_nombres      AS nombre,
           p.pr_consultorio  AS consultorio_id,
           p.pr_turno        AS turno_id,
           c.co_descripcion  AS consultorio
         FROM Programacion p
         JOIN Medicos      m ON p.pr_medico      = m.me_codigo
         JOIN Consultorios c ON p.pr_consultorio = c.co_codigo
        WHERE CAST(p.pr_fecha AS DATE)=CAST(? AS DATE)
          AND p.pr_servicio = ?",
        [$fecha, $serv]
      );
      while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
        $out[] = $r;
      }
      echo json_encode($out);
      break;

      case 'get_appointments':
        $progId = $_GET['programacion'] ?? '';
        $map = [];
        $rs2 = exec_query($conn,
          "SELECT
            c.ci_orden     AS slot_num,
            c.ci_numhist   AS historia,
            LTRIM(h.hc_apepat)+' '+LTRIM(h.hc_apemat)+' '+LTRIM(h.hc_nombre) AS paciente,
            c.ci_cuenta    AS cuenta,
            a.ae_desc      AS iafa,
            c.ci_observa   AS motivo,
            c.ci_observa1  AS observacion,
            ta.ta_codi     AS tipoCliente,  
            a.ae_codi      AS iafaCodigo,
            c.ci_estado    AS estado
          FROM Citas c
          INNER JOIN tipo_asegurado ta ON ta.ta_codi = c.ci_tipopac
          INNER JOIN Aseguradora a ON ta.ta_aseguradora = a.ae_codi
          INNER JOIN Historias h ON h.hc_numhis = c.ci_numhist
          WHERE c.ci_programacion = ?",
          [$progId]
        );
        while ($c = sqlsrv_fetch_array($rs2, SQLSRV_FETCH_ASSOC)) {
          // 🔒 Omitir las citas con estado 'E' (anuladas)
          if (isset($c['estado']) && $c['estado'] === 'E') continue;
          $map[intval($c['slot_num'])] = $c;
        }

        $slots = [];
        $rs = exec_query($conn,
          "SELECT t.tu_horaini AS horaini,
                  t.tu_horafin AS horafin,
                  m.me_intervalo AS intervalo,
                  p.pr_cupos   AS cupos
            FROM Programacion p
            JOIN Turnos  t ON p.pr_turno = t.tu_codigo
            JOIN Medicos m ON p.pr_medico = m.me_codigo
            WHERE p.pr_numero = ?",
          [$progId]
        );
        if ($row = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
          list($h1, $m1) = explode(':', $row['horaini']);
          list($h2, $m2) = explode(':', $row['horafin']);
          $start    = intval($h1)*60 + intval($m1);
          $end      = intval($h2)*60 + intval($m2);
          $interval = intval($row['intervalo']);
          $count    = intval($row['cupos']);
          $num      = 1;
          for ($t = $start; $t + $interval <= $end && $num <= $count; $t += $interval, $num++) {
            $HH = str_pad(floor($t/60), 2, '0', STR_PAD_LEFT);
            $MM = str_pad($t%60, 2, '0', STR_PAD_LEFT);
            $slot = ['numero'=>$num, 'hora'=>"{$HH}:{$MM}"];
            if (isset($map[$num])) {
              $slot['cita'] = $map[$num];
            }
            $slots[] = $slot;
          }
        }
        echo json_encode($slots);
        break;

      case 'delete_appointment':
        $prog  = $_GET['programacion'] ?? '';
        $orden = $_GET['orden']        ?? '';
    
        // Intentamos anular sólo si no tiene cuenta
        $stmt = exec_query($conn,
          "UPDATE Citas
             SET ci_estado = 'E'
           WHERE ci_programacion = ?
             AND ci_orden = ?
             AND (ci_cuenta IS NULL OR ci_cuenta = '')",
          [$prog, $orden]
        );
        $rows = sqlsrv_rows_affected($stmt);
        // Si no se afectó ninguna fila, es porque ya tenía cuenta
        echo json_encode([
          'success' => true,
          'removed' => ($rows > 0)
        ]);
        break;

    default:
      http_response_code(400);
      echo json_encode(['error'=>'Action desconocida']);
  }
  exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Agenda de Citas | Clínica Zárate</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <link href="https://code.jquery.com/ui/1.13.2/themes/base/jquery-ui.css" rel="stylesheet"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
  body, html {
    height: 100%;
    margin: 0;
    background: #eee;
    font-family: sans-serif;
  }

  .glass {
    background: rgba(255, 255, 255, 1);
    backdrop-filter: blur(8px);
    border-radius: 8px;
    padding: 1rem;
    margin-bottom: 1rem;
  }

  .calendar {
    padding: 5px;
    background: rgba(255, 255, 255, 0.25);
    border-radius: 6px;
  }

  .list-box {
    height: 200px;
    overflow-y: auto;
    background: rgba(255, 255, 255, 0.6);
    border: 1px solid #ccc;
    border-radius: 4px;
    padding: .5rem;
  }

  .service-item,
  .doctor-item {
    display: block;
    padding: .5rem;
    margin-bottom: .25rem;
    color: #0d6efd;
    background: rgba(13, 110, 253, 0.05);
    border-radius: 4px;
    cursor: pointer;
    transition: background .2s, transform .1s;
    text-decoration: none;
  }

  .service-item:hover,
  .doctor-item:hover {
    background: rgba(13, 110, 253, 0.15);
    transform: translateX(4px);
  }

  #table-appointments tr {
    cursor: pointer;
    transition: background .2s, transform .1s;
  }

  #table-appointments tr:hover {
    background: rgba(0, 0, 0, 0.05);
    transform: translateX(4px);
  }

  /* ✅ Layout responsive grid para la agenda */
  .agenda-grid {
    display: grid;
    grid-template-columns: 1fr 1fr 2fr;
    gap: 1rem;
  }

  /* ✅ Adaptación para tablets */
  @media (max-width: 992px) {
    .agenda-grid {
      grid-template-columns: 1fr 1fr;
    }
  }

  /* ✅ Adaptación para celulares */
  @media (max-width: 576px) {
    .agenda-grid {
      grid-template-columns: 1fr;
    }

    .list-box {
      height: auto;
      max-height: 300px;
    }

    .glass {
      padding: 0.75rem;
    }

    .service-item, .doctor-item {
      font-size: 0.95rem;
    }

    #table-appointments {
      font-size: 0.9rem;
    }
  }
</style>

</head>
<body>
  <div class="p-3 d-flex flex-column" style="height:100vh">
    <!-- Cabecera -->
    <div class="d-flex flex-column flex-md-row align-items-start align-items-md-center mb-3 gap-2">
      <h5 class="me-auto text-success">Cita Médica</h5>
      <div class="d-flex flex-column flex-sm-row gap-2 text-muted small">
        <div>Servicio: <strong id="header-service">—</strong></div>
        <div>Médico: <strong id="header-doctor">—</strong></div>
        <div>Consultorio: <strong id="header-room">—</strong></div>
      </div>
    </div>

    <!-- Cuerpo de la Agenda -->
    <div class="row flex-fill g-3">
      <!-- Columna izquierda -->
      <div class="col-lg-4 d-flex flex-column">
        <div class="glass calendar mb-2">
          <div id="agenda-datepicker"></div>
        </div>

        <div class="glass flex-grow-1 mb-2">
          <h6>Servicio Programado</h6>
          <div class="list-box" id="list-services"></div>
        </div>

        <div class="glass flex-grow-1">
          <h6>Médico Programado</h6>
          <div class="list-box" id="list-doctors"></div>
        </div>
      </div>

      <!-- Columna derecha -->
      <div class="col-lg-8 d-flex flex-column">
        <div class="glass flex-fill overflow-auto">
          <table class="table table-sm mb-0">
            <thead class="table-light text-nowrap">
              <tr>
                <th>Nº</th><th>Hora</th><th>Historia</th><th>Paciente</th>
                <th>Cuenta</th><th>IAFA</th><th>Motivo</th><th>Observación</th><th></th>
              </tr>
            </thead>
            <tbody id="table-appointments"></tbody>
          </table>
        </div>

        <!-- Instrucciones -->
        <div class="mt-2 text-center small text-danger">
          <strong>ENTER / DOBLE CLICK</strong> = Generar Cita &nbsp;&nbsp;
          <strong>Supr / DEL</strong> = Eliminar Cita
        </div>

        <!-- Botones -->
        <div class="mt-2 text-center d-grid d-sm-flex justify-content-sm-center gap-2">
          <a href="menu.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-1"></i> Volver al Menú
          </a>
          <button id="btn-consultar" class="btn btn-info">
            <i class="fas fa-list-alt me-1"></i> Consultar Citados
          </button>
          <button id="btn-adicionales" class="btn btn-warning">
            <i class="fas fa-plus-circle me-1"></i> Adicionales
          </button>
          <button id="btn-extras" class="btn btn-dark">
            <i class="fas fa-ellipsis-h me-1"></i> Extras
          </button>
        </div>
      </div>
    </div>
  </div>


<!-- Modal para generar/editar Cita -->
<div class="modal fade" id="modalCita" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered modal-xl">
    <div class="modal-content">
      <div class="modal-body p-0">
        <iframe id="citasFrame" class="w-100" style="height:600px;border:none"></iframe>
      </div>
    </div>
  </div>
</div>
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script>
  $.ajaxSetup({ cache: false });

  let selectedDate, selectedService, selectedDoctor, selectedProgId = null;

  // Defino aquí la firma de loadAppointments para exponerla en window,
  // pero la implementación real la "inyectaremos" más abajo.
  window.loadAppointments = function(progId) {
    console.error('loadAppointments aún no inicializado');
  };
  window.getSelectedProgId = () => selectedProgId;

  $(function(){
    // Limpiar listas al cargar
    $('#list-services,#list-doctors,#table-appointments').empty();
    $('#header-service,#header-doctor,#header-room').text('—');

    // Selector de fecha
    $('#agenda-datepicker').datepicker({
      dateFormat:'yy-mm-dd',
      onSelect(date){
        selectedDate = date;
        selectedService = selectedDoctor = selectedProgId = null;
        $('#list-services,#list-doctors,#table-appointments').empty();
        $('#header-service,#header-doctor,#header-room').text('—');
        loadServices(date);
      }
    });

    // Carga servicios
    function loadServices(fecha){
      $('#list-services').html('Cargando…');
      $.getJSON('agenda_citas.php',{ action:'get_services', fecha })
        .done(data => {
          if (!data.length) {
            return $('#list-services').html('<div class="text-muted">No hay servicios</div>');
          }
          let html = '';
          data.forEach(s =>
            html += `<a href="#" class="service-item" data-id="${s.servicio_id}">
                       ${s.descripcion}
                     </a>`
          );
          $('#list-services').html(html);
        })
        .fail(() => $('#list-services').html('<div class="text-danger">Error servicios</div>'));
    }

    // Click en servicio
    $('#list-services').on('click', '.service-item', function(e){
      e.preventDefault();
      selectedService = $(this).data('id');
      selectedProgId = null;
      $(this).addClass('bg-primary text-white')
             .siblings().removeClass('bg-primary text-white');
      $('#header-service').text($(this).text());
      $('#list-doctors,#table-appointments').empty();

      $.getJSON('agenda_citas.php', {
        action: 'get_doctors',
        fecha: selectedDate,
        servicio: selectedService
      })
      .done(data => {
        if (!data.length) {
          return $('#list-doctors').html('<div class="text-muted">Sin médicos</div>');
        }
        let html = '';
        data.forEach(m =>
          html += `<a href="#" class="doctor-item"
                     data-id="${m.medico_id}"
                     data-prog="${m.programacion_id}"
                     data-room-id="${m.consultorio_id}"
                     data-room="${m.consultorio}"
                     data-turno="${m.turno_id}">
                     ${m.nombre}
                   </a>`
        );
        $('#list-doctors').html(html);
      })
      .fail(() => $('#list-doctors').html('<div class="text-danger">Error médicos</div>'));
    });

    // Click en médico
    $('#list-doctors').on('click', '.doctor-item', function(e){
      e.preventDefault();
      selectedDoctor  = $(this).data('id');
      selectedProgId  = $(this).data('prog');
      $('#header-room').text($(this).data('room'));
      $('#header-doctor').text($(this).text());
      $('.doctor-item').removeClass('bg-primary text-white');
      $(this).addClass('bg-primary text-white');
      loadAppointments(selectedProgId);
    });

    // Implementación real de loadAppointments, ahora sí disponible en window
    window.loadAppointments = function(progId){
      $('#table-appointments').html(
        '<tr><td colspan="9" class="text-center">Cargando…</td></tr>'
      );
      $.getJSON('agenda_citas.php', {
        action:       'get_appointments',
        programacion: progId,
        _:            Date.now()
      })
      .done(slots => {
        if (!slots.length) {
          return $('#table-appointments').html(
            '<tr><td colspan="9" class="text-center text-muted">Sin horarios</td></tr>'
          );
        }
        // Creamos las filas con data-attributes extra
        $('#table-appointments').empty();
        slots.forEach(s => {
          if (s.cita) {
            const cls = s.cita.cuenta?.trim() !== '' ? 'table-success' : 'table-info';
            const $row = $(`
              <tr
                data-hora="${s.hora}"
                data-historia="${s.cita.historia}"
                data-iafa="${s.cita.iafa}"
                data-iafa-codigo="${s.cita.iafaCodigo}"  
                data-condicion="${s.cita.condicion||''}"
                data-tipocliente="${s.cita.tipoCliente}"
                class="${cls}">
                <td>${s.numero}</td>
                <td>${s.hora}</td>
                <td>${s.cita.historia}</td>
                <td>${s.cita.paciente}</td>
                <td>${s.cita.cuenta||''}</td>
                <td>${s.cita.iafa}</td>
                <td>${s.cita.motivo}</td>
                <td>${s.cita.observacion}</td>
                <td></td>
              </tr>`);
            $('#table-appointments').append($row);
          } else {
            $('#table-appointments').append(`
              <tr data-hora="${s.hora}">
                <td>${s.numero}</td>
                <td>${s.hora}</td>
                <td colspan="7"></td>
              </tr>`);
          }
        });
      })
      .fail(jq => {
        const msg = jq.responseJSON?.error || 'Error citas';
        $('#table-appointments').html(
          `<tr><td colspan="9" class="text-danger text-center">${msg}</td></tr>`
        );
      });
    };

    // Selección de fila
    $('#table-appointments').on('click','tr', function(){
      $('#table-appointments tr').removeClass('table-active');
      $(this).addClass('table-active');
    });

    // Delete para eliminar cita
    $(document).on('keydown', function(e){
      if (e.key !== 'Delete') return;
      const $row = $('#table-appointments tr.table-active');
      if (!$row.length) return;
      const numero = $row.find('td').eq(0).text().trim();
      if (!numero) return;

      Swal.fire({
        title: '¿Desea eliminar esta cita?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar'
      }).then(res => {
        if (!res.isConfirmed) return;
        $.getJSON('agenda_citas.php', {
          action:       'delete_appointment',
          programacion: selectedProgId,
          orden:        numero,
          _:            Date.now()
        })
        .done(res => {
          if (res.success && res.removed) {
            Swal.fire({ icon:'success', title:'Cita eliminada', timer:800, showConfirmButton:false });
            loadAppointments(selectedProgId);
          } else if (res.success) {
            Swal.fire({
              icon:'info',
              title:'No se puede eliminar',
              text:'Esta cita ya tiene número de cuenta.'
            });
          } else {
            Swal.fire('Error','No se pudo eliminar','error');
          }
        })
        .fail(()=> Swal.fire('Error','No se pudo contactar al servidor','error'));
      });
    });

    // Doble-click: abrir detalle o nueva cita
    $('#table-appointments').on('dblclick', 'tr', function(){
      const $row = $(this);
      const numero = $row.find('td').eq(0).text().trim();
      const hora   = $row.data('hora');
      if (!numero) return;

      const historiaNum = $row.data('historia');
      const iafaDesc    = $row.data('iafa');
      const iafaCodigo  = $row.data('iafa-codigo');  // ✅ solo una vez
      const condicion   = $row.data('condicion');
      const tipoCliente = $row.data('tipocliente');
      console.log('tipoCliente:', tipoCliente);
      console.log('IAFA Código:', iafaCodigo);
      const motivo      = $row.find('td').eq(6).text().trim();
      const observacion = $row.find('td').eq(7).text().trim();

      const $sel = $('.doctor-item.bg-primary');
      const commonQs = {
        fecha:    selectedDate,
        hora, numero,
        motivo, observacion,
        historia: historiaNum,
        iafa:     iafaDesc,
        tipotarifa: iafaCodigo,
        tipoCliente,
        condicion,
        servicio_codigo:    selectedService,
        servicio_desc:      $('#header-service').text().trim(),
        medico_codigo:      selectedDoctor,
        medico_desc:        $('#header-doctor').text().trim(),
        consultorio_codigo: $sel.data('room-id'),
        consultorio_desc:   $sel.data('room'),
        turno_codigo:       $sel.data('turno'),
        programacion:       selectedProgId
      };

      let url = ($row.hasClass('table-info')||$row.hasClass('table-success'))
        ? 'citadetalle.php?' + $.param(commonQs)
        : 'citas.php?'      + $.param(commonQs);

      if (url.startsWith('citadetalle.php')) {
        window.open(url, '_blank');
      } else {
        $('#citasFrame').attr('src', url + '&_=' + Date.now());
        new bootstrap.Modal($('#modalCita')).show();
      }
    });

  }); // fin de $(function)
</script>
</body>
</html>