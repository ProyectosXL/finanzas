<?php
/**
 * Las claves del script de permisos son las del codigo, y los dos scripts
 * cumplen lo que promete su encabezado.
 */
require_once __DIR__ . '/../Class/Menu.php';

$sql = file_get_contents(__DIR__ . '/../sql/599_permisos.sql');
$baja = file_get_contents(__DIR__ . '/../sql/599_baja_items_viejos.sql');
$rend = file_get_contents(__DIR__ . '/../sql/599_permisos_rendiciones.sql');

// Las claves del codigo: las de las pestanas, las constantes y las del mapa
$enCodigo = array_column(Menu::todas(), 'permiso');
$enCodigo = array_merge($enCodigo, [Auth599::HUB, Auth599::COBRAR, Auth599::EDITAR_CHEQUES, Auth599::RENDIR]);
foreach (Auth599::ACCIONES as $acciones) {
    foreach ($acciones as $claves) {
        $enCodigo = array_merge($enCodigo, $claves);
    }
}
$enCodigo = array_values(array_unique($enCodigo));
sort($enCodigo);

// Las claves que da de alta el script: el bloque INSERT INTO @PERMISOS
preg_match('/INSERT INTO @PERMISOS VALUES(.*?);/s', $sql, $bloque);
$bloque = $bloque[1] ?? '';
preg_match("/DECLARE @HUB VARCHAR\(100\) = '([^']+)'/", $sql, $hub);
preg_match_all("/\('(599\.[a-z_.]+)'/", $bloque, $m);
$enScript = $m[1];
if (strpos($bloque, '(@HUB,') !== false && isset($hub[1])) {
    $enScript[] = $hub[1];
}
sort($enScript);

// Las que agrega 599_permisos_rendiciones.sql (la pestana que vino despues)
preg_match('/INSERT INTO @PERMISOS VALUES(.*?);/s', $rend, $bloqueRend);
preg_match_all("/\('(599\.[a-z_.]+)'/", $bloqueRend[1] ?? '', $mr);
$enRend = $mr[1];
$enScripts = array_merge($enScript, $enRend);
sort($enScripts);

seccion('Claves de los scripts = claves del codigo');
chequear('Las mismas claves', $enCodigo, $enScripts);
chequear('599_permisos: las 9 de la especificacion', 9, count($enScript));
chequear('599_permisos_rendiciones: solo 599.tab.rendiciones', ['599.tab.rendiciones'], $enRend);
chequear('El HUB del script es Auth599::HUB', Auth599::HUB, $hub[1] ?? null);
chequear('El modulo del script es Auth599::MODULO_CODIGO', true,
    strpos($sql, "DECLARE @MOD_CODIGO VARCHAR(50) = '" . Auth599::MODULO_CODIGO . "'") !== false);

seccion('Descripciones con el formato [Seccion] texto');
preg_match_all("/N'(\[[^\]]+\]) /", $bloque, $sec);
chequear('Cada clave tiene su descripcion con seccion', 9, count($sec[1]));
chequear('Las secciones son Hub, Pestañas y Acciones', ['[Acciones]', '[Hub]', '[Pestañas]'],
    array_values(array_unique(array_merge([], (function ($s) { sort($s); return $s; })($sec[1])))));
chequear('Editar cheques dice que requiere Cobrar', true,
    strpos($bloque, "Corregir cheques cargados en el cobro. Requiere Cobrar") !== false);

seccion('La equivalencia solo reparte claves que existen');
preg_match('/INSERT INTO @EQUIV VALUES(.*?);/s', $sql, $eq);
preg_match_all("/\('([a-z0-9_.]+)',\s*'([a-z0-9_.]+)'\)/", $eq[1] ?? '', $pares, PREG_SET_ORDER);
chequear('Son las 8 filas de la tabla', 8, count($pares));
foreach ($pares as $p) {
    chequear($p[1] . ' -> ' . $p[2], true, in_array($p[2], $enScript, true));
}
$items = array_values(array_unique(array_column($pares, 1)));
chequear('Los 5 items de hoy', 5, count($items));

seccion('Los scripts arrancan sin escribir y no nombran ids');
chequear('599_permisos_rendiciones: @SOLO_MOSTRAR = 1 por defecto', 1, preg_match('/DECLARE @SOLO_MOSTRAR BIT = 1;/', $rend));
chequear('599_permisos_rendiciones no resuelve roles por id', 0, preg_match('/rol_id\s*=\s*\d|r\.id\s*=\s*\d|\.id\s+IN\s*\(\s*\d/i', $rend));
chequear('599_permisos_rendiciones: el modulo por codigo', true,
    strpos($rend, "DECLARE @MOD_CODIGO VARCHAR(50) = '" . Auth599::MODULO_CODIGO . "'") !== false);
chequear('599_permisos_rendiciones: descripcion [Pestañas]', 1, preg_match("/N'\[Pestañas\] /", $bloqueRend[1] ?? ''));
chequear('599_permisos_rendiciones: se la da a quien ve Rendicion', true,
    strpos($rend, "DECLARE @BASE VARCHAR(100) = '599.tab.rendicion';") !== false);
chequear('599_permisos: @SOLO_MOSTRAR = 1 por defecto', 1, preg_match('/DECLARE @SOLO_MOSTRAR BIT = 1;/', $sql));
chequear('599_baja: @SOLO_MOSTRAR = 1 por defecto', 1, preg_match('/DECLARE @SOLO_MOSTRAR BIT = 1;/', $baja));
chequear('599_permisos crea el modulo apagado (activo 0)', 1,
    preg_match("/VALUES \(@MOD_CODIGO, N'Valores y Cobranzas 599', '\/finanzas\/599\/', '[^']+', 0,/", $sql));
chequear('599_permisos no resuelve roles por id', 0, preg_match('/rol_id\s*=\s*\d|r\.id\s*=\s*\d|\.id\s+IN\s*\(\s*\d/i', $sql));
chequear('599_permisos: el item nuevo de Finanzas', true,
    strpos($sql, "DECLARE @ITEM_NUEVO VARCHAR(100) = 'finan.item.valores_y_cobranzas_599';") !== false);

seccion('La baja borra los 4 items de Finanzas y no el de Direccion');
preg_match('/INSERT INTO @VIEJOS VALUES(.*?);/s', $baja, $vj);
preg_match_all("/\('([a-z0-9_.]+)'\)/", $vj[1] ?? '', $viejos);
$finanViejos = array_values(array_filter($items, function ($i) { return strpos($i, 'finan.') === 0; }));
sort($finanViejos);
$borra = $viejos[1];
sort($borra);
chequear('Borra justo los 4 de Finanzas de la equivalencia', $finanViejos, $borra);
chequear('No nombra el item de Direccion en lo que borra', false,
    strpos($vj[1] ?? '', 'direc.item.ventas_sucursales_reporte_remitos_599') !== false);
chequear('Solo si existen el modulo y el item nuevo de Finanzas', true,
    strpos($baja, "FROM dbo.FP_MODULOS WHERE codigo = 'VALORES_COBRANZAS_599')") !== false
    && strpos($baja, "FROM dbo.FP_PERMISOS WHERE clave = 'finan.item.valores_y_cobranzas_599')") !== false);
chequear('La baja no exige el modulo prendido (va apagado, como Cashflow e IE)', false,
    strpos($baja, 'activo = 1') !== false);
chequear('El README no manda prender el modulo', false,
    strpos(file_get_contents(__DIR__ . '/../README-599.md'), 'SET activo = 1') !== false);
