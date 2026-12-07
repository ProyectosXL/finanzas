<?php
/**
 * Menu
 * Las pestanas de Valores y Cobranzas 599, como dato.
 *
 * PARA AGREGAR UNA PESTANA
 * ------------------------
 * Una entrada aca, su archivo en Tabs/, su JS y su clave en
 * sql/599_permisos.sql. index.php dibuja las solapas desde esta lista,
 * TabController solo sirve las que estan aca y cada una pide su propio
 * permiso. tests/test_menu.php falla si falta alguna de las piezas.
 */
require_once __DIR__ . '/Auth599.php';

class Menu {

    private static $pestanas = [
        ['tab' => 'composicion', 'nombre' => 'Composición de cobro',    'icono' => 'bi-cash-coin',      'permiso' => '599.tab.composicion'],
        ['tab' => 'rendicion',   'nombre' => 'Rendición de cobranzas',  'icono' => 'bi-check2-circle',  'permiso' => '599.tab.rendicion'],
        ['tab' => 'rendiciones', 'nombre' => 'Rendiciones realizadas',  'icono' => 'bi-clock-history',  'permiso' => '599.tab.rendiciones'],
        ['tab' => 'cheques',     'nombre' => 'Cheques recibidos',       'icono' => 'bi-bank',           'permiso' => '599.tab.cheques'],
        ['tab' => 'detalle',     'nombre' => 'Detalle de remitos 599',  'icono' => 'bi-card-text',      'permiso' => '599.tab.detalle'],
        ['tab' => 'reporte',     'nombre' => 'Reporte de remitos 599',  'icono' => 'bi-graph-up-arrow', 'permiso' => '599.tab.reporte']
    ];

    /** Todas, sin filtrar: es un hecho del codigo (lo usan las pruebas) */
    public static function todas() {
        return self::$pestanas;
    }

    /** Las que puede ver el usuario de la sesion */
    public static function permitidas() {
        return self::filtrar(function ($clave) {
            return Auth599::puede($clave);
        });
    }

    /**
     * Las que deja ver un juego de permisos dado. Pura: es la misma regla que
     * permitidas(), sin sesion, para las pruebas.
     */
    public static function permitidasPara(array $permisos, $esAdmin) {
        return self::filtrar(function ($clave) use ($permisos, $esAdmin) {
            return Auth599::permite($permisos, $esAdmin, $clave);
        });
    }

    private static function filtrar(callable $puede) {
        return array_values(array_filter(self::$pestanas, function ($p) use ($puede) {
            return $puede($p['permiso']);
        }));
    }

    /** La definicion de una pestana, o null si no existe */
    public static function buscar($tab) {
        foreach (self::$pestanas as $p) {
            if ($p['tab'] === $tab) {
                return $p;
            }
        }

        return null;
    }

    /**
     * La pestana con la que abre la pagina: la pedida en ?tab= si el usuario
     * la puede ver, y si no la primera que puede ver. null si no ve ninguna.
     *
     * @param array $permitidas El resultado de permitidas()
     * @param string|null $pedida
     * @return string|null
     */
    public static function inicial(array $permitidas, $pedida) {
        foreach ($permitidas as $p) {
            if ($p['tab'] === $pedida) {
                return $p['tab'];
            }
        }

        return $permitidas ? $permitidas[0]['tab'] : null;
    }
}
