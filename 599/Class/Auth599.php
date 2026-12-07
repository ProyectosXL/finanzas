<?php
/**
 * Auth599
 * Autenticacion y permisos de Valores y Cobranzas 599 contra el padron de
 * Gestionusuarios. Es una copia adaptada de
 * informe_economico/Class/AuthInformeEconomico.php, que a su vez copia el
 * mecanismo de cashflow/Class/AuthCashflow.php.
 *
 * POR QUE ES UNA COPIA Y NO SE COMPARTE
 * -------------------------------------
 * La de IE tiene el codigo del modulo como constante y el estado estatico de
 * una sola instancia: cargarla desde aca traeria los permisos del Informe
 * Economico y no los de este modulo. Sacar la parte comun a un
 * class/AuthPadron.php es el mismo pendiente que anota el README de IE.
 *
 * Lo que cambia respecto de la de IE:
 *   - el modulo es VALORES_COBRANZAS_599 (MODULO_CODIGO, el unico lugar donde
 *     se nombra);
 *   - las claves de accion (COBRAR, EDITAR_CHEQUES, RENDIR) y la de HUB.
 *
 * FALLA CERRADA: sin el padron, sin sesion o ante cualquier error de base no
 * hay usuario, y puede() devuelve false para todo. Nadie entra de mas.
 *
 * EL USUARIO QUE SE GRABA (user_cobro, user_rinde) sale SIEMPRE de aca, del
 * padron, y nunca del request: hasta esta version llegaba por ?userName= y era
 * el que viniera en la URL.
 */
define('AUTH_599_PADRON', __DIR__ . '/../../../Gestionusuarios/config/Database.php');

if (file_exists(AUTH_599_PADRON)) {
    require_once AUTH_599_PADRON;
}

/** Nadie logueado (o no esta en el padron): el controller contesta 401 */
class Auth599SinUsuario extends Exception {}

/** Logueado pero sin el permiso, o accion no declarada: 403 */
class Auth599SinPermiso extends Exception {}

class Auth599 {

    /** El codigo del modulo en FP_MODULOS. El unico lugar donde se nombra. */
    const MODULO_CODIGO = 'VALORES_COBRANZAS_599';

    /** La tarjeta en el HUB. La pide el HUB, no este modulo. */
    const HUB = 'hub.app.valores_cobranzas_599';

    /** Confirmar cobros y cargar cheques nuevos (exige ver Composicion) */
    const COBRAR = '599.cobrar';

    /** Corregir un cheque ya cargado (exige ver Composicion y COBRAR) */
    const EDITAR_CHEQUES = '599.editar_cheques';

    /** Rendir cobranzas (exige ver Rendicion) */
    const RENDIR = '599.rendir';

    /**
     * EL MAPA DE ACCIONES: que pide cada accion de cada controller.
     *
     * Controller (sin "Controller") => accion => claves, y hay que tener
     * TODAS. Las lecturas tambien estan: piden ver su pestana. Las acciones
     * que graban piden ademas su permiso de accion, y como ese permiso no
     * sirve sin ver la pestana, la piden junto.
     *
     * Cada controller llama a autorizar() UNA vez, antes del switch, con la
     * accion pedida. Una accion que no esta aca se rechaza (403), asi que un
     * case nuevo que nadie declaro no anda, y tests/test_auth.php lo marca.
     */
    const ACCIONES = [
        'Composicion' => [
            'listar' => ['599.tab.composicion'],
            'pendientes' => ['599.tab.composicion'],
            'bancos' => ['599.tab.composicion'],
            'proximoNroInterno' => ['599.tab.composicion'],
            'detalleCheque' => ['599.tab.composicion'],
            'registrarCheque' => ['599.tab.composicion', self::COBRAR],
            'actualizarCheque' => ['599.tab.composicion', self::COBRAR, self::EDITAR_CHEQUES],
            'confirmarCobro' => ['599.tab.composicion', self::COBRAR],
        ],
        'Rendicion' => [
            'listar' => ['599.tab.rendicion'],
            'rendir' => ['599.tab.rendicion', self::RENDIR],
        ],
        'Rendiciones' => [
            'listar' => ['599.tab.rendiciones'],
        ],
        'Cheques' => [
            'listar' => ['599.tab.cheques'],
        ],
        'Detalle' => [
            'listar' => ['599.tab.detalle'],
        ],
        'Reporte' => [
            'datos' => ['599.tab.reporte'],
        ],
    ];

    private static $inicializado = false;
    private static $usuario = null;
    private static $permisos = [];
    private static $esAdmin = false;

    public static function init() {
        if (self::$inicializado) {
            return;
        }

        self::$inicializado = true;

        if (!class_exists('\GestionUsuarios\Config\Database')) {
            return;
        }

        // Por linea de comandos (las pruebas) no hay sesion y el estado
        // correcto es justamente ese: sin usuario, denegando todo.
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $username = $_SESSION['username'] ?? $_SESSION['usuario'] ?? $_SESSION['nodo_usuario_activo']
            ?? ($_SESSION['fp_auth_user']['username'] ?? null);

        if (!$username) {
            return;
        }

        try {
            $db = \GestionUsuarios\Config\Database::getInstance()->connectApps();

            if (!$db) {
                return;
            }

            $sql = "SELECT u.id, u.username, u.nombre_completo, u.rol_id, u.sector_id,
                           s.codigo AS sector_codigo, s.nombre AS sector_nombre,
                           r.nombre AS rol_nombre, r.codigo AS rol_codigo, r.es_admin
                    FROM FP_SOF_USUARIOS u
                    LEFT JOIN FP_SECTORES s ON s.id = u.sector_id
                    LEFT JOIN FP_ROLES_PERMISOS_MAP r ON r.id = u.rol_id
                    WHERE UPPER(TRIM(u.username)) = UPPER(TRIM(?)) AND u.activo = 1";

            $stmt = sqlsrv_query($db, $sql, [trim($username)]);

            if (!$stmt || !($user = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC))) {
                return;
            }

            // La MISMA regla de administrador que AuthInformeEconomico,
            // AuthCashflow y AuthCentral: sector Proyectos + es_admin /
            // CONTROLTOTAL. Se copia tal cual para que las cuatro digan lo
            // mismo.
            $esSectorProyectos = ((int) ($user['sector_id'] ?? 0) === 7)
                || (strtoupper(trim($user['sector_codigo'] ?? '')) === 'PROYECTOS')
                || (stripos($user['sector_nombre'] ?? '', 'Proyectos') !== false);

            self::$esAdmin = $esSectorProyectos && (
                !empty($user['es_admin'])
                || (int) ($user['rol_id'] ?? 0) === 1
                || strtoupper(trim($user['rol_codigo'] ?? '')) === 'CONTROLTOTAL'
                || strtoupper(trim($user['username'] ?? '')) === 'FRANCOPERTUS'
            );

            self::$usuario = [
                'id' => $user['id'],
                'username' => $user['username'],
                'nombre' => $user['nombre_completo'],
                'rol_id' => $user['rol_id'],
                'rol_nombre' => $user['rol_nombre'] ?? 'Sin Rol Asignado',
                'sector_nombre' => $user['sector_nombre'] ?? 'Sin Sector',
                'es_admin' => self::$esAdmin
            ];

            if (!empty($user['rol_id'])) {
                $sqlP = "SELECT p.clave
                         FROM FP_ROL_PERMISO rp
                         JOIN FP_PERMISOS p ON p.id = rp.permiso_id
                         JOIN FP_MODULOS m ON m.id = p.modulo_id
                         WHERE rp.rol_id = ? AND m.codigo = ?";
                $stmtP = sqlsrv_query($db, $sqlP, [$user['rol_id'], self::MODULO_CODIGO]);

                if ($stmtP) {
                    while ($p = sqlsrv_fetch_array($stmtP, SQLSRV_FETCH_ASSOC)) {
                        self::$permisos[trim($p['clave'])] = true;
                    }
                }
            }
        } catch (\Throwable $t) {
            // Falla cerrada: se queda con lo que haya, que en el peor caso es
            // un usuario sin permisos.
        }
    }

    public static function usuario() {
        self::init();

        return self::$usuario;
    }

    /** El nombre que se graba en user_cobro / user_rinde */
    public static function username() {
        $u = self::usuario();

        return $u ? (string) $u['username'] : null;
    }

    public static function esAdmin() {
        self::init();

        return self::$esAdmin;
    }

    public static function estaAutenticado() {
        return self::usuario() !== null;
    }

    /** @param string $clave '599.tab.composicion', '599.cobrar', ... */
    public static function puede($clave) {
        self::init();

        if (!self::$usuario) {
            return false;
        }

        return self::permite(self::$permisos, self::$esAdmin, $clave);
    }

    /**
     * La regla, pura: recibe el juego de permisos como argumento para poder
     * probarla sin base ni sesion.
     *
     * @param array $permisos clave => true
     * @param bool $esAdmin
     * @param string $clave
     * @return bool
     */
    public static function permite(array $permisos, $esAdmin, $clave) {
        if ($esAdmin) {
            return true;
        }

        return isset($permisos[trim((string) $clave)]);
    }

    /**
     * Las claves que pide una accion, o null si no esta declarada.
     *
     * @return string[]|null
     */
    public static function requisitos($controlador, $accion) {
        if (!isset(self::ACCIONES[$controlador][$accion])) {
            return null;
        }

        return self::ACCIONES[$controlador][$accion];
    }

    /**
     * La regla del mapa, pura: si este juego de permisos alcanza para la
     * accion. Una accion no declarada no la puede nadie, ni el admin.
     */
    public static function permiteAccion(array $permisos, $esAdmin, $controlador, $accion) {
        $claves = self::requisitos($controlador, $accion);

        if ($claves === null) {
            return false;
        }

        foreach ($claves as $clave) {
            if (!self::permite($permisos, $esAdmin, $clave)) {
                return false;
            }
        }

        return true;
    }

    /** Si el usuario de la sesion puede la accion (para dibujar los botones) */
    public static function puedeAccion($controlador, $accion) {
        self::init();

        if (!self::$usuario) {
            return false;
        }

        return self::permiteAccion(self::$permisos, self::$esAdmin, $controlador, $accion);
    }

    /**
     * Exige lo que el mapa pide para la accion y devuelve el username del
     * padron, que es el que se graba: el usuario NUNCA sale del request.
     *
     * @return string
     * @throws Auth599SinUsuario sin sesion o fuera del padron
     * @throws Auth599SinPermiso sin el permiso, o accion no declarada
     */
    public static function exigirAccion($controlador, $accion) {
        if (self::requisitos($controlador, $accion) === null) {
            throw new Auth599SinPermiso('Acción no válida.');
        }

        $username = self::username();

        if ($username === null || $username === '') {
            throw new Auth599SinUsuario('La sesión expiró. Volvé a ingresar.');
        }

        if (!self::puedeAccion($controlador, $accion)) {
            throw new Auth599SinPermiso('Tu usuario no tiene permiso para esta acción.');
        }

        return $username;
    }
}
