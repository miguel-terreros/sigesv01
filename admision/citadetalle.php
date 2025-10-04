    <?php
    session_start();
    if (!isset($_SESSION['usuario'])) {
      header('Location: ../index.php');
      exit;
    }
    // Conexión (una sola vez)
    include "../conexion.php";

    if (!$conn) {
      die('No hay conexión');
    }
    // Leer valor del parámetro IGV
    $sqlIGV = "SELECT pr_valpar FROM parametros WHERE pr_codpar = 'IGV'";
    $stmtIGV = sqlsrv_query($conn, $sqlIGV);
    $rowIGV = sqlsrv_fetch_array($stmtIGV, SQLSRV_FETCH_ASSOC);
    $valor_igv = isset($rowIGV['pr_valpar']) ? floatval($rowIGV['pr_valpar']) : 0;

    // Pre-cargamos los valores que vienen en la URL
    $programacion       = $_GET['programacion']         ?? '';
    $fecha              = $_GET['fecha']                ?? date('Y-m-d');
    $hora               = $_GET['hora']                 ?? '';
    $orden              = $_GET['numero']               ?? '';
    $servicioSolicitado = $_GET['servicio_desc']        ?? '';
    $medicoTratante     = $_GET['medico_desc']          ?? '';
    $codigoMedico       = $_GET['medico_codigo']        ?? '000';
    $consultorioDesc    = $_GET['consultorio_desc']     ?? '';
    $consultoriocodigo  = $_GET['consultorio_codigo']   ?? '';
    $motivo             = $_GET['motivo']               ?? '';
    $historiaNum        = $_GET['historia']             ?? '';
    $iafaDesc           = $_GET['iafa']                 ?? '';
    $iafaCodigo         = $_GET['tipotarifa']           ?? '';
    $condicion          = $_GET['condicion']            ?? '';
    $codigoPlan         = $_GET['tipoCliente']          ?? '';
    $planCliente        = $codigoPlan;

    // Consultar fecha de nacimiento
    $fechaNacimiento = '';
    if ($historiaNum) {
        $sql = "SELECT hc_fecnac FROM Historias WHERE hc_numhis = ?";
        $stmt = sqlsrv_query($conn, $sql, [$historiaNum]);
        if ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            if (!empty($row['hc_fecnac'])) {
                $fechaNacimiento = $row['hc_fecnac']; // ya viene como texto
            }
        }
    }
    // Consultar dni
    $dni = '';
    if ($historiaNum) {
      $sqlDNI = "SELECT hc_numdoc FROM Historias WHERE hc_numhis = ?";
      $stmtDNI = sqlsrv_query($conn, $sqlDNI, [$historiaNum]);
      if ($stmtDNI && ($rowDNI = sqlsrv_fetch_array($stmtDNI, SQLSRV_FETCH_ASSOC))) {
        $dni = $rowDNI['hc_numdoc'] ?? '';
      }
    }
    // Consulta medico
      $opcionesMedicos = '';
      $sqlMedicos = "SELECT me_codigo, me_nombres FROM medicos ORDER BY me_nombres";
      $stmtMedicos = sqlsrv_query($conn, $sqlMedicos);
      if ($stmtMedicos) {
        while ($med = sqlsrv_fetch_array($stmtMedicos, SQLSRV_FETCH_ASSOC)) {
          $codigo = trim($med['me_codigo']);
          $nombre = trim($med['me_nombres']);
          $opcionesMedicos .= "<option value=\"$codigo\" title=\"$nombre\">$nombre</option>";
        }
      }
     // consulta turno
      $codigoTurno = '';
      $sql = "SELECT pr_turno FROM Programacion WHERE pr_numero = ?";
      $stmt = sqlsrv_query($conn, $sql, [$programacion]);
      if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $codigoTurno = $row['pr_turno'];
      }

      // Traemos fecha de nacimiento y condición del paciente
      $sql = "
        SELECT h.hc_fecnac,
              ca.cd_descrip AS condicionPaciente
          FROM Historias h
          JOIN Condicion_asegurado ca ON ca.cd_codi = h.hc_condicion
        WHERE h.hc_numhis = ?
      ";
      $params = [ $historiaNum ];
      $stmt = sqlsrv_query($conn, $sql, $params);
      if ($stmt && $row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
        $condicion = trim($row['condicionPaciente']);
        $fechaNacRaw = $row['hc_fecnac'];

        $hoy = new DateTime();

        if ($fechaNacRaw instanceof DateTime) {
          $nac = $fechaNacRaw;
        } else {
          // Intentar formato d/m/Y (por si viene como string tipo "25/01/1963")
          $nac = DateTime::createFromFormat('d/m/Y', $fechaNacRaw);
          if (!$nac) {
            // Intentar como Y-m-d
            $nac = DateTime::createFromFormat('Y-m-d', $fechaNacRaw);
          }
          if (!$nac) {
            throw new Exception("Formato de fecha inválido en fecha de nacimiento: $fechaNacRaw");
          }
        }

        $edad = $hoy->diff($nac)->y;
      } else {
        $edad = '';
      }


    // Ahora cargamos los planes según $tipoCliente
    $sqlPlanes = "
      SELECT ta_codi AS codigo,
            ta_desc AS descripcion
        FROM tipo_asegurado
      WHERE ta_codi  = ?
        AND ta_flag = 1
      ORDER BY ta_desc
    ";
    $paramsPlanes = [ $codigoPlan ];

    $stmtPlanes   = sqlsrv_query($conn, $sqlPlanes, $paramsPlanes);
    if (!$stmtPlanes) {
      die('Error planes: '.print_r(sqlsrv_errors(),true));
    }
    $planes = [];
    while ($pl = sqlsrv_fetch_array($stmtPlanes, SQLSRV_FETCH_ASSOC)) {
      $planes[] = $pl;
    }
    $planDescripcion = '';
    foreach ($planes as $pl) {
        if ($pl['codigo'] === $planCliente) {
            $planDescripcion = $pl['descripcion'];
            break;
        }
    }

    // --- Traer nombre completo, titular y autogenerado SITEDS para esta cita
    $sqlDatos = "
      SELECT 
        LTRIM(h.hc_apepat)+' '+LTRIM(h.hc_apemat)+' '+LTRIM(h.hc_nombre) AS nombreCompleto,
        h.hc_titular              AS titular,
        c.ci_observaciones   AS autogSITEDS
      FROM Citas c
      JOIN Historias h 
        ON h.hc_numhis = c.ci_numhist
      WHERE 
        c.ci_programacion = ? 
        AND c.ci_orden     = ?
    ";
    $paramsDatos = [ $programacion /* de tu $_GET['programacion'] */, $orden ];
    $stmtDatos = sqlsrv_query($conn, $sqlDatos, $paramsDatos);
    if( $stmtDatos && $r = sqlsrv_fetch_array($stmtDatos, SQLSRV_FETCH_ASSOC) ){
      $nombreCompleto = $r['nombreCompleto'];
      $titular        = $r['titular'];
      $autogSITEDS    = $r['autogSITEDS'];
    } else {
      $nombreCompleto = $titular = $autogSITEDS = '';
    }
    //verificacion de cuenta
    $sqlCuenta = "SELECT ci_cuenta FROM Citas WHERE ci_programacion = ? AND ci_orden = ?";
    $stmtCuenta = sqlsrv_query($conn, $sqlCuenta, [$programacion, $orden]);
    $cuenta = '';
    if ($stmtCuenta && $rowCuenta = sqlsrv_fetch_array($stmtCuenta, SQLSRV_FETCH_ASSOC)) {
      $cuenta = $rowCuenta['ci_cuenta'];
      if ($cuenta === '0000000000') $cuenta = '';
    }
    // consulta de condicones especiales
    $sqlCondiciones = "SELECT ci_cp, ci_control, ci_ch, ci_laten, ci_caren FROM Citas WHERE ci_programacion = ? AND ci_orden = ?";
    $stmtCond = sqlsrv_query($conn, $sqlCondiciones, [$programacion, $orden]);

    $ci_cp = $ci_control = $ci_ch = $ci_laten = $ci_caren = 0; // valores por defecto

    if ($stmtCond && $rowCond = sqlsrv_fetch_array($stmtCond, SQLSRV_FETCH_ASSOC)) {
      $ci_cp      = $rowCond['ci_cp']      ?? 0;
      $ci_control = $rowCond['ci_control'] ?? 0;
      $ci_ch      = $rowCond['ci_ch']      ?? 0;
      $ci_laten   = $rowCond['ci_laten']   ?? 0;
      $ci_caren   = $rowCond['ci_caren']   ?? 0;
    }
?>       
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Detalle de Cita | Clínica Zárate</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <style>
    body, html {
      /* allow vertical expansion */
      min-height: 100%;
      margin: 0;
      background: #f5f5f5;
      font-family: sans-serif;
      font-size: 0.84rem;
    }
    .form-container {
      max-width: 1100px;
      margin: 1rem auto;
      background: #fff;
      padding: 1rem;
      border-radius: 6px;
      box-shadow: 0 0 8px rgba(0,0,0,0.1);
      /* Ajuste de altura para ocupar casi toda la ventana */
      height: 90vh;
      overflow-y: auto;
    } 
    .form-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 1rem; }
    .form-header h4 { margin: 0; }
    .section {
      margin-bottom: 0.75rem;
    }
    label { font-weight: 600; margin-bottom: 0; }

        /* Controlar ancho de columnas en la tabla de servicios */
    .col-codigo   { width: 60px; }
    .col-desc     { width: 250px; }
    .col-precio   { width: 60px; }
    .col-copvar   { width: 50px; }
    .col-copfijo  { width: 50px; }
    .col-dscto    { width: 40px; }
    .col-cant     { width: 40px; }
    .col-monto    { width: 60px; }
    .col-medico   { width: 150px; }
    .col-usuario  { width: 90px; } 
    .col-eliminar { width: 10px; }
  </style>
</head>
<body>
  <form id="formCita" method="post" action="citas_save.php">
      <input type="hidden" name="origen" value="detalle">
      <input type="hidden" name="ci_programacion" value="<?= htmlspecialchars($programacion) ?>">
      <div class="form-container">
        <div class="form-header">
          <h4>Detalle de Cita</h4>
            <div>            
              <div class="mb-3">
              <button type="submit" id="btnGuardar" class="btn btn-success"><i class="fas fa-save"></i> Guardar</button>
              <button id="btnHistoria" class="btn btn-success">📄 Historia Clínica</button>
              <button type="button" id="btnOrdenAtencion" class="btn btn-warning"> <i class="fas fa-file-pdf"></i> Orden de Atención</button>
            </div>
        </div>
      </div>

    <!-- Primera fila -->
      <div class="row section align-items-end">
        <div class="col-md-2">
          <label for="fecha">Fecha</label>
          <input type="date" class="form-control" id="fecha" name="ci_fechacita" value="<?= htmlspecialchars($fecha) ?>" >
        </div>
        <div class="col-md-2">
          <label for="hora">Hora Aproximada</label>
          <input type="time" class="form-control" id="hora" name="ci_horatencion" value="<?= htmlspecialchars($hora) ?>" >
        </div>
        <div class="col-md-1">
          <label for="orden">Nro. de Orden</label>
          <input type="number" class="form-control" id="orden" name="ci_orden" readonly value="<?= htmlspecialchars($orden) ?>" >
        </div>
        <div class="col-md-1 text-center">
          <label for="asistio">Acudió</label><br>
          <input type="checkbox" class="form-check-input" id="asistio">
        </div>
        <div class="col-md-3">
          <label for="motivo">Motivo Atención</label>
          <input type="text" class="form-control" id="motivo" name="ci_observa" value="<?= htmlspecialchars($motivo) ?>">
        </div>
        <div class="col-md-3"> 
          <label for="cuenta">Nro. de Cuenta</label>
          <input type="text" name="ci_cuenta" id="cuenta" class="form-control" readonly value="<?= htmlspecialchars($cuenta) ?>">
          <input type="hidden" id="ci_cuenta" value="<?= $ci_cuenta ?>">
        </div>
      </div>
      <hr>

      <!-- Segunda sección: Servicio, Médico, Historia -->
      <div class="row section align-items-center">
        <div class="col-md-4 d-flex align-items-center">
          <label for="servicioSolicitado" class="me-2">Servicio Solicitado</label>
          <input type="text" class="form-control" id="servicioSolicitado" name="servicio_desc" readonly value="<?= htmlspecialchars($servicioSolicitado) ?>">
          <input type="hidden" name="ci_servicio" value="<?= htmlspecialchars($_GET['servicio_codigo'] ?? '') ?>">
        </div>
        <div class="col-md-4 d-flex align-items-center">
          <label for="medico" class="me-2">Médico Tratante</label>
          <input type="text" class="form-control" id="medico" name="medico_desc" readonly value="<?= htmlspecialchars($medicoTratante) ?>">
          <input type="hidden" name="ci_medico" id="ci_medico" value="<?= htmlspecialchars($codigoMedico) ?>">
        </div>
        <div class="col-md-4 d-flex align-items-center">
          <label for="historia" class="me-2">Historia Clínica</label>
          <input type="text" class="form-control" id="historia" name="ci_numhis" readonly value="<?= htmlspecialchars($historiaNum) ?>">
          <input type="hidden" id="historia" value="<?= $numhist ?>">
        </div>
      </div>
      <div class="row section align-items-center">
        <div class="col-md-4 d-flex align-items-center">
          <label for="consultorio" class="me-2">Consultorio</label>
            <input type="text" class="form-control" id="consultorio"  readonly value="<?= htmlspecialchars($consultorioDesc) ?>">
            <input type="hidden" id="consultorio_codigo" name="ci_consultorio" value="<?= htmlspecialchars($consultoriocodigo) ?>">
            <input type="hidden" name="ci_fnacim" value="<?= htmlspecialchars($fechaNacimiento ?? '') ?>">
      </div>

      <div class="col-md-4 d-flex align-items-center">
          <label for="tarifario" class="me-2">Tarifario Asignado</label>
          <input type="text" class="form-control" id="tarifario" name="ci_iafa" readonly value="<?= htmlspecialchars($iafaDesc) ?>">
          <input type="hidden" id="tarifa_codigo" name="ci_codiafa" value="<?= htmlspecialchars($iafaCodigo) ?>">
        </div>
        <div class="col-md-4"></div>
      </div>
      <hr>

    <!-- Tercera sección: Plan / Condición / Edad / Sexo -->
    <div class="row section align-items-center">
      <div class="col-md-5 d-flex align-items-center">
        <label for="plan" class="me-2">Plan</label>
        <input type="text" class="form-control flex-grow-1" name="ci_tipopacdesc" id="ci_tipopacdesc" readonly value="<?= htmlspecialchars($planDescripcion) ?>">
        <input type="hidden" name="ci_tipopac" value="<?= htmlspecialchars($codigoPlan) ?>">
      </div>

        <div class="col-md-3 d-flex align-items-center">
          <label for="condicion" class="me-2">Condición</label>
        <input type="text" class="form-control" id="condicion" name="ci_condicion" readonly value="<?= htmlspecialchars($condicion) ?>">
        </div>
        <div class="col-md-2 d-flex align-items-center">
          <label for="edad" class="me-1">Edad</label>
          <input type="number" class="form-control" id="edad" name="ci_edad" readonly value="<?= htmlspecialchars($edad) ?>">
        </div>
        <div class="col-md-2 d-flex align-items-center">
          <label for="sexo" class="me-2">Sexo</label>
          <select class="form-select flex-grow-1" id="sexo" name="ci_sexo">
            <option value="M">M</option>
            <option value="F">F</option>
          </select>
        </div>
      </div>

    <!-- cuarta sección: datos paciente y checkboxes --> 
    <div class="row section align-items-center">
      <!-- Izquierda (6 columnas): datos paciente con grid uniforme -->
      <div class="col-md-6">
        <div class="row mb-2 align-items-center">
          <label for="apellidosNombres" class="col-sm-4 col-form-label">Apellidos y Nombres</label>
          <div class="col-sm-8">
          <input type="text" class="form-control" id="apellidosNombres" readonly value="<?= htmlspecialchars($nombreCompleto) ?>">
          </div>
        </div>
        <div class="row mb-2 align-items-center">
          <label for="titular" class="col-sm-4 col-form-label">Titular</label>
          <div class="col-sm-8">
          <input type="text" class="form-control" id="titular" readonly value="<?= htmlspecialchars($titular) ?>">
          </div>
        </div>
        <div class="row mb-2 align-items-center">
          <label for="correo" class="col-sm-4 col-form-label">Correo Electrónico</label>
          <div class="col-sm-8">
            <input type="email" class="form-control" id="correo"> <!name="ci_email" <!--revisar donde se va guardar-->
          </div>
        </div>
        <div class="row align-items-center">
          <label for="autorizacionSITEDS" class="col-sm-4 col-form-label">Nº Autogenerado SITEDS</label>
          <div class="col-sm-8">
          <input type="text" class="form-control" id="autorizacionSITEDS" name="ci_observaciones"  value="<?= htmlspecialchars($autogSITEDS) ?>">
          </div>
        </div>
      </div>
      <!-- Derecha (6 columnas): checkboxes enlistados -->
      <div class="col-md-6">
        <div class="form-check mb-2">    
          <input class="form-check-input" type="checkbox" id="ci_cp" name="ci_cp" value="1" >
          <label class="form-check-label" for="prenatal">Control Pre y Post Natal</label>
        </div>
        <div class="form-check mb-2">        
          <input class="form-check-input" type="checkbox" id="ci_control" name="ci_control" value="1" >

          <label class="form-check-label" for="ninosano">Control Niño Sano</label>
        </div>
        <div class="form-check mb-2">          
          <input class="form-check-input" type="checkbox" id="ci_ch" name="ci_ch" value="1" >
          <label class="form-check-label" for="chequeo">Chequeo</label>
        </div>
        <div class="form-check mb-2">         
          <input class="form-check-input" type="checkbox" id="ci_laten" name="ci_laten" value="1" >
          <label class="form-check-label" for="latencia">Latencia</label>
        </div>
        <div class="form-check">          
          <input class="form-check-input" type="checkbox" id="ci_caren" name="ci_caren" value="1" >
          <label class="form-check-label" for="carencia">Carencia</label>
        </div>
          <input type="hidden" name="condiciones_especiales" id="condiciones_especiales">
      </div>
     </div>
     <hr>
        <!-- quinta sección: Tres columnas de acciones -->
        <div class="row section">
      <!-- Columna 1: Estados de Cuenta -->
      <div class="col-md-4 d-flex flex-column align-items-start">
        <button type="button" id="btnToggleEstados" class="btn btn-outline-primary mb-2">
          <i class="fas fa-file-invoice-dollar"></i> Estados de Cuenta
        </button>
        <!-- Panel de Estados de Cuenta (oculto por defecto) -->
        <div id="estadosSection" class="d-none">
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="filtroCuenta" id="facturados" value="facturados">
            <label class="form-check-label" for="facturados">Facturados</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="filtroCuenta" id="pendientes" value="pendientes">
            <label class="form-check-label" for="pendientes">Pendientes</label>
          </div>
          <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="filtroCuenta" id="todo" value="todo" checked>
            <label class="form-check-label" for="todo">Todo</label>
          </div>
        </div>
      </div>
      <!-- Columna 3: Autorizar Descuento -->
      <div class="col-md-4 d-flex flex-column align-items-end">
        <button type="button" id="btnAutorizarDesc" class="btn btn-outline-success mb-2">
          <i class="fas fa-check-circle"></i> Autorizar Descuento
        </button>
        <!-- Input tipo contraseña (oculto) -->
        <input type="password" id="inputPassword" class="form-control d-none" placeholder="Ingrese contraseña" style="max-width: 300px;">
      </div>
     </div>
     <hr>

     <!-- Sexta sección: tabla de servicios solicitados -->
     <h6>Servicios Solicitados 
      <button type="button" class="btn btn-primary btn-sm" onclick="abrirModalTarifa()"> 
        <i class="fas fa-search"></i> Buscar Servicio 
      </button> 
      </h6>
      
      <div class="table-responsive table-services">
        <table class="table table-sm">
            <thead>
              <tr>
                <th class="col-codigo">Código</th>
                <th class="col-desc">Descripción</th>
                <th class="col-precio">Precio</th>
                <th class="col-copvar">%Cop. Var.</th>
                <th class="col-copfijo">Cop. Fijo</th>
                <th class="col-dscto"> Dscto.</th>
                <th class="col-cant">Cant.</th>
                <th class="col-monto">Monto</th>
                <th class="col-medico">Médico</th>
                <th class="col-usuario">Usuario</th>
                <th class="col-eliminar">Ac.</th> 
              </tr>
            </thead>
          <tbody id="servicios_body"></tbody>
          <tfoot>
            <tr>
              <td colspan="8" class="text-end"><strong>Total S/</strong></td>
              <td><input type="text" id="total_monto" class="form-control form-control-sm text-end" value="0.00" readonly></td>
              <td></td>
            </tr>
          </tfoot>
        </table>
      </div>
    </div>
  </div>
 <!-- CAMPOS OCULTOS PARA PDF HISTORIA CLÍNICA -->
    <input type="hidden" name="ci_numhis"        value="<?= htmlspecialchars($historiaNum ?? '') ?>">
    <input type="hidden" name="ci_numdoc"        value="<?= htmlspecialchars($dni) ?>">
    <input type="hidden" name="ci_paciente"      value="<?= htmlspecialchars($nombreCompleto ?? '') ?>">
    <input type="hidden" name="consultorio"      value="<?= htmlspecialchars($consultorioDesc ?? '') ?>">
  </form>
          <!-- Modal para buscar servicios -->
      <div class="modal fade" id="modalTarifario" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered">
          <div class="modal-content">
            <div class="modal-body p-0">
              <iframe id="iframeTarifario" class="w-100" style="height:600px;border:none;"></iframe>
            </div>
          </div>
        </div>
      </div>

  <select id="comboMedicosGlobal" class="form-select form-select-sm d-none" style="max-width:300px;">
    <?= $opcionesMedicos ?>
  </select>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <script>
    document.addEventListener('DOMContentLoaded', function() {
    const btn = document.getElementById('btnToggleEstados');

    document.getElementById('btnAutorizarDesc').addEventListener('click', function(){
      const ip = document.getElementById('inputPassword');
      ip.classList.toggle('d-none');
    });

    const sec = document.getElementById('estadosSection');
    btn.addEventListener('click', () => {
      sec.classList.toggle('d-none');
    });
  });

  function abrirModalTarifa() {
    const historia     = document.getElementById('historia')?.value || '';
    const tipotarifa   = document.getElementById('tarifa_codigo')?.value || '';

    if (!tipotarifa) {
      alert("No se ha definido el tarifario. Verifique el campo IAFA.");
      return;
    }

    const url = `buscartarifa.php?historia=${encodeURIComponent(historia)}&tipotarifa=${encodeURIComponent(tipotarifa)}`;
    document.getElementById('iframeTarifario').src = url;

    const modal = new bootstrap.Modal(document.getElementById('modalTarifario'));
    modal.show();
  }

  function verificarServicioCargado(codigo) {
    const filas = document.querySelectorAll("#servicios_body tr");
    for (const fila of filas) {
      const celdaCodigo = fila.querySelector("td");
      if (celdaCodigo && celdaCodigo.textContent.trim() === codigo.trim()) {
        return true;
      }
    }
    return false;
  }

  function cargarServicio({ codigo, descripcion, precio, unidad = 0, factor = 0, editable, copvar = 0, copfijo = 0, dscto = 0, cantidad = 1, monto = null, medico = "", nombreMedico = "", usuario = "<?= $_SESSION['usuario'] ?>" }) { 
  const tbody = document.getElementById('servicios_body');
  if (tbody.querySelector(`tr[data-codigo="${codigo}"]`)) {
    alert("ITEM CARGADO ANTERIORMENTE");
    return;
  }

  const isEditable = Number(editable) === 1;
   // ⚠️ NUEVA LÓGICA DE PRIORIDAD
  if ((!precio || precio <= 0) && unidad > 0 && factor > 0) {
    precio = unidad * factor;
  }
  const codMedicoTratante = "<?= htmlspecialchars($codigoMedico) ?>";
  const nomMedicoTratante = "<?= htmlspecialchars($medicoTratante) ?>";

  if (!medico) medico = codMedicoTratante;
  if (!nombreMedico) nombreMedico = nomMedicoTratante;

  const iafaTexto = document.getElementById('tarifario')?.value.trim().toUpperCase();
  const iafaCodigo = document.getElementById('tarifa_codigo')?.value.trim();

  const opcionesMedicos = <?= json_encode((function() use ($conn) {
    $stmtMed = sqlsrv_query($conn, "SELECT me_codigo, me_nombres FROM medicos ORDER BY me_nombres");
    $html = '';
    while ($m = sqlsrv_fetch_array($stmtMed, SQLSRV_FETCH_ASSOC)) {
      $code = trim($m['me_codigo']);
      $name = trim($m['me_nombres']);
      $html .= "<option value=\"$code\" title=\"$name\">$code - $name</option>";
    }
    return $html;
  })()) ?>;

  const tr = document.createElement('tr');
  tr.setAttribute('data-codigo', codigo);
  tr.dataset.touched = '0';

  tr.innerHTML = `
    <td>
      <input type="text" name="codigo[]" class="form-control form-control-sm" readonly value="${codigo}">
      <input type="hidden" name="tarifario[]" value="${iafaTexto}">
      <input type="hidden" name="tarifa_codigo[]" value="${iafaCodigo}">
    </td>
    <td><input type="text" name="descripcion[]" class="form-control form-control-sm" readonly value="${descripcion}"></td>
    <td><input type="number" name="precio[]" class="form-control form-control-sm text-end precio ${!isEditable ? 'bg-light' : ''}" value="${precio}" ${!isEditable ? 'readonly' : ''}></td>
    <td><input type="text" name="copvar[]" class="form-control form-control-sm copvar" value="${parseFloat(copvar).toFixed(2)}"></td>
    <td><input type="text" name="copfijo[]" class="form-control form-control-sm copfijo" value="${parseFloat(copfijo).toFixed(2)}"></td>
    <td><input type="text" name="dscto[]" class="form-control form-control-sm dscto" value="${parseFloat(dscto).toFixed(2)}"></td>
    <td><input type="number" name="cantidad[]" class="form-control form-control-sm text-end cantidad" value="${cantidad}" min="1"></td>
    <td><input type="number" name="monto[]" class="form-control form-control-sm text-end monto" value="${(monto ?? (precio * cantidad)).toFixed(2)}" readonly></td>
    <td>
      <div class="d-flex align-items-center w-100">
        <input type="text" name="medico[]" class="form-control form-control-sm medico w-100" readonly 
              value="${medico} - ${nombreMedico}" title="${nombreMedico}" data-codigo="${medico}">
        <input type="hidden" name="medico_codigo[]" value="${medico}">
        <button type="button" class="btn btn-sm btn-outline-secondary ms-1 cambiar-medico-btn">
          <i class="fas fa-sync-alt"></i>
        </button>
      </div>
    </td>
    <td><input type="text" name="usuario[]" class="form-control form-control-sm" readonly value="${usuario}"></td>
    <td><button type="button" class="btn btn-sm btn-danger" onclick="this.closest('tr').remove(); actualizarTotalMonto();"><i class="fas fa-trash-alt"></i></button></td>
  `;

  // Deshabilitar campos según IAFA
  if (iafaTexto === 'PARTICULAR' || iafaCodigo === '2') {
    tr.querySelectorAll('.copvar, .copfijo').forEach(input => {
      input.disabled = true;
      input.classList.add('bg-light');
    });
  } else {
    const dsctoInput = tr.querySelector('[name="dscto[]"]');
    dsctoInput.disabled = true;
    dsctoInput.classList.add('bg-light');
  }

  // Recalcular monto si hay cambios
  tr.querySelectorAll('input').forEach(input => {
    input.addEventListener('input', () => {
      tr.dataset.touched = '1';
      recalcularMonto(tr);
    });
  });

// Evento para cambiar médico
tr.querySelector('.cambiar-medico-btn').addEventListener('click', function () {
  const container = this.closest('td').querySelector('.d-flex');

  // Eliminar cualquier combo anterior para evitar duplicados
  const prevSelect = container.querySelector('select.medico-select');
  if (prevSelect) return; // ❗ ya existe, no hagas nada

  const inputMedico = container.querySelector('input.medico');
  const inputCodigo = container.querySelector('input[name="medico_codigo[]"]');

  const select = document.createElement('select');
  select.className = 'form-select form-select-sm medico-select';
  select.innerHTML = opcionesMedicos;

  // Seleccionar valor actual
  select.value = inputCodigo.value;

  // Evento de selección
  select.addEventListener('change', function () {
    const selected = this.options[this.selectedIndex];
    const cod = selected.value;
    const nom = selected.getAttribute('title');

    inputMedico.value = `${cod} - ${nom}`;
    inputMedico.title = nom;
    inputMedico.dataset.codigo = cod;
    inputCodigo.value = cod;

    this.remove();
  });

  container.appendChild(select);
  select.focus();
});
  tbody.appendChild(tr);
  recalcularMonto(tr);
  actualizarTotalMonto();
}
  function actualizarTotalMonto() {
  let total = 0;
  document.querySelectorAll('.monto').forEach(input => {
    const val = parseFloat(input.value) || 0;
    total += val;
  });
  document.getElementById('total_monto').value = total.toFixed(2);  
  }

  function recalcularMonto(tr) {
    const precio   = parseFloat(tr.querySelector('.precio')?.value) || 0;
    const cantidad = parseFloat(tr.querySelector('.cantidad')?.value) || 0;
    const dscto    = parseFloat(tr.querySelector('[name="dscto[]"]')?.value) || 0;
    const copvar   = parseFloat(tr.querySelector('.copvar')?.value) || 0;
    const copfijo  = parseFloat(tr.querySelector('.copfijo')?.value) || 0;
    const iafaTexto  = document.getElementById('tarifario')?.value.trim().toUpperCase();
    const iafaCodigo = document.getElementById('tarifa_codigo')?.value.trim();

    const subtotal = precio * cantidad;
    let monto = subtotal;

    const esConvenio = iafaTexto !== 'PARTICULAR' && iafaCodigo !== '2' && iafaCodigo !== '001';
    const touched = tr.dataset.touched === '1';

    if (esConvenio) {
      if ((copvar === 0 || isNaN(copvar)) && (copfijo === 0 || isNaN(copfijo)) && touched) {
        alert("La cita creada es un convenio y debe tener al menos un copago");
        tr.querySelector('.monto').value = "0.00";
        actualizarTotalMonto();
        return;
      }

      if (copvar > 0 && copvar <= 100 && copfijo === 0) {
        monto = subtotal * (1 - copvar / 100);
      } else if (copvar >= 0 && copvar <= 100 && copfijo > 0) {
        monto = subtotal-(subtotal - copfijo);
      }

      if (copvar > 100) {
        alert("El copago variable no puede ser mayor al 100%");
        tr.querySelector('.copvar').value = '';
        return;
      }

    } else {
      if (copvar > 100) {
        alert("El copago variable no puede ser mayor al 100%");
        tr.querySelector('.copvar').value = '';
        return;
      }

      if (dscto > 50) {
        alert("El descuento no puede ser mayor al 50%");
        tr.querySelector('[name="dscto[]"]').value = '';
        return;
      }

      monto = subtotal - (precio * copvar / 100) - dscto;
    }

    const igvParam = parseFloat(document.getElementById('param_igv')?.value || 0);
    const montoConIGV = monto + (monto * igvParam / 100);
    tr.querySelector('.monto').value = montoConIGV.toFixed(2);
    actualizarTotalMonto();
  }

  function cerrarModalTarifario() {
  const modalEl = document.getElementById('modalTarifario');
  const iframe  = document.getElementById('iframeTarifario');
  const modal   = bootstrap.Modal.getInstance(modalEl);

  if (modal) {
    modal.hide();
    setTimeout(() => { iframe.src = ''; }, 500);  // dar tiempo al modal a cerrarse
  }
}

document.addEventListener('click', function(e) {
  if (e.target.closest('.btn-eliminar')) {
    const fila = e.target.closest('tr');
    if (fila) fila.remove();
    actualizarTotalMonto();
  }
});

function cargarServiciosPrevios(cuenta) {
  console.log("Buscando servicios previos para cuenta:", cuenta);
  if (!cuenta) return;

  fetch(`get_detalle_cita.php?cuenta=${encodeURIComponent(cuenta)}`)
    .then(res => res.json())
    .then(data => {
      if (!data.success) return;

      // Cargar los servicios anteriores
      data.servicios.forEach(s => {
        cargarServicio({
          codigo: s.codigo,
          descripcion: s.descripcion || '',
          precio: s.precio || 0,
          cantidad: s.cantidad || 1,
          copvar: s.copvar || 0,
          copfijo: s.copfijo || 0,
          dscto: s.dscto || 0,
          monto: s.monto || 0,
          medico: s.medico || '',
          nombreMedico: s.nombreMedico || '',  // <-- ✅ AQUI SE AGREGA
          usuario: s.usuario || '',
          editable: 0  // cargado = no editable
        });
      });

      // ✅ Cargar también los checkboxes extras
      if (data.extras) {
        document.getElementById('ci_laten').checked   = data.extras.ci_laten   === 1;
        document.getElementById('ci_caren').checked   = data.extras.ci_caren   === 1;
        document.getElementById('ci_control').checked = data.extras.ci_control === 1;
        document.getElementById('ci_ch').checked      = data.extras.ci_ch      === 1;
        document.getElementById('ci_cp').checked      = data.extras.ci_cp      === 1;
      }
    })
    .catch(err => console.error("Error al cargar servicios previos", err));
}



    function agregarFilaServicio(serv) {
    const tabla = document.getElementById("tabla-servicios");
    const fila = tabla.insertRow();

    // Columna 1: Código
    let celda0 = fila.insertCell(0);
    celda0.innerHTML = `<input type="hidden" name="codigo[]" value="${serv.codigo}">
                        <span>${serv.codigo}</span>`;
    // Columna 2: Descripción
    let celda1 = fila.insertCell(1);
    celda1.innerHTML = `<input type="hidden" name="descripcion[]" value="${serv.descripcion}">
                        <span>${serv.descripcion}</span>`;
    // Columna 3: Precio
    let celda2 = fila.insertCell(2);
    celda2.innerHTML = `<input type="hidden" name="precio[]" value="${serv.precio}">
                        <span>${parseFloat(serv.precio).toFixed(2)}</span>`;
    // Columna 4: Copago variable
    let celda3 = fila.insertCell(3);
    celda3.innerHTML = `<input type="hidden" name="copvar[]" value="${serv.copvar}">
                        <span>${parseFloat(serv.copvar).toFixed(2)}</span>`;
    // Columna 5: Copago fijo
    let celda4 = fila.insertCell(4);
    celda4.innerHTML = `<input type="hidden" name="copfijo[]" value="${serv.copfijo}">
                        <span>${parseFloat(serv.copfijo).toFixed(2)}</span>`;
    // Columna 6: Descuento
    let celda5 = fila.insertCell(5);
    celda5.innerHTML = `<input type="hidden" name="dscto[]" value="${serv.dscto}">
                        <span>${parseFloat(serv.dscto).toFixed(2)}</span>`;
    // Columna 7: Cantidad
    let celda6 = fila.insertCell(6);
    celda6.innerHTML = `<input type="hidden" name="cantidad[]" value="${serv.cantidad}">
                        <span>${serv.cantidad}</span>`;
    // Columna 8: Monto
    let celda7 = fila.insertCell(7);
    celda7.innerHTML = `<input type="hidden" name="monto[]" value="${serv.monto}">
                        <span>${parseFloat(serv.monto).toFixed(2)}</span>`;
    // Columna 9: Médico
    let celda8 = fila.insertCell(8);
    celda8.innerHTML = `<input type="hidden" name="medico_codigo[]" value="${serv.medico}">
                        <span title="${serv.medico}">${serv.medico}</span>`;
    // Columna 10: Usuario
    let celda9 = fila.insertCell(9);
    celda9.innerHTML = `<input type="hidden" name="usuario[]" value="${serv.usuario}">
                        <span>${serv.usuario}</span>`;
    // Columna 11: Botón eliminar
    let celda10 = fila.insertCell(10);
    celda10.innerHTML = `<button type="button" class="btn btn-danger btn-sm" onclick="this.closest('tr').remove()">
                          <i class="fa fa-trash"></i></button>`;
  }

  document.addEventListener('DOMContentLoaded', function () {
    const cuenta = document.getElementById('cuenta')?.value;

    if (cuenta && cuenta.trim() !== '' && cuenta !== '0000000000') {
      cargarServiciosPrevios(cuenta);  // 💡 usa tu función completa
    }
  });

  document.getElementById('formCita').addEventListener('submit', function (e) {
  e.preventDefault();

  const filasServicios = document.querySelectorAll('#servicios_body tr');
  if (filasServicios.length === 0) {
    Swal.fire({
      icon: 'warning',
      title: 'Sin servicios cargados',
      text: 'No puede guardar la cita sin al menos un servicio solicitado.'
    });
    return;
  }

  const form = this;
  const formData = new FormData(form);

  const btnGuardar = document.getElementById('btnGuardar');
  btnGuardar.disabled = true;

  fetch('citas_save.php', {
    method: 'POST',
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    btnGuardar.disabled = false;

    if (data.success) {
      Swal.fire({
      icon: 'success',
      title: 'CUENTA GUARDADA CON ÉXITO',
      html: `
        <p>${data.message}</p>
        ${data.cuenta ? `<p><strong>Número de cuenta:</strong> ${data.cuenta}</p>` : ''}
      `,
      confirmButtonText: 'Aceptar'
       }).then(() => {
      // Recargar lista de CUPs si agenda_citas.php está abierta
      if (window.opener && typeof window.opener.loadAppointments === 'function') {
        const progId = window.opener.getSelectedProgId?.(); // obtiene el ID del médico programado
        if (progId) {
          window.opener.loadAppointments(progId); // actualiza solo su lista de citas
        }
      }
      // Cierra esta ventana (citadetalle)
      window.close();
    });

      if (data.cuenta) {
        document.getElementById('cuenta').value = data.cuenta;
      }

      const orden = document.getElementById('ci_orden')?.value;
      if (orden && data.cuenta) {
        const fila = document.querySelector(`#orden-${orden} .cuenta`);
        if (fila) {
          fila.textContent = data.cuenta;
        }
      }

    } else {
      Swal.fire({
        icon: 'error',
        title: 'Error',
        text: data.message || 'No se pudo guardar'
      });
    }
  })
  .catch(err => {
    btnGuardar.disabled = false;
    Swal.fire({
      icon: 'error',
      title: 'Error',
      text: 'No se pudo contactar al servidor'
    });
    console.error(err);
  });
});

  // 🔒 Desactivar ENTER para evitar guardado automático accidental
  document.getElementById('formCita').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      const tag = e.target.tagName.toLowerCase();
      const isInputText = ['input', 'select', 'textarea'].includes(tag);
      if (isInputText) {
        e.preventDefault(); // bloqueamos submit con ENTER
      }
    }
  });

    //REPORTES EN PDF
    function enviarPostPDF(url, campos) {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    form.target = '_blank';

    campos.forEach(campo => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = campo.name;
      input.value = campo.value;
      form.appendChild(input);
    });

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
  }

  document.getElementById("btnHistoria").addEventListener("click", function (e) {
    e.preventDefault();

    const form = document.getElementById("formCita");
    const formData = new FormData(form);
    const tempForm = document.createElement("form");
    tempForm.method = "POST";
    tempForm.action = "../reportes/historiaclinica_pdf.php";
    tempForm.target = "_blank";

    for (const [name, value] of formData.entries()) {
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = name;
      input.value = value;
      tempForm.appendChild(input);
    }

    document.body.appendChild(tempForm);
    tempForm.submit();
    document.body.removeChild(tempForm);
  });

document.addEventListener("DOMContentLoaded", function () {
  // 1. Función para actualizar el campo oculto de condiciones especiales
  function actualizarCondiciones() {
    let condiciones = [];
    if (document.getElementById("ci_cp")?.checked)      condiciones.push("Pre/Post Natal");
    if (document.getElementById("ci_control")?.checked) condiciones.push("Niño Sano");
    if (document.getElementById("ci_ch")?.checked)      condiciones.push("Chequeo");
    if (document.getElementById("ci_laten")?.checked)   condiciones.push("Latencia");
    if (document.getElementById("ci_caren")?.checked)   condiciones.push("Carencia");

    document.getElementById("condiciones_especiales").value = condiciones.join(", ");
  }

  // 2. Asociar eventos a los checkboxes
  ["ci_cp", "ci_control", "ci_ch", "ci_laten", "ci_caren"].forEach(id => {
    const checkbox = document.getElementById(id);
    if (checkbox) checkbox.addEventListener("change", actualizarCondiciones);
  });

  // Ejecutar al cargar
  actualizarCondiciones();

  // 3. Lógica del botón Imprimir Orden Atención
  document.getElementById("btnOrdenAtencion").addEventListener("click", () => {
  const detalle = [];
  document.querySelectorAll("#servicios_body tr").forEach(row => {
    detalle.push({
      servicio:    row.querySelector('[name="codigo[]"]').value,
      descripcion: row.querySelector('[name="descripcion[]"]').value,
      cantidad:    parseFloat(row.querySelector('[name="cantidad[]"]').value),
      precio:      parseFloat(row.querySelector('[name="precio[]"]').value),
      total:       parseFloat(row.querySelector('[name="monto[]"]').value),
      copvar:      parseFloat(row.querySelector('[name="copvar[]"]').value) || 0,
      copfijo:     parseFloat(row.querySelector('[name="copfijo[]"]').value) || 0,
      aseguradora: parseFloat(row.querySelector('[name="aseguradora[]"]')?.value) || 0
    });
  });

    if (detalle.length === 0) {
      Swal.fire("Advertencia", "No hay servicios para imprimir.", "warning");
      return;
    }

    const campos = [
      "cuenta", "historia", "fecha", "edad", "hora",
      "apellidosNombres", "ci_tipopacdesc", "tarifario",
      "medico", "servicioSolicitado", "consultorio", "titular", 
      "condiciones_especiales" // Asegúrate de incluir este también
    ];

    const form = document.createElement("form");
    form.method = "POST";
    form.action = "../reportes/ordenatencion.php";
    form.target = "_blank";

    campos.forEach(campo => {
      const valor = document.getElementById(campo)?.value ?? '';
      const input = document.createElement("input");
      input.type = "hidden";
      input.name = campo;
      input.value = valor;
      form.appendChild(input);
    });

    const inputDetalle = document.createElement("input");
    inputDetalle.type = "hidden";
    inputDetalle.name = "detalle";
    inputDetalle.value = JSON.stringify(detalle);
    form.appendChild(inputDetalle);

    document.body.appendChild(form);
    form.submit();
    document.body.removeChild(form);
  });
});

</script>
  <input type="hidden" name="ci_turno" value="<?= htmlspecialchars($codigoTurno) ?>">
  <input type="hidden" id="param_igv" value="<?= $valor_igv ?>">
</form>
</body>
</html>
