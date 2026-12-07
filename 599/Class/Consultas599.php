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
     * El patron de "contiene" para LIKE: '%texto%'. Se arma aca, en PHP, y
     * viaja como parametro; antes se pegaba en el SQL ('%$texto%').
     *
     * Los comodines que escriba el usuario (% y _) siguen funcionando como
     * comodines, igual que antes: el filtro de las pantallas los usa ("%" es
     * el valor de "todos" en los combos de estado y en el buscador vacio).
     *
     * @param mixed $texto
     * @return string
     */
    public static function contiene($texto) {
        return '%' . (string) $texto . '%';
    }

    /**
     * Un parametro de texto como VARCHAR.
     *
     * Las consultas viejas comparaban con literales '...', que son VARCHAR.
     * sqlsrv manda los strings de PHP como NVARCHAR, y comparar NVARCHAR
     * contra una columna VARCHAR obliga a SQL Server a convertir la columna
     * (sin indice, y con reglas de collation de Unicode). Mandarlo como
     * VARCHAR deja la comparacion igual que antes.
     *
     * Sin la extension sqlsrv (las pruebas) devuelve el valor solo.
     *
     * @param mixed $valor
     * @return mixed
     */
    public static function texto($valor) {
        $valor = (string) $valor;

        if (!function_exists('sqlsrv_query')) {
            return $valor;
        }

        return [$valor, SQLSRV_PARAM_IN, SQLSRV_PHPTYPE_STRING('UTF-8'), SQLSRV_SQLTYPE_VARCHAR('max')];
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
