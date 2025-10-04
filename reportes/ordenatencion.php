<?php
ob_clean();
ob_start();
// Mostrar todos los errores mientras depuramos
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 1) Incluir conexión y TCPDF
require_once('../conexion.php');
require_once('../libs/tcpdf/tcpdf.php');

session_start();
if (!isset($_SESSION['usuario'])) {
    die("No autorizado");
}

date_default_timezone_set("America/Lima");

// Obtener tasa de IGV (porcentaje) y convertir a decimal
$sqlIGV    = "SELECT pr_valpar FROM parametros WHERE pr_codpar = 'IGV'";
$stmtIGV   = sqlsrv_query($conn, $sqlIGV);
$rowIGV    = sqlsrv_fetch_array($stmtIGV, SQLSRV_FETCH_ASSOC);
$igvPercent = isset($rowIGV['pr_valpar']) ? floatval($rowIGV['pr_valpar']) : 0;
$igvRate   = $igvPercent / 100;

// 3) Recibir datos por POST
$cuenta          = $_POST['cuenta']                ?? '';
$historia        = $_POST['historia']              ?? '';
$fecha_atencion  = $_POST['fecha']                 ?? '';
$edad            = $_POST['edad']                  ?? '';
$turno           = $_POST['hora']                  ?? '';
$paciente        = $_POST['apellidosNombres']      ?? '';
$pacientetitu    = $_POST['titular']               ?? '';
$iafas           = $_POST['tarifario']             ?? '';
$contratante     = $_POST['ci_tipopacdesc']        ?? '';
$medico          = $_POST['medico']                ?? '';
$servicio        = $_POST['servicioSolicitado']    ?? '';
$consultorio     = $_POST['consultorio']           ?? '';
$detalle         = json_decode($_POST['detalle'], true) ?: [];
$usuario         = $_SESSION['usuario'];
$copavar         = $_POST['copavar']               ?? '';
$condiciones     = $_POST['condiciones_especiales'] ?? '--';

// 4) Crear PDF
$pdf = new TCPDF("P", "mm", "A4", true, 'UTF-8', false);
$pdf->SetMargins(10, 10, 10);
$pdf->AddPage();
$pdf->SetFont('helvetica', '', 9);

// 5) Título y cabecera
$pdf->SetFont('', 'B', 12);
$pdf->Cell(0, 6, "CLINICA INTERNACIONAL SAN RAFAEL", 0, 1, 'C');
$pdf->SetFont('', 'B', 11);
$pdf->Cell(0, 6, "ORDEN DE ATENCIÓN - CONSULTA AMBULATORIA", 0, 1, 'C');
$pdf->Ln(3);

$pdf->SetFont('', 'B', 9);
$pdf->Cell(0, 6, 'NUMERO DE CUENTA: ' . $cuenta, 0, 1);
$pdf->Ln(1);

// Filas de datos
$pdf->SetFont('', 'B', 9);
$pdf->Cell(35, 5, 'BENEFICIO:', 0, 0);
$pdf->SetFont('', '', 9);
$pdf->Cell(65, 5, 'ATENCION', 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'FECHA ATEN:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $fecha_atencion, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'CONTRATANTE:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $contratante, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'PLAN:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $iafas, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'HORA APROXIMADA:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $turno, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'N° HISTORIA:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $historia, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'EDAD:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $edad, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'MEDICO:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $medico, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'TITULAR:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $pacientetitu, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'SERVICIO:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $servicio, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'IAFAS:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $iafas, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'CONSULTORIO:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $consultorio, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'PACIENTE:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, $paciente, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'COPAGO VARIABLE:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $copavar, 0, 0);
$pdf->SetFont('', 'B');
$pdf->Cell(35, 5, 'CONDIC. ESPECIAL:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(65, 5, $condiciones, 0, 1);

$pdf->SetFont('', 'B');
$pdf->Cell(30, 5, 'COPAGO PACIENTE:', 0, 0);
$pdf->SetFont('', '');
$pdf->Cell(0, 5, '--', 0, 1);

$pdf->Ln(3);

// 6)Encabezados de la tabla
$pdf->SetFillColor(230, 230, 230);
$pdf->SetFont('', 'B', 8);
$headers = [
    'CÓDIGO','DESCRIPCIÓN','CANT.','P/UNIT.',
    'S/ IGV','TOTAL','COP.VAR','COP.FIJO','P.ASEG.'
];
$w = [15, 70, 11, 12, 15, 15, 15, 15, 15];
foreach ($headers as $i => $txt) {
    $pdf->Cell($w[$i], 6, $txt, 1, 0, 'C', 1);
}
$pdf->Ln();

// Variables acumulativas para totales
$sumCopVar  = 0;
$sumCopFijo = 0;
$sumAseg    = 0;
// Acumuladores de IGV
$sumIgv     = 0;
$sumIgvAseg = 0;
$sumIgvPac  = 0;

// 7)Detalle de servicios
$pdf->SetFont('', '', 7);
foreach ($detalle as $item) {
     // Subtotal e IGV
    $subtotal   = round($item['precio'] * $item['cantidad'], 2);
    $igvAmount  = round($subtotal * $igvRate, 2);
    $sumIgv    += $igvAmount;
    $totalItem  = round($subtotal + $igvAmount, 2);
    
    // Copago variable/fijo
    if(strpos($item['servicio'],'50')===0) {
        $copVarValue  = 0;
        $copFijoValue = floatval($item['copfijo']);
    } else {
        $copFijoValue = 0;
        $varRate      = floatval($item['copvar'])/100.0;
        $copVarValue  = round($subtotal * (1 - $varRate), 2);
    }
    
    // Pago aseguradora
    $pagoAsegValue = round($subtotal - $copVarValue - $copFijoValue, 2);

    // Distribuir IGV
    if($subtotal>0) {
        $igvAsegPart = round($igvAmount * ($pagoAsegValue/$subtotal), 2);
    } else {
        $igvAsegPart = 0;
    }
    $igvPacPart = round($igvAmount - $igvAsegPart, 2);
    $sumIgvAseg += $igvAsegPart;
    $sumIgvPac  += $igvPacPart;

    //Formatear y acumular copagos
    $sumCopVar  += $copVarValue;
    $sumCopFijo += $copFijoValue;
    $sumAseg    += $pagoAsegValue;

    // Altura de fila
    $h = max(6,$pdf->getStringHeight($w[1],$item['descripcion']));

    // Imprimir fila
    $pdf->MultiCell($w[0],$h,$item['servicio'],1,'C',0,0);
    $pdf->MultiCell($w[1],$h,$item['descripcion'],1,'L',0,0);
    $pdf->MultiCell($w[2],$h,$item['cantidad'],1,'C',0,0);
    $pdf->MultiCell($w[3],$h,number_format($item['precio'],2),1,'C',0,0);
    $pdf->MultiCell($w[4],$h,number_format($subtotal,2),1,'C',0,0);
    $pdf->MultiCell($w[5],$h,number_format($totalItem,2),1,'C',0,0);
    $pdf->MultiCell($w[6],$h,number_format($copVarValue,2),1,'C',0,0);
    $pdf->MultiCell($w[7],$h,number_format($copFijoValue,2),1,'C',0,0);
    $pdf->MultiCell($w[8],$h,number_format($pagoAsegValue,2),1,'C',0,1);
}

// 8 TOTALES
$pdf->Ln(10);
// 1) Pintamos la tabla de totales donde la tenías antes…
$yTot = $pdf->GetY();          // guardamos la Y de los totales
$pdf->SetFont('helvetica','B',7);
$pdf->SetXY(122, $yTot);
// cabecera pequeñita
$pdf->Cell(18,4,'',0,0);
$pdf->Cell(18,4,'PRECIO',1,0,'C');
$pdf->Cell(18,4,'P.ASEG.',1,0,'C');
$pdf->Cell(18,4,'P.PACIENTE',1,1,'C');

$pdf->SetFont('helvetica','',7);
$pdf->SetX(122);
// SUB TOTAL
$pdf->Cell(18,5,'SUB TOTAL:',1,0,'L');
$pdf->Cell(18,5,number_format($totalPrecio,2),1,0,'C');
$pdf->Cell(18,5,number_format($totalAseg,2),1,0,'C');
$pdf->Cell(18,5,number_format($totalPaciente,2),1,1,'C');
// IGV
$pdf->SetX(122);
$pdf->Cell(18,5,'IGV:',1,0,'L');
$pdf->Cell(18,5,number_format($sumIgv,2),1,0,'C');
$pdf->Cell(18,5,number_format($sumIgvAseg,2),1,0,'C');
$pdf->Cell(18,5,number_format($sumIgvPac,2),1,1,'C');
// TOTAL FINAL
$pdf->SetFont('helvetica','B',7);
$pdf->SetX(122);
$pdf->Cell(18,5,'TOTAL S/. :',1,0,'L');
$pdf->Cell(18,5,number_format($totalPrecio + $sumIgv,2),1,0,'C');
$pdf->Cell(18,5,number_format($totalAseg + $sumIgvAseg,2),1,0,'C');
$pdf->Cell(18,5,number_format($totalPaciente + $sumIgvPac,2),1,1,'C');

// 2) Ahora sí movemos sólo la firma hacia abajo
$sigOffset = 12;               // ajusta este valor para bajar la firma
$yFirma    = $yTot + $sigOffset;

// dibujamos la línea de firma
$pdf->SetLineWidth(0.2);
$pdf->Line(15, $yFirma, 100, $yFirma);

// y su etiqueta
$pdf->SetFont('helvetica','',7);
$pdf->SetXY(15, $yFirma + 1);
$pdf->Cell(85,4,'FIRMA DEL PACIENTE',0,1,'C');

// Pie de página
$pdf->Ln(5);
$hora = date("H:i:s");
$pdf->SetFont('', '', 5);
$pdf->Cell(0, 5, "HORA: $hora   TERMINAL: " . gethostname() . "   USUARIO: " . strtoupper($usuario), 0, 1, 'L');


// 9) Salida del PDF
ob_end_clean();
$pdf->Output("orden_atencion_$cuenta.pdf", "I");
?>
