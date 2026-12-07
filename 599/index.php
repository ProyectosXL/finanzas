<?php
/**
 * index.php
 * Valores y Cobranzas 599: la entrada unica del modulo.
 *
 * Mismo esquema que informe_economico/: una pagina con topbar, solapas y un
 * contenedor al que cada pestana llega por AJAX (Controller/TabController.php).
 * Las solapas salen de Class/Menu.php filtradas por permiso, y los permisos se
 * vuelven a chequear en cada controller: esto solo decide que se dibuja.
 *
 *   ?tab=<clave>  abre directo en esa pestana (lo usa el item de Direccion,
 *                 ?tab=reporte). Si el usuario no la puede ver, abre la
 *                 primera que si puede.
 */
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/Class/Menu.php';

if (!Auth599::estaAutenticado()) {
    header('Location: /sistemas/login.php');
    exit;
}

$u = Auth599::usuario();
$pestanas = Menu::permitidas();
$tabInicial = Menu::inicial($pestanas, isset($_GET['tab']) ? trim((string) $_GET['tab']) : null);

$urlHub = '/sistemas/hub/index.php';

/** Version de un archivo propio, para que el navegador no use uno viejo */
function v599($ruta) {
    $f = __DIR__ . '/' . $ruta;

    return $ruta . '?v=' . (file_exists($f) ? filemtime($f) : '0');
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Valores y Cobranzas 599 | XL</title>
    <link rel="icon" type="image/jpeg" href="../images/logo.jpg">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500;0,9..40,600;0,9..40,700;1,9..40,400&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    <!-- Bootstrap 5, DataTables y select2: las mismas versiones que cashflow -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2-bootstrap-5-theme@1.3.0/dist/select2-bootstrap-5-theme.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?php echo v599('Css/599.css'); ?>">
</head>
<body>
<div class="vc-wrapper">

    <header class="vc-topbar">
        <a href="<?php echo $urlHub; ?>" class="vc-topbar-home" title="Volver al HUB">
            <i class="bi bi-house-door"></i>
        </a>
        <div class="vc-topbar-divider"></div>
        <div class="vc-topbar-title">
            <div class="vc-topbar-icon"><i class="bi bi-cash-stack"></i></div>
            <div class="vc-topbar-text">
                <h1>Valores y Cobranzas 599</h1>
                <span>Remitos de los talonarios X00599 a X00604 — Administración &amp; Finanzas</span>
            </div>
        </div>
        <div class="vc-topbar-user">
            <?php echo htmlspecialchars($u['nombre'] ?: $u['username']); ?><br>
            <small><?php echo htmlspecialchars($u['rol_nombre']); ?></small>
        </div>
    </header>

    <?php if (!$pestanas): ?>
        <main class="vc-content">
            <div class="vc-estado">
                <div class="vc-estado-icon"><i class="bi bi-lock"></i></div>
                <h3>Acceso no autorizado</h3>
                <p>El usuario <strong>@<?php echo htmlspecialchars($u['username']); ?></strong>
                   (rol <?php echo htmlspecialchars($u['rol_nombre']); ?>) no tiene ninguna pestaña
                   habilitada en Valores y Cobranzas 599. Los accesos se gestionan desde Gestionusuarios.</p>
                <p><a class="btn btn-primary" href="<?php echo $urlHub; ?>"><i class="bi bi-house-door"></i> Volver al HUB</a></p>
            </div>
        </main>
    <?php else: ?>
        <nav class="vc-tabs" id="vcTabs" role="tablist" aria-label="Pestañas de Valores y Cobranzas 599">
            <?php foreach ($pestanas as $p): ?>
                <button class="vc-tab<?php echo $p['tab'] === $tabInicial ? ' active' : ''; ?>" role="tab" type="button"
                        data-tab="<?php echo htmlspecialchars($p['tab']); ?>">
                    <i class="bi <?php echo htmlspecialchars($p['icono']); ?>"></i>
                    <?php echo htmlspecialchars($p['nombre']); ?>
                </button>
            <?php endforeach; ?>
        </nav>
        <main class="vc-content" id="vcContenido"></main>
    <?php endif; ?>

</div>

<?php if ($pestanas): ?>
<script>
    /* Lo que el servidor sabe y el JS necesita. Los permisos se vuelven a
       chequear en cada controller: esto solo decide que se dibuja. */
    window.VC_CONFIG = <?php echo json_encode([
        'tabInicial' => $tabInicial
    ], JSON_UNESCAPED_UNICODE); ?>;
</script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/dataTables.responsive.min.js"></script>
<script src="https://cdn.datatables.net/responsive/2.5.0/js/responsive.bootstrap5.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script src="<?php echo v599('Js/jquery.table2excel.js'); ?>"></script>
<?php foreach (['599-comun', '599-composicion', '599-rendicion', '599-rendiciones', '599-cheques', '599-detalle', '599-reporte', '599-main'] as $js): ?>
    <?php if (file_exists(__DIR__ . '/Js/' . $js . '.js')): ?>
<script src="<?php echo v599('Js/' . $js . '.js'); ?>"></script>
    <?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
</body>
</html>
