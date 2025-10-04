<?php
require_once('../libs/tcpdf/tcpdf.php');
session_start();


if (!isset($_SESSION['usuario'])) {
  die("No autorizado");
}

// Recibir datos por POST
date_default_timezone_set("America/Lima");

$numhis       = $_POST['ci_numhis'] ?? '';
$dni          = $_POST['ci_numdoc'] ?? '';
$paciente     = $_POST['ci_paciente'] ?? '';
$edad         = $_POST['ci_edad'] ?? '';
$sexo         = $_POST['ci_sexo'] ?? '';
$iafas        = $_POST['ci_iafa'] ?? '';
$contratante  = $_POST['ci_tipopacdesc'] ?? '';
$medico       = $_POST['medico_desc'] ?? '';
$especialidad  = $_POST['servicio_desc'] ?? '';
$consultorio  = $_POST['consultorio'] ?? '';
$fechaEmision = date('d/m/Y');
$horaEmision  = date('H:i:s');
$terminal     = gethostname();
$usuario      = $_SESSION['usuario'] ?? '';
$ci_horatencion = $_POST['ci_horatencion'] ?? '';

$pdf = new TCPDF();
$pdf->SetPrintHeader(false);
$pdf->SetPrintFooter(false);
$pdf->AddPage();

// Logo y encabezado
$pdf->Image('../assets/img/logo.jpg', 10, 10, 15);
$pdf->SetFont('helvetica', 'B', 20);
$pdf->Cell(0, 10, 'CLÍNICA INTERNACIONAL SAN RAFAEL', 0, 1, 'C');
$pdf->Ln(10);
$pdf->Line(10, 30, 200, 30);

$pdf->SetFont('helvetica', 'B', 14);
$pdf->Cell(0, 10, 'HISTORIA CLINICA', 0, 1, 'C');
$pdf->Ln(3);

// Configurar tabla con datos en caja (bordes)
$pdf->SetFont('helvetica', '', 10);

// Iniciar X/Y internos para la tabla
$x1 = $pdf->GetX();
$y1 = $pdf->GetY();

$pdf->SetXY($x1, $y1);

// Fila 1
$pdf->Cell(40, 6, 'NRO DE HISTORIA', 0, 0);
$pdf->Cell(60, 6, ': ' . $numhis, 0, 0);
$pdf->Cell(30, 6, 'PACIENTE', 0, 0);
$pdf->Cell(0, 6, ': ' . $paciente, 0, 1);

// Fila 2
$pdf->Cell(40, 6, 'DNI', 0, 0);
$pdf->Cell(60, 6, ': ' . $dni, 0, 0);
$pdf->Cell(30, 6, 'EDAD', 0, 0);
$pdf->Cell(0, 6, ': ' . $edad, 0, 1);

// Fila 3
$pdf->Cell(40, 6, 'FECHA NACIMIENTO', 0, 0);
$pdf->Cell(60, 6, ': ' . $fechaNacimiento, 0, 0);
$pdf->Cell(30, 6, 'SEXO', 0, 0);
$pdf->Cell(0, 6, ': ' . $sexo, 0, 1);

// Fila 4
$pdf->Cell(40, 6, 'TURNO', 0, 0);
$pdf->Cell(60, 6, ': ' . $ci_horatencion, 0, 0);
$pdf->Cell(30, 6, 'CONTRATANTE', 0, 0);
$pdf->Cell(0, 6, ': ' . $contratante, 0, 1);

// Fila 5
$pdf->Cell(40, 6, 'CONSULTORIO', 0, 0);
$pdf->Cell(60, 6, ': ' . $consultorio, 0, 0);
$pdf->Cell(30, 6, 'ESPECIALIDAD', 0, 0);
$pdf->Cell(0, 6, ': ' . $especialidad, 0, 1);

// Fila 6
$pdf->Cell(40, 6, 'IAFAS', 0, 0);
$pdf->Cell(0, 6, ': ' . $iafas, 0, 1);

// Fila 7
$pdf->Cell(40, 6, 'MÉDICO TRATANTE', 0, 0);
$pdf->Cell(0, 6, ': ' . $medico, 0, 1);

// Cerrar el borde de la caja (esto se logra manteniendo el rectángulo virtual en línea)
$y2 = $pdf->GetY();
$pdf->Rect($x1, $y1, $pdf->getPageWidth() - $pdf->getMargins()['left'] - $pdf->getMargins()['right'], $y2 - $y1);




// Salto para separar del bloque anterior
$pdf->Ln(8);
$pdf->SetFont('helvetica', 'B', 12);
$pdf->Cell(0, 8, 'CONSULTA EXTERNA', 0, 1, 'C');

// Coordenada inicial
$startY = $pdf->GetY();
$pdf->SetFont('helvetica', '', 9);

// Contenido completo del bloque
$contenidoConsulta = <<<EOD
(ANTECEDENTES) Personales/Familiares
Quirúrgicos: ..............................................................................................................................................
Médicos: ..................................................................................................................................................
Alérgicos: ................................................................................................................................................
Fecha de atención (Ingreso): ..........................................................        HORA: ......................................................

ANAMNESIS (TIEMPO DE ENFERMEDAD, MOTIVO DE CONSULTA, SÍNTOMAS Y SIGNOS PRINCIPALES, FUNCIONES BIOLÓGICAS)
..............................................................................................................................................................
..............................................................................................................................................................
..............................................................................................................................................................

EXAMEN FÍSICO:
FUNCIONES VITALES:  P.A. ______  FC ______  FR ______  T° ______  PESO: ______  TALLA: ______  Sat.O2: ______
ESTADO GENERAL:   BUENO(   )   REGULAR(   )   MALO(   )   PESIMO(   )
CONCIENCIA:   LÚCIDO(   )   SOMNOLIENTO(   )   SOPOROSO(   )   COMA(   )

EXAMEN REGIONAL:
..............................................................................................................................................................
..............................................................................................................................................................

DIAGNÓSTICO (CIE X):                                                                CÓDIGO CIE X: ..................................................

PLAN DE TRABAJO: ..............................................................................................................................................

EXÁMENES AUXILIARES:...........................................................................................................................................

TRATAMIENTO (HORA):............................................................................................................................................

PROCEDIMIENTO:.................................................................................................................................................

INTERCONSULTA:.................................................................................................................................................

DESTINO:
Quedó en Observación (   )      Fue Hospitalizado (   ) .............................................................
Se envió a su domicilio (   )     Control en Consultorio Externo (   ) .........................................
Alta Voluntaria (   )     Fugado (   )     Paciente llegó cadáver (   )

EGRESO:  FECHA : ...........................................     HORA : .........................

FECHA DE PRÓXIMA CITA: ...........................................................................................

                                                                                                                         FIRMA Y SELLO MÉDICO TRATANTE
EOD;

// Estimamos altura antes de imprimir
$altura = $pdf->getStringHeight(180, $contenidoConsulta);

// Dibujamos el marco
$pdf->Rect(10, $startY, 190, $altura + 6);

// Escribimos el contenido
$pdf->SetY($startY + 3);
$pdf->MultiCell(190, 5, $contenidoConsulta, 0, 'L', false);

ob_clean();
$pdf->Output('historia_clinica.pdf', 'I');
