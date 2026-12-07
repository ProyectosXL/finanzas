/**
 * 599-composicion.js
 * Composición de cobro y sus dos pasos dentro de la misma pestaña:
 *
 *   1. Composición de cobro        composicionDeRemitos.js
 *   2. Remitos pendientes de cobro remitosPendientesDeCobro.js
 *   3. Carga de cobranza           cargaCobranza.js (con los modales de cheques)
 *
 * Las cuentas, los formatos y los mensajes son los de esos tres archivos. Lo
 * que cambia:
 *
 *   - Lo que antes viajaba por la URL (codCliente, importeAbonar,
 *     valorDescontado) y por sessionStorage / localStorage (los remitos y los
 *     ids de los cheques) es ahora `estado`, que vive mientras dura el cobro.
 *   - Los ids de los cheques son los que devuelve el alta, no un MAX(ID) + 1
 *     adivinado; y si no se cargan cheques, no se asocia ninguno (antes
 *     quedaban los del cobro anterior en localStorage).
 *   - Al confirmar, el servidor recalcula el importe desde la base y lo
 *     valida; si no cierra, contesta con el motivo y la pantalla lo muestra.
 *   - El usuario que cobra lo pone el servidor desde la sesión.
 */
'use strict';

(function () {

    var URL = 'Controller/ComposicionController.php';
    var c = null;

    var estado = {};

    function nuevoEstado() {
        estado = {
            codCliente: null,
            cliente: '',
            remitos: [],
            importeAbonar: null,
            valorDescontado: 0,
            descuento: '0',
            cheques: []
        };
    }

    function $id(id) {
        return c.querySelector('#' + id);
    }

    /** Muestra u oculta un botón de acción, si el permiso lo dejó en la página */
    function mostrarBoton(id, visible) {
        var b = $id(id);
        if (b) b.hidden = !visible;
    }

    function alClic(id, fn) {
        var b = $id(id);
        if (b) b.addEventListener('click', fn);
    }

    /** parseNumber de cargaCobranza.js: parseInt y punto de miles */
    function parseNumber(n) {
        return VC.deDe(parseInt(n));
    }

    /* ================================================================
       Vistas y migas
       ================================================================ */

    function mostrar(vista) {
        ['Composicion', 'Pendientes', 'Carga'].forEach(function (v) {
            $id('vcVista' + v).hidden = (v !== vista);
        });

        var m = $id('vcMigas');
        var comp = '<a data-ir="composicion"><i class="bi bi-cash"></i> Composición de cobro</a>';
        var pend = 'Remitos pendientes: ' + VC.esc(estado.cliente);

        // En el primer paso no hay migas: el título ya dice dónde se está
        m.hidden = (vista === 'Composicion');

        if (vista === 'Composicion') {
            m.innerHTML = '';
        } else if (vista === 'Pendientes') {
            m.innerHTML = comp + ' <i class="bi bi-chevron-right"></i> <span class="actual">' + pend + '</span>';
        } else {
            m.innerHTML = comp + ' <i class="bi bi-chevron-right"></i> <a data-ir="pendientes">' + pend + '</a>'
                + ' <i class="bi bi-chevron-right"></i> <span class="actual">Carga de cobranza</span>';
        }
    }

    /* ================================================================
       1. Composición de cobro
       ================================================================ */

    async function cargarComposicion() {
        nuevoEstado();
        mostrar('Composicion');

        var cuerpo = $id('vcCompCuerpo');
        VC.destruirTablas(cuerpo);
        cuerpo.innerHTML = VC.cargando;

        var r = await VC.post(URL, { action: 'listar' });

        if (!r.success) {
            VC.errorEn(cuerpo, r);
            return;
        }

        $id('vcTotEfectivo').textContent = r.totales.efectivo;
        $id('vcTotCheque').textContent = r.totales.cheque;
        $id('vcTotDeposito').textContent = r.totales.deposito;
        $id('vcTotDolares').textContent = r.totales.dolares;

        var valorTotalDeudas = 0;

        var filas = r.clientes.map(function (b) {
            // parseNumber de composicionDeRemitos.js
            var rawValue = parseInt(b.totalDeuda);
            var deuda, claseFila = '';

            if (rawValue === 0) {
                claseFila = ' class="fila-saldada"';
                deuda = '—';
            } else {
                deuda = '$ ' + VC.deDe(rawValue);
            }

            if (!isNaN(rawValue)) valorTotalDeudas += rawValue;

            var cobrado = parseInt(b.totalCobrado);
            var celdaCobrado = (isNaN(cobrado) || cobrado === 0)
                ? '<td class="col-cobrado vacio">—</td>'
                : '<td class="col-cobrado">$ ' + VC.deDe(cobrado) + '</td>';

            var ver = parseFloat(b.totalDeuda) > 0
                ? '<button class="btn btn-sm btn-outline-primary" type="button" data-ver="' + VC.esc(b.codCliente) + '"><i class="bi bi-pencil-square"></i> Ver</button>'
                : '';

            return '<tr' + claseFila + '>'
                + '<td>' + VC.esc(b.nombreCliente) + '</td>'
                + '<td class="col-deuda">' + deuda + '</td>'
                + celdaCobrado
                + '<td class="noExl centro">' + ver + '</td>'
                + '</tr>';
        }).join('');

        $id('vcSumValorDeuda').textContent = '$ ' + VC.esAR(valorTotalDeudas);

        cuerpo.innerHTML = '<table class="table table-striped table-bordered vc-tabla" id="vcTablaComposicion" data-page-length="100">'
            + '<thead><tr><th>CLIENTE</th><th><i class="bi bi-exclamation-circle me-1"></i> A COBRAR</th>'
            + '<th><i class="bi bi-check-circle me-1"></i> COBRADO</th><th class="noExl"></th></tr></thead>'
            + '<tbody>' + filas + '</tbody></table>';

        // Sin scrollY: un solo scroll, el de la página; el encabezado queda
        // fijo con CSS (.vc-content .vc-tabla thead th)
        $('#vcTablaComposicion').DataTable({
            paging: false,
            language: { search: '', info: 'Mostrando _TOTAL_ clientes' },
            initComplete: function () {
                // El botón Exportar junto al buscador, como antes
                var btn = $('<button class="btn btn-success btn-sm" type="button"><i class="bi bi-file-earmark-excel"></i> Exportar</button>');
                btn.on('click', function () {
                    VC.exportar('#vcTablaComposicion', { name: 'Worksheet Name', filename: 'Remitos.xls' });
                });
                $(cuerpo).find('.dataTables_filter').prepend(btn);
                this.api().columns.adjust();
            }
        });
    }

    /* ================================================================
       2. Remitos pendientes de cobro
       ================================================================ */

    async function abrirPendientes(codCliente) {
        mostrar('Pendientes');

        var cuerpo = $id('vcPendCuerpo');
        VC.destruirTablas(cuerpo);
        cuerpo.innerHTML = VC.cargando;

        ['vcTotalDeuda', 'vcImporteAbonar', 'vcImporteConDescuento', 'vcDescuento'].forEach(function (id) {
            $id(id).value = '';
            $id(id).removeAttribute('attr-realvalue');
        });

        var r = await VC.post(URL, { action: 'pendientes', codCliente: codCliente });

        if (!r.success) {
            VC.errorEn(cuerpo, r);
            return;
        }

        estado.codCliente = r.codCliente;
        estado.cliente = r.cliente;
        $id('vcPendCliente').textContent = r.cliente;
        mostrar('Pendientes');

        var total = 0;

        var filas = r.remitos.map(function (x) {
            var valor = parseInt(x.importe);
            if (!isNaN(valor)) total += valor;

            return '<tr>'
                + '<td class="centro">' + VC.esc(x.fecha) + '</td>'
                + '<td class="centro">' + VC.esc(x.cliente) + '</td>'
                + '<td class="centro vc-remito">' + VC.esc(x.remito) + '</td>'
                + '<td class="centro vc-monto" attr-realvalue="' + VC.esc(x.importe) + '">$ ' + VC.deDe(valor) + '</td>'
                + '<td class="centro"><input type="checkbox" class="form-check-input vc-check-remito"></td>'
                + '</tr>';
        }).join('');

        $id('vcTotalDeuda').value = '$ ' + VC.esAR(total);

        cuerpo.innerHTML = '<table class="table table-striped table-bordered vc-tabla" id="vcTablaPendientes" data-page-length="100">'
            + '<thead><tr><th>FECHA</th><th>CLIENTE</th><th>REMITO</th><th>MONTO</th>'
            + '<th class="centro"><div class="d-flex flex-column align-items-center gap-1"><span style="font-size:10px">SELECCIONAR</span>'
            + '<input type="checkbox" class="form-check-input" id="vcCheckTodos"></div></th></tr></thead>'
            + '<tbody>' + filas + '</tbody></table>';

        var tabla = $id('vcTablaPendientes');

        tabla.addEventListener('change', function (e) {
            if (e.target.id === 'vcCheckTodos') {
                toggleTodos(e.target);
            } else if (e.target.classList.contains('vc-check-remito')) {
                checkMonto();
            }
        });

        $(tabla).DataTable({ responsive: true });

        // Al cambiar la búsqueda cambia qué filas cuentan: se recalcula
        $(tabla).on('search.dt', checkMonto);
    }

    /**
     * Los checkbox de los remitos que cuentan: los de TODAS las páginas que
     * pasan el filtro de búsqueda (antes solo los de la página visible).
     * Es lo mismo que suma el total y lo que se manda al confirmar.
     */
    function checksRemitos() {
        return VC.filasTabla($id('vcTablaPendientes')).map(function (tr) {
            return tr.querySelector('input.vc-check-remito');
        }).filter(Boolean);
    }

    /** checkMonto de remitosPendientesDeCobro.js: suma lo tildado (todas las páginas, con el filtro) */
    function checkMonto() {
        var todos = checksRemitos();
        var totalMontosCheck = 0;
        var checkedCount = 0;

        todos.forEach(function (e) {
            if (e.checked) {
                checkedCount++;
                totalMontosCheck = totalMontosCheck + parseInt(e.closest('tr').querySelector('.vc-monto').getAttribute('attr-realvalue'));
            }
        });

        var checkTodos = $id('vcCheckTodos');
        if (checkTodos) checkTodos.checked = checkedCount === todos.length && todos.length > 0;

        $id('vcImporteAbonar').setAttribute('attr-realvalue', totalMontosCheck);
        $id('vcImporteAbonar').value = '$' + VC.deDe(totalMontosCheck);
        calcularDescuento();
    }

    function toggleTodos(master) {
        checksRemitos().forEach(function (cb) {
            cb.checked = master.checked;
        });
        checkMonto();
    }

    /** calcularDescuento de remitosPendientesDeCobro.js */
    function calcularDescuento() {
        var descuento = $id('vcDescuento').value.replace('%', '').replace(',', '.');
        var importe = $id('vcImporteAbonar').value.replace(/[$.]/g, '');
        var con = $id('vcImporteConDescuento');

        if (descuento != '' && descuento != 0) {
            var porcentaje = (parseFloat(importe) * parseFloat(descuento)) / 100;
            var importeAbonar = Math.round(parseFloat(importe) - porcentaje);
            con.setAttribute('attr-realvalue', importeAbonar);
            con.value = '$' + VC.deDe(importeAbonar);
        } else {
            con.setAttribute('attr-realvalue', 0);
            con.value = '$ 0';
        }
    }

    /** El botón Confirmar de remitosPendientesDeCobro.js: pasa a la Carga */
    function confirmarPendientes() {
        var remitos = [];

        checksRemitos().forEach(function (e) {
            if (e.checked) remitos.push(e.closest('tr').querySelector('.vc-remito').textContent);
        });

        var valorDescuento = $id('vcDescuento').value;

        if (valorDescuento == '' || valorDescuento < 0) {
            VC.dialogo({
                icon: 'warning',
                title: 'Sin descuento',
                text: 'No se ingresó un porcentaje de descuento. ¿Continuar sin aplicar descuento?',
                showCancelButton: true,
                confirmButtonText: 'Continuar',
                cancelButtonText: 'Cancelar'
            }).then(function (result) {
                // Cancelar cierra sin otro cartel, como en Rendir
                if (!result.isConfirmed) return;

                VC.dialogo({ icon: 'success', title: 'Confirmado', text: 'Procesando cobro sin descuento…', timer: 1500, showConfirmButton: false })
                    .then(function () {
                        abrirCarga(remitos, $id('vcImporteAbonar').value.replace(/[$.]/g, ''), 0, '0');
                    });
            });
        } else {
            VC.dialogo({ icon: 'success', title: 'Confirmado', text: 'Procesando cobro con descuento…', timer: 1500, showConfirmButton: false })
                .then(function () {
                    var importe = $id('vcImporteAbonar').value.replace(/[$.]/g, '');
                    var descuento = $id('vcDescuento').value.replace('%', '').replace(',', '.');
                    var porcentaje = 0;

                    if (descuento != '' && descuento != 0) {
                        porcentaje = (parseFloat(importe) * parseFloat(descuento)) / 100;
                    }

                    abrirCarga(remitos, Math.round(parseFloat(importe) - porcentaje), porcentaje, descuento);
                });
        }
    }

    /* ================================================================
       3. Carga de cobranza
       ================================================================ */

    function abrirCarga(remitos, importeAbonar, valorDescontado, descuento) {
        estado.remitos = remitos;
        estado.importeAbonar = importeAbonar;
        estado.valorDescontado = parseInt(valorDescontado);
        estado.descuento = String(descuento);
        estado.cheques = [];

        $id('vcCargaCliente').textContent = estado.cliente;

        var monto = $id('vcMontoACobrar');
        monto.setAttribute('attr-valorreal', importeAbonar);
        monto.value = '$' + VC.esAR(parseFloat(importeAbonar));

        ['vcCobroEfectivo', 'vcCobroDeposito', 'vcCobroCheque', 'vcImporteDolares', 'vcCotizacionDolar',
            'vcEquivDolaresEnPesos', 'vcSaldoCobrar'].forEach(function (id) {
            $id(id).value = '';
            $id(id).removeAttribute('attr-valorreal');
        });

        mostrarBoton('vcBotonCheques', true);
        mostrarBoton('vcBotonEditarCheques', false);
        $id('vcTablaChequesNuevos').innerHTML = '';
        $id('vcTablaChequesEditar').innerHTML = '';

        mostrar('Carga');
    }

    function attr(id) {
        return $id(id).getAttribute('attr-valorreal');
    }

    function calcularEquivDolares() {
        var importe = parseFloat(($id('vcImporteDolares').value || '0').replace(',', '.')) || 0;
        var cotizacion = parseFloat(($id('vcCotizacionDolar').value || '0').replace(',', '.')) || 0;
        var equivalente = Math.round(importe * cotizacion);

        $id('vcEquivDolaresEnPesos').value = equivalente > 0 ? '$ ' + VC.deDe(equivalente) : '';
        calcularSaldo();
    }

    /** setearValores de cargaCobranza.js */
    function setearValores() {
        var efectivo = $id('vcCobroEfectivo');
        var deposito = $id('vcCobroDeposito');
        var cheque = $id('vcCobroCheque');

        if (efectivo.value == '') efectivo.value = 0;
        if (deposito.value == '') deposito.value = 0;
        if (cheque.value == '') cheque.value = 0;

        efectivo.setAttribute('attr-valorreal', efectivo.value.replace(/[$.]/g, ''));
        deposito.setAttribute('attr-valorreal', deposito.value.replace(/[$.]/g, ''));
        cheque.setAttribute('attr-valorreal', cheque.value.replace(/[$.]/g, ''));

        efectivo.value = '$' + parseNumber(efectivo.value.replace(/[$.]/g, ''));
        deposito.value = '$' + parseNumber(deposito.value.replace(/[$.]/g, ''));
        cheque.value = '$' + parseNumber(cheque.value.replace(/[$.]/g, ''));

        calcularSaldo();
    }

    /** calcularSaldo de cargaCobranza.js */
    function calcularSaldo() {
        var montoACobrar = attr('vcMontoACobrar');
        var saldoCobrar = $id('vcSaldoCobrar');
        var efectivo = $id('vcCobroEfectivo');
        var deposito = $id('vcCobroDeposito');
        var cheque = $id('vcCobroCheque');

        [efectivo, deposito, cheque].forEach(function (el) {
            if (el.getAttribute('attr-valorreal') == '' || el.getAttribute('attr-valorreal') == null) {
                el.setAttribute('attr-valorreal', 0);
                el.value = 0;
            }
        });

        var equivDolares = parseFloat(
            ($id('vcEquivDolaresEnPesos').value || '0').replace(/[$.]/g, '').replace(/\./g, '').replace(',', '.')
        ) || 0;

        var total = parseInt(montoACobrar) - (parseInt(efectivo.getAttribute('attr-valorreal'))
            + parseInt(deposito.getAttribute('attr-valorreal')) + parseInt(cheque.getAttribute('attr-valorreal'))
            + Math.round(equivDolares));

        saldoCobrar.value = '$ ' + parseNumber(total) + ' ';
        saldoCobrar.setAttribute('attr-valorreal', total);
    }

    /* ── Cheques nuevos ── */

    async function traerBancos() {
        var r = await VC.post(URL, { action: 'bancos' });

        if (!r.success) {
            VC.mostrarError(r);
            return null;
        }

        return r.bancos;
    }

    function opcionesBanco(bancos, elegido) {
        return bancos.map(function (b) {
            return '<option value="' + VC.esc(b.ID) + '"' + (elegido !== undefined && String(b.ID) == String(elegido) ? ' selected' : '')
                + '>' + VC.esc(b.BANCO) + '</option>';
        }).join('');
    }

    function filaChequeNuevo(nro, bancos) {
        return '<tr class="fila-cheque">'
            + '<td class="centro num-interno" style="width:40px">' + nro + '</td>'
            + '<td class="centro"><select class="form-select sel-banco" style="width:220px">' + opcionesBanco(bancos) + '</select></td>'
            + '<td class="centro"><input type="text" class="form-control monto-cheque" style="width:120px" value="$0"></td>'
            + '<td class="centro"><input type="text" class="form-control nro-cheque" style="width:120px"></td>'
            + '<td class="centro"><input type="date" class="form-control fecha-cheque" style="width:150px" value="' + VC.hoy() + '"></td>'
            + '<td class="centro"><button type="button" class="btn btn-sm btn-outline-success btn-agregar" data-nro="' + nro + '" hidden>+</button></td>'
            + '</tr>';
    }

    function setearSelect2(modal) {
        $(modal).find('select.sel-banco').not('.select2-hidden-accessible').select2({
            theme: 'bootstrap-5',
            dropdownParent: $(modal)
        });
    }

    /** completarModal + traerCheques de cargaCobranza.js */
    async function completarModal() {
        var total = attr('vcMontoACobrar') - attr('vcCobroEfectivo');
        $id('vcModalSaldo').value = '$' + parseNumber(total);
        $id('vcTablaChequesNuevos').innerHTML = '';

        bootstrap.Modal.getOrCreateInstance($id('vcModalCheques')).show();

        var bancos = await traerBancos();
        if (!bancos) return;

        var r = await VC.post(URL, { action: 'proximoNroInterno' });

        if (!r.success) {
            VC.mostrarError(r);
            return;
        }

        var numCheque = r.maximo > 0 ? r.maximo + 1 : 1;

        $id('vcTablaChequesNuevos').innerHTML = filaChequeNuevo(numCheque, bancos);
        setearSelect2($id('vcModalCheques'));
    }

    async function agregarFila(nroInterno, boton) {
        boton.hidden = true;

        var bancos = await traerBancos();
        if (!bancos) return;

        $id('vcTablaChequesNuevos').insertAdjacentHTML('beforeend', filaChequeNuevo(nroInterno + 1, bancos));
        setearSelect2($id('vcModalCheques'));
    }

    /** comprobarSumFila de cargaCobranza.js: el "+" aparece con la fila completa */
    function comprobarSumFila(el) {
        var fila = el.closest('tr');
        var banco = fila.querySelector('.sel-banco').value;
        var montoInput = fila.querySelector('.monto-cheque');
        var monto = montoInput.value;

        montoInput.value = '$' + parseNumber(monto.replace(/[$.]/g, ''));

        var nroCheque = fila.querySelector('.nro-cheque').value;
        var fecha = fila.querySelector('.fecha-cheque').value;

        if (banco != '' && monto != '' && nroCheque != '' && fecha != '') {
            fila.querySelector('.btn-agregar').hidden = false;
        }
    }

    /** descontarSaldo de cargaCobranza.js */
    function descontarSaldo(enEdicion) {
        var montoACobrar = attr('vcMontoACobrar');
        var cobroEfectivo = attr('vcCobroEfectivo');

        if (cobroEfectivo == '' || cobroEfectivo == null || cobroEfectivo < 0) cobroEfectivo = 0;

        var nuevoSaldo = parseInt(montoACobrar) - parseInt(cobroEfectivo);
        var montos = enEdicion ? $id('vcTablaChequesEditar').querySelectorAll('.monto-cheque')
            : $id('vcTablaChequesNuevos').querySelectorAll('.monto-cheque');

        montos.forEach(function (el) {
            nuevoSaldo = nuevoSaldo - parseInt(el.value.replace(/[$.]/g, ''));
        });

        (enEdicion ? $id('vcModalUpdateChequesSaldo') : $id('vcModalSaldo')).value = '$' + parseNumber(nuevoSaldo);
    }

    /** calcularMontoCheques de cargaCobranza.js */
    function calcularMontoCheques(enEdicion) {
        var total = 0;
        var filas = enEdicion ? $id('vcTablaChequesEditar').querySelectorAll('tr')
            : $id('vcTablaChequesNuevos').querySelectorAll('tr');

        filas.forEach(function (fila) {
            total += parseInt(fila.querySelector('.monto-cheque').value.replace(/[$.]/g, ''));
        });

        var cobroCheque = $id('vcCobroCheque');
        cobroCheque.setAttribute('attr-valorreal', parseInt(total));
        cobroCheque.value = '$' + parseNumber(total);
        calcularSaldo();
    }

    /**
     * registrarCheque de cargaCobranza.js, con dos cambios: los cheques se
     * graban de a uno esperando la respuesta, y el cobro se queda con el id
     * que devuelve cada alta. Si uno no se puede grabar, se avisa y se saca
     * de la lista (con él y los que seguían) para que lo cobrado en cheques
     * sea lo que de verdad quedó grabado.
     */
    async function registrarCheques() {
        bootstrap.Modal.getOrCreateInstance($id('vcModalCheques')).hide();

        var filas = Array.prototype.slice.call($id('vcTablaChequesNuevos').querySelectorAll('tr.fila-cheque'));
        var ids = [];

        for (var i = 0; i < filas.length; i++) {
            var fila = filas[i];
            var r = await VC.post(URL, {
                action: 'registrarCheque',
                fechaCobro: fila.querySelector('.fecha-cheque').value,
                banco: fila.querySelector('.sel-banco').value,
                numeroDeCheque: fila.querySelector('.nro-cheque').value,
                chequeMonto: fila.querySelector('.monto-cheque').value.replace(/[$.]/g, ''),
                codClient: estado.codCliente
            });

            if (!r.success) {
                filas.slice(i).forEach(function (f) { f.remove(); });
                await VC.mostrarError({ _status: r._status, message: (r.message || 'No se pudo cargar el cheque.')
                    + (ids.length ? ' Los anteriores quedaron cargados.' : '') }, 'No se cargó el cheque');
                break;
            }

            ids.push(r.id);
            fila.querySelector('.num-interno').textContent = r.id;
        }

        estado.cheques = ids;

        mostrarBoton('vcBotonCheques', false);
        mostrarBoton('vcBotonEditarCheques', true);
        calcularMontoCheques(false);
    }

    /* ── Edición de cheques ── */

    /** updateChequesModal de cargaCobranza.js, con los ids del estado */
    async function abrirEdicion() {
        var total = attr('vcMontoACobrar') - attr('vcCobroEfectivo');
        $id('vcModalUpdateChequesSaldo').value = '$' + parseNumber(total);

        var tbody = $id('vcTablaChequesEditar');
        tbody.innerHTML = '';

        bootstrap.Modal.getOrCreateInstance($id('vcModalEditarCheques')).show();

        var bancos = await traerBancos();
        if (!bancos) return;

        for (var i = 0; i < estado.cheques.length; i++) {
            var r = await VC.post(URL, { action: 'detalleCheque', idCheque: estado.cheques[i] });

            if (!r.success) {
                VC.mostrarError(r);
                continue;
            }

            // El monto llega con su valor real ya en formato de pantalla
            // ("$1.500") y la fecha es la del cheque. Antes se le sacaban
            // "$" y "." al valor de la base (1500.00 pasaba a 150000) y la
            // fecha arrancaba en la de hoy.
            var cheque = r.cheque;

            tbody.insertAdjacentHTML('beforeend', '<tr class="fila-editar" data-id="' + VC.esc(cheque.id) + '">'
                + '<td class="centro" style="width:40px">' + VC.esc(cheque.id) + '</td>'
                + '<td class="centro"><select class="form-select sel-banco" style="width:220px">' + opcionesBanco(bancos, cheque.banco) + '</select></td>'
                + '<td class="centro"><input type="text" class="form-control monto-cheque" style="width:120px" value="' + VC.esc(cheque.monto) + '"></td>'
                + '<td class="centro"><input type="text" class="form-control nro-cheque" style="width:120px" value="' + VC.esc(cheque.num_cheque) + '"></td>'
                + '<td class="centro"><input type="date" class="form-control fecha-cheque" style="width:150px" value="' + VC.esc(cheque.fecha) + '"></td>'
                + '</tr>');
        }

        setearSelect2($id('vcModalEditarCheques'));
    }

    /** updateCheque de cargaCobranza.js */
    async function actualizarCheques() {
        bootstrap.Modal.getOrCreateInstance($id('vcModalEditarCheques')).hide();

        var filas = $id('vcTablaChequesEditar').querySelectorAll('tr.fila-editar');

        for (var i = 0; i < filas.length; i++) {
            var fila = filas[i];

            // El monto va como esta en pantalla ("$1.500"): lo interpreta y
            // valida el servidor (Cobro599::montoDeCheque)
            var r = await VC.post(URL, {
                action: 'actualizarCheque',
                id: fila.getAttribute('data-id'),
                banco: fila.querySelector('.sel-banco').value,
                monto: fila.querySelector('.monto-cheque').value,
                nroCheque: fila.querySelector('.nro-cheque').value,
                fechaCheque: fila.querySelector('.fecha-cheque').value
            });

            if (!r.success) {
                await VC.mostrarError(r, 'No se actualizó el cheque');
            }
        }

        calcularMontoCheques(true);
    }

    /* ── Confirmar ── */

    /** confirmarCobro de cargaCobranza.js */
    function confirmarCobro() {
        var cobroEfectivo = attr('vcCobroEfectivo');
        var cobroDeposito = attr('vcCobroDeposito');
        var cobroCheque = attr('vcCobroCheque');
        var montoACobrar = attr('vcMontoACobrar');
        var saldoCobrar = attr('vcSaldoCobrar');
        var importeDolares = parseFloat(($id('vcImporteDolares').value || '0').replace(',', '.')) || 0;
        var cotizacionDolar = parseFloat(($id('vcCotizacionDolar').value || '0').replace(',', '.')) || 0;

        if (importeDolares > 0 && cotizacionDolar <= 0) {
            VC.dialogo({
                icon: 'warning',
                title: 'Falta la cotización',
                text: 'Se cargó un importe en U$S: la cotización es obligatoria y tiene que ser mayor a cero.',
                confirmButtonText: 'Entendido'
            });
            return;
        }

        // Los carteles encadenados quedan como estaban (README, Pendientes):
        // mismas condiciones y mismo orden; cambia el estilo.
        if (parseInt(montoACobrar) != parseInt(saldoCobrar)) {
            VC.dialogo({
                icon: 'warning',
                title: 'El importe cobrado no coincide con el importe a cobrar',
                text: '¿Desea continuar?',
                showCancelButton: true,
                confirmButtonText: 'Aceptar',
                cancelButtonText: 'Cancelar'
            }).then(function (result) {
                if (result.isConfirmed) {
                    VC.dialogo({ icon: 'success', title: 'Guardado', confirmButtonText: 'Aceptar' });
                }
            });
        }

        if (cobroEfectivo < 1 && cobroCheque < 1 && cobroDeposito < 1 && importeDolares < 1) {
            VC.dialogo({ icon: 'error', title: 'Falta el importe', text: 'Cargá el importe cobrado antes de confirmar.', confirmButtonText: 'Entendido' });
        }

        if (saldoCobrar == 0) {
            var resumen = [
                ['Cliente', estado.codCliente],
                ['Remitos', String(estado.remitos.length)]
            ];
            if (cobroEfectivo > 0) resumen.push(['Efectivo', '$ ' + parseNumber(cobroEfectivo)]);
            if (cobroDeposito > 0) resumen.push(['Depósito', '$ ' + parseNumber(cobroDeposito)]);
            if (cobroCheque > 0) resumen.push(['Cheques (' + estado.cheques.length + ')', '$ ' + parseNumber(cobroCheque)]);
            if (importeDolares > 0) resumen.push(['Dólares', 'U$S ' + VC.esAR(importeDolares) + ' × ' + VC.esAR(cotizacionDolar)]);
            resumen.push(['Total', '$ ' + parseNumber(montoACobrar)]);

            VC.dialogo({
                icon: 'question',
                title: '¿Registrar el cobro?',
                html: VC.resumenDialogo(resumen),
                showCancelButton: true,
                confirmButtonText: 'Sí, registrar',
                cancelButtonText: 'Cancelar',
                customClass: { confirmButton: 'btn btn-success' },
                focusCancel: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: function () { return !Swal.isLoading(); },
                preConfirm: async function () {
                    var r = await VC.post(URL, {
                        action: 'confirmarCobro',
                        codClient: estado.codCliente,
                        remitos: estado.remitos,
                        cobroEfectivo: cobroEfectivo,
                        cobroDeposito: cobroDeposito,
                        cobroCheque: cobroCheque,
                        descuento: estado.descuento,
                        idCheques: estado.cheques,
                        importe_dolares: importeDolares,
                        cotizacion_dolar: cotizacionDolar
                    });

                    // Un error comun queda en el dialogo para reintentar; la
                    // sesion vencida, sin permiso y el duplicado lo cierran
                    if (!r.success && !r.duplicado && r._status !== 401 && r._status !== 403) {
                        Swal.showValidationMessage(r.message || 'No se registró el cobro.');
                        return false;
                    }
                    return r;
                }
            }).then(function (result) {
                if (!result.isConfirmed) return;

                var r = result.value;

                if (r.success) {
                    VC.dialogo({
                        icon: 'success',
                        title: 'Cobro registrado',
                        confirmButtonText: 'Aceptar',
                        timer: 2500,
                        timerProgressBar: true
                    }).then(function () { cargarComposicion(); });
                } else if (r.duplicado) {
                    VC.mostrarError(r, 'Cobro ya registrado').then(function () { cargarComposicion(); });
                } else {
                    VC.mostrarError(r, 'No se registró el cobro');
                }
            });
        }
    }

    /* ================================================================
       Arranque
       ================================================================ */

    VC.tabs.composicion = {
        init: function (cont) {
            c = cont;
            nuevoEstado();

            // Migas: volver al paso anterior sin salir de la app
            $id('vcMigas').addEventListener('click', function (e) {
                var a = e.target.closest('[data-ir]');
                if (!a) return;

                if (a.dataset.ir === 'composicion') cargarComposicion();
                else if (a.dataset.ir === 'pendientes') abrirPendientes(estado.codCliente);
            });

            // 1. Composición
            $id('vcCompCuerpo').addEventListener('click', function (e) {
                var b = e.target.closest('[data-ver]');
                if (b) abrirPendientes(b.getAttribute('data-ver'));
            });

            // 2. Pendientes
            $id('vcDescuento').addEventListener('change', calcularDescuento);
            $id('vcBtnConfirmarPendientes').addEventListener('click', confirmarPendientes);
            $id('vcBtnExportarPendientes').addEventListener('click', function () {
                VC.exportar('#vcTablaPendientes', { name: 'Worksheet Name', filename: 'Remitos' });
            });

            // 3. Carga
            $id('vcCobroEfectivo').addEventListener('change', setearValores);
            $id('vcCobroDeposito').addEventListener('change', setearValores);
            $id('vcImporteDolares').addEventListener('input', calcularEquivDolares);
            $id('vcCotizacionDolar').addEventListener('input', calcularEquivDolares);
            // Los botones de acción no vienen si el usuario no tiene el permiso
            alClic('vcBotonCheques', completarModal);
            alClic('vcBotonEditarCheques', abrirEdicion);
            alClic('vcBtnConfirmarCobro', confirmarCobro);

            // Modal de cheques nuevos
            $id('vcBtnRegistrarCheques').addEventListener('click', registrarCheques);
            $($id('vcTablaChequesNuevos')).on('change', '.sel-banco, .nro-cheque, .fecha-cheque', function () {
                comprobarSumFila(this);
            }).on('change', '.monto-cheque', function () {
                comprobarSumFila(this);
                descontarSaldo(false);
            }).on('click', '.btn-agregar', function () {
                agregarFila(parseInt(this.getAttribute('data-nro')), this);
            });

            // Modal de edición
            $id('vcBtnActualizarCheques').addEventListener('click', actualizarCheques);
            $($id('vcTablaChequesEditar')).on('change', '.monto-cheque', function () {
                // calcularUpdateMontoCheque: formato de pantalla + descontarSaldo.
                // Si tiene centavos (",50") se deja como esta.
                if (this.value.indexOf(',') === -1) {
                    this.value = '$' + parseNumber(this.value.replace(/[$.]/g, ''));
                }
                descontarSaldo(true);
            });

            cargarComposicion();
        }
    };
})();
