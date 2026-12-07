<?php
/**
 * El menu: cada pestana pide su clave, sin claves no hay pestanas, el
 * administrador ve todas y ?tab= abre la pedida solo si se puede.
 */
require_once __DIR__ . '/../Class/Menu.php';

$tabs = ['composicion', 'rendicion', 'rendiciones', 'cheques', 'detalle', 'reporte'];

seccion('Las seis pestanas, en orden, cada una con su archivo, su JS y su clave');
chequear('Las pestanas son las de la especificacion', $tabs, array_column(Menu::todas(), 'tab'));
foreach (Menu::todas() as $p) {
    chequear($p['tab'] . ' pide 599.tab.' . $p['tab'], '599.tab.' . $p['tab'], $p['permiso']);
    chequear('Tabs/' . $p['tab'] . '.php existe', true, file_exists(__DIR__ . '/../Tabs/' . $p['tab'] . '.php'));
    chequear('Js/599-' . $p['tab'] . '.js existe', true, file_exists(__DIR__ . '/../Js/599-' . $p['tab'] . '.js'));
}

seccion('Cada pestana se ve solo con su clave');
chequear('Sin claves no hay pestanas', [], Menu::permitidasPara([], false));
foreach ($tabs as $t) {
    chequear('Con 599.tab.' . $t . ' se ve solo ' . $t, [$t],
        array_column(Menu::permitidasPara(['599.tab.' . $t => true], false), 'tab'));
}
chequear('Las claves de accion solas no muestran pestanas', [],
    Menu::permitidasPara(['599.cobrar' => true, '599.editar_cheques' => true, '599.rendir' => true], false));
chequear('La clave del HUB sola no muestra pestanas', [],
    Menu::permitidasPara(['hub.app.valores_cobranzas_599' => true], false));
chequear('Dos claves, dos pestanas, en el orden del menu', ['rendicion', 'reporte'],
    array_column(Menu::permitidasPara(['599.tab.reporte' => true, '599.tab.rendicion' => true], false), 'tab'));

seccion('El administrador ve todas sin claves');
chequear('Admin sin claves ve las seis', $tabs, array_column(Menu::permitidasPara([], true), 'tab'));

seccion('?tab= abre la pedida si se puede, si no la primera permitida');
$algunas = Menu::permitidasPara(['599.tab.cheques' => true, '599.tab.detalle' => true], false);
chequear('Pedida y permitida', 'detalle', Menu::inicial($algunas, 'detalle'));
chequear('Pedida y no permitida: la primera', 'cheques', Menu::inicial($algunas, 'reporte'));
chequear('Pedida que no existe: la primera', 'cheques', Menu::inicial($algunas, 'cualquiera'));
chequear('Sin pedir: la primera', 'cheques', Menu::inicial($algunas, null));
chequear('Sin pestanas: ninguna', null, Menu::inicial([], 'reporte'));

seccion('buscar() solo conoce las pestanas declaradas');
chequear('buscar(reporte) devuelve su definicion', '599.tab.reporte', Menu::buscar('reporte')['permiso']);
chequear('buscar de algo que no es pestana', null, Menu::buscar('../index'));

seccion('Sin sesion no hay pestanas (falla cerrada)');
chequear('No hay usuario', false, Auth599::estaAutenticado());
chequear('permitidas() vacio', [], Menu::permitidas());
foreach ($tabs as $t) {
    chequear('No puede 599.tab.' . $t, false, Auth599::puede('599.tab.' . $t));
}
