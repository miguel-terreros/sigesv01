<?php
session_start();
if (!isset($_SESSION['usuario'])) {
    header("Location: ../index.php");
    exit;
}
include "../conexion.php";

function exec_query($conn, $sql, $p = []) {
    $st = sqlsrv_query($conn, $sql, $p);
    if (!$st) die(print_r(sqlsrv_errors(), true));
    return $st;
}

// **ENDPOINT AJAX**: devuelve JSON según action
if (isset($_GET['action'])) {
    header('Content-Type: application/json; charset=utf-8');
    $act = $_GET['action'];
    switch ($act) {
      case 'listPaises':
        $rs = exec_query($conn,
          "SELECT Pa_Codigo AS code, Pa_Descripcion AS label
             FROM Paises ORDER BY Pa_Descripcion");
        $out = [];
        while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC))
          $out[] = $r;
        echo json_encode($out);
        break;

      case 'listDepartamentos':
        $pa = $_GET['pa'] ?? '';
        $rs = exec_query($conn,
          "SELECT Dp_Codigo AS code, Dp_Descripcion AS label
             FROM Departamentos
            WHERE Pa_Codigo = ?
            ORDER BY Dp_Descripcion", [$pa]);
        $out = [];
        while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC))
          $out[] = $r;
        echo json_encode($out);
        break;

      case 'listProvincias':
        $dp = $_GET['dp'] ?? '';
        $rs = exec_query($conn,
          "SELECT Pv_Codigo AS code, Pv_Descripcion AS label
             FROM Provincias
            WHERE Dp_Codigo = ?
            ORDER BY Pv_Descripcion", [$dp]);
        $out = [];
        while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC))
          $out[] = $r;
        echo json_encode($out);
        break;

      case 'listDistritos':
        $dp = $_GET['dp'] ?? '';
        $pv = $_GET['pv'] ?? '';
        $rs = exec_query($conn,
          "SELECT GN_CODIGO AS code, Dt_Descripcion AS label
          FROM Distritos
          WHERE Dp_Codigo = ? AND Pv_Codigo = ?
          ORDER BY Dt_Descripcion", [$dp, $pv]);
        $out = [];
        while($r=sqlsrv_fetch_array($rs,SQLSRV_FETCH_ASSOC))
          $out[] = $r;
        echo json_encode($out);
        break;
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Ubicación Geográfica</title>
  <link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"
    rel="stylesheet"
  />
  <style>
    body, html { height:100%; margin:0; background:#f0f0f0; }
    .mini-window {
      max-width: 900px; width:100%; margin:auto;
      padding:1rem; box-shadow:0 0 12px rgba(0,0,0,0.2);
      border-radius:8px; background:#fff;
      position:absolute; top:50%; left:50%;
      transform:translate(-50%,-50%);
    }
  </style>
</head>
<body>
  <div class="mini-window">
    <div class="d-flex justify-content-between align-items-center mb-4">
      <h4 class="m-0">Fichero: Ubicación Geográfica</h4>
   </div>

    <form id="frmUbic" class="row g-3">
      <div class="col-md-3">
        <label for="selPais" class="form-label">País</label>
        <select id="selPais" class="form-select">
          <option value="">—</option>
        </select>
      </div>
      <div class="col-md-3">
        <label for="selDp" class="form-label">Departamento</label>
        <select id="selDp" class="form-select" disabled>
          <option value="">—</option>
        </select>
      </div>
      <div class="col-md-3">
        <label for="selPv" class="form-label">Provincia</label>
        <select id="selPv" class="form-select" disabled>
          <option value="">—</option>
        </select>
      </div>
      <div class="col-md-3">
        <label for="selDt" class="form-label">Distrito</label>
        <select id="selDt" class="form-select" disabled>
          <option value="">—</option>
        </select>
      </div>
    </form>
  </div>

  <script src="//code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$(function(){
  function fill(sel, arr){
    let opts = '<option value="">—</option>';
    arr.forEach(o=> opts += `<option value="${o.code}">${o.label}</option>`);
    sel.html(opts).prop('disabled', arr.length===0);
  }

  // 1) Países
  $.getJSON('ubicacion_geografica.php?action=listPaises', data=>{
    fill($('#selPais'), data);
  });

  // 2) Departamentos
  $('#selPais').change(function(){
    const pa = this.value;
    fill($('#selDp'),[]);
    fill($('#selPv'),[]);
    fill($('#selDt'),[]);
    if(!pa) return;
    $.getJSON('ubicacion_geografica.php?action=listDepartamentos',{ pa }, data=>{
      fill($('#selDp'), data);
    });
  });

  // 3) Provincias
  $('#selDp').change(function(){
    const dp = this.value;
    fill($('#selPv'),[]);
    fill($('#selDt'),[]);
    if(!dp) return;
    $.getJSON('ubicacion_geografica.php?action=listProvincias',{ dp }, data=>{
      fill($('#selPv'), data);
    });
  });

  // 4) Distritos
  $('#selPv').change(function(){
    const dp = $('#selDp').val();
    const pv = this.value;
    fill($('#selDt'),[]);
    if(!dp||!pv) return;
    $.getJSON('ubicacion_geografica.php?action=listDistritos',{ dp, pv }, data=>{
      fill($('#selDt'), data);
    });
  });

  // 5) Al elegir un distrito, se envía al padre
  $('#selDt').change(function(){
    const code  = this.value;
    const label = $(this).find('option:selected').text();
    if (!code) return;
    window.parent.postMessage({
      tipo: 'distrito',
      codigo: code,
      descripcion: label
    }, '*');
  });
});
</script>

</body>
</html>
