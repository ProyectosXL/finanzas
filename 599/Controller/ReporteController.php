<?php
/**
 * ReporteController.php
 * La pestana Reporte de remitos 599. Reemplaza a reporteRemitos.php y a
 * controller/reporte-remitos-controller.php.
 *
 *   action=datos  venta y remitos por mes (los filtros de periodo se
 *                 aplican en la pantalla, como antes)
 */
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../Class/Reporte599.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vcError('Método no permitido', 405);
}

$accion = (string) vcPost('action');

// La guarda, una vez y antes del switch: lo que pide cada accion esta en
// Auth599::ACCIONES. $usuario es el del padron, el que se graba.
$usuario = autorizar('Reporte', $accion);

try {
    switch ($accion) {

        case 'datos':
            $datos = (new Reporte599())->obtenerDatosReporte();

            // El mismo mapeo de meses que reporteRemitos.php
            $meses = [
                'January' => 'Enero', 'February' => 'Febrero', 'March' => 'Marzo', 'April' => 'Abril',
                'May' => 'Mayo', 'June' => 'Junio', 'July' => 'Julio', 'August' => 'Agosto',
                'September' => 'Septiembre', 'October' => 'Octubre', 'November' => 'Noviembre', 'December' => 'Diciembre'
            ];

            foreach ($datos as &$registro) {
                if (isset($registro['mes_nombre']) && isset($meses[$registro['mes_nombre']])) {
                    $registro['mes_nombre'] = $meses[$registro['mes_nombre']];
                }
            }
            unset($registro);

            vcOk(['datos' => $datos]);
            break;

        default:
            vcError('Acción no válida.', 400);
    }
} catch (Throwable $t) {
    vcError($t->getMessage(), 500);
}
