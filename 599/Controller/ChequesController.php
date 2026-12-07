<?php
/**
 * ChequesController.php
 * La pestana Cheques recibidos. Reemplaza a reporteDeCheques.php.
 *
 *   action=listar  cheques de los cobros entre dos fechas de cobro, por estado
 *                  (desde, hasta, selectEstado; inputBuscar, que la pantalla
 *                  vieja aceptaba por URL pero no mostraba)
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
$usuario = autorizar('Cheques', $accion);

$remitos = new Remitos599();

try {
    switch ($accion) {

        case 'listar':
            // Por defecto, los ultimos 7 dias contando hoy, todos los estados
            // y sin texto de busqueda. El "hasta" incluye el dia entero.
            $desde = Consultas599::fecha(vcPost('desde'), date('Y-m-d', strtotime('-6 days')));
            $hasta = Consultas599::fecha(vcPost('hasta'), date('Y-m-d'));
            $estado = (string) vcPost('selectEstado', '%');
            $buscar = (string) vcPost('inputBuscar', '%');

            if ($desde > $hasta) {
                vcError('La fecha desde es posterior a la fecha hasta.', 422);
            }

            $filas = [];

            foreach ($remitos->traerReporteTodosLosCheques($buscar, $estado, $desde, $hasta) as $value) {
                $filas[] = [
                    'fechaCobro' => $value['fecha_cobro'] instanceof DateTime ? $value['fecha_cobro']->format('Y-m-d') : '',
                    // SELECT *: con id repetido en cobros y cheques, sqlsrv
                    // se queda con el ultimo, que es el del cheque.
                    'id' => (string) $value['id'],
                    'cliente' => (string) $value['nombre_cliente'],
                    'banco' => (string) $value['NOMBRE_BANCO'],
                    'monto' => '$ ' . number_format((float) $value['monto'], 0, ',', '.'),
                    'numCheque' => (string) $value['num_cheque'],
                    'fechaCheque' => $value['fecha_cheque'] instanceof DateTime ? $value['fecha_cheque']->format('Y-m-d') : '',
                    'rendido' => $value['rendido'] == 1,
                    // Quien rindio y cuando: Rendir graba user_rinde y pisa
                    // fecha_cobro con la fecha y hora de la rendicion
                    'rendidoPor' => $value['rendido'] == 1 ? trim((string) $value['user_rinde']) : '',
                    'fechaRendido' => $value['rendido'] == 1 && $value['fecha_cobro'] instanceof DateTime
                        ? $value['fecha_cobro']->format('Y-m-d H:i') : ''
                ];
            }

            vcOk([
                'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'selectEstado' => $estado],
                'cheques' => $filas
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
