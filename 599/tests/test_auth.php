<?php
/**
 * El mapa central de acciones (Auth599::ACCIONES) y la guarda autorizar():
 *   - cada case de cada controller esta declarado, y nada de mas;
 *   - cada controller llama a autorizar() una vez, antes del switch;
 *   - cada accion pide exactamente lo de la especificacion (punto 4);
 *   - una accion no declarada se rechaza, aun para el administrador;
 *   - sin sesion se niega todo, con Auth599SinUsuario (401).
 */
require_once __DIR__ . '/../Class/Auth599.php';

$dirCtl = __DIR__ . '/../Controller/';

// Lo que pide la especificacion, escrito a mano a proposito: si alguien
// cambia el mapa, esta prueba lo marca.
$esperado = [
    'Composicion' => [
        'listar' => ['599.tab.composicion'],
        'pendientes' => ['599.tab.composicion'],
        'bancos' => ['599.tab.composicion'],
        'proximoNroInterno' => ['599.tab.composicion'],
        'detalleCheque' => ['599.tab.composicion'],
        'registrarCheque' => ['599.tab.composicion', '599.cobrar'],
        'actualizarCheque' => ['599.tab.composicion', '599.cobrar', '599.editar_cheques'],
        'confirmarCobro' => ['599.tab.composicion', '599.cobrar'],
    ],
    'Rendicion' => [
        'listar' => ['599.tab.rendicion'],
        'rendir' => ['599.tab.rendicion', '599.rendir'],
    ],
    'Rendiciones' => ['listar' => ['599.tab.rendiciones']],
    'Cheques' => ['listar' => ['599.tab.cheques']],
    'Detalle' => ['listar' => ['599.tab.detalle']],
    'Reporte' => ['datos' => ['599.tab.reporte']],
];

$escrituras = [
    ['Composicion', 'registrarCheque'],
    ['Composicion', 'actualizarCheque'],
    ['Composicion', 'confirmarCobro'],
    ['Rendicion', 'rendir'],
];

seccion('El mapa es el de la especificacion');
chequear('Mismos controllers', array_keys($esperado), array_keys(Auth599::ACCIONES));
foreach ($esperado as $ctl => $acciones) {
    foreach ($acciones as $accion => $claves) {
        chequear("$ctl/$accion pide " . implode(' + ', $claves), $claves, Auth599::requisitos($ctl, $accion));
    }
    chequear("$ctl no declara acciones de mas", array_keys($acciones), array_keys(Auth599::ACCIONES[$ctl]));
}

seccion('Cada case de cada controller esta declarado, y cada declarada tiene su case');
$controllers = glob($dirCtl . '*Controller.php');
$conAcciones = [];
foreach ($controllers as $archivo) {
    $ctl = basename($archivo, 'Controller.php');

    if ($ctl === 'Tab') {
        continue; // sirve HTML de pestanas, no tiene acciones
    }

    $conAcciones[] = $ctl;
    $src = file_get_contents($archivo);
    preg_match_all("/case\s+'([^']+)'\s*:/", $src, $m);
    $cases = $m[1];
    sort($cases);
    $declaradas = array_keys(Auth599::ACCIONES[$ctl] ?? []);
    sort($declaradas);

    chequear("$ctl: los case son los declarados", $declaradas, $cases);

    $llamadas = preg_match_all("/autorizar\('" . preg_quote($ctl, '/') . "',\s*\\\$accion\)/", $src);
    chequear("$ctl: llama a autorizar('$ctl', \$accion) una vez", 1, $llamadas);

    $posGuarda = strpos($src, "autorizar('$ctl'");
    $posSwitch = strpos($src, 'switch (');
    chequear("$ctl: la guarda esta antes del switch", true, $posGuarda !== false && $posSwitch !== false && $posGuarda < $posSwitch);
    chequear("$ctl: no toma el usuario del request", 0, preg_match("/\\\$_(POST|GET|REQUEST)\[['\"](user|usuario|userName|username)/i", $src));
}
sort($conAcciones);
$enMapa = array_keys(Auth599::ACCIONES);
sort($enMapa);
chequear('Cada controller del mapa existe y viceversa', $enMapa, $conAcciones);

seccion('Las escrituras piden su permiso de accion, ademas de ver la pestana');
foreach ($escrituras as $e) {
    list($ctl, $accion) = $e;
    $tab = Auth599::requisitos($ctl, $accion)[0];
    chequear("$ctl/$accion: solo con ver la pestana NO", false, Auth599::permiteAccion([$tab => true], false, $ctl, $accion));
    $todas = array_fill_keys(Auth599::requisitos($ctl, $accion), true);
    chequear("$ctl/$accion: con todo lo que pide SI", true, Auth599::permiteAccion($todas, false, $ctl, $accion));
    $sinTab = $todas;
    unset($sinTab[$tab]);
    chequear("$ctl/$accion: sin ver la pestana NO", false, Auth599::permiteAccion($sinTab, false, $ctl, $accion));
}
chequear('Editar cheques sin Cobrar NO', false, Auth599::permiteAccion(
    ['599.tab.composicion' => true, '599.editar_cheques' => true], false, 'Composicion', 'actualizarCheque'));
chequear('Cobrar sin Editar cheques: cobra pero no edita', [true, false], [
    Auth599::permiteAccion(['599.tab.composicion' => true, '599.cobrar' => true], false, 'Composicion', 'confirmarCobro'),
    Auth599::permiteAccion(['599.tab.composicion' => true, '599.cobrar' => true], false, 'Composicion', 'actualizarCheque')
]);
chequear('Las lecturas tambien piden ver la pestana', false, Auth599::permiteAccion([], false, 'Cheques', 'listar'));
chequear('Ver una pestana no da las lecturas de otra', false,
    Auth599::permiteAccion(['599.tab.cheques' => true], false, 'Detalle', 'listar'));

seccion('Una accion no declarada se rechaza');
chequear('requisitos() de algo no declarado es null', null, Auth599::requisitos('Composicion', 'borrarTodo'));
chequear('Ni el administrador la puede', false, Auth599::permiteAccion([], true, 'Composicion', 'borrarTodo'));
chequear('Controller no declarado tampoco', false, Auth599::permiteAccion([], true, 'Otro', 'listar'));
chequearLanza('exigirAccion() de algo no declarado lanza SinPermiso (403)', function () {
    try {
        Auth599::exigirAccion('Composicion', 'borrarTodo');
    } catch (Auth599SinPermiso $e) {
        throw new Exception('sin permiso');
    }
}, 'sin permiso');

seccion('El administrador puede todo lo declarado');
foreach (Auth599::ACCIONES as $ctl => $acciones) {
    foreach (array_keys($acciones) as $accion) {
        chequear("Admin: $ctl/$accion", true, Auth599::permiteAccion([], true, $ctl, $accion));
    }
}

seccion('Sin sesion se niega todo (falla cerrada)');
chequear('No hay usuario', null, Auth599::username());
foreach (Auth599::ACCIONES as $ctl => $acciones) {
    foreach (array_keys($acciones) as $accion) {
        chequear("Sin sesion no puede $ctl/$accion", false, Auth599::puedeAccion($ctl, $accion));
    }
}
chequearLanza('exigirAccion() sin sesion lanza SinUsuario (401)', function () {
    try {
        Auth599::exigirAccion('Composicion', 'listar');
    } catch (Auth599SinUsuario $e) {
        throw new Exception('sin usuario');
    }
}, 'sin usuario');
chequearLanza('Tambien en una escritura', function () {
    try {
        Auth599::exigirAccion('Rendicion', 'rendir');
    } catch (Auth599SinUsuario $e) {
        throw new Exception('sin usuario');
    }
}, 'sin usuario');

seccion('Las pestanas dibujan los botones con el mismo mapa');
$comp = file_get_contents(__DIR__ . '/../Tabs/composicion.php');
$rend = file_get_contents(__DIR__ . '/../Tabs/rendicion.php');
chequear('Confirmar cobro y cargar cheques: puedeAccion(Composicion, confirmarCobro)', 1,
    substr_count($comp, "Auth599::puedeAccion('Composicion', 'confirmarCobro')"));
chequear('Editar cheques: puedeAccion(Composicion, actualizarCheque)', 1,
    substr_count($comp, "Auth599::puedeAccion('Composicion', 'actualizarCheque')"));
chequear('Rendir: puedeAccion(Rendicion, rendir)', 1, substr_count($rend, "Auth599::puedeAccion('Rendicion', 'rendir')"));
