<?php
session_start();
if (!isset($_SESSION['usuario'])) {
  header('Location: ../index.php');
  exit;
}

include "../conexion.php";
header('Content-Type: text/html; charset=utf-8');

// AJAX: búsqueda por JSON
if (isset($_GET['action']) && $_GET['action'] === 'search') {
  header('Content-Type: application/json; charset=utf-8');

  $term         = $_GET['term']         ?? '';
  $tipotarifa   = $_GET['tipotarifa']   ?? '';
  $tipoBusqueda = $_GET['tipoBusqueda'] ?? 'descripcion';

  if (trim($term) === '' || trim($tipotarifa) === '') {
    echo json_encode([]);
    exit;
  }

  // Campo de búsqueda
  $campo = "tf_descripcion";
  switch (strtolower($tipoBusqueda)) {
    case 'codigo':      $campo = "tf_codigo";     break;
    case 'nomenclador': $campo = "tf_nomenc";     break;
  }

  $sql = "
    SELECT 
      t.tf_codigo AS Codigo,
      RTRIM(t.tf_descripcion) AS Descripcion_tarifa,
      a.tt_descripcion AS Actividad,
      t.tf_unidad AS unidad,
      t.tf_precio AS PrecioBase,
      p.ta_desc AS Tarifa,
      p.ta_acredita AS tipcoa,
      t.tf_codigo_tarifa AS idttarifa,
      t.tf_tipmon AS tipomone,
      t.tf_grupo AS grupot,
      t.tf_ca AS tca,
      t.tf_pr AS tpr,
      t.tf_ho AS tho,
      p.ta_fact AS factor_ta,
      p.ta_fach AS factor_hq,
      t.tf_nomenc AS nomenclador,
      t.tf_iberar
    FROM tarifario_base t
    LEFT JOIN tarifario_base_titulo a ON t.tf_titulo = a.tt_codigo
    LEFT JOIN tarifa p ON RTRIM(t.tf_codigo_tarifa) = RTRIM(p.ta_codi)
    WHERE $campo LIKE ?
      AND RTRIM(t.tf_codigo_tarifa) = RTRIM(?)
      AND t.tf_flag = '1'
  ";

  $params = [ "%$term%", $tipotarifa ];
  $stmt = sqlsrv_query($conn, $sql, $params);

  if (!$stmt) {
    echo json_encode(['error' => sqlsrv_errors()]);
    exit;
  }

  $results = [];
  while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $results[] = $row;
  }

  echo json_encode($results);
  exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Buscar Tarifario</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"/>
  <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet"/>
  <style>
  .table-wrap {
    max-height: 400px;
    overflow-y: auto;
  }

  /* Reducir tamaño de fuente y espaciamiento */
  #results tr td {
    font-size: 0.8rem;            /* Tamaño más pequeño */
    padding: 0.35rem 0.45rem;
  }

  /* Efecto hover visual suave sobre la fila completa */
  #results tr {
    transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
  }

  #results tr:hover {
    background-color: #dbeafe !important;  /* azul claro */
    color: #0d47a1 !important;             /* texto azul oscuro */
    box-shadow: inset 0 0 0 1px #60a5fa;   /* borde interno azul claro */
    cursor: pointer;
  }

  #results tr:hover td {
    font-weight: 500;
  }
</style>
</head>

<body class="p-3">
  <div class="d-flex justify-content-between align-items-center mb-3">
    <h5 class="mb-0">Buscar servicios según tarifario</h5>
    <button type="button" class="btn btn-secondary btn-sm" onclick="cerrarModal()">
        <i class="fas fa-arrow-left"></i> Volver a Detalle de Cita
    </button>
  </div>

  <div class="row mb-2">
    <div class="col">
      <label class="form-label">Buscar por:</label>
      <div class="input-group">
        <select id="tipoBusqueda" class="form-select" style="max-width: 160px;">
          <option value="descripcion">Descripción</option>
          <option value="codigo">Código</option>
          <option value="nomenclador">Nomenclador</option>
        </select>
        <input type="text" id="term" class="form-control" placeholder="Buscar...">
        <button type="button" id="btnSearch" class="btn btn-primary">
          <i class="fas fa-search"></i> Buscar
        </button>
      </div>
    </div>
  </div>

  <div class="table-wrap">
    <table class="table table-striped table-sm">
      <thead class="table-light">
        <tr>
          <th>Código</th>
          <th>Descripción</th>
          <th>Unidad</th>
          <th>Precio</th>
          <th>Actividad</th>
          <th>Nomenclador</th>
        </tr>
      </thead>
      <tbody id="results">
        <tr><td colspan="6" class="text-muted">Use el cuadro de búsqueda para iniciar</td></tr>
      </tbody>
    </table>
  </div>

  <div class="d-flex justify-content-between align-items-center mt-2">
    <button type="button" id="prevPage" class="btn btn-sm btn-secondary" disabled>&laquo; Anterior</button>
    <span id="pageInfo">Página 0 de 0</span>
    <button type="button" id="nextPage" class="btn btn-sm btn-secondary" disabled>Siguiente &raquo;</button>
  </div>

  <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
  <script>
    let allData = [];
    let currentPage = 1;
    const pageSize = 10;

    function renderPage() {
      const start = (currentPage - 1) * pageSize;
      const slice = allData.slice(start, start + pageSize);
      const $tb = $('#results').empty();

      if (!slice.length) {
        $tb.append('<tr><td colspan="6" class="text-muted">No hay resultados</td></tr>');
      } else {
        slice.forEach(r => {
          $tb.append(`
            <tr data-codigo="${r.Codigo}" data-desc="${r.Descripcion_tarifa}" data-precio="${r.PrecioBase}">
              <td>${r.Codigo}</td>
              <td>${r.Descripcion_tarifa}</td>
              <td>${r.unidad}</td>
              <td>${r.PrecioBase}</td>
              <td>${r.Actividad}</td>
              <td>${r.nomenclador}</td>
            </tr>
          `);
        });
      }

      const total = Math.ceil(allData.length / pageSize) || 1;
      $('#pageInfo').text(`Página ${currentPage} de ${total}`);
      $('#prevPage').prop('disabled', currentPage === 1);
      $('#nextPage').prop('disabled', currentPage === total);
    }

    $(function(){
      const urlParams  = new URLSearchParams(window.location.search);
      const tipotarifa = urlParams.get('tipotarifa') || '';

      $('#btnSearch').click(function(){
        const term = $('#term').val().trim();
        const tipoBusqueda = $('#tipoBusqueda').val();

        if (!term || !tipotarifa) {
          alert("Debe ingresar un término de búsqueda y tener un tarifario válido.");
          return;
        }

        $.getJSON('buscartarifa.php', {
          action: 'search',
          term,
          tipotarifa,
          tipoBusqueda
        }, data => {
          if (data.error) {
            alert('Error: ' + JSON.stringify(data.error));
            return;
          }
          allData = data;
          currentPage = 1;
          renderPage();
        });
      });

      $('#prevPage').click(() => { if (currentPage > 1) currentPage--, renderPage(); });
      $('#nextPage').click(() => {
        const total = Math.ceil(allData.length / pageSize);
        if (currentPage < total) currentPage++, renderPage();
      });

      let selectedRow = null;
      $('#results').on('click', 'tr', function () {
        // Deselecciona fila anterior
        if (selectedRow) {
          $(selectedRow).removeClass('selected-row');
        }
        // Selecciona nueva fila
        selectedRow = this;
        $(this).addClass('selected-row');
      });

      $('#results').on('dblclick', 'tr', function () {
      const codigo = $(this).attr('data-codigo');
      const desc   = $(this).attr('data-desc');

      const filaData = allData.find(d => d.Codigo === codigo);
      const editable = Number(filaData?.tf_iberar) === 1 ? '1' : '0';

      const precioBase = parseFloat(filaData?.PrecioBase) || 0;
      const unidad     = parseFloat(filaData?.unidad) || 0;
      const factor     = parseFloat(filaData?.factor_ta) || 0;

      let precioFinal = 0;
      if (precioBase > 0) {
        precioFinal = precioBase;
      } else if (unidad > 0 && factor > 0) {
        precioFinal = unidad * factor;
      }
      console.log("tf_iberar recibido:", filaData?.tf_iberar);
      console.log("editable:", editable);

      // Verifica si ya está cargado en el padre
      if (window.parent && typeof window.parent.verificarServicioCargado === 'function') {
        const yaExiste = window.parent.verificarServicioCargado(codigo);
        if (yaExiste) {
          alert("ITEM CARGADO ANTERIORMENTE");
          return;
        }
      }

      // Llama a la función en el padre
      if (window.parent && typeof window.parent.cargarServicio === 'function') {
        window.parent.cargarServicio({
          codigo,
          descripcion: desc,
          precio: precioFinal,
          editable,
          unidad,
          factor
        });

        if (window.parent && typeof window.parent.cerrarModalTarifario === 'function') {
          window.parent.cerrarModalTarifario();
        } else {
          console.warn("No se encontró cerrarModalTarifario() en el padre");
        }
      }
     });
    });

    function cerrarModal() {
    if (window.parent) {
      if (window.parent && typeof window.parent.cerrarModalTarifario === 'function') {
          window.parent.cerrarModalTarifario();
          }
    }
  }
  </script>
</body>
</html>
