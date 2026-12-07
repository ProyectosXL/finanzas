<?php
/**
 * Rendiciones realizadas: el armado de las rendiciones (usuario + dia) a
 * partir de los cobros rendidos, y la consulta contra la base (solo lectura).
 */
require_once __DIR__ . '/../Class/Rendiciones599.php';
require_once __DIR__ . '/../Class/Auth599.php';

function cobroRendido($id, $fecha, $usuario, $ef, $ch, $total, $extra = []) {
    return array_merge([
        'id' => $id, 'cod_client' => 'C' . $id, 'nombre_cliente' => 'Cliente ' . $id,
        'importe_efectivo' => $ef, 'importe_cheque' => $ch, 'importe_deposito' => 0,
        'importe_dolares' => 0, 'cotizacion_dolar' => 0, 'importe_total' => $total,
        'fecha_cobro' => new DateTime($fecha), 'user_rinde' => $usuario, 'user_cobro' => 'cobrador'
    ], $extra);
}

seccion('Una rendicion por usuario y dia');
$g = Rendiciones599::agrupar([
    cobroRendido(3, '2026-12-04 10:15:02', 'dan', 100, 0, 100),
    cobroRendido(1, '2026-12-04 10:14:59', 'dan', 50, 200, 250),
    cobroRendido(2, '2026-12-04 16:40:00', 'ana', 0, 300, 300),
    cobroRendido(4, '2026-11-30 09:00:00', 'dan', 10, 0, 10, ['importe_dolares' => 5, 'importe_deposito' => 7]),
]);
chequear('Tres rendiciones', 3, count($g));
chequear('La mas nueva primero y, en el dia, por usuario',
    [['2026-12-04', 'ana'], ['2026-12-04', 'dan'], ['2026-11-30', 'dan']],
    array_map(function ($x) { return [$x['fecha'], $x['usuario']]; }, $g));

$dan = $g[1];
chequear('Cuenta los cobros', 2, $dan['cantidad']);
chequear('Suma efectivo', 150.0, $dan['efectivo']);
chequear('Suma cheques', 200.0, $dan['cheques']);
chequear('Suma el total', 350.0, $dan['total']);
chequear('Hora de la primera y la ultima', ['10:14', '10:15'], [$dan['desde'], $dan['hasta']]);
chequear('Los cobros por hora', ['1', '3'], array_column($dan['cobros'], 'id'));
chequear('Cada cobro trae cliente y quien cobro', ['Cliente 1', 'cobrador'],
    [$dan['cobros'][0]['cliente'], $dan['cobros'][0]['cobro']]);

chequear('Suma dolares y deposito', [5.0, 7.0], [$g[2]['dolares'], $g[2]['deposito']]);

seccion('La fecha y hora del cobro (fecha_cobro_original)');
$g = Rendiciones599::agrupar([cobroRendido(5, '2026-12-04 10:00:00', 'dan', 1, 0, 1,
    ['fecha_cobro_original' => new DateTime('2026-11-27 15:21:54')])]);
chequear('Con la columna: fecha y hora del cobro', '2026-11-27 15:21', $g[0]['cobros'][0]['fechaCobro']);
chequear('La hora de la rendicion sigue siendo la de fecha_cobro', '10:00', $g[0]['cobros'][0]['hora']);
$g = Rendiciones599::agrupar([cobroRendido(6, '2026-12-04 10:00:00', 'dan', 1, 0, 1, ['fecha_cobro_original' => null])]);
chequear('Vacia: sin fecha', '', $g[0]['cobros'][0]['fechaCobro']);
$g = Rendiciones599::agrupar([cobroRendido(7, '2026-12-04 10:00:00', 'dan', 1, 0, 1)]);
chequear('Sin la columna (antes del script): sin fecha', '', $g[0]['cobros'][0]['fechaCobro']);

seccion('El script de la columna');
$col = file_get_contents(__DIR__ . '/../sql/599_fecha_cobro_original.sql');
chequear('@SOLO_MOSTRAR = 1 por defecto', 1, preg_match('/DECLARE @SOLO_MOSTRAR BIT = 1;/', $col));
chequear('La columna nueva con DEFAULT GETDATE() (el INSERT no cambia)', 1,
    preg_match('/ADD fecha_cobro_original DATETIME NULL\s+CONSTRAINT \w+ DEFAULT \(GETDATE\(\)\)/', $col));
chequear('Solo completa las vacias', 1,
    preg_match('/SET fecha_cobro_original = fecha_cobro\s+WHERE fecha_cobro_original IS NULL/', $col));
chequear('No toca fecha_cobro', 0, preg_match('/SET\s+fecha_cobro\s*=/i', $col));
chequear('No borra nada', 0, preg_match('/\b(DELETE|DROP)\b/i', $col));
chequear('Rendir sigue sin tocar la columna nueva', false,
    strpos(file_get_contents(__DIR__ . '/../Class/Remitos599.php'), 'SET rendido = 1,user_rinde = ? ,fecha_cobro = getdate() where id = ?') === false);

seccion('Bordes');
chequear('Sin cobros, sin rendiciones', [], Rendiciones599::agrupar([]));
$g = Rendiciones599::agrupar([cobroRendido(9, '2026-12-01 08:00:00', ' dan ', 1, 0, 1)]);
chequear('El usuario sin espacios', 'dan', $g[0]['usuario']);

seccion('La pestana es de solo lectura');
chequear('Rendiciones solo declara listar', ['listar'], array_keys(Auth599::ACCIONES['Rendiciones']));
chequear('listar pide solo ver la pestana', ['599.tab.rendiciones'], Auth599::ACCIONES['Rendiciones']['listar']);

seccion('La consulta contra la base (solo lectura)');
if (!Pruebas::hayBase()) {
    Pruebas::saltear('sin conexion a la base');
} else {
    require_once __DIR__ . '/../Class/Remitos599.php';
    $r = new Remitos599();

    $filas = $r->traerRendiciones(date('Y-m-d', strtotime('-30 days')), date('Y-m-d'));
    chequear('Trae solo rendidos', true, array_reduce($filas, function ($ok, $f) { return $ok && $f['user_rinde'] !== null; }, true));
    chequear('Dentro del rango', true, array_reduce($filas, function ($ok, $f) {
        return $ok && $f['fecha_cobro']->format('Y-m-d') >= date('Y-m-d', strtotime('-30 days'));
    }, true));

    $usuarios = $r->usuariosQueRindieron();
    chequear('La consulta anda con o sin la columna nueva', true, array_key_exists('fecha_cobro_original', $filas[0] ?? ['fecha_cobro_original' => null]));
    chequear('Hay usuarios que rindieron', true, count($usuarios) > 0);

    if ($filas) {
        $u = trim($filas[0]['user_rinde']);
        $deUno = $r->traerRendiciones(date('Y-m-d', strtotime('-30 days')), date('Y-m-d'), $u);
        chequear('Filtrar por usuario trae solo ese usuario', true,
            array_reduce($deUno, function ($ok, $f) use ($u) { return $ok && trim($f['user_rinde']) === $u; }, true));

        $dia = $filas[0]['fecha_cobro']->format('Y-m-d');
        $delDia = $r->traerRendiciones($dia, $dia);
        chequear('Desde = hasta trae el dia entero', true, count($delDia) > 0);
    }
}
