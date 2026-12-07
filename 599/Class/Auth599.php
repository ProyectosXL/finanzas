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
}
