<?php
// consulta_cie10.php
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

// Mapeo de campos de búsqueda
$fields = [
    'Codigo'      => 'c.Codigo',
    'Descripcion' => 'c.Descripcion',
    'Capitulo'    => 'dc.Descripcion'  // permite buscar también por texto de capítulo
];

$selectedField = $_GET['field'] ?? '';
$searchTerm    = trim($_GET['term'] ?? '');
$results       = [];
$error         = '';
$info          = '';

if (isset($_GET['search'])) {
    // Validar campo
    if (!isset($fields[$selectedField]) || $selectedField === '') {
        $error = "Seleccione un criterio de búsqueda válido.";
    } elseif ($searchTerm === '') {
        $error = "Debe ingresar un término de búsqueda.";
    } else {
        // Consulta con INNER JOIN a DiagnosticosCapitulos
        $sql = "
            SELECT 
              c.Codigo, 
              c.Descripcion, 
              dc.Descripcion AS CapituloDescripcion
            FROM cie10 c
            INNER JOIN DiagnosticosCapitulos dc 
              ON c.Capitulo = dc.IdCapitulo
            WHERE {$fields[$selectedField]} COLLATE Latin1_General_CI_AS LIKE ?
            ORDER BY c.Codigo
        ";
        $param = ["%{$searchTerm}%"];
        $stmt = exec_query($conn, $sql, $param);
        while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
            $results[] = $row;
        }
        if (count($results) === 0) {
            $info = "No se encontraron coincidencias.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Búsqueda de Diagnósticos CIE-X</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons/font/bootstrap-icons.css" rel="stylesheet">
  <style>
    body { padding: 20px; }
    .grid tbody tr:hover { background: #f0f8ff; cursor: pointer; }
    .grid { max-height: 300px; overflow-y: auto; display: block; }
    .grid table { width: 100%; }
    .actions { margin-top: 15px; }
  </style>
</head>
<body class="container">
  <h4 class="mb-4">Búsqueda de Diagnósticos CIE-X</h4>

  <?php if ($error): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
  <?php elseif ($info): ?>
    <div class="alert alert-info"><?= htmlspecialchars($info) ?></div>
  <?php endif ?>

  <form method="get" class="row g-2 align-items-center mb-3">
    <div class="col-auto">
      <label for="field" class="form-label">Dato a Buscar:</label>
      <select name="field" id="field" class="form-select">
        <option value="">-- Seleccione --</option>
        <?php foreach ($fields as $label => $col): ?>
          <option value="<?= $label ?>" <?= $label === $selectedField ? 'selected' : '' ?>>
            <?= $label ?>
          </option>
        <?php endforeach ?>
      </select>
    </div>
    <div class="col-auto">
      <label for="term" class="form-label">&nbsp;</label>
      <div class="input-group">
        <input type="text" name="term" id="term" class="form-control"
               placeholder="Escriba aquí..." value="<?= htmlspecialchars($searchTerm) ?>">
        <button class="btn btn-outline-secondary" type="submit" name="search">
          <i class="bi bi-search"></i>
        </button>
        <button class="btn btn-outline-secondary" type="button" id="btn-clear">
          <i class="bi bi-trash"></i>
        </button>
      </div>
    </div>
  </form>

  <div class="grid border rounded">
    <table class="table table-sm mb-0">
      <thead class="table-light sticky-top">
        <tr>
          <th>Código</th>
          <th>Descripción</th>
          <th>Capítulo</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($results as $r): ?>
        <tr>
          <td><?= htmlspecialchars($r['Codigo']) ?></td>
          <td><?= htmlspecialchars($r['Descripcion']) ?></td>
          <td><?= htmlspecialchars($r['CapituloDescripcion']) ?></td>
        </tr>
        <?php endforeach ?>
      </tbody>
    </table>
  </div>

  <div class="actions text-end">
    <button class="btn btn-secondary me-2" onclick="window.print();">
      <i class="bi bi-printer"></i> Imprimir
    </button>
    <button class="btn btn-danger" onclick="window.location='../admision/menu.php'">
      <i class="bi bi-arrow-left-circle"></i> Volver al Menú
    </button>
  </div>

  <script>
    // Limpia filtros y resultados
    document.getElementById('btn-clear').addEventListener('click', () => {
      document.getElementById('field').value = '';
      document.getElementById('term').value = '';
      window.location = 'consulta_cie10.php';
    });
  </script>
</body>
</html>
