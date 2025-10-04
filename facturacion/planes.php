<?php
// facturacion/planes.php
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

// 1) Procesar GUARDAR PLAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    $tarifa        = $_POST['tarifa'];
    $assigned_json = $_POST['assigned_json'] ?? '[]';
    $assigned      = json_decode($assigned_json, true);
    if (!is_array($assigned)) {
        $assigned = [];
    }
    $assignedKeys = array_flip($assigned);

    // 1.a) Elimina asignaciones previas
    exec_query($conn,
        "DELETE FROM tarifario_base WHERE tf_codigo_tarifa = ?",
        [$tarifa]
    );

    // 1.b) (Opcional) código de variable PRECIO
    $xvar = null;
    $tv = exec_query($conn,
        "SELECT tv_codi FROM tipo_variable WHERE tv_desc LIKE '%PRECIO%'",
        []
    );
    if ($row = sqlsrv_fetch_array($tv, SQLSRV_FETCH_ASSOC)) {
        $xvar = $row['tv_codi'];
    }

    // 1.c) Leer plan base '001'
    $base = exec_query($conn,
        "SELECT 
            tf_titulo, tf_subtitulo, tf_codigo, tf_descripcion,
            tf_precio, tf_tipmon, tf_ctacon, tf_unidad, tf_flag
         FROM tarifario_base
        WHERE tf_codigo_tarifa = '001'
        ORDER BY tf_titulo, tf_subtitulo, tf_codigo",
        []
    );

    // 1.d) Inserta sólo los ítems asignados
    while ($r = sqlsrv_fetch_array($base, SQLSRV_FETCH_ASSOC)) {
        $key = "{$r['tf_titulo']}|{$r['tf_subtitulo']}|{$r['tf_codigo']}";
        if (!isset($assignedKeys[$key])) {
            continue;
        }
        exec_query($conn,
            "INSERT INTO tarifario_base (
                tf_titulo, tf_subtitulo, tf_codigo, tf_descripcion,
                tf_codigo_tarifa, tf_precio, tf_tipmon, tf_usuario,
                tf_ctacon, tf_unidad, tf_flag, tf_fechacreacion
             ) VALUES (
                ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, GETDATE()
             )",
            [
                $r['tf_titulo'], $r['tf_subtitulo'], $r['tf_codigo'],
                $r['tf_descripcion'], $tarifa, $r['tf_precio'],
                $r['tf_tipmon'], $_SESSION['usuario'],
                $r['tf_ctacon'], $r['tf_unidad'], $r['tf_flag']
            ]
        );
    }

    header("Location: planes.php?tarifa=" . urlencode($tarifa) . "&status=ok");
    exit();
}

// 2) Listar Tarifas
$tarifas = [];
$tq = exec_query($conn,
    "SELECT ae_codi, ae_desc
       FROM Aseguradora
      WHERE ae_flag='1'
      ORDER BY ae_codi",
    []
);
while ($r = sqlsrv_fetch_array($tq, SQLSRV_FETCH_ASSOC)) {
    $tarifas[$r['ae_codi']] = $r['ae_desc'];
}
$selectedTarifa = $_GET['tarifa'] ?? '';

// 3) Armar datos para jsTree
$tree = [];
// títulos
$tt = exec_query($conn,
    "SELECT tt_codigo, tt_descripcion
       FROM tarifario_base_titulo
      ORDER BY tt_codigo",
    []
);
while ($row = sqlsrv_fetch_array($tt, SQLSRV_FETCH_ASSOC)) {
    $tree[$row['tt_codigo']] = [
        'desc' => $row['tt_descripcion'],
        'sub'  => []
    ];
}
// subtítulos
$st = exec_query($conn,
    "SELECT ts_titulo, ts_codigo, ts_descripcion
       FROM tarifario_base_subtitulo
      ORDER BY ts_titulo, ts_codigo",
    []
);
while ($row = sqlsrv_fetch_array($st, SQLSRV_FETCH_ASSOC)) {
    $t = $row['ts_titulo'];
    if (isset($tree[$t])) {
        $tree[$t]['sub'][$row['ts_codigo']] = [
            'desc'  => $row['ts_descripcion'],
            'items' => []
        ];
    }
}
// ítems
$it = exec_query($conn,
    "SELECT tf_titulo, tf_subtitulo, tf_codigo, tf_descripcion
       FROM tarifario_base
      WHERE tf_codigo_tarifa='001'
      ORDER BY tf_titulo, tf_subtitulo, tf_codigo",
    []
);
while ($row = sqlsrv_fetch_array($it, SQLSRV_FETCH_ASSOC)) {
    $t = $row['tf_titulo'];
    $s = $row['tf_subtitulo'];
    if (isset($tree[$t]['sub'][$s])) {
        $tree[$t]['sub'][$s]['items'][] = [
            'code' => $row['tf_codigo'],
            'desc' => $row['tf_descripcion']
        ];
    }
}

// 4) Ítems ya asignados
$assignedList = [];
if ($selectedTarifa !== '') {
    $aq = exec_query($conn,
      "SELECT tf_titulo, tf_subtitulo, tf_codigo, tf_descripcion
         FROM tarifario_base
        WHERE tf_codigo_tarifa = ?
        ORDER BY tf_titulo, tf_subtitulo, tf_codigo",
      [$selectedTarifa]
    );
    while ($r = sqlsrv_fetch_array($aq, SQLSRV_FETCH_ASSOC)) {
        $key = "{$r['tf_titulo']}|{$r['tf_subtitulo']}|{$r['tf_codigo']}";
        $assignedList[$key] = "{$r['tf_codigo']} – {$r['tf_descripcion']}";
    }
}

$status = $_GET['status'] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Planes / Tarifario Base</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <!-- jsTree -->
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/jstree/dist/themes/default/style.min.css" />
  <script src="https://cdn.jsdelivr.net/npm/jquery/dist/jquery.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/jstree/dist/jstree.min.js"></script>
  <!-- SweetAlert2 -->
  <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
  <style>
    #tree-container { 
      max-height: 350px; 
      overflow: auto; 
      border: 1px solid #ccc; 
      padding: .5rem; 
      background: #fff;
    }
    #searchResults {
      max-height: 200px;
      overflow-y: auto;
      margin-top: .5rem;
    }
    #searchResults li { cursor: pointer; padding: .25rem; }
    #searchResults li:hover { background: #f0f0f0; }
  </style>
</head>
<body class="container py-4">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h3>Planes / Tarifario Base</h3>
    <a href="menu.php" class="btn btn-secondary">← Volver al Menú</a>
  </div>

  <?php if ($status === 'ok'): ?>
    <div class="alert alert-success">Tarifario cargado correctamente.</div>
  <?php endif ?>

  <!-- Selección de tarifa -->
  <form method="get" id="loadForm" class="row g-2 align-items-end mb-4">
    <div class="col-auto">
      <label for="selTarifa">Tarifa:</label>
      <select name="tarifa" id="selTarifa" class="form-select">
        <option value="" <?= $selectedTarifa === '' ? 'selected' : '' ?>>-- seleccione tarifa --</option>
        <?php foreach ($tarifas as $c => $d): ?>
          <option value="<?= htmlspecialchars($c) ?>" <?= $c === $selectedTarifa ? 'selected' : ''?>>
            <?= htmlspecialchars("$c – $d") ?>
          </option>
        <?php endforeach ?>
      </select>
    </div>
    <div class="col-auto">
      <button type="submit" class="btn btn-primary">CARGAR TARIFARIO</button>
      <span id="loading" class="ms-2" style="display:none;"> </span>
    </div>
  </form>

  <!-- Formulario de guardado -->
  <form method="post" id="saveForm">
    <input type="hidden" name="tarifa" value="<?= htmlspecialchars($selectedTarifa) ?>">
    <input type="hidden" name="save_plan" value="1">
    <input type="hidden" name="assigned_json" id="assigned_json" value="[]">

    <div class="row">
      <!-- Buscador + árbol + lista de coincidencias -->
      <div class="col-md-5">
        <input type="text" id="treeSearch" class="form-control mb-1" placeholder="Buscar ítems...">
        <div id="tree-container"></div>
        <ul id="searchResults" class="list-group"></ul>
      </div>
      <!-- botones de acción -->
      <div class="col-md-2 d-flex flex-column align-items-center justify-content-center">
        <button type="button" id="btnAssign" class="btn btn-outline-primary mb-2" onclick="doAssign()" disabled>▶</button>
        <button type="button" id="btnUnassign" class="btn btn-outline-primary mb-2" onclick="doUnassign()" disabled>◀</button>
        <button type="button" id="btnAssignAll" class="btn btn-outline-primary mb-2" onclick="doAssignAll()" disabled>▶▶</button>
        <button type="button" id="btnUnassignAll" class="btn btn-outline-primary mb-2" onclick="doUnassignAll()" disabled>◀◀</button>
      </div>
      <!-- lista asignados -->
      <div class="col-md-5">
        <select id="assigned" class="form-select" size="18" multiple>
          <?php foreach ($assignedList as $v => $lab): ?>
            <option value="<?= htmlspecialchars($v) ?>"><?= htmlspecialchars($lab) ?></option>
          <?php endforeach ?>
        </select>
      </div>
    </div>

    <div class="mt-4">
      <button type="submit" id="btnSave" class="btn btn-success" disabled>Guardar Plan</button>
    </div>
  </form>

  <script>
  $(function(){
    // Preparar datos para jsTree
    const raw = <?= json_encode($tree) ?>;
    const data = [];
    for (let t in raw) {
      const subs = [];
      raw[t].sub && Object.entries(raw[t].sub).forEach(([s, sNode])=>{
        const items = sNode.items.map(it=>({
          id: `${t}|${s}|${it.code}`,
          text: `${it.code} – ${it.desc}`,
          children: false
        }));
        subs.push({
          id: `${t}|${s}`,
          text: `${s} – ${sNode.desc}`,
          children: items
        });
      });
      data.push({ id: t, text: `${t} – ${raw[t].desc}`, children: subs });
    }

    // Inicializar jsTree con filtrado de búsqueda
    $('#tree-container').jstree({
      core: { data },
      plugins: ['checkbox','search'],
      checkbox: { three_state: false, whole_node: false, tie_selection: false },
      search: {
        show_only_matches: true,
        show_only_matches_children: true,
        case_insensitive: true
      }
    });

    // Habilita o deshabilita botones
    function toggleButtons(on) {
      $('#btnAssign, #btnUnassign, #btnAssignAll, #btnUnassignAll, #btnSave')
        .prop('disabled', !on);
    }

    // Al enviar LoadForm
    $('#loadForm').on('submit', function(e){
      e.preventDefault();
      const tarifa = $('#selTarifa').val();
      if (!tarifa) {
        Swal.fire({ icon:'error', title:'NO SELECCIONO NINGUNA TARIFA' });
        return;
      }
      Swal.fire({
        title: 'Procesando tarifario...',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
        timer: 2000, timerProgressBar: true
      }).then(() => {
        toggleButtons(true);
        this.submit();
      });
    });

    // Si ya hay tarifa al cargar la página
    if ($('#selTarifa').val()) {
      toggleButtons(true);
    }

    // Al enviar SaveForm
    $('#saveForm').on('submit', function(e){
      e.preventDefault();
      const tarifa = $('#selTarifa').val();
      if (!tarifa) {
        Swal.fire({ icon:'error', title:'NO SE PUEDE GUARDAR TARIFA, NO SELECCIONO UNA TARIFA' });
        return;
      }
      if ($('#assigned option').length === 0) {
        Swal.fire({ icon:'error', title:'LA LISTA DE ITEMS ASIGNADOS NO PUEDE ESTAR VACÍA' });
        return;
      }
      Swal.fire({
        title: '¿Está seguro de generar el nuevo plan?',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, generar',
        cancelButtonText: 'No'
      }).then(res => {
        if (res.isConfirmed) {
          const vals = Array.from($('#assigned option')).map(o => o.value);
          $('#assigned_json').val(JSON.stringify(vals));
          this.submit();
        }
      });
    });

    // Búsqueda y listado de coincidencias
    let to = false;
    $('#treeSearch').keyup(function(){
      if (to) clearTimeout(to);
      to = setTimeout(()=>{
        const term = $(this).val().trim().toLowerCase();
        const tree = $('#tree-container').jstree(true);
        tree.search(term);
        // Construir lista de resultados
        const matches = tree.get_json('#', { flat: true })
          .filter(n => !n.children.length && n.text.toLowerCase().includes(term));
        const $res = $('#searchResults').empty();
        matches.forEach(n => {
          $('<li>')
            .addClass('list-group-item list-group-item-action')
            .text(n.text)
            .appendTo($res)
            .on('click', ()=>{
              tree.open_node(n.parent);
              tree.check_node(n.id);
              $('html, body').animate({
                scrollTop: $('#tree-container').offset().top
              }, 300);
            });
        });
      }, 250);
    });
  });

  // Asignar uno
  function doAssign(){
    const tarifa = $('#selTarifa').val();
    if (!tarifa) {
      Swal.fire({ icon:'info', title:'NO SELECCIONO NINGUNA TARIFA' });
      return;
    }
    const tree = $('#tree-container').jstree(true);
    const sel = tree.get_checked(true).filter(n => !n.children.length);
    if (sel.length === 0) {
      Swal.fire({ icon:'info', title:'NO SELECCIONO NINGUN ITEM A CARGAR' });
      return;
    }
    sel.forEach(n => {
      const v = n.id, txt = n.text;
      if (![...$('#assigned option')].some(o=>o.value===v)) {
        $('#assigned').append(new Option(txt, v));
        Swal.fire({ icon:'success', title:'Item cargado al tarifario' });
      } else {
        Swal.fire({ icon:'warning', title:'Item ya fue cargado anteriormente' });
      }
      tree.uncheck_node(n);
    });
  }

  // Asignar todos
function doAssignAll() {
  const tarifa = $('#selTarifa').val();
  if (!tarifa) {
    Swal.fire({ icon: 'info', title: 'NO SELECCIONÓ NINGUNA TARIFA' });
    return;
  }

  Swal.fire({
    title: 'Procesando...',
    text: 'Cargando todos los ítems del tarifario...',
    allowOutsideClick: false,
    didOpen: () => Swal.showLoading()
  });

  const tree = $('#tree-container').jstree(true);
  tree.open_all();

  setTimeout(() => {
    // Solo ítems con código de 6 caracteres
const leaves = tree.get_json('#', { flat: true }).filter(n => {
  const parts = n.id.split('|');
  const code = parts[2]?.trim() || '';
  return parts.length === 3 && code.length === 6 && /^[0-9]{6}$/.test(code);
});

    const assigned = $('#assigned');
    const existingValues = new Set([...assigned.find('option')].map(opt => opt.value));

    let count = 0;

    leaves.forEach(n => {
      if (!existingValues.has(n.id)) {
        assigned.append(new Option(n.text, n.id));
        existingValues.add(n.id); // asegurar unicidad incluso en esta ejecución
        count++;
      }
    });

    Swal.fire({
      icon: 'success',
      title: 'Carga completa',
      html: `Se agregaron <b>${count}</b> ítems con código válido.`,
      timer: 2500,
      showConfirmButton: false
    });
  }, 500);
}




  // Desasignar uno
  function doUnassign(){
    const tarifa = $('#selTarifa').val();
    if (!tarifa) {
      Swal.fire({ icon:'info', title:'NO SELECCIONO NINGUNA TARIFA' });
      return;
    }
    const selOpts = $('#assigned option:selected');
    if (selOpts.length === 0) {
      Swal.fire({ icon:'info', title:'NO SELECCIONO NINGUN ITEM PARA QUITAR' });
      return;
    }
    Swal.fire({
      title: '¿Desea quitar este item del tarifario?',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Sí',
      cancelButtonText: 'No'
    }).then(res => {
      if (res.isConfirmed) selOpts.remove();
    });
  }

  // Desasignar todos
  function doUnassignAll(){
    const tarifa = $('#selTarifa').val();
    if (!tarifa) {
      Swal.fire({ icon:'info', title:'NO SELECCIONO NINGUNA TARIFA' });
      return;
    }
    Swal.fire({
      title: '¿Desea quitar todos los items del tarifario?',
      icon: 'question',
      showCancelButton: true,
      confirmButtonText: 'Sí',
      cancelButtonText: 'No'
    }).then(res => {
      if (res.isConfirmed) $('#assigned').empty();
    });
  }
  </script>
</body>
</html>
