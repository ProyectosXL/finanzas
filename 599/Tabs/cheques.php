<?php
/**
 * cheques.php
 * Cheques recibidos: lo que era reporteDeCheques.php. Mismos filtros (rango
 * de fechas de cobro y estado), mismas columnas y el mismo Exportar. La
 * tabla la llena Js/599-cheques.js.
 */
?>
<div class="vc-barra-tab">
    <h2 class="vc-titulo">Reporte de Cheques Recibidos</h2>
</div>

<form class="vc-card" id="vcFiltrosCheques" autocomplete="off">
    <div class="vc-filtros">
        <div class="vc-filtro">
            <label for="vcChDesde">Rango de fechas</label>
            <div class="d-flex align-items-center gap-2">
                <input type="date" class="form-control" id="vcChDesde" name="desde">
                <span>→</span>
                <input type="date" class="form-control" id="vcChHasta" name="hasta">
            </div>
        </div>
        <div class="vc-filtro">
            <label for="vcChEstado">Estado</label>
            <select class="form-select" id="vcChEstado" name="selectEstado">
                <option value="%">Todos</option>
                <option value="0">A Rendir</option>
                <option value="1">Rendido</option>
            </select>
        </div>
        <div class="vc-acciones">
            <button type="submit" class="btn btn-primary"><i class="bi bi-funnel-fill"></i> Filtrar</button>
            <button type="button" class="btn btn-success" id="vcChExportar"><i class="bi bi-file-earmark-excel"></i> Exportar</button>
        </div>
    </div>
</form>

<div class="vc-card" id="vcChCuerpo"></div>
