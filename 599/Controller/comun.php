<?php
/**
 * comun.php
 * Lo que comparten los controllers JSON del modulo: sesion, respuesta y la
 * guarda de permisos.
 *
 * Todas las respuestas son {success: bool, ...}; los errores llevan message.
 * Los permisos se chequean ACA, en el servidor, y no solo escondiendo
 * botones: sin el permiso el boton no se dibuja, pero si alguien arma el
 * pedido a mano el controller responde 403 igual.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');
ini_set('display_errors', '0');

require_once __DIR__ . '/../Class/Auth599.php';
require_once __DIR__ . '/../Class/Menu.php';

function vcResponder(array $data, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
    exit;
}

function vcOk(array $data = []) {
    vcResponder(['success' => true] + $data);
}

function vcError($mensaje, $codigo = 400, array $extra = []) {
    vcResponder(['success' => false, 'message' => $mensaje] + $extra, $codigo);
}

/** Corta con 401/403 si no hay sesion o no puede ver la pestana */
function vcExigirPestana($tab) {
    if (!Auth599::estaAutenticado()) {
        vcError('La sesión expiró. Volvé a ingresar.', 401);
    }

    $def = Menu::buscar($tab);

    if ($def === null || !Auth599::puede($def['permiso'])) {
        vcError('Tu usuario no tiene permiso para ver esta pestaña.', 403);
    }
}

function vcPost($k, $def = '') {
    return isset($_POST[$k]) ? $_POST[$k] : $def;
}

/** Una lista que llega por POST como arreglo (a[]=...) o vacia */
function vcPostLista($k) {
    $v = isset($_POST[$k]) ? $_POST[$k] : [];

    return is_array($v) ? array_values($v) : [];
}
