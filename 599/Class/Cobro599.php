<?php
/**
 * Cobro599
 * Las cuentas de Composicion de cobro, puras: no tocan la base ni la sesion
 * (tests/test_cobro.php).
 *
 *   composicion()     la tabla de clientes de Composicion de cobro, con el
 *                     mismo algoritmo que composicionDeRemitos.php
 *   totalesValores()  las tarjetas "Cobrado sin rendir"
 *   validar()         el recalculo del cobro en el servidor al confirmarlo
 *
 * POR QUE SE IMITA A JAVASCRIPT
 * -----------------------------
 * El importe a cobrar lo calculaba el navegador (parseInt de cada remito,
 * descuento con parseFloat, Math.round) y viajaba por la URL; el servidor lo
 * grababa sin mirarlo. Ahora el servidor lo recalcula desde la base, y para
 * que con un uso normal de la pantalla de EXACTAMENTE lo mismo que antes,
 * repite las mismas operaciones: jsParseInt, jsParseFloat y jsRound.
 */
class Cobro599 {

    /* ================================================================
       Composicion de cobro
       ================================================================ */

    /**
     * Una fila por cliente (o grupo empresario) con lo que debe y lo cobrado.
     *
     * Es el doble foreach de composicionDeRemitos.php, tal cual: las filas
     * llegan ordenadas por COD_PRO_CL; en la primera de cada codigo se
     * recorren todas las del mismo codigo y se suma a "cobrado" lo chequeado
     * (importe_total si el cobro lo tiene, si no IMPORTE_TO) y a "deuda" lo
     * que no. Se conservan las comparaciones flojas (!=, ==) del original.
     *
     * Los totales van como texto, como los imprimia el PHP viejo (echo de un
     * float usa la precision 14), para que el navegador los trunque igual.
     *
     * @param array $filas Las de Remitos599::traerTodos()
     * @return array [{codCliente, nombreCliente, totalDeuda, totalCobrado}]
     */
    public static function composicion(array $filas) {
        $clientes = [];
        $actual = '';

        foreach ($filas as $value) {
            if ($actual != $value['COD_PRO_CL']) {
                $deuda = 0;
                $cobrado = 0;

                foreach ($filas as $val) {
                    if ($value['COD_PRO_CL'] == $val['COD_PRO_CL']) {
                        if ($val['CHEQUEADO'] == 1) {
                            if ($val['importe_total'] != null) {
                                $cobrado = $cobrado + $val['importe_total'];
                            } else {
                                $cobrado = $cobrado + $val['IMPORTE_TO'];
                            }
                        } else {
                            $deuda = $deuda + $val['IMPORTE_TO'];
                        }
                    }
                }

                $actual = $value['COD_PRO_CL'];
                $clientes[] = [
                    'codCliente' => (string) $value['COD_PRO_CL'],
                    'nombreCliente' => (string) $value['RAZON_SOCI'],
                    'totalDeuda' => (string) $deuda,
                    'totalCobrado' => (string) $cobrado
                ];
            }
        }

        return $clientes;
    }

    /**
     * Las tarjetas de "Cobrado sin rendir", con el mismo number_format que la
     * pantalla vieja.
     *
     * @param array $valores Las filas de Remitos599::traerEfectivoCheque()
     * @return array {efectivo, cheque, deposito, dolares} ya formateados
     */
    public static function totalesValores(array $valores) {
        $ef = 0;
        $ch = 0;
        $dep = 0;
        $dol = 0;

        foreach ($valores as $value) {
            $ef = $ef + $value['importe_efectivo'];
            $ch = $ch + $value['importe_cheque'];
            $dep = $dep + $value['importe_deposito'];
            $dol = $dol + $value['importe_dolares'];
        }

        return [
            'efectivo' => '$' . number_format($ef, 0, ',', '.'),
            'cheque' => '$' . number_format($ch, 0, ',', '.'),
            'deposito' => '$' . number_format($dep, 0, ',', '.'),
            'dolares' => 'U$S ' . number_format($dol, 0, ',', '.')
        ];
    }

    /* ================================================================
       Lo que hacia el navegador
       ================================================================ */

    /** parseInt() de JavaScript sobre un texto. null es NaN. */
    public static function jsParseInt($s) {
        if (!preg_match('/^\s*([+-]?\d+)/', (string) $s, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /** parseFloat() de JavaScript sobre un texto. null es NaN. */
    public static function jsParseFloat($s) {
        if (!preg_match('/^\s*([+-]?(?:\d+\.?\d*|\.\d+)(?:[eE][+-]?\d+)?)/', (string) $s, $m)) {
            return null;
        }

        return (float) $m[1];
    }

    /** Math.round() de JavaScript: el .5 sube siempre, tambien en negativos */
    public static function jsRound($x) {
        return (int) floor($x + 0.5);
    }

    /**
     * Importe a cobrar y descuento, desde los importes de los remitos.
     *
     * Como remitosPendientesDeCobro.js: suma el parseInt de cada remito; si
     * hay descuento, porcentaje = importe * descuento / 100 y el importe a
     * abonar es Math.round(importe - porcentaje). cargaCobranza.js grababa
     * como descuento el parseInt del porcentaje.
     *
     * @param array $importes IMPORTE_TO de cada remito elegido, como texto
     * @param string $descuento El % como lo deja la pantalla: sin el primer
     *        "%" y con la primera coma cambiada por punto ('' o '0' = sin
     *        descuento)
     * @return array {suma, porcentaje, importeACobrar, descuento}
     * @throws InvalidArgumentException si algo no es un numero
     */
    public static function importeACobrar(array $importes, $descuento) {
        $suma = 0;

        foreach ($importes as $imp) {
            $n = self::jsParseInt($imp);

            if ($n === null) {
                throw new InvalidArgumentException('El importe de un remito no es un número (' . $imp . ').');
            }

            $suma += $n;
        }

        $porcentaje = 0.0;
        $descuento = trim((string) $descuento);

        if ($descuento !== '') {
            $pct = self::jsParseFloat($descuento);

            if ($pct === null) {
                throw new InvalidArgumentException('El % de descuento no es un número.');
            }

            if ($pct != 0) {
                $porcentaje = ($suma * $pct) / 100;
            }
        }

        return [
            'suma' => $suma,
            'porcentaje' => $porcentaje,
            'importeACobrar' => self::jsRound($suma - $porcentaje),
            'descuento' => (int) $porcentaje
        ];
    }

    /**
     * Un importe de pago (efectivo, deposito, cheques) como lo mandaba la
     * pantalla: los digitos del input sin "$" ni puntos. Vacio es 0, y un
     * negativo tambien, como el "> 0 ? valor : 0" de ejecutarCobroController.
     *
     * @return int
     * @throws InvalidArgumentException
     */
    public static function importePago($valor, $nombre) {
        $v = trim((string) $valor);

        if ($v === '' || $v === 'null' || $v === 'undefined') {
            return 0;
        }

        if (preg_match('/^-\d+$/', $v)) {
            return 0;
        }

        if (!preg_match('/^\d+$/', $v)) {
            throw new InvalidArgumentException('El importe de ' . $nombre . ' no es válido (' . $v . '). '
                . 'Cargalo sin decimales.');
        }

        return (int) $v;
    }

    /* ================================================================
       Edicion de un cheque ya cargado
       ================================================================ */

    /**
     * El cheque como lo muestra el modal de edicion: el monto con su valor
     * real en formato de pantalla ("$1.500", o "$1.500,50" si tiene
     * centavos) y la fecha del cheque.
     *
     * Antes el modal recibia el monto como lo da la base ("1500.00") y le
     * sacaba "$" y ".", asi que mostraba y grababa 150000; y la fecha
     * arrancaba en la de hoy.
     *
     * @param array $fila Una fila de sj_administracion_cheques
     * @return array {id, banco, num_cheque, monto, fecha}
     */
    public static function chequeParaEditar(array $fila) {
        $fecha = $fila['fecha_cheque'] ?? null;

        if ($fecha instanceof DateTimeInterface) {
            $fecha = $fecha->format('Y-m-d');
        } else {
            $fecha = substr(trim((string) $fecha), 0, 10);
        }

        return [
            'id' => (int) $fila['id'],
            'banco' => (string) $fila['banco'],
            'num_cheque' => (string) $fila['num_cheque'],
            'monto' => self::montoTexto($fila['monto']),
            'fecha' => $fecha
        ];
    }

    /**
     * Un monto de la base ("1500.00") en formato de pantalla: "$1.500", con
     * ",50" solo si tiene centavos.
     */
    public static function montoTexto($monto) {
        $centavos = (int) round(((float) $monto) * 100);
        $texto = '$' . number_format(intdiv($centavos, 100), 0, ',', '.');

        return $centavos % 100 ? $texto . ',' . sprintf('%02d', $centavos % 100) : $texto;
    }

    /**
     * El monto que escribio el usuario en el modal, a como se graba.
     *
     * Acepta lo que muestra la pantalla ("$1.500", "$1.500,50"), digitos
     * ("1500") y el valor de la base ("1500.00"). El punto es separador de
     * miles, salvo que tenga uno o dos decimales despues (el de la base).
     *
     * @return string "1500" o "1500.50", listo para la columna decimal(10,2)
     * @throws InvalidArgumentException si no es un monto valido
     */
    public static function montoDeCheque($texto) {
        $v = str_replace(['$', ' '], '', trim((string) $texto));

        if (preg_match('/^\d+\.\d{1,2}$/', $v)) {
            list($entero, $dec) = explode('.', $v);
        } elseif (preg_match('/^\d{1,3}(?:\.\d{3})*(?:,(\d{1,2}))?$/', $v) || preg_match('/^\d+(?:,(\d{1,2}))?$/', $v)) {
            $partes = explode(',', str_replace('.', '', $v));
            $entero = $partes[0];
            $dec = $partes[1] ?? '';
        } else {
            throw new InvalidArgumentException('El monto ingresado no es válido (' . $texto . ').');
        }

        $entero = ltrim($entero, '0');
        $entero = $entero === '' ? '0' : $entero;
        $dec = str_pad($dec, 2, '0');

        if ($dec === '00') {
            return $entero;
        }

        return $entero . '.' . $dec;
    }

    /* ================================================================
       Validacion del cobro
       ================================================================ */

    /**
     * Recalcula el cobro desde la base y lo valida. No escribe nada.
     *
     * @param array $entrada {codClient, remitos[], cobroEfectivo, cobroDeposito,
     *                       cobroCheque, importeDolares, cotizacionDolar,
     *                       descuento, idCheques[]}
     * @param array $detalle Remitos599::traerDetalle(codClient): los remitos
     *                       del cliente o su grupo empresario
     * @param array $cheques Remitos599::chequesPorId(idCheques)
     * @return array Lo que se graba: {codClient, nombreCliente, remitos[],
     *               efectivo, deposito, cheque, dolares, cotizacion,
     *               importeTotal, importeACobrar, descuento, idCheques[]}
     * @throws InvalidArgumentException con un mensaje para el usuario
     */
    public static function validar(array $entrada, array $detalle, array $cheques) {
        $codClient = trim((string) ($entrada['codClient'] ?? ''));

        if ($codClient === '') {
            throw new InvalidArgumentException('Falta el cliente del cobro.');
        }

        // Los remitos: limpios de espacios y sin vacios, como el foreach de
        // ejecutarCobroController.
        $remitos = [];

        foreach ((array) ($entrada['remitos'] ?? []) as $r) {
            $r = trim((string) $r);

            if ($r !== '') {
                $remitos[] = $r;
            }
        }

        if (!$remitos) {
            throw new InvalidArgumentException('No hay remitos seleccionados para cobrar.');
        }

        if (!$detalle) {
            throw new InvalidArgumentException('El cliente no tiene remitos 599.');
        }

        $delCliente = [];

        foreach ($detalle as $d) {
            $delCliente[trim((string) $d['N_COMP'])] = $d;
        }

        $importes = [];

        foreach ($remitos as $r) {
            if (!isset($delCliente[$r])) {
                throw new InvalidArgumentException('El remito ' . $r . ' no es de este cliente ni de su grupo. '
                    . 'Volvé a la Composición de cobro y actualizá.');
            }

            $importes[] = (string) $delCliente[$r]['IMPORTE_TO'];
        }

        $calculo = self::importeACobrar($importes, $entrada['descuento'] ?? '');

        $efectivo = self::importePago($entrada['cobroEfectivo'] ?? '', 'efectivo');
        $deposito = self::importePago($entrada['cobroDeposito'] ?? '', 'depósito');
        $cheque = self::importePago($entrada['cobroCheque'] ?? '', 'cheques');
        $dolares = floatval($entrada['importeDolares'] ?? 0);
        $cotizacion = floatval($entrada['cotizacionDolar'] ?? 0);

        if ($dolares > 0 && $cotizacion <= 0) {
            throw new InvalidArgumentException('Ingresó un importe en U$S pero la cotización es obligatoria y debe ser mayor a cero.');
        }

        $equivalente = round($dolares * $cotizacion);
        $importeTotal = $efectivo + $deposito + $cheque + $equivalente;

        if ((int) $importeTotal !== $calculo['importeACobrar']) {
            throw new InvalidArgumentException('El importe cobrado ($ ' . number_format($importeTotal, 0, ',', '.')
                . ') no coincide con el importe a cobrar ($ ' . number_format($calculo['importeACobrar'], 0, ',', '.')
                . '). Revisá los valores cargados.');
        }

        // Los cheques: que existan, que sean del cliente y que sumen lo que
        // se cobra en cheques.
        $ids = [];

        foreach ((array) ($entrada['idCheques'] ?? []) as $id) {
            $id = trim((string) $id);

            if ($id === '') {
                continue;
            }

            if (!ctype_digit($id)) {
                throw new InvalidArgumentException('El número interno de cheque ' . $id . ' no es válido.');
            }

            $ids[(int) $id] = true;
        }

        $ids = array_keys($ids);
        $porId = [];

        foreach ($cheques as $c) {
            $porId[(int) $c['id']] = $c;
        }

        $sumaCheques = 0.0;

        foreach ($ids as $id) {
            if (!isset($porId[$id]) || trim((string) $porId[$id]['cod_client']) !== $codClient) {
                throw new InvalidArgumentException('El cheque ' . $id . ' no existe o es de otro cliente.');
            }

            $sumaCheques += (float) $porId[$id]['monto'];
        }

        if (abs($sumaCheques - $cheque) >= 0.005) {
            throw new InvalidArgumentException('La suma de los cheques cargados ($ ' . number_format($sumaCheques, 0, ',', '.')
                . ') no coincide con el importe en cheques ($ ' . number_format($cheque, 0, ',', '.')
                . '). Revisá los cheques del cobro.');
        }

        return [
            'codClient' => $codClient,
            'nombreCliente' => (string) $detalle[0]['RAZON_SOCI'],
            'remitos' => $remitos,
            'efectivo' => $efectivo,
            'deposito' => $deposito,
            'cheque' => $cheque,
            'dolares' => $dolares,
            'cotizacion' => $cotizacion,
            'importeTotal' => $importeTotal,
            'importeACobrar' => $calculo['importeACobrar'],
            'descuento' => $calculo['descuento'],
            'idCheques' => $ids
        ];
    }
}
