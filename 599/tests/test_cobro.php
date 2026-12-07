<?php
/**
 * Las cuentas de Composicion de cobro y la validacion del cobro en el
 * servidor (Cobro599). Puras: sin base ni sesion.
 */
require_once __DIR__ . '/../Class/Cobro599.php';

seccion('Lo que hacia el navegador');
chequear('parseInt de un decimal', 1500, Cobro599::jsParseInt('1500.75'));
chequear('parseInt con texto atras', 12, Cobro599::jsParseInt('12abc'));
chequear('parseInt de texto es NaN', null, Cobro599::jsParseInt('abc'));
chequear('parseFloat', 10.5, Cobro599::jsParseFloat('10.5%'));
chequear('parseFloat de texto es NaN', null, Cobro599::jsParseFloat('x'));
chequear('Math.round(2.5) = 3', 3, Cobro599::jsRound(2.5));
chequear('Math.round(-2.5) = -2', -2, Cobro599::jsRound(-2.5));

seccion('Importe a cobrar, como remitosPendientesDeCobro.js');
$r = Cobro599::importeACobrar(['1000.40', '500.90'], '');
chequear('Sin descuento: suma de parseInt', 1500, $r['importeACobrar']);
chequear('Sin descuento: descuento 0', 0, $r['descuento']);
chequear('Descuento "0" es sin descuento', 1500, Cobro599::importeACobrar(['1500'], '0')['importeACobrar']);
$r = Cobro599::importeACobrar(['1000', '333'], '10');
chequear('10% de 1333: Math.round(1333 - 133.3)', 1200, $r['importeACobrar']);
chequear('10% de 1333: se graba el parseInt del porcentaje', 133, $r['descuento']);
chequear('Descuento con decimales (12.5% de 1000)', 875, Cobro599::importeACobrar(['1000'], '12.5')['importeACobrar']);
chequearLanzaCon('Descuento que no es numero', function () {
    Cobro599::importeACobrar(['1000'], 'abc');
}, 'no es un número');

seccion('Importes de pago');
chequear('Vacio es 0', 0, Cobro599::importePago('', 'efectivo'));
chequear('Negativo es 0', 0, Cobro599::importePago('-50', 'efectivo'));
chequear('Digitos', 1200, Cobro599::importePago('1200', 'efectivo'));
chequearLanzaCon('Con decimales se rechaza', function () {
    Cobro599::importePago('12.5', 'efectivo');
}, 'no es válido');

seccion('Composicion: deuda y cobrado por cliente');
$filas = [
    ['COD_PRO_CL' => 'A1', 'RAZON_SOCI' => 'Cliente A', 'IMPORTE_TO' => '100', 'importe_total' => null, 'CHEQUEADO' => 0],
    ['COD_PRO_CL' => 'A1', 'RAZON_SOCI' => 'Cliente A', 'IMPORTE_TO' => '50', 'importe_total' => '45', 'CHEQUEADO' => 1],
    ['COD_PRO_CL' => 'B2', 'RAZON_SOCI' => 'Cliente B', 'IMPORTE_TO' => '70', 'importe_total' => null, 'CHEQUEADO' => 1],
];
$comp = Cobro599::composicion($filas);
chequear('Una fila por cliente', ['A1', 'B2'], array_column($comp, 'codCliente'));
chequear('A1 debe lo no chequeado', '100', $comp[0]['totalDeuda']);
chequear('A1 cobro el importe_total del cobro', '45', $comp[0]['totalCobrado']);
chequear('B2 sin importe_total cobra el IMPORTE_TO', '70', $comp[1]['totalCobrado']);
chequear('Tarjetas formateadas', ['efectivo' => '$1.500', 'cheque' => '$0', 'deposito' => '$200', 'dolares' => 'U$S 10'],
    Cobro599::totalesValores([['importe_efectivo' => 1500, 'importe_cheque' => 0, 'importe_deposito' => 200, 'importe_dolares' => 10]]));

seccion('Validacion del cobro en el servidor');
$detalle = [
    ['N_COMP' => 'X0059900000001', 'IMPORTE_TO' => '1000.00', 'RAZON_SOCI' => 'Cliente A'],
    ['N_COMP' => 'X0059900000002', 'IMPORTE_TO' => '500.00', 'RAZON_SOCI' => 'Cliente A'],
];
$base = [
    'codClient' => 'A1',
    'remitos' => ['X0059900000001', 'X0059900000002'],
    'cobroEfectivo' => '1000',
    'cobroDeposito' => '',
    'cobroCheque' => '500',
    'importeDolares' => 0,
    'cotizacionDolar' => 0,
    'descuento' => '0',
    'idCheques' => ['10']
];
$cheques = [['id' => 10, 'cod_client' => 'A1', 'monto' => '500.00']];

$ok = Cobro599::validar($base, $detalle, $cheques);
chequear('Un cobro que cierra pasa', 1500, $ok['importeACobrar']);
chequear('El nombre sale de la base', 'Cliente A', $ok['nombreCliente']);
chequear('Los cheques quedan por id', [10], $ok['idCheques']);

$sinCheques = array_merge($base, ['cobroEfectivo' => '1500', 'cobroCheque' => '', 'idCheques' => []]);
chequear('Sin cheques: no se asocia ninguno', [], Cobro599::validar($sinCheques, $detalle, [])['idCheques']);

$conDolares = array_merge($base, ['cobroEfectivo' => '250', 'cobroCheque' => '', 'idCheques' => [],
    'importeDolares' => '1', 'cotizacionDolar' => '1250']);
chequear('Con dolares: ef + round(usd * cotizacion)', 1500, Cobro599::validar($conDolares, $detalle, [])['importeTotal']);

$conDescuento = array_merge($base, ['descuento' => '10', 'cobroEfectivo' => '850']);
chequear('Con descuento: graba el parseInt del porcentaje', 150, Cobro599::validar($conDescuento, $detalle, $cheques)['descuento']);

chequearLanzaCon('Remito de otro cliente', function () use ($base, $detalle, $cheques) {
    Cobro599::validar(array_merge($base, ['remitos' => ['X0059900000001', 'X0059900099999']]), $detalle, $cheques);
}, 'no es de este cliente');
chequearLanzaCon('Sin remitos', function () use ($base, $detalle, $cheques) {
    Cobro599::validar(array_merge($base, ['remitos' => []]), $detalle, $cheques);
}, 'No hay remitos');
chequearLanzaCon('Importe que no coincide', function () use ($base, $detalle, $cheques) {
    Cobro599::validar(array_merge($base, ['cobroEfectivo' => '999']), $detalle, $cheques);
}, 'no coincide con el importe a cobrar');
chequearLanzaCon('Dolares sin cotizacion', function () use ($base, $detalle) {
    Cobro599::validar(array_merge($base, ['importeDolares' => '5', 'cotizacionDolar' => '0']), $detalle, []);
}, 'cotización es obligatoria');
chequearLanzaCon('Cheque de otro cliente', function () use ($base, $detalle) {
    Cobro599::validar($base, $detalle, [['id' => 10, 'cod_client' => 'B2', 'monto' => '500.00']]);
}, 'es de otro cliente');
chequearLanzaCon('Cheque que no existe', function () use ($base, $detalle) {
    Cobro599::validar($base, $detalle, []);
}, 'no existe');
chequearLanzaCon('Cheques que no suman lo cobrado en cheques', function () use ($base, $detalle) {
    Cobro599::validar($base, $detalle, [['id' => 10, 'cod_client' => 'A1', 'monto' => '400.00']]);
}, 'La suma de los cheques');
chequearLanzaCon('Importe en cheques sin cheques', function () use ($base, $detalle) {
    Cobro599::validar(array_merge($base, ['idCheques' => []]), $detalle, []);
}, 'La suma de los cheques');

seccion('Editar cheque: el monto real y la fecha del cheque');
$fila = ['id' => 4131, 'banco' => '7', 'num_cheque' => '123', 'monto' => '1500.00',
    'fecha_cheque' => new DateTime('2027-01-13')];
$ed = Cobro599::chequeParaEditar($fila);
chequear('1500.00 se muestra $1.500 (no 150000)', '$1.500', $ed['monto']);
chequear('La fecha es la del cheque, no la de hoy', '2027-01-13', $ed['fecha']);
chequear('Fecha que llega como texto', '2027-01-13', Cobro599::chequeParaEditar(array_merge($fila, ['fecha_cheque' => '2027-01-13 00:00:00']))['fecha']);
chequear('Monto grande', '$620.000', Cobro599::montoTexto('620000.00'));
chequear('Con centavos se muestran', '$1.500,50', Cobro599::montoTexto('1500.50'));
chequear('Lo que muestra el modal se graba igual: $1.500', '1500', Cobro599::montoDeCheque('$1.500'));
chequear('Ida y vuelta: 1500.00 -> pantalla -> se graba 1500', '1500', Cobro599::montoDeCheque(Cobro599::montoTexto('1500.00')));
chequear('Ida y vuelta con centavos', '1500.50', Cobro599::montoDeCheque(Cobro599::montoTexto('1500.50')));
chequear('El valor de la base no se multiplica por 100', '1500', Cobro599::montoDeCheque('1500.00'));
chequear('Digitos solos', '2000', Cobro599::montoDeCheque('2000'));
chequear('Miles con punto', '1250000', Cobro599::montoDeCheque('$1.250.000'));
chequear('Coma decimal', '1500.50', Cobro599::montoDeCheque('1.500,5'));
chequearLanzaCon('Texto no es monto', function () {
    Cobro599::montoDeCheque('abc');
}, 'no es válido');
chequearLanzaCon('Negativo no es monto', function () {
    Cobro599::montoDeCheque('-100');
}, 'no es válido');
