<?php
/**
 * El armado de parametros: IN con un ? por elemento, LIKE armado en PHP,
 * texto como VARCHAR y fechas. Y que ninguna clase pegue valores en el SQL.
 */
require_once __DIR__ . '/../Class/Consultas599.php';

seccion('IN (...): un ? por elemento');
$in = Consultas599::listaIn(['X0059900000001', 'X0059900000002', 'X0059900000003']);
chequear('Tres elementos, tres ?', '?, ?, ?', $in['sql']);
chequear('Los parametros son los valores, en orden', ['X0059900000001', 'X0059900000002', 'X0059900000003'], $in['params']);
chequear('Uno solo', '?', Consultas599::listaIn([7])['sql']);
chequear('Reindexa las claves', [10, 20], Consultas599::listaIn([5 => 10, 9 => 20])['params']);
chequear('Con comillas en el valor: viaja tal cual, no rompe el SQL', ["O'Brien"], Consultas599::listaIn(["O'Brien"])['params']);
chequear('Con comillas en el valor: el SQL sigue siendo solo ?', '?', Consultas599::listaIn(["O'Brien"])['sql']);
chequearLanzaCon('Lista vacia: lanza (IN () no es SQL valido)', function () {
    Consultas599::listaIn([]);
}, 'no puede estar vacía');

seccion('LIKE: el comodin se arma en PHP');
chequear('Contiene', '%abc%', Consultas599::contiene('abc'));
chequear('El "todos" de los combos ("%")', '%%%', Consultas599::contiene('%'));
chequear('Vacio busca todo', '%%', Consultas599::contiene(''));
chequear('Numero', '%599%', Consultas599::contiene(599));
chequear('Comillas: sin escapar, porque viaja como parametro', "%O'Brien%", Consultas599::contiene("O'Brien"));

seccion('Texto como VARCHAR');
$t = Consultas599::texto("O'Brien");
if (function_exists('sqlsrv_query')) {
    chequear('Con sqlsrv: el valor va en [0]', "O'Brien", $t[0]);
    chequear('Con sqlsrv: cuatro partes (valor, IN, PHP string, SQL varchar)', 4, count($t));
    chequear('Con sqlsrv: parametro de entrada', SQLSRV_PARAM_IN, $t[1]);
} else {
    chequear('Sin sqlsrv: el valor solo', "O'Brien", $t);
}
$n = Consultas599::texto(1500);
chequear('Un numero viaja como el texto que imprimia PHP', '1500', is_array($n) ? $n[0] : $n);
$f = Consultas599::texto(1250.5);
chequear('Un decimal tambien', '1250.5', is_array($f) ? $f[0] : $f);

seccion('Fechas');
chequear('Valida', '2026-02-28', Consultas599::fecha('2026-02-28', 'X'));
chequear('Con espacios', '2026-02-28', Consultas599::fecha(' 2026-02-28 ', 'X'));
chequear('Dia que no existe: el defecto', 'X', Consultas599::fecha('2026-02-30', 'X'));
chequear('Otro formato: el defecto', 'X', Consultas599::fecha('28/02/2026', 'X'));
chequear('Inyeccion: el defecto', 'X', Consultas599::fecha("2026-01-01' OR 1=1 --", 'X'));
chequear('Arreglo: el defecto', 'X', Consultas599::fecha(['2026-01-01'], 'X'));

seccion('Ninguna clase pega valores en el SQL');
/**
 * Las variables metidas en un string "..." (o heredoc) que es SQL. Mira los
 * tokens de PHP, no el texto, para no confundirse con los comentarios. La
 * unica permitida es $in['sql'] de Consultas599::listaIn(), que son solo "?".
 */
function variablesEnSql($src) {
    $malas = [];
    $dentro = false;
    $texto = '';
    $vars = [];

    foreach (token_get_all($src) as $t) {
        $abre = $t === '"' || (is_array($t) && $t[0] === T_START_HEREDOC);
        $cierra = $t === '"' || (is_array($t) && $t[0] === T_END_HEREDOC);

        if (!$dentro && $abre) {
            $dentro = true;
            $texto = '';
            $vars = [];
            continue;
        }

        if ($dentro && $cierra) {
            $dentro = false;

            if (preg_match('/\b(SELECT|INSERT|UPDATE|DELETE|WHERE|EXEC)\b/i', $texto)) {
                foreach ($vars as $v) {
                    if ($v !== '$in') {
                        $malas[] = $v;
                    }
                }
            }
            continue;
        }

        if ($dentro) {
            if (is_array($t)) {
                $texto .= $t[1];

                if ($t[0] === T_VARIABLE) {
                    $vars[] = $t[1];
                }
            } else {
                $texto .= $t;
            }
        }
    }

    return $malas;
}

chequear('La prueba detecta un valor pegado', ['$id'], variablesEnSql('<?php $s = "SELECT * FROM t WHERE id = \'$id\'";'));
chequear('La prueba deja pasar el IN de ?', [], variablesEnSql('<?php $s = "SELECT * FROM t WHERE id IN ({$in[\'sql\']})";'));
foreach (glob(__DIR__ . '/../Class/*.php') as $archivo) {
    chequear(basename($archivo) . ': ninguna variable pegada en el SQL', [], variablesEnSql(file_get_contents($archivo)));
}
foreach (glob(__DIR__ . '/../Controller/*.php') as $archivo) {
    chequear('Controller/' . basename($archivo) . ': ninguna variable pegada en el SQL', [], variablesEnSql(file_get_contents($archivo)));
}

seccion('Cheques recibidos tiene un orden fijo');
$rem = file_get_contents(__DIR__ . '/../Class/Remitos599.php');
$ini = strpos($rem, 'function traerReporteTodosLosCheques');
$metodo = substr($rem, $ini, strpos($rem, 'function ', $ini + 10) - $ini);
chequear('ORDER BY fecha del cheque descendente (y id, para desempatar)', 1,
    preg_match('/ORDER BY B\.fecha_cheque DESC, B\.id DESC/', $metodo));
chequear('La tabla de la pantalla no lo reordena (order: [])', 1,
    preg_match("/#vcTablaCheques'\)\.DataTable\(\{[^}]*order: \[\]/", file_get_contents(__DIR__ . '/../Js/599-cheques.js')));
