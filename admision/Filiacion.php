<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

function exec_query($conn, $sql, $params = []) {
    $st = sqlsrv_query($conn, $sql, $params);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}
// ➊ MODO EDICIÓN: si llega idpaciente por GET, cargamos historia + planes en un sólo SELECT
$editing = false;
if (isset($_GET['idpaciente']) && is_numeric($_GET['idpaciente'])) {
  $editing    = true;
  $idpaciente = (int) $_GET['idpaciente'];
  $sql = "
    SELECT 
      h.*, 
      p.pl_codaseg   AS codaseg,
      p.pl_desaseg   AS desaseg,
      p.pl_rucaseg   AS rucaseg,
      p.pl_telaseg   AS telaseg,
      p.pl_codplan   AS codplan,
      p.pl_desplan   AS desplan,
      p.pl_codcont   AS codcont,
      p.pl_descont   AS descont,
      p.pl_codparen  AS codparen,
      p.pl_desparen  AS desparen
    FROM Historias h
    LEFT JOIN planes_historia p 
      ON h.hc_numhis    = p.pl_numhist
    WHERE h.idpaciente = ?
    ORDER BY p.pl_codplan
  ";
  $rs = exec_query($conn, $sql, [$idpaciente]);

  // ➋ Recojo todo en un array
  $rows = [];
  while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
      $rows[] = $r;
  }
  if (empty($rows)) {
      die("Paciente con ID $idpaciente no encontrado.");
  }
  // ➌ La primera fila = datos de Historias
  $data = $rows[0];
  // ➍ Extraigo los planes en $data['planes']
  $data['planes'] = [];
  foreach ($rows as $r) {
      if ($r['codplan'] === null) continue;
      $data['planes'][] = [
        'codaseg'  => $r['codaseg'],'desaseg'  => $r['desaseg'],'rucaseg'  => $r['rucaseg'],
        'telaseg'  => $r['telaseg'],'codplan'  => $r['codplan'],'desplan'  => $r['desplan'],
        'codcont'  => $r['codcont'],'descont'  => $r['descont'],'codparen' => $r['codparen'],
        'desparen' => $r['desparen'],
      ];
  }
}
// ─── TRAER PLANES YA CONTRATADOS ───
// Aseguramos que $data['planes'] siempre exista
$data['planes'] = [];

if ( $editing ) {
    $rsPlanes = exec_query($conn,
      "SELECT
        pl_desaseg  AS desaseg,
        pl_desplan  AS desplan,
        pl_descont  AS descont,
        pl_desparen AS desparen,
        pl_codaseg  AS codaseg,
        pl_codplan  AS codplan,
        pl_codcont  AS codcont,
        pl_codparen AS codparen
      FROM planes_historia
      WHERE pl_numhist = ?",
      [ $data['hc_numhis'] ]
    );
    while ($plan = sqlsrv_fetch_array($rsPlanes, SQLSRV_FETCH_ASSOC)) {
        $data['planes'][] = $plan;
    }
}

function generarHistoria($conn) {
    $r = exec_query($conn,"SELECT RIGHT('0000000000'+CAST(ISNULL(MAX(CAST(hc_numhis AS BIGINT)),0)+1 AS VARCHAR),10) AS next FROM Historias");
    $f = sqlsrv_fetch_array($r, SQLSRV_FETCH_ASSOC);
    return $f['next'];
}

function loadOptions($conn, $table, $code, $desc) {
    $rs = exec_query($conn,"SELECT $code AS val, $desc AS txt FROM $table ORDER BY $desc");
    $out = [];
    while ($r = sqlsrv_fetch_array($rs, SQLSRV_FETCH_ASSOC)) {
        $out[] = $r;
    }
    return $out;
}

// Datos para el formulario
try {
    $nroHistoria = $editing ? $data['hc_numhis'] : generarHistoria($conn);
    $tiposDoc       = loadOptions($conn, "Tipo_Documentos_Personales", "td_codigo", "td_descripcion");
    $estadosCiv     = loadOptions($conn, "Estados_Civiles", "ec_codigo", "ec_descripcion");
    $condiciones    = loadOptions($conn, "Condicion_asegurado", "cd_codi", "cd_descrip");
    $sexos          = [['val'=>'M','txt'=>'Masculino'], ['val'=>'F','txt'=>'Femenino']];
    $nacionalidades = loadOptions($conn, "Paises", "Pa_Codigo", "Pa_Nacionalidad");
    $ocupaciones    = loadOptions($conn, "Ocupaciones", "op_codigo", "op_descripcion");
    $parentescos    = loadOptions($conn, "parentescos", "ps_codigo", "ps_descripcion");

    // Médicos tratantes
    $rsMed   = exec_query($conn, "SELECT me_codigo AS val, me_nombres AS txt FROM Medicos ORDER BY me_nombres");
    $medicos = [];
    while ($m = sqlsrv_fetch_array($rsMed, SQLSRV_FETCH_ASSOC)) {
        $medicos[] = $m;
    }
    // — Carga de “Estado” desde Datos_Generales —
    $rsEstado = exec_query($conn, "
    SELECT 
      Dge_codigo AS val, 
      Dge_descripcion AS txt 
    FROM Datos_Generales 
    WHERE 
      Dge_Clasificacion = 'EST_HC' 
      AND Dge_descripcion IN ('ACTIVO','PASIVO','RETIRADO')
    ORDER BY Dge_descripcion
    ");
    $estadosGen = [];
    while ($r = sqlsrv_fetch_array($rsEstado, SQLSRV_FETCH_ASSOC)) {
      $estadosGen[] = $r;
    }
    } catch (Exception $e) {
        die("Error al cargar datos: " . $e->getMessage());
    }

    $nacDesc = $domDesc = '';
    if ($editing) {
      // Nacimiento
      $rs2 = exec_query($conn,
        "SELECT Dt_Descripcion AS label
          FROM Distritos
          WHERE Gn_Codigo = ?",
        [ $data['hc_ubnacim'] ]
      );
      if ($r2 = sqlsrv_fetch_array($rs2, SQLSRV_FETCH_ASSOC)) {
        $nacDesc = $r2['label'];
      }
      // Domicilio
      $rs3 = exec_query($conn,
        "SELECT Dt_Descripcion AS label
          FROM Distritos
          WHERE Gn_Codigo = ?",
        [ $data['hc_ubdirec'] ]
      );
      if ($r3 = sqlsrv_fetch_array($rs3, SQLSRV_FETCH_ASSOC)) {
        $domDesc = $r3['label'];
      }
    }

    // Si estamos editando y tenemos fecha en formato dd/mm/YYYY, la convertimos
    if ($editing && !empty($data['hc_fecnac'])) {
      $d = DateTime::createFromFormat('d/m/Y', $data['hc_fecnac']);
      $hc_fecnac_val = $d ? $d->format('Y-m-d') : '';
    } else {
      $hc_fecnac_val = '';
    }

    // Igual para la fecha de filiación
    if ($editing && !empty($data['hc_fecfiliacion'])) {
      $d2 = DateTime::createFromFormat('d/m/Y', $data['hc_fecfiliacion']);
      $hc_fecfiliacion_val = $d2 ? $d2->format('Y-m-d') : date('Y-m-d');
    } else {
      $hc_fecfiliacion_val = date('Y-m-d');
    }

?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Filiación del Paciente</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdn.datatables.net/1.13.5/css/jquery.dataTables.min.css" rel="stylesheet"/>
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    body { background:#f8f9fa; padding:1rem; }
    .mini-window { max-width:980px; margin:auto; background:#fff; padding:1rem; border-radius:8px; box-shadow:0 2px 8px rgba(0,0,0,0.1); }
    .required:after { content:" *"; color:red; }
    input[type="date"] { width:100%; }
    /* pinta de rosa muy suave los inputs/select requeridos inválidos */
    .needs-validation .form-control:required:invalid,
    .needs-validation .form-select:required:invalid {
      background-color: rgba(255, 0, 0, 0.05);}

  </style>
</head>
<body>
<div class="container-fluid">
  <div class="page-header">
    <i class="fas fa-id-card fa-2x text-success"></i>
    <h2>Filiación del Paciente</h2>
    <a href="menu.php" class="btn btn-secondary ms-auto">
      <i class="fas fa-arrow-left me-1"></i> Volver al Menú
    </a>
  </div>

  <div class="glass">
    <form id="frmFili" class="needs-validation" novalidate
          method="POST"
          action="filiacion_save.php<?= $editing ? '?idpaciente='.$idpaciente : '' ?>">
      <!-- Encabezado -->
      <div class="row g-3 mb-3">
        <div class="col-md-3">
          <label class="form-label">Nro. Historia</label>
          <input type="text" name="hc_numhis" readonly class="form-control"
                 value="<?= htmlspecialchars($nroHistoria) ?>">
        </div>
        <div class="col-md-3">
          <label class="form-label required">Nro. Ref (DNI)</label>
          <input type="text" id="hc_numdoc_header" name="hc_numdoc" required
                 class="form-control"
                 value="<?= $editing ? htmlspecialchars($data['hc_numdoc'], ENT_QUOTES) : '' ?>">
          <div class="invalid-feedback">Ingrese DNI</div>
        </div>
        <div class="col-md-3">
          <label class="form-label required">Estado</label>
          <select name="hc_estado" required class="form-select">
            <option value="">--</option>
            <?php foreach ($estadosGen as $e): ?>
              <option value="<?= $e['val'] ?>"
                <?= $editing && $data['hc_estado'] === $e['val'] ? 'selected' : '' ?>>
                <?= htmlspecialchars($e['txt']) ?>
              </option>
            <?php endforeach; ?>
          </select>
          <div class="invalid-feedback">Seleccione estado</div>
        </div>
      </div>

      <!-- Pestañas -->
      <ul class="nav nav-tabs" id="tabMenu">
        <li class="nav-item">
          <a class="nav-link active" data-bs-toggle="tab" href="#gen">Datos Generales</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" data-bs-toggle="tab" href="#add">Datos Adicionales</a>
        </li>
        <li class="nav-item">
          <a class="nav-link" data-bs-toggle="tab" href="#acred">Acreditación</a>
        </li>
      </ul>

      <div class="tab-content p-3 border bg-white">
        <!-- Datos Generales -->
        <div class="tab-pane fade show active" id="gen">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label required">Tipo de Documento</label>
              <select name="hc_tipodoc" required class="form-select">
                <option value="">--</option>
                <?php foreach ($tiposDoc as $o): ?>
                  <option value="<?= $o['val'] ?>"
                    <?= $editing && $data['hc_tipodoc'] === $o['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($o['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Seleccione tipo</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Nro. Doc</label>
              <input type="text" id="hc_numdoc" name="hc_numdoc" required
                     class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_numdoc'], ENT_QUOTES) : '' ?>">
              <div class="invalid-feedback">Ingrese documento</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Nombre(s)</label>
              <input type="text" name="hc_nombre" id="hc_nombre" required
                     class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_nombre'], ENT_QUOTES) : '' ?>">
              <div class="invalid-feedback">Ingrese nombre</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Apellido Paterno</label>
              <input type="text" name="hc_apepat" id="hc_apepat" required
                     class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_apepat'], ENT_QUOTES) : '' ?>">
              <div class="invalid-feedback">Ingrese apellido paterno</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Apellido Materno</label>
              <input type="text" name="hc_apemat" id="hc_apemat" required
                     class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_apemat'], ENT_QUOTES) : '' ?>">
              <div class="invalid-feedback">Ingrese apellido materno</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Estado Civil</label>
              <select name="hc_EstCivil" required class="form-select">
                <option value="">--</option>
                <?php foreach ($estadosCiv as $e): ?>
                  <option value="<?= $e['val'] ?>"
                    <?= $editing && $data['hc_EstCivil'] === $e['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($e['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Seleccione estado civil</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Condición</label>
              <select name="hc_condicion" id="hc_condicion" required class="form-select">
                <option value="">--</option>
                <?php foreach ($condiciones as $c): ?>
                  <option value="<?= $c['val'] ?>"
                    <?= $editing && $data['hc_condicion'] === $c['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($c['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Seleccione condición</div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Titular</label>
              <input type="text" name="hc_titular" id="hc_titular" required
                     class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_titular'], ENT_QUOTES) : '' ?>">
              <div class="invalid-feedback">Ingrese titular</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Sexo</label>
              <select name="hc_sexo" required class="form-select">
                <option value="">--</option>
                <?php foreach ($sexos as $s): ?>
                  <option value="<?= $s['val'] ?>"
                    <?= $editing && $data['hc_sexo'] === $s['val'] ? 'selected' : '' ?>>
                    <?= $s['txt'] ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <div class="invalid-feedback">Seleccione sexo</div>
            </div>
            <div class="col-md-4">
              <label class="form-label required">Fecha de Nacimiento</label>
              <div class="input-group">
              <input type="date" id="hc_fecnac" name="hc_fecnac" class="form-control" required
                      value="<?= htmlspecialchars($hc_fecnac_val) ?>">
                <span class="input-group-text">Edad</span>
                <input type="text" id="hc_edad" readonly class="form-control">
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Nacionalidad</label>
              <select name="hc_Nacionalidad" id="hc_nac" class="form-select">
                <option value="">--</option>
                <?php foreach ($nacionalidades as $n): ?>
                  <option value="<?= $n['val'] ?>"
                    <?= $editing && $data['hc_Nacionalidad'] === $n['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($n['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <!-- Distrito Nacimiento -->
            <div class="col-md-4">
              <label class="form-label">Distrito Nacimiento</label>
              <div class="input-group">
                <input type="hidden" name="hc_ubnacim" id="hc_ubnacim" value="<?= $editing ? htmlspecialchars($data['hc_ubnacim'], ENT_QUOTES) : '' ?>">
                <input type="text" id="hc_ubnac_desc" readonly class="form-control" value="<?= $editing ? htmlspecialchars($nacDesc, ENT_QUOTES) : '' ?>">
                <button type="button" class="btn btn-outline-secondary" onclick="openUbg('birth')">…</button>
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Domicilio Actual</label>
              <input type="text" name="hc_direccion" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_direccion'], ENT_QUOTES) : '' ?>">
            </div>
            <!-- Distrito Domicilio -->
            <div class="col-md-4">
              <label class="form-label">Distrito Domicilio</label>
              <div class="input-group">
                <input type="hidden" name="hc_ubdirec" id="hc_ubdirec" value="<?= $editing ? htmlspecialchars($data['hc_ubdirec'], ENT_QUOTES) : '' ?>">
                <input type="text" id="hc_ubdirec_desc" readonly class="form-control" value="<?= $editing ? htmlspecialchars($domDesc, ENT_QUOTES) : '' ?>">
                <button type="button" class="btn btn-outline-secondary" onclick="openUbg('dom')">…</button>
              </div>
            </div>
            <div class="col-md-4">
              <label class="form-label">Celular</label>
              <input type="text" name="hc_telefono1" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_telefono1'], ENT_QUOTES) : '' ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Teléfono</label>
              <input type="text" name="hc_telefono2" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_telefono2'], ENT_QUOTES) : '' ?>">
            </div>
            <div class="col-md-4">
              <label class="form-label">Médico Tratante</label>
              <select name="hc_medicotrat" class="form-select">
                <option value="">--</option>
                <?php foreach ($medicos as $m): ?>
                  <option value="<?= $m['val'] ?>"
                    <?= $editing && $data['hc_medicotrat'] === $m['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($m['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </div>
        <!-- pestaña datos adicionales -->
        <div class="tab-pane fade" id="add">
          <div class="row g-3">
            <div class="col-md-4">
              <label class="form-label">Ocupación del paciente</label>
              <select name="hc_Ocupacion" class="form-select">
                      <option value="">--</option>
                      <?php foreach ($ocupaciones as $o): ?>
                      <option value="<?= $o['val'] ?>"
                       <?= $editing && $data['hc_Ocupacion']===$o['val'] ? 'selected' : '' ?>>
                      <?= htmlspecialchars($o['txt']) ?>
                     </option>
                    <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-4 d-flex align-items-center">
              <div class="form-check mt-4">
                <input class="form-check-input" type="checkbox" name="hc_estser" id="hc_estser" value="1"
                       <?= $editing && $data['hc_estser'] == 1 ? 'checked' : '' ?>>
                <label class="form-check-label" for="hc_estser">Paciente Nuevo</label>
              </div>
            </div>
            <div class="col-12"><h5>Datos de Recomendación</h5></div>
            <div class="col-md-6">
              <label class="form-label">Familiar responsable en caso de emergencias</label>
              <input type="text" name="hc_famnom" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_famnom'], ENT_QUOTES) : '' ?>">
            </div>
            <div class="col-md-3">
              <label class="form-label">Parentesco del Responsable</label>
              <select name="hc_famparen" class="form-select">
                <option value="">--</option>
                <?php foreach ($parentescos as $p): ?>
                  <option value="<?= $p['val'] ?>"
                    <?= $editing && $data['hc_famparen'] === $p['val'] ? 'selected' : '' ?>>
                    <?= htmlspecialchars($p['txt']) ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="col-md-3">
              <label class="form-label">Teléfono del Responsable</label>
              <input type="text" name="hc_famtel" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_famtel'], ENT_QUOTES) : '' ?>">
            </div>
            <div class="col-12">
              <label class="form-label">Observaciones</label>
              <textarea name="hc_famdir" class="form-control" rows="3"><?= $editing ? htmlspecialchars($data['hc_famdir'], ENT_QUOTES) : '' ?></textarea>
            </div>
            <div class="col-md-6">
              <label class="form-label">Correo Electrónico del Paciente</label>
              <input type="email" name="hc_email" class="form-control"
                     value="<?= $editing ? htmlspecialchars($data['hc_email'], ENT_QUOTES) : '' ?>">
            </div>
            <div class="col-md-6">
              <label class="form-label">Ubicación Archivo H.C.</label>
              <input type="text" name="hc_ubarch" class="form-control" placeholder="Ruta o ubicación del archivo"
                     value="<?= $editing ? htmlspecialchars($data['hc_ubarch'], ENT_QUOTES) : '' ?>">
            </div>
          </div>
        </div>
        <!-- acreditacion -->
        <div class="tab-pane fade" id="acred">
          <div class="row g-3 mb-3">
            <div class="col-md-3">
              <label class="form-label">Fecha Filiación</label>
              <input type="date" id="hc_fecfiliacion" name="hc_fecfiliacion" class="form-control"
                      value="<?= htmlspecialchars($hc_fecfiliacion_val) ?>">
            </div>
          </div>
          <fieldset class="border p-3">
            <legend class="float-none w-auto">Planes Contratados</legend>
            <div class="mb-2">
              <button type="button" class="btn btn-sm btn-outline-primary" onclick="setTipoCliente('PARTICULAR')">Particular</button>
              <button type="button" class="btn btn-sm btn-outline-primary" onclick="setTipoCliente('IAFAS')">IAFAS</button>
              <button type="button" class="btn btn-sm btn-primary" onclick="openPlanModal()">Agregar/Actualizar</button>
              <button type="button" class="btn btn-sm btn-danger" onclick="deleteSelectedPlan()">Eliminar</button>
            </div>
            <table class="table table-sm table-bordered" id="tblPlanes">
              <thead class="table-light"><tr><th></th><th>IAFAS</th><th>Tipo</th><th>Contratante</th><th>Condición</th></tr></thead>
              <tbody>
              <?php if (!empty($data['planes'])): ?>
                <?php foreach ($data['planes'] as $i => $plan): ?>
                  <tr>
                    <td><input type="checkbox"></td>
                    <td><?= htmlspecialchars($plan['desaseg'],   ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars($plan['desplan'],   ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars($plan['descont'],   ENT_QUOTES) ?></td>
                    <td><?= htmlspecialchars($plan['desparen'],  ENT_QUOTES) ?></td>
                    <td class="d-none">
                      <input type="hidden" name="planes[<?= $i ?>][pl_codaseg]"  value="<?= htmlspecialchars($plan['codaseg'],   ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_desaseg]"  value="<?= htmlspecialchars($plan['desaseg'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_rucaseg]"  value="<?= htmlspecialchars($plan['rucaseg'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_telaseg]"  value="<?= htmlspecialchars($plan['telaseg'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_codplan]"  value="<?= htmlspecialchars($plan['codplan'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_desplan]"  value="<?= htmlspecialchars($plan['desplan'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_codcont]"  value="<?= htmlspecialchars($plan['codcont'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_descont]"  value="<?= htmlspecialchars($plan['descont'],  ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_codparen]" value="<?= htmlspecialchars($plan['codparen'], ENT_QUOTES) ?>">
                      <input type="hidden" name="planes[<?= $i ?>][pl_desparen]" value="<?= htmlspecialchars($plan['desparen'],ENT_QUOTES) ?>">
                    </td>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
            </tbody>
            </table>
          </fieldset>
        </div>
      </div>

      <div class="mt-4 text-end">
        <button type="submit" class="btn btn-primary">Guardar</button>
      </div>
    </form>
    <!-- Modal UBIGEO -->
    <div class="modal fade" id="modalUbg" tabindex="-1">
      <div class="modal-dialog modal-dialog-centered modal-xg">
        <div class="modal-content">
          <div class="modal-header"><h5 class="modal-title">Seleccionar Distrito</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
          <div class="modal-body p-0"><iframe id="ubgFrame" class="w-100" style ="height:400px; border:none" src="../ficheros/ubicacion_geografica.php?popup=1"></iframe> </div>
        </div>
      </div>
    </div>

<!-- Modal Plan -->
<div class="modal fade" id="modalPlan" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <div class="modal-header">
      <h5 class="modal-title">Actualización de Planes</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body">
      <!-- IAFAS -->
      <div class="mb-3 row align-items-center">
        <label class="col-sm-4 col-form-label">IAFAS :</label>
        <div class="col-sm-8 input-group">
          <input type="text" id="plan_iafas" class="form-control" readonly>
        </div>
        <!-- hidden para guardar el código numérico de la aseguradora -->
        <input type="hidden" id="plan_iafas_codigo">
      </div>

      <!-- Tipo Cliente -->
      <div class="mb-3 row align-items-center">
        <label class="col-sm-4 col-form-label">Tipo Cliente :</label>
        <div class="col-sm-8 input-group">
          <input type="text" id="plan_tipo" class="form-control" readonly>
          <button class="btn btn-outline-secondary" type="button"
                  onclick="openTipoAsegModal()"><i class="bi bi-search"></i></button>
          <input type="hidden" id="plan_tipo_codigo">
        </div>
      </div>

      <!-- Contratante -->
      <div class="mb-3 row align-items-center">
        <label class="col-sm-4 col-form-label">Contratante :</label>
        <div class="col-sm-8 input-group">
          <input type="text" id="plan_contratante" class="form-control" readonly>
        </div>
        <!-- hidden para guardar el código numérico del contratante -->
        <input type="hidden" id="plan_contratante_codigo">
      </div>

      <!-- Condición -->
      <div class="mb-3 row align-items-center">
        <label class="col-sm-4 col-form-label">Condición :</label>
        <div class="col-sm-8">
          <select id="plan_condicion" class="form-select" disabled>
            <option value="">-- Seleccione --</option>
            <?php foreach($condiciones as $c): ?>
              <option value="<?=htmlspecialchars($c['val'])?>">
                <?=htmlspecialchars($c['txt'])?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-success" onclick="savePlan()">Actualizar</button>
      <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Salir</button>
    </div>
  </div></div>
</div>

        <!-- Modal Tipo de Cliente -->
<div class="modal fade" id="modalTipoAseg" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">Seleccionar Tipo de Cliente</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
      </div>
      <div class="modal-body">
        <input
          type="text"
          id="buscarTipoAseg"
          class="form-control mb-2"
          placeholder="Buscar..."
        >
        <table id="tblTipoAseg" class="display table table-sm" style="width:100%">
          <thead>
            <tr>
              <th>Código</th>
              <th>Descripción</th>
              <th>IAFAS</th>
              <th>Contratante</th>
            </tr>
          </thead>
        </table>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
      </div>
    </div>
  </div>
</div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script src="https://cdn.datatables.net/1.13.5/js/jquery.dataTables.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
  <script>
  // --- Tabs (igual que antes) ---
  document.querySelectorAll('#tabMenu a').forEach(el=>{
    el.addEventListener('click',e=>{
      e.preventDefault();
      new bootstrap.Tab(el).show();
    });
  });

  // --- UBIGEO (igual que antes) ---
  let ubgTarget = '';
  function openUbg(t) {
    ubgTarget = t;
    $('#ubgFrame').attr('src','../ficheros/ubicacion_geografica.php?popup=1');
    new bootstrap.Modal($('#modalUbg')).show();
  }
      window.addEventListener('message', e => {
      if (e.origin !== window.location.origin) return;
      if (e.data.tipo === 'distrito') {
        const { codigo, descripcion } = e.data;
        if (ubgTarget === 'dom') {
          // domicilio
          $('#hc_ubdirec').val(codigo);
          $('#hc_ubdirec_desc').val(descripcion);
        } else {
          // nacimiento
          $('#hc_ubnacim').val(codigo);
          $('#hc_ubnac_desc').val(descripcion);
        }
        bootstrap.Modal.getInstance($('#modalUbg')).hide();
      }
    });

  // --- Edad (igual que antes) ---
  $('#hc_fecnac').on('change',function(){
    const b = new Date(this.value), n=new Date();
    if (isNaN(b)) return $('#hc_edad').val('');
    let y=n.getFullYear()-b.getFullYear(),
        m=n.getMonth()-b.getMonth(),
        d=n.getDate()-b.getDate();
    if(d<0){ m--; d+=new Date(n.getFullYear(),n.getMonth(),0).getDate(); }
    if(m<0){ y--; m+=12; }
    $('#hc_edad').val(`${y}a ${m}m ${d}d`);
  });

  // Ejecutar cálculo al cargar si ya hay valor
  $('#hc_fecnac').trigger('change');

  // --- Titular automático (igual que antes) ---
  $('#hc_condicion').on('change',function(){
    const txt = $(this).find('option:selected').text().trim();
    if(txt==='TITULAR'){
      const pt=$('#hc_apepat').val(),
            mt=$('#hc_apemat').val(),
            nm=$('#hc_nombre').val();
      $('#hc_titular').val([pt,mt,nm].filter(Boolean).join(' '));
    } else {
      $('#hc_titular').val('');
    }
  });

  // —————————————————————————————————————————————
  //      LÓGICA DE PLANES CONTRATADOS
  // —————————————————————————————————————————————

  // 1) Asegúrate de haber añadido EN TU HTML (dentro del modalPlan):
  //    <input type="hidden" id="plan_iafas_codigo">
  //    <input type="hidden" id="plan_contratante_codigo">
  //
  // 2) DataTable de “Tipo de Cliente”:
        let tablaTipoAseg;
        function openTipoAsegModal() {
          if (!tablaTipoAseg) {
            tablaTipoAseg = $('#tblTipoAseg').DataTable({
              ajax: {
                url: 'get_tipos_asegurado.php',
                dataSrc: ''
              },
              columns: [
                { data: 'ta_codi',       title: 'Código'       },
                { data: 'ta_desc',       title: 'Descripción'  },
                { data: 'iafas',         title: 'IAFAS'        },
                { data: 'contratante',   title: 'Contratante'  },
                // suponiendo que en tu JSON vienen además los códigos:
                { data: 'ae_codi',       visible: false }, // código IAFAS
                { data: 'ct_codigo',     visible: false }  // código Contratante
              ],
              pageLength: 10
            });

            // Cuando hacen click en una fila
            $('#tblTipoAseg tbody').on('click', 'tr', function() {
              const d = tablaTipoAseg.row(this).data();
              // 1) Texto y código de la aseguradora
              $('#plan_iafas').val(d.iafas);
              $('#plan_iafas_codigo').val(d.ae_codi);
              // 2) Texto y código del plan
              $('#plan_tipo').val(`${d.ta_desc} - ${d.ta_codi}`);
              $('#plan_tipo_codigo').val(d.ta_codi);
              // 3) Texto y código del contratante
              $('#plan_contratante').val(d.contratante);
              $('#plan_contratante_codigo').val(d.ct_codigo);
              // Cerramos modal de selección
              bootstrap.Modal.getInstance($('#modalTipoAseg')).hide();
            });
          } else {
            tablaTipoAseg.ajax.reload();
          }

          new bootstrap.Modal($('#modalTipoAseg')).show();
        }

        // Abre el modal de Planes y limpia los campos
        function openPlanModal() {
          // 1) limpio campos del modal
          $('#plan_iafas, #plan_tipo, #plan_contratante').val('');
          $('#plan_iafas_codigo, #plan_tipo_codigo, #plan_contratante_codigo').val('');
          
          // 2) cargo la condición general y la bloqueo
          const generalCond = $('#hc_condicion').val();
          $('#plan_condicion')
            .val(generalCond)         // selecciono la misma
            .prop('disabled', true);  // la dejo en solo lectura

          // 3) abro el modal
          new bootstrap.Modal($('#modalPlan')).show();
        }

        // Guarda la fila en la tabla de "Planes Contratados"
        function savePlan() {
          const codAseg  = $('#plan_iafas_codigo').val();
          const desAseg  = $('#plan_iafas').val().trim();
          const codPlan  = $('#plan_tipo_codigo').val();
          const desPlan  = $('#plan_tipo').val().trim();
          const codCont  = $('#plan_contratante_codigo').val();
          const desCont  = $('#plan_contratante').val().trim();
          const codParen = $('#plan_condicion').val();
          const desParen = $('#plan_condicion option:selected').text();

          // Validación mínima
          if (!codAseg || !codPlan || !codCont) {
            return Swal.fire({
              icon: 'warning',
              title: '¡Atención!',
              text: 'Debe elegir aseguradora, plan y contratante correctamente.'
            });
          }

          const tbody = $('#tblPlanes tbody');
          const idx   = tbody.children().length;
          const row   = $('<tr>');
          row.append('<td><input type="checkbox"></td>');
          row.append(`<td>${desAseg}</td>`);
          row.append(`<td>${desPlan}</td>`);
          row.append(`<td>${desCont}</td>`);
          row.append(`<td>${desParen}</td>`);

          // Hidden fields que luego lee PHP
          const hiddenTd = $(`
            <td class="d-none">
              <input type="hidden" name="planes[${idx}][pl_codaseg]"   value="${codAseg}">
              <input type="hidden" name="planes[${idx}][pl_desaseg]"   value="${desAseg}">
              <input type="hidden" name="planes[${idx}][pl_rucaseg]"   value="">
              <input type="hidden" name="planes[${idx}][pl_telaseg]"   value="">
              <input type="hidden" name="planes[${idx}][pl_codplan]"   value="${codPlan}">
              <input type="hidden" name="planes[${idx}][pl_desplan]"   value="${desPlan}">
              <input type="hidden" name="planes[${idx}][pl_codcont]"   value="${codCont}">
              <input type="hidden" name="planes[${idx}][pl_descont]"   value="${desCont}">
              <input type="hidden" name="planes[${idx}][pl_codparen]"  value="${codParen}">
              <input type="hidden" name="planes[${idx}][pl_desparen]"  value="${desParen}">
            </td>
          `);

          row.append(hiddenTd);
          tbody.append(row);

          // Cerramos el modal
          new bootstrap.Modal($('#modalPlan')).hide();
        }

        // Elimina las filas seleccionadas y reindexa
        function deleteSelectedPlan() {
          $('#tblPlanes tbody tr').each(function(i, el) {
            if ($(el).find('input[type=checkbox]').is(':checked')) {
              $(el).remove();
            }
          });
          $('#tblPlanes tbody tr').each(function(i, el) {
            $(el).find('input[type=hidden]').each(function() {
              const m = this.name.match(/^planes\[\d+\]\[(.+)\]$/);
              if (m) this.name = `planes[${i}][${m[1]}]`;
            });
          });
        }


  // 6) Validación de DNI existente (igual que antes) …
  $(function(){
    $(document).on('blur','#hc_numdoc',function(){
      const num = $(this).val().trim();
      if(num.length<1) return;
      $.getJSON('check_numdoc.php',{q:num})
        .done(resp=>{
          if(resp.exists){
            Swal.fire({icon:'warning',title:'¡Atención!',text:'DOCUMENTO REGISTRADO ANTERIORMENTE'})
              .then(()=>$('#hc_numdoc').val('').focus());
          }
        });
    });
  });
</script>
    <!-- ============================= -->
      <!-- ENVÍO AJAX Y SWEETALERT2     -->
      <!-- ============================= -->
      <script>
      $(function(){
        $('#frmFili').on('submit', function(e){
          e.preventDefault();                     // evitamos el submit normal
          const url  = $(this).attr('action');    // filiacion_save.php[?idpaciente=…]
          const data = $(this).serialize();       // serializa los campos

          // 1) muestro el loader
          Swal.fire({
            title: 'Guardando…',
            allowOutsideClick: false,
            didOpen: () => Swal.showLoading()
          });

          // 2) envío por AJAX
          $.post(url, data, null, 'json')
            .done(resp => {
              Swal.fire({                         // mensaje de resultado
                icon: resp.success ? 'success' : 'error',
                title: resp.success ? '¡Éxito!'   : 'Error',
                text: resp.message,
                confirmButtonText: resp.success ? 'Ir al menú' : 'Corregir'
              }).then(() => {
                if (resp.success) window.location = 'menu.php';
              });
            })
            .fail(() => {
              Swal.fire({                         // fallo AJAX
                icon: 'error',
                title: 'Error inesperado',
                text: 'Por favor, inténtalo de nuevo.'
              });
            });
        });
      });
      </script>

    <script>
    (function(){
      'use strict'
      // Seleccionamos todos los formularios con class .needs-validation
      document.querySelectorAll('.needs-validation').forEach(form => {
        form.addEventListener('submit', e => {
          if (!form.checkValidity()) {
            e.preventDefault()
            e.stopPropagation()
          }
          form.classList.add('was-validated')
        })
      })
    })()
    </script>
</body>
</html>
