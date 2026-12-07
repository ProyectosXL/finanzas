<?php
/**
 * rendicion.php
 * Rendicion de cobranzas: lo que era valoresRendir.php. Los cobros sin
 * rendir; al tildarlos se suman efectivo, cheques y dolares, y Rendir los
 * marca como rendidos. La tabla la llena Js/599-rendicion.js.
 *
 * El boton Rendir sale solo con el permiso Rendir (sin el, el servidor
 * contesta 403 igual).
 */
?>
<div class="vc-barra-tab">
    <h2 class="vc-titulo">Valores a rendir</h2>
    <div class="vc-acciones">
<?php if (Auth599::puedeAccion('Rendicion', 'rendir')): ?>
        <button class="btn btn-success" type="button" id="vcBtnRendir">
            <i class="bi bi-check2-circle"></i> Rendir
        </button>
<?php endif; ?>
    </div>
</div>

<div class="vc-stats">
    <div class="vc-stat efectivo">
        <div class="vc-stat-icono"><i class="bi bi-wallet2"></i></div>
        <div><div class="vc-stat-titulo">Total Efectivo</div><div class="vc-stat-valor" id="vcTotalEfectivo">$0</div></div>
    </div>
    <div class="vc-stat">
        <div class="vc-stat-icono"><i class="bi bi-credit-card"></i></div>
        <div><div class="vc-stat-titulo">Total Cheques</div><div class="vc-stat-valor" id="vcTotalCheque">$0</div></div>
    </div>
    <div class="vc-stat dolares">
        <div class="vc-stat-icono"><i class="bi bi-currency-dollar"></i></div>
        <div><div class="vc-stat-titulo">Total Dólares</div><div class="vc-stat-valor" id="vcTotalDolares">U$S 0</div></div>
    </div>
</div>

<div class="vc-card" id="vcRendCuerpo"></div>
