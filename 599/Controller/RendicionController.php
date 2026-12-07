<?php
/**
 * RendicionController.php
 * La pestana Rendicion de cobranzas. Reemplaza a valoresRendir.php y a
 * controller/rendirValores.php.
 *
 *   action=listar  los cobros sin rendir, con lo que cobraron y sus remitos
 *   action=rendir  marca como rendidos los cobros elegidos, con el usuario de
 *                  la sesion en user_rinde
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
$usuario = autorizar('Rendicion', $accion);

$remitos = new Remitos599();

try {
    switch ($accion) {

        case 'listar':
            $filas = [];

            foreach ($remitos->traerTodosLosCheques() as $value) {
                // Los mismos valores que imprimia valoresRendir.php: los
                // importes con number_format y efectivo, cheques y U$S como
                // venian (la pantalla los formatea).
                $filas[] = [
                    'id' => (string) $value['ID'],
                    'cliente' => (string) $value['nombre_cliente'],
                    // Cuando se cobro y quien (sin rendir, fecha_cobro es la del cobro)
                    'fechaCobro' => $value['fecha_cobro'] instanceof DateTime ? $value['fecha_cobro']->format('Y-m-d H:i') : '',
                    'usuarioCobro' => trim((string) $value['user_cobro']),
                    'importeTo' => '$' . number_format((float) $value['IMPORTE_TO'], 0, ',', '.'),
                    'importeTotal' => '$' . number_format((float) $value['importe_total'], 0, ',', '.'),
                    'efectivo' => (string) $value['importe_efectivo'],
                    'cheque' => (string) $value['importe_cheque'],
                    'dolares' => $value['importe_dolares'] > 0 ? (string) $value['importe_dolares'] : '0',
                    'cotizacion' => $value['cotizacion_dolar'] > 0 ? number_format((float) $value['cotizacion_dolar'], 2, ',', '.') : '—'
                ];
            }

            vcOk(['cobros' => $filas]);
            break;

        case 'rendir':
            $ids = [];

            foreach (vcPostLista('cobros') as $id) {
                $id = trim((string) $id);

                if ($id === '') {
                    continue;
                }

                if (!ctype_digit($id)) {
                    vcError('Cobro inválido (' . $id . ').', 422);
                }

                $ids[] = (int) $id;
            }

            // $usuario es el que devolvio autorizar(): el del padron
            foreach ($ids as $id) {
                $remitos->rendirCobro($id, $usuario);
            }

            vcOk(['rendidos' => count($ids)]);
            break;

        default:
            vcError('Acción no válida.', 400);
    }
} catch (InvalidArgumentException $e) {
    vcError($e->getMessage(), 422);
} catch (Throwable $t) {
    vcError($t->getMessage(), 500);
}
