<?php
/**
 * composicion.php
 * Composicion de cobro y sus dos pasos, dentro de la misma pestana:
 *
 *   1. Composicion de cobro       lo que era composicionDeRemitos.php
 *   2. Remitos pendientes de cobro lo que era remitosPendientesDeCobro.php
 *   3. Carga de cobranza          lo que era cargaCobranza.php, con sus
 *                                 modales de carga y edicion de cheques
 *
 * Los datos que antes viajaban por la URL de un paso al otro (codCliente,
 * importeAbonar, valorDescontado, montoTotal) son ahora el estado de la
 * pestana (Js/599-composicion.js), y al confirmar el servidor recalcula el
 * importe desde la base. El boton Volver de cada paso vuelve al anterior.
 *
 * Los botones de cargar cheques y de confirmar el cobro salen solo con
 * Cobrar; el de editar cheques, solo con Cobrar y Editar cheques (lo dice
 * Auth599::ACCIONES, el mismo mapa que usa el servidor). Sin ellos
 * la pestana se ve igual pero no graba (y el servidor contesta 403 igual).
 */
$puedeCobrar = Auth599::puedeAccion('Composicion', 'confirmarCobro');
$puedeEditarCheques = Auth599::puedeAccion('Composicion', 'actualizarCheque');
?>

<!-- ============ 1. Composicion de cobro ============ -->
<section id="vcVistaComposicion">
    <div class="vc-barra-tab">
        <h2 class="vc-titulo"><i class="bi bi-cash"></i> Composición de saldo a cobrar</h2>
    </div>

    <div class="vc-stats">
        <div class="vc-stats-grupo">
            <div class="vc-stats-label"><i class="bi bi-clock-history"></i> Pendiente de cobro</div>
            <div class="vc-stats-fila">
                <div class="vc-stat deuda">
                    <div class="vc-stat-icono"><i class="bi bi-cash-stack"></i></div>
                    <div><div class="vc-stat-titulo">Total a cobrar</div><div class="vc-stat-valor" id="vcSumValorDeuda">$0</div></div>
                </div>
            </div>
        </div>
        <div class="vc-stats-divisor"></div>
        <div class="vc-stats-grupo">
            <div class="vc-stats-label"><i class="bi bi-check2-circle"></i> Cobrado sin rendir</div>
            <div class="vc-stats-fila">
                <div class="vc-stat efectivo">
                    <div class="vc-stat-icono"><i class="bi bi-wallet2"></i></div>
                    <div><div class="vc-stat-titulo">Efectivo</div><div class="vc-stat-valor" id="vcTotEfectivo">—</div></div>
                </div>
                <div class="vc-stat">
                    <div class="vc-stat-icono"><i class="bi bi-credit-card"></i></div>
                    <div><div class="vc-stat-titulo">Cheques</div><div class="vc-stat-valor" id="vcTotCheque">—</div></div>
                </div>
                <div class="vc-stat">
                    <div class="vc-stat-icono"><i class="bi bi-bank"></i></div>
                    <div><div class="vc-stat-titulo">Depósito</div><div class="vc-stat-valor" id="vcTotDeposito">—</div></div>
                </div>
                <div class="vc-stat dolares">
                    <div class="vc-stat-icono"><i class="bi bi-currency-dollar"></i></div>
                    <div><div class="vc-stat-titulo">Dólares</div><div class="vc-stat-valor" id="vcTotDolares">—</div></div>
                </div>
            </div>
        </div>
    </div>

    <div class="vc-card" id="vcCompCuerpo"></div>
</section>

<!-- ============ 2. Remitos pendientes de cobro ============ -->
<section id="vcVistaPendientes" hidden>
    <div class="vc-barra-tab">
        <button class="btn btn-outline-secondary btn-sm" type="button" data-ir="composicion"><i class="bi bi-arrow-left"></i> Volver</button>
        <h2 class="vc-titulo"><i class="bi bi-cash"></i> Remitos pendientes de cobro</h2>
        <span class="vc-subtitulo">Cliente: <strong id="vcPendCliente"></strong></span>
    </div>

    <div class="vc-card">
        <div class="vc-campos">
            <div class="vc-campo">
                <label for="vcTotalDeuda">Total deuda</label>
                <input type="text" class="form-control" id="vcTotalDeuda" readonly>
            </div>
            <div class="vc-campo">
                <label for="vcImporteAbonar">Importe a abonar</label>
                <input type="text" class="form-control" id="vcImporteAbonar" readonly>
            </div>
            <div class="vc-campo">
                <label for="vcImporteConDescuento">Importe con Descuento</label>
                <input type="text" class="form-control" id="vcImporteConDescuento" readonly>
            </div>
            <div class="vc-campo">
                <label for="vcDescuento">% Descuento</label>
                <input type="text" class="form-control" id="vcDescuento" placeholder="Ej: 5 o 5,50">
            </div>
            <div class="vc-campo">
                <button class="btn btn-primary" type="button" id="vcBtnConfirmarPendientes"><i class="bi bi-check-square"></i> Confirmar</button>
            </div>
            <div class="vc-campo">
                <button class="btn btn-success" type="button" id="vcBtnExportarPendientes"><i class="bi bi-file-earmark-excel"></i> Exportar</button>
            </div>
        </div>
    </div>

    <div class="vc-card" id="vcPendCuerpo"></div>
</section>

<!-- ============ 3. Carga de cobranza ============ -->
<section id="vcVistaCarga" hidden>
    <div class="vc-barra-tab">
        <button class="btn btn-outline-secondary btn-sm" type="button" data-ir="pendientes"><i class="bi bi-arrow-left"></i> Volver</button>
        <h2 class="vc-titulo"><i class="bi bi-cash-coin"></i> Carga de Cobranza</h2>
        <span class="vc-subtitulo">Cliente: <strong id="vcCargaCliente"></strong></span>
    </div>

    <div class="vc-card">
        <div class="vc-seccion-titulo"><i class="bi bi-currency-dollar"></i> Monto a Cobrar</div>
        <input type="text" class="form-control vc-monto-cobrar" readonly id="vcMontoACobrar" style="max-width: 280px">
    </div>

    <div class="vc-card">
        <div class="vc-seccion-titulo"><i class="bi bi-cash-stack"></i> Pago en Pesos</div>
        <div class="vc-campos">
            <div class="vc-campo">
                <label for="vcCobroEfectivo"><i class="bi bi-wallet2"></i> Cobro Pesos ($)</label>
                <input type="text" class="form-control" id="vcCobroEfectivo" placeholder="Ingrese monto en pesos">
            </div>
            <div class="vc-campo">
                <label for="vcCobroDeposito"><i class="bi bi-bank"></i> Cobro Depósito</label>
                <input type="text" class="form-control" id="vcCobroDeposito" placeholder="Ingrese monto en depósito">
            </div>
            <div class="vc-campo">
                <label for="vcCobroCheque"><i class="bi bi-credit-card"></i> Cobro Cheque</label>
                <div class="input-group">
                    <input type="text" class="form-control" id="vcCobroCheque" readonly>
<?php if ($puedeCobrar): ?>
                    <button class="btn btn-success" type="button" id="vcBotonCheques" title="Agregar cheque"><i class="bi bi-plus-lg"></i></button>
<?php endif; ?>
<?php if ($puedeEditarCheques): ?>
                    <button class="btn btn-primary" type="button" id="vcBotonEditarCheques" title="Editar cheque" hidden><i class="bi bi-pencil"></i></button>
<?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="vc-card">
        <div class="vc-seccion-titulo"><i class="bi bi-currency-exchange"></i> Pago en Dólares</div>
        <div class="vc-campos">
            <div class="vc-campo">
                <label for="vcImporteDolares"><i class="bi bi-currency-exchange"></i> Cobro Dólares (U$S)</label>
                <input type="text" class="form-control" id="vcImporteDolares" placeholder="0,00">
            </div>
            <div class="vc-campo">
                <label for="vcCotizacionDolar"><i class="bi bi-arrow-left-right"></i> Cotización</label>
                <input type="text" class="form-control" id="vcCotizacionDolar" placeholder="Ej: 1250,50">
            </div>
            <div class="vc-campo">
                <label for="vcEquivDolaresEnPesos"><i class="bi bi-calculator"></i> Equivalente en $</label>
                <input type="text" class="form-control" id="vcEquivDolaresEnPesos" readonly placeholder="—">
            </div>
        </div>
    </div>

    <div class="vc-card vc-saldo">
        <i class="bi bi-calculator fs-3"></i>
        <div class="vc-campo flex-grow-1">
            <label for="vcSaldoCobrar">Saldo a Cobrar</label>
            <input type="text" class="form-control" readonly id="vcSaldoCobrar">
        </div>
<?php if ($puedeCobrar): ?>
        <button class="btn btn-primary btn-lg" type="button" id="vcBtnConfirmarCobro"><i class="bi bi-check-circle"></i> Confirmar Cobro</button>
<?php endif; ?>
    </div>
</section>

<!-- ============ Modal: carga de cheques ============ -->
<div class="modal fade vc-modal" id="vcModalCheques" tabindex="-1" aria-labelledby="vcModalChequesTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vcModalChequesTitulo"><i class="bi bi-credit-card"></i> Carga de Cheques</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="vc-modal-etiqueta">Saldo a cobrar</span>
                    <input type="text" class="form-control vc-modal-saldo" readonly id="vcModalSaldo">
                </div>
                <table class="table table-striped table-bordered vc-tabla vc-cheques-tabla">
                    <thead><tr><th>NRO. INTERNO</th><th>BANCO EMISOR</th><th>MONTO</th><th>NRO. CHEQUE</th><th>FECHA COBRO</th><th></th></tr></thead>
                    <tbody id="vcTablaChequesNuevos"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="vcBtnRegistrarCheques"><i class="bi bi-check-lg"></i> Cargar</button>
            </div>
        </div>
    </div>
</div>

<!-- ============ Modal: edicion de cheques ============ -->
<div class="modal fade vc-modal" id="vcModalEditarCheques" tabindex="-1" aria-labelledby="vcModalEditarTitulo" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="vcModalEditarTitulo"><i class="bi bi-pencil-square"></i> Editar Cheques</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="vc-modal-etiqueta">Saldo a cobrar</span>
                    <input type="text" class="form-control vc-modal-saldo" readonly id="vcModalUpdateChequesSaldo">
                </div>
                <table class="table table-striped table-bordered vc-tabla vc-cheques-tabla">
                    <thead><tr><th>NRO. INTERNO</th><th>BANCO EMISOR</th><th>MONTO</th><th>NRO. CHEQUE</th><th>FECHA COBRO</th></tr></thead>
                    <tbody id="vcTablaChequesEditar"></tbody>
                </table>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-primary" id="vcBtnActualizarCheques"><i class="bi bi-check-lg"></i> Actualizar</button>
            </div>
        </div>
    </div>
</div>
