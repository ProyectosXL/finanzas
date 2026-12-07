<?php
/**
 * RendicionesController.php
 * La pestana Rendiciones realizadas: solo lectura.
 *
 *   action=listar  las rendiciones (usuario + dia) entre dos fechas, de un
 *                  usuario o de todos (desde, hasta, usuario), con sus cobros,
 *                  y la lista de usuarios que rindieron alguna vez
 */
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../Class/Consultas599.php';
require_once __DIR__ . '/../Class/Remitos599.php';
require_once __DIR__ . '/../Class/Rendiciones599.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vcError('Método no permitido', 405);
}

$accion = (string) vcPost('action');

// La guarda, una vez y antes del switch: lo que pide cada accion esta en
// Auth599::ACCIONES.
autorizar('Rendiciones', $accion);

$remitos = new Remitos599();

try {
    switch ($accion) {

        case 'listar':
            // Por defecto, los ultimos 30 dias, de todos los usuarios
            $desde = Consultas599::fecha(vcPost('desde'), date('Y-m-d', strtotime('-30 days')));
            $hasta = Consultas599::fecha(vcPost('hasta'), date('Y-m-d'));
            $usuario = trim((string) vcPost('usuario', ''));

            if ($desde > $hasta) {
                vcError('La fecha desde es posterior a la fecha hasta.', 422);
            }

            vcOk([
                'filtros' => ['desde' => $desde, 'hasta' => $hasta, 'usuario' => $usuario],
                'usuarios' => $remitos->usuariosQueRindieron(),
                'rendiciones' => Rendiciones599::agrupar($remitos->traerRendiciones($desde, $hasta, $usuario))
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
