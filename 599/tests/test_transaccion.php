<?php
/**
 * Confirmar el cobro graba todo en una transaccion. Se prueba leyendo el
 * codigo (sin base): que todas las escrituras esten entre empezar y
 * confirmar, que el error deshaga, y que Remitos599 use una sola conexion
 * (si no, la transaccion no abarcaria las otras consultas).
 */
$ctl = file_get_contents(__DIR__ . '/../Controller/ComposicionController.php');
$rem = file_get_contents(__DIR__ . '/../Class/Remitos599.php');

$ini = strpos($ctl, "case 'confirmarCobro':");
$fin = strpos($ctl, 'default:', $ini);
$caso = substr($ctl, $ini, $fin - $ini);

$pos = function ($texto) use ($caso) {
    $p = strpos($caso, $texto);

    return $p === false ? -1 : $p;
};

seccion('Las escrituras del cobro van dentro de la transaccion');
$empieza = $pos('->empezarTransaccion()');
$confirma = $pos('->confirmarTransaccion()');
chequear('Empieza una transaccion', true, $empieza >= 0);
chequear('La confirma', true, $confirma > $empieza);
foreach (['->guardarCobro(', '->asignarCobroPorCheque(', '->cambiarEstado(', '->guardarCobroRemito('] as $escritura) {
    $p = $pos($escritura);
    chequear($escritura . ' entre empezar y confirmar', true, $p > $empieza && $p < $confirma);
}
chequear('El error deshace la transaccion', true, $pos('->deshacerTransaccion()') > $confirma);
chequear('Y vuelve a lanzar para que el usuario vea el error', true,
    preg_match('/deshacerTransaccion\(\);\s*\n\s*throw /', $caso) === 1);
chequear('Un remito que no se pudo marcar corta el cobro', true, $pos("if (!\$remitos->cambiarEstado(") > $empieza);
chequear('Un remito que no se pudo asociar corta el cobro', true, $pos("if (!\$remitos->guardarCobroRemito(") > $empieza);
chequear('Se contesta OK recien despues de confirmar', true, $pos('vcOk(') > $confirma);

seccion('Remitos599 usa una sola conexion');
chequear('conectar() se llama en un solo lugar (cid())', 1, substr_count($rem, "conectar('central')"));
chequear('Los metodos piden la conexion a cid()', true, substr_count($rem, '$cid = $this->cid();') >= 20);
