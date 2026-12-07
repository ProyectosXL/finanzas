<?php
/**
 * detalle.php
 * Detalle de remitos 599: lo que era consultaDeRemitos.php. Mismos filtros
 * (desde, hasta, estado y talonario), mismas columnas y el mismo Exportar.
 * Los filtros ahora quedan marcados despues de filtrar. La tabla la llena
 * Js/599-detalle.js.
 */
?>
<div class="vc-barra-tab">
    <h2 class="vc-titulo">Consulta Detalle de Remitos</h2>
</div>

<form class="vc-card" id="vcFiltrosDetalle" autocomplete="off">
    <div class="vc-filtros">
        <div class="vc-filtro">
            <label for="vcDeDesde"><i class="bi bi-calendar-range"></i> Desde</label>
            <input type="date" class="form-control" id="vcDeDesde" name="desde">
        </div>
        <div class="vc-filtro">
            <label for="vcDeHasta"><i class="bi bi-calendar-check"></i> Hasta</label>
            <input type="date" class="form-control" id="vcDeHasta" name="hasta">
        </div>
        <div class="vc-filtro">
            <label for="vcDeEstado"><i class="bi bi-flag"></i> Estado</label>
            <select class="form-select" id="vcDeEstado" name="selectEstado">
                <option value="DEBE">Debe</option>
                <option value="COBRADO">Cobrado</option>
                <option value="RENDIDO">Rendido</option>
                <option value="ANULADO">Anulado</option>
                <option value="%">Todos</option>
            </select>
        </div>
        <div class="vc-filtro">
            <label for="vcDeTalonario"><i class="bi bi-book"></i> Talonario</label>
            <select class="form-select" id="vcDeTalonario" name="selectTalonario">
                <option value="X">Todos</option>
                <option value="X00599">599</option>
                <option value="X00600">600</option>
                <option value="X00601">601</option>
                <option value="X00602">602</option>
                <option value="X00603">603</option>
                <option value="X00604">604</option>
            </select>
        </div>
        <div class="vc-acciones">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel-fill"></i> Filtrar</button>
            <button type="button" class="btn btn-success" id="vcDeExportar"><i class="bi bi-file-earmark-excel"></i> Exportar</button>
        </div>
    </div>
</form>

<div class="vc-card" id="vcDeCuerpo"></div>
