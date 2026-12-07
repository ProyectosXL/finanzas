<?php
/**
 * Rendiciones599
 * Arma las "rendiciones" de la pestana Rendiciones realizadas a partir de los
 * cobros rendidos.
 *
 * QUE ES UNA RENDICION
 * --------------------
 * La base no guarda un numero de rendicion: Rendir marca cada cobro por
 * separado (rendido = 1, user_rinde, fecha_cobro = la fecha y hora del
 * momento). Una rendicion se reconstruye como los cobros que rindio un
 * usuario en un mismo dia. Si alguien rinde dos veces el mismo dia, quedan
 * juntas; las horas de cada cobro estan en el detalle.
 *
 * Es pura (no toca la base): la prueba tests/test_rendiciones.php.
 */
class Rendiciones599 {

    /**
     * @param array $filas Las de Remitos599::traerRendiciones()
     * @return array Una por usuario y dia, la mas nueva primero; cada una con
     *               sus totales y sus cobros por hora
     */
    public static function agrupar(array $filas) {
        $grupos = [];

        foreach ($filas as $f) {
            $fecha = $f['fecha_cobro'] instanceof DateTime ? $f['fecha_cobro'] : null;
            $dia = $fecha ? $fecha->format('Y-m-d') : '';
            $usuario = trim((string) $f['user_rinde']);
            $clave = $dia . '|' . $usuario;

            if (!isset($grupos[$clave])) {
                $grupos[$clave] = [
                    'fecha' => $dia,
                    'usuario' => $usuario,
                    'cantidad' => 0,
                    'efectivo' => 0.0,
                    'cheques' => 0.0,
                    'deposito' => 0.0,
                    'dolares' => 0.0,
                    'total' => 0.0,
                    'desde' => '',
                    'hasta' => '',
                    'cobros' => []
                ];
            }

            $g =& $grupos[$clave];
            $hora = $fecha ? $fecha->format('H:i') : '';

            $original = $f['fecha_cobro_original'] ?? null;

            $cobro = [
                'id' => (string) $f['id'],
                'hora' => $hora,
                // Cuando se cargo el cobro (vacio si la columna no existe)
                'fechaCobro' => $original instanceof DateTime ? $original->format('Y-m-d H:i') : '',
                'cliente' => trim((string) $f['nombre_cliente']),
                'codCliente' => trim((string) $f['cod_client']),
                'cobro' => trim((string) $f['user_cobro']),
                'efectivo' => (float) $f['importe_efectivo'],
                'cheques' => (float) $f['importe_cheque'],
                'deposito' => (float) $f['importe_deposito'],
                'dolares' => (float) $f['importe_dolares'],
                'cotizacion' => (float) $f['cotizacion_dolar'],
                'total' => (float) $f['importe_total']
            ];

            $g['cantidad']++;
            $g['efectivo'] += $cobro['efectivo'];
            $g['cheques'] += $cobro['cheques'];
            $g['deposito'] += $cobro['deposito'];
            $g['dolares'] += $cobro['dolares'];
            $g['total'] += $cobro['total'];

            if ($hora !== '' && ($g['desde'] === '' || $hora < $g['desde'])) $g['desde'] = $hora;
            if ($hora !== '' && $hora > $g['hasta']) $g['hasta'] = $hora;

            $g['cobros'][] = $cobro;
            unset($g);
        }

        foreach ($grupos as &$g) {
            usort($g['cobros'], function ($a, $b) {
                return [$a['hora'], (int) $a['id']] <=> [$b['hora'], (int) $b['id']];
            });
        }
        unset($g);

        $grupos = array_values($grupos);

        // El dia mas nuevo primero; dentro del dia, por usuario
        usort($grupos, function ($a, $b) {
            return [$b['fecha'], $a['usuario']] <=> [$a['fecha'], $b['usuario']];
        });

        return $grupos;
    }
}
