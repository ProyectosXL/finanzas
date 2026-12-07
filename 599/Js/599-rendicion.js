/**
 * 599-rendicion.js
 * Rendición de cobranzas. Es valoresArendir.js: mismos formatos, mismos
 * totales al tildar y la misma confirmación antes de rendir. El usuario que
 * rinde ya no viaja desde la pantalla: lo pone el servidor desde la sesión.
 */
'use strict';

(function () {

    var URL = 'Controller/RendicionController.php';

    /** parseNumber de valoresArendir.js: parseFloat y punto de miles */
    function parseNumber(n) {
        return VC.deDe(parseFloat(n));
    }

    var tab = {
        init: function (cont) {
            this.cont = cont;

            var btn = cont.querySelector('#vcBtnRendir');
            if (btn) btn.addEventListener('click', function () { tab.rendir(); });

            this.cargar();
        },

        cargar: async function () {
            var cuerpo = this.cont.querySelector('#vcRendCuerpo');
            VC.destruirTablas(cuerpo);
            cuerpo.innerHTML = VC.cargando;
            this.totales();

            var r = await VC.post(URL, { action: 'listar' });

            if (!r.success) {
                VC.errorEn(cuerpo, r);
                return;
            }

            var filas = r.cobros.map(function (c) {
                var ef = parseFloat(c.efectivo) || 0;
                var ch = parseFloat(c.cheque) || 0;
                var dol = parseFloat(c.dolares) || 0;

                return '<tr data-id-cobro="' + VC.esc(c.id) + '">'
                    + '<td>' + VC.esc(c.cliente) + '</td>'
                    + '<td>' + VC.esc(c.importeTo) + '</td>'
                    + '<td>' + VC.esc(c.importeTotal) + '</td>'
                    + '<td class="importeEfectivo" attr-realValue="' + ef + '">$' + VC.esc(parseNumber(c.efectivo)) + '</td>'
                    + '<td class="importeCheque" attr-realValue="' + ch + '">$' + VC.esc(parseNumber(c.cheque)) + '</td>'
                    + '<td class="importeDolares" attr-realValue="' + dol + '">' + (dol > 0 ? 'U$S ' + VC.esc(parseNumber(dol)) : '—') + '</td>'
                    + '<td class="cotizacionDolar">' + VC.esc(c.cotizacion) + '</td>'
                    + '<td class="centro"><input type="checkbox" class="checkCalcularTotales form-check-input"></td>'
                    + '</tr>';
            }).join('');

            cuerpo.innerHTML = '<table class="table table-striped table-bordered vc-tabla" id="vcTablaRendicion" data-page-length="100">'
                + '<thead><tr><th>CLIENTE</th><th>MONTO A COBRAR</th><th>MONTO COBRADO</th><th>EFECTIVO</th>'
                + '<th>CHEQUES</th><th>U$S</th><th>COTIZACIÓN</th><th>SELECCIONAR</th></tr></thead>'
                + '<tbody>' + filas + '</tbody></table>';

            var tabla = cuerpo.querySelector('#vcTablaRendicion');

            tabla.addEventListener('change', function (e) {
                if (e.target.classList.contains('checkCalcularTotales')) tab.totales();
            });

            $(tabla).DataTable({ responsive: true, language: VC.idiomaTabla });

            // Al cambiar la búsqueda cambia qué filas cuentan: se recalcula
            $(tabla).on('search.dt', function () { tab.totales(); });
        },

        /**
         * Los checkbox de los cobros que cuentan: los de TODAS las páginas que
         * pasan el filtro de búsqueda (antes solo los de la página visible).
         * Es lo mismo que suman los totales y lo que se rinde.
         */
        checks: function () {
            return VC.filasTabla(this.cont.querySelector('#vcTablaRendicion')).map(function (tr) {
                return tr.querySelector('.checkCalcularTotales');
            }).filter(Boolean);
        },

        /** calcularTotales de valoresArendir.js: las filas tildadas (todas las páginas, con el filtro) */
        totales: function () {
            var ef = 0, ch = 0, dol = 0;

            this.checks().forEach(function (el) {
                if (!el.checked) return;

                var cells = el.closest('tr').querySelectorAll('td');
                ef += parseFloat(cells[3].getAttribute('attr-realValue')) || 0;
                ch += parseFloat(cells[4].getAttribute('attr-realValue')) || 0;
                dol += parseFloat(cells[5].getAttribute('attr-realValue')) || 0;
            });

            this.cont.querySelector('#vcTotalEfectivo').textContent = '$ ' + parseNumber(ef);
            this.cont.querySelector('#vcTotalCheque').textContent = '$ ' + parseNumber(ch);
            this.cont.querySelector('#vcTotalDolares').textContent = 'U$S ' + parseNumber(dol);
        },

        rendir: function () {
            Swal.fire({
                icon: 'warning',
                title: '¿Desea registrar la rendición?',
                showDenyButton: true,
                confirmButtonText: 'Aceptar',
                denyButtonText: 'Cancelar'
            }).then(async function (result) {
                if (result.isConfirmed) {
                    var cobros = [];

                    tab.checks().forEach(function (el) {
                        if (el.checked) cobros.push(el.closest('tr').getAttribute('data-id-cobro'));
                    });

                    var r = await VC.post(URL, { action: 'rendir', cobros: cobros });

                    if (!r.success) {
                        VC.mostrarError(r);
                        return;
                    }

                    Swal.fire('Guardada!', '', 'success').then(function () { tab.cargar(); });
                } else if (result.isDenied) {
                    Swal.fire('La rendición fue cancelada!', '', 'info');
                }
            });
        }
    };

    VC.tabs.rendicion = tab;
})();
