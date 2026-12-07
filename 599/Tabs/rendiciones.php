<?php
/**
 * rendiciones.php
 * Rendiciones realizadas: las rendiciones por fecha y usuario, con sus
 * totales; al hacer clic en una se ven sus cobros. Solo lectura. La tabla la
 * llena Js/599-rendiciones.js.
 */
?>
<div class="vc-barra-tab">
    <h2 class="vc-titulo">Rendiciones realizadas</h2>
</div>

<form class="vc-card" id="vcFiltrosRendiciones" autocomplete="off">
    <div class="vc-filtros">
        <div class="vc-filtro">
            <label for="vcRnDesde">Rango de fechas</label>
            <div class="d-flex align-items-center gap-2">
                <input type="date" class="form-control" id="vcRnDesde" name="desde">
                <span>→</span>
                <input type="date" class="form-control" id="vcRnHasta" name="hasta">
            </div>
        </div>
        <div class="vc-filtro">
            <label for="vcRnUsuario">Usuario que rindió</label>
            <select class="form-select" id="vcRnUsuario" name="usuario">
                <option value="">Todos</option>
            </select>
        </div>
        <div class="vc-acciones">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel-fill"></i> Filtrar</button>
            <button type="button" class="btn btn-success" id="vcRnExportar"><i class="bi bi-file-earmark-excel"></i> Exportar</button>
        </div>
    </div>
</form>

<div class="vc-stats" id="vcRnStats">
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-clock-history"></i></div>
        <div><div class="vc-stat-titulo">Rendiciones</div><div class="vc-stat-valor" id="vcRnCantidad">—</div></div>
    </div>
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-receipt"></i></div>
        <div><div class="vc-stat-titulo">Cobros rendidos</div><div class="vc-stat-valor" id="vcRnCobros">—</div></div>
    </div>
    <div class="vc-stat efectivo">
        <div class="vc-stat-icono"><i class="bi bi-cash-stack"></i></div>
        <div><div class="vc-stat-titulo">Total rendido</div><div class="vc-stat-valor" id="vcRnTotal">—</div></div>
    </div>
</div>

<div class="vc-card" id="vcRnCuerpo"></div>
