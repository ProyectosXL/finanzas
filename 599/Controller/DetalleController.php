<?php
/**
 * DetalleController.php
 * La pestana Detalle de remitos 599. Reemplaza a consultaDeRemitos.php.
 *
 *   action=listar  EXEC SJ_EQUIS_SP + los remitos entre dos fechas, por
 *                  estado y talonario (desde, hasta, selectEstado,
 *                  selectTalonario; inputBuscar, que la pantalla vieja
 *                  aceptaba por URL pero no mostraba)
 */
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../Class/Consultas599.php';
require_once __DIR__ . '/../Class/Remitos599.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vcError('Método no permitido', 405);
}

$accion = (string) vcPost('action');

// La guarda, una vez y antes del switch: lo que pide cada accion esta en
// Auth599::ACCIONES. $usuario es el del padron, el que se graba.
$usuario = autorizar('Detalle', $accion);

$remitos = new Remitos599();

try {
    switch ($accion) {

        case 'listar':
            // Los mismos valores por defecto que consultaDeRemitos.php
            $desde = Consultas599::fecha(vcPost('desde'), date('Y-m-d'));
            $hasta = Consultas599::fecha(vcPost('hasta'), date('Y-m-d', strtotime('+1 days')));
            $estado = (string) vcPost('selectEstado', '%');
            $talonario = (string) vcPost('selectTalonario', 'X');
            $buscar = (string) vcPost('inputBuscar', '%');

            // Como consultaDeRemitos.php: el SP antes de consultar.
            $remitos->ejecutarSp();

            $filas = [];

            foreach ($remitos->listarDetalleRemitos($desde, $hasta, $estado, $buscar, $talonario) as $r) {
                $filas[] = [
                    'fecha' => $r['FECHA_MOV'] instanceof DateTime ? $r['FECHA_MOV']->format('Y-m-d') : '',
                    'cliente' => (string) $r['RAZON_SOCI'],
                    'remito' => (string) $r['N_COMP'],
                    'monto' => '$ ' . number_format((float) $r['IMPORTE_TO'], 0, ',', '.'),
                    'unidades' => (int) $r['CANT_ART'],
                    'guia' => (string) $r['GC_GDT_NUM_GUIA'],
                    'vendedor' => (string) $r['NOMBRE_VEN'],
                    'estado' => (string) $r['estado']
                ];
            }

            vcOk([
                'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'selectEstado' => $estado, 'selectTalonario' => $talonario],
                'remitos' => $filas
            ]);
            break;

        default:
            vcError('Acción no válida.', 400);
    }
} catch (InvalidArgumentException $e) {
    vcError($e->getMessage(), 422);
} catch (Throwable $t) {
    vcError($t->getMessage(), 500);
}
