<?php
/**
 * reporte.php
 * Reporte de remitos 599: lo que era reporteRemitos.php. Mismos filtros de
 * periodo (se aplican en la pantalla), los mismos cuatro KPIs, la misma
 * tabla y el mismo Exportar. Lo llena Js/599-reporte.js.
 */
$mesesReporte = ['Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto',
    'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

function vcOpcionesMes($meses, $elegido) {
    foreach ($meses as $i => $m) {
        echo '<option value="' . ($i + 1) . '"' . ($i + 1 === $elegido ? ' selected' : '') . '>' . $m . '</option>';
    }
}
?>
<div class="vc-barra-tab">
    <h2 class="vc-titulo">Reporte de Remitos</h2>
</div>

<div class="vc-card">
    <div class="row g-3">
        <div class="col-md-3">
            <label class="form-label">Desde</label>
            <div class="input-group">
                <select class="form-select" id="vcRepMesDesde"><?php vcOpcionesMes($mesesReporte, 1); ?></select>
                <input type="number" class="form-control" id="vcRepAnioDesde" placeholder="Año" min="2020" max="2030" value="<?php echo date('Y') - 1; ?>">
            </div>
        </div>
        <div class="col-md-3">
            <label class="form-label">Hasta</label>
            <div class="input-group">
                <select class="form-select" id="vcRepMesHasta"><?php vcOpcionesMes($mesesReporte, 12); ?></select>
                <input type="number" class="form-control" id="vcRepAnioHasta" placeholder="Año" min="2020" max="2030" value="<?php echo date('Y'); ?>">
            </div>
        </div>
        <div class="col-md-6 d-flex align-items-end gap-2">
            <button class="btn btn-dark" id="vcRepAplicar" type="button"><i class="bi bi-funnel-fill"></i> Aplicar Filtros</button>
            <button class="btn btn-outline-dark" id="vcRepLimpiar" type="button"><i class="bi bi-x-circle"></i> Limpiar</button>
            <button class="btn btn-outline-dark" id="vcRepExportar" type="button"><i class="bi bi-file-earmark-excel"></i> Exportar</button>
        </div>
    </div>
</div>

<div class="vc-stats">
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-currency-dollar"></i></div>
        <div>
            <div class="vc-stat-titulo">Venta Total $ <i class="bi bi-info-circle" data-bs-toggle="tooltip" title="Suma total de ventas en pesos"></i></div>
            <div class="vc-stat-valor" id="vcKpiVentaTotal">$0</div>
        </div>
    </div>
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-receipt"></i></div>
        <div>
            <div class="vc-stat-titulo">Remitos Total $ <i class="bi bi-info-circle" data-bs-toggle="tooltip" title="Suma total de remitos en pesos"></i></div>
            <div class="vc-stat-valor" id="vcKpiRemitosTotal">$0</div>
        </div>
    </div>
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-percent"></i></div>
        <div>
            <div class="vc-stat-titulo">% Total Remitido <i class="bi bi-info-circle" data-bs-toggle="tooltip" title="Porcentaje de remitos sobre ventas totales"></i></div>
            <div class="vc-stat-valor" id="vcKpiPorcentajeTotal">0%</div>
        </div>
    </div>
    <div class="vc-stat dolares">
        <div class="vc-stat-icono"><i class="bi bi-cash-stack"></i></div>
        <div>
            <div class="vc-stat-titulo">Venta Total remitos U$S <i class="bi bi-info-circle" data-bs-toggle="tooltip" title="Suma total de ventas en dólares"></i></div>
            <div class="vc-stat-valor" id="vcKpiVentaUSD">U$S 0</div>
        </div>
    </div>
</div>

<div class="vc-card">
    <div class="table-responsive">
        <table class="table table-hover vc-tabla" id="vcTablaReporte">
            <thead>
                <tr><th>Año</th><th>Mes</th><th>Imp. Venta $</th><th>Imp. Remitos $</th><th>% Remitos</th><th>Venta Remitos U$S</th></tr>
            </thead>
            <tbody id="vcTbodyReporte"><tr><td colspan="6"><?php /* lo llena el JS */ ?><div class="vc-cargando"><div class="vc-spinner"></div></div></td></tr></tbody>
        </table>
    </div>
</div>
