<?php
/**
 * ComposicionController.php
 * La pestana Composicion de cobro y sus dos pasos (Remitos pendientes de
 * cobro y Carga de cobranza). Reemplaza a composicionDeRemitos.php,
 * remitosPendientesDeCobro.php, cargaCobranza.php y a los controllers de
 * cheques y de cobro de controller/.
 *
 *   action=listar             EXEC SJ_EQUIS_SP + clientes con deuda y cobrado + tarjetas
 *   action=pendientes         remitos sin chequear de un cliente (o grupo)
 *   action=bancos             RO_T_BANCOS, para el combo de los cheques
 *   action=proximoNroInterno  MAX(ID) de los cheques: el numero que la pantalla
 *                             muestra en la fila antes de grabar
 *   action=detalleCheque      un cheque por id, para el modal de edicion
 *   action=registrarCheque    alta de un cheque; devuelve su id real
 *   action=actualizarCheque   corrige un cheque ya cargado
 *   action=confirmarCobro     recalcula y valida el cobro y lo graba
 */
require_once __DIR__ . '/comun.php';
require_once __DIR__ . '/../Class/Consultas599.php';
require_once __DIR__ . '/../Class/Cobro599.php';
require_once __DIR__ . '/../Class/Remitos599.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    vcError('Método no permitido', 405);
}

$accion = (string) vcPost('action');

vcExigirPestana('composicion');

$remitos = new Remitos599();

try {
    switch ($accion) {

        case 'listar':
            // Como composicionDeRemitos.php: primero el SP que arma
            // SJ_EQUIS_TABLE, despues los datos.
            $remitos->ejecutarSp();

            vcOk([
                'clientes' => Cobro599::composicion($remitos->traerTodos()),
                'totales' => Cobro599::totalesValores($remitos->traerEfectivoCheque())
            ]);
            break;

        case 'pendientes':
            $cod = trim((string) vcPost('codCliente'));

            if ($cod === '') {
                vcError('Falta el cliente.', 422);
            }

            $detalle = $remitos->traerDetalle($cod);
            $filas = [];

            foreach ($detalle as $value) {
                if ($value['CHEQUEADO'] == 1) {
                    continue;
                }

                $filas[] = [
                    'fecha' => $value['FECHA_MOV'] instanceof DateTime ? $value['FECHA_MOV']->format('Y-m-d') : '',
                    'cliente' => (string) $value['RAZON_SOCI'],
                    'remito' => (string) $value['N_COMP'],
                    // Como texto, igual que lo imprimia el PHP viejo: la
                    // pantalla le aplica parseInt.
                    'importe' => (string) $value['IMPORTE_TO']
                ];
            }

            vcOk([
                'codCliente' => $cod,
                'cliente' => $detalle ? (string) $detalle[0]['RAZON_SOCI'] : '',
                'remitos' => $filas
            ]);
            break;

        case 'bancos':
            $bancos = array_map(function ($b) {
                return ['ID' => $b['ID'], 'BANCO' => $b['BANCO']];
            }, $remitos->traerBancos());

            vcOk(['bancos' => $bancos]);
            break;

        case 'proximoNroInterno':
            vcOk(['maximo' => (int) $remitos->traerChequeNumInterno()]);
            break;

        case 'detalleCheque':
            $id = trim((string) vcPost('idCheque'));

            if (!ctype_digit($id)) {
                vcError('Número interno de cheque inválido.', 422);
            }

            $filas = $remitos->traerChequeDetalle($id);

            if (!$filas) {
                vcError('No existe el cheque ' . $id . '.', 404);
            }

            $c = $filas[0];

            vcOk(['cheque' => [
                'id' => (int) $c['id'],
                'banco' => (string) $c['banco'],
                // Como texto, tal como venia: la pantalla le saca "$" y "."
                'monto' => (string) $c['monto'],
                'num_cheque' => (string) $c['num_cheque']
            ]]);
            break;

        case 'registrarCheque':
            $cod = trim((string) vcPost('codClient'));
            $monto = trim((string) vcPost('chequeMonto'));
            $banco = trim((string) vcPost('banco'));
            $fecha = trim((string) vcPost('fechaCobro'));

            if ($cod === '') {
                vcError('Falta el cliente del cheque.', 422);
            }

            if (!preg_match('/^\d+$/', $monto)) {
                vcError('El monto del cheque no es válido (' . $monto . '). Cargalo sin decimales.', 422);
            }

            if (!ctype_digit($banco)) {
                vcError('Elegí el banco emisor del cheque.', 422);
            }

            if (Consultas599::fecha($fecha, '') === '') {
                vcError('La fecha del cheque no es válida.', 422);
            }

            $id = $remitos->altaCheque($cod, (string) vcPost('numeroDeCheque'), $banco, $monto, $fecha);

            vcOk(['id' => $id]);
            break;

        case 'actualizarCheque':
            $id = trim((string) vcPost('id'));
            $nro = trim((string) vcPost('nroCheque'));
            $banco = trim((string) vcPost('banco'));
            $monto = trim((string) vcPost('monto'));
            $fecha = trim((string) vcPost('fechaCheque'));

            if (!ctype_digit($id)) {
                vcError('Número interno de cheque inválido.', 422);
            }

            if (!ctype_digit($nro)) {
                vcError('El número de cheque ' . $id . ' solo puede tener dígitos.', 422);
            }

            if (!ctype_digit($banco)) {
                vcError('Elegí el banco emisor del cheque ' . $id . '.', 422);
            }

            if (!ctype_digit($monto)) {
                vcError('El monto ingresado no es válido.', 422);
            }

            if (Consultas599::fecha($fecha, '') === '') {
                vcError('La fecha del cheque ' . $id . ' no es válida.', 422);
            }

            $remitos->actualizarCheque((int) $id, $nro, (int) $banco, (int) $monto, $fecha);

            vcOk();
            break;

        case 'confirmarCobro':
            $entrada = [
                'codClient' => vcPost('codClient'),
                'remitos' => vcPostLista('remitos'),
                'cobroEfectivo' => vcPost('cobroEfectivo'),
                'cobroDeposito' => vcPost('cobroDeposito'),
                'cobroCheque' => vcPost('cobroCheque'),
                'importeDolares' => vcPost('importe_dolares', 0),
                'cotizacionDolar' => vcPost('cotizacion_dolar', 0),
                'descuento' => vcPost('descuento'),
                'idCheques' => vcPostLista('idCheques')
            ];

            $cod = trim((string) $entrada['codClient']);
            $ids = array_values(array_filter(array_map('trim', array_map('strval', $entrada['idCheques'])), 'ctype_digit'));

            $cobro = Cobro599::validar($entrada, $cod === '' ? [] : $remitos->traerDetalle($cod),
                $remitos->chequesPorId(array_map('intval', $ids)));

            $usuario = Auth599::username();

            if ($usuario === null) {
                vcError('No se pudo identificar tu usuario en el padrón, así que el cobro no se grabó. '
                    . 'Volvé a ingresar al sistema y probá de nuevo.', 401);
            }

            // El mismo control de duplicado que ejecutarCobroController: un
            // cobro de hoy, del mismo cliente y con los mismos importes.
            if ($remitos->buscarCobro($cobro['codClient'], $cobro['efectivo'], $cobro['cheque'], $cobro['importeTotal'])) {
                vcResponder(['success' => false, 'duplicado' => true,
                    'message' => 'El cobro ya fue realizado anteriormente, por favor regrese a la pantalla de seleccion y actualice'], 409);
            }

            $idCobro = $remitos->guardarCobro($cobro['codClient'], $cobro['efectivo'], $cobro['cheque'], $cobro['importeTotal'],
                $cobro['nombreCliente'], $cobro['descuento'], $usuario, $cobro['deposito'], $cobro['dolares'], $cobro['cotizacion']);

            // Sin cheques no se asocia nada (la pantalla vieja asociaba un
            // id_cheque vacio, o los cheques de un cobro anterior).
            foreach ($cobro['idCheques'] as $idCheque) {
                $remitos->asignarCobroPorCheque($idCobro, $idCheque);
            }

            // Los remitos ya chequeados se saltean en silencio, como antes.
            foreach ($remitos->traerRemito($cobro['remitos']) as $detalle) {
                if (isset($detalle['CHEQUEADO']) && $detalle['CHEQUEADO'] == 1) {
                    continue;
                }

                $remitos->cambiarEstado($detalle['N_COMP']);
                $remitos->guardarCobroRemito($idCobro, $detalle['N_COMP']);
            }

            vcOk(['idCobro' => $idCobro]);
            break;

        default:
            vcError('Acción no válida.', 400);
    }
} catch (InvalidArgumentException $e) {
    vcError($e->getMessage(), 422);
} catch (Throwable $t) {
    vcError($t->getMessage(), 500);
}
