<?php
/**
 * Consultas599
 * El armado de las partes de una consulta que cambian de forma con lo que
 * llega del request: listas para IN (...), comodines de LIKE y fechas.
 *
 * Son funciones puras -no tocan la base- para poder probar que arman los
 * parametros correctos (tests/test_consultas.php). Nada de lo que llega del
 * request se concatena en el SQL: va siempre como parametro de sqlsrv (?).
 */
class Consultas599 {

    /**
     * Un "?" por elemento, para IN (...).
     *
     * @param array $valores
     * @return array ['sql' => '?, ?, ?', 'params' => [...]]
     * @throws InvalidArgumentException con la lista vacia: IN () no es SQL
     *         valido, y quien llama tiene que decidir que hacer sin elementos
     */
    public static function listaIn(array $valores) {
        $valores = array_values($valores);

        if (!$valores) {
            throw new InvalidArgumentException('La lista para IN (...) no puede estar vacía.');
        }

        return [
            'sql' => implode(', ', array_fill(0, count($valores), '?')),
            'params' => $valores
        ];
    }

    /**
     * Fecha AAAA-MM-DD valida, o el valor por defecto. Las pantallas viejas
     * pasaban lo que llegaba directo al BETWEEN; una fecha mal formada hacia
     * fallar la consulta y la pantalla quedaba vacia.
     *
     * @param mixed $valor
     * @param string $defecto
     * @return string
     */
    public static function fecha($valor, $defecto) {
        $valor = is_string($valor) ? trim($valor) : '';

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $valor, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return $valor;
        }

        return $defecto;
    }
}
