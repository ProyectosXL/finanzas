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
                    + '<td class="vc-num" data-order="' + VC.esc(c.fechaCobro) + '">' + VC.esc(VC.fechaHoraAR(c.fechaCobro)) + '</td>'
                    + '<td>' + VC.esc(c.usuarioCobro || '—') + '</td>'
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
                + '<thead><tr><th>CLIENTE</th><th>FECHA Y HORA COBRO</th><th>COBRÓ</th><th>MONTO A COBRAR</th><th>MONTO COBRADO</th><th>EFECTIVO</th>'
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
        /** Los cobros tildados (de todas las páginas filtradas) y sus sumas */
        seleccion: function () {
            var s = { cobros: [], ef: 0, ch: 0, dol: 0 };

            this.checks().forEach(function (el) {
                if (!el.checked) return;

                var tr = el.closest('tr');
                // Por clase y no por posición: así una columna nueva no corre las sumas
                var valor = function (clase) {
                    var td = tr.querySelector('td.' + clase);
                    return td ? parseFloat(td.getAttribute('attr-realValue')) || 0 : 0;
                };
                s.cobros.push(tr.getAttribute('data-id-cobro'));
                s.ef += valor('importeEfectivo');
                s.ch += valor('importeCheque');
                s.dol += valor('importeDolares');
            });

            return s;
        },

        totales: function () {
            var s = this.seleccion();

            this.cont.querySelector('#vcTotalEfectivo').textContent = '$ ' + parseNumber(s.ef);
            this.cont.querySelector('#vcTotalCheque').textContent = '$ ' + parseNumber(s.ch);
            this.cont.querySelector('#vcTotalDolares').textContent = 'U$S ' + parseNumber(s.dol);
        },

        rendir: function () {
            var s = tab.seleccion();
            var n = s.cobros.length;

            if (!n) {
                VC.dialogo({
                    icon: 'info',
                    title: 'No hay cobros seleccionados',
                    text: 'Tildá los cobros que querés rendir.',
                    confirmButtonText: 'Entendido'
                });
                return;
            }

            var filas = [
                ['Efectivo', '$ ' + parseNumber(s.ef)],
                ['Cheques', '$ ' + parseNumber(s.ch)]
            ];
            if (s.dol > 0) filas.push(['Dólares', 'U$S ' + parseNumber(s.dol)]);

            VC.dialogo({
                icon: 'question',
                title: n === 1 ? '¿Rendir 1 cobro?' : '¿Rendir ' + n + ' cobros?',
                html: VC.resumenDialogo(filas) +
                    '<div class="vc-swal-nota">Quedan marcados como rendidos a tu nombre.</div>',
                showCancelButton: true,
                confirmButtonText: 'Sí, rendir',
                cancelButtonText: 'Cancelar',
                customClass: { confirmButton: 'btn btn-success' },
                focusCancel: true,
                showLoaderOnConfirm: true,
                allowOutsideClick: function () { return !Swal.isLoading(); },
                preConfirm: async function () {
                    var r = await VC.post(URL, { action: 'rendir', cobros: s.cobros });
                    // Sesión vencida o sin permiso: se cierra y va al cartel de error común
                    if (r._status === 401 || r._status === 403) return r;
                    if (!r.success) {
                        Swal.showValidationMessage(r.message || 'No se pudo registrar la rendición.');
                        return false;
                    }
                    return r;
                }
            }).then(function (result) {
                if (!result.isConfirmed) return;
                if (!result.value.success) { VC.mostrarError(result.value); return; }

                var cant = result.value.rendidos || n;
                VC.dialogo({
                    icon: 'success',
                    title: 'Rendición registrada',
                    text: cant === 1 ? 'Se rindió 1 cobro.' : 'Se rindieron ' + cant + ' cobros.',
                    confirmButtonText: 'Aceptar',
                    timer: 2500,
                    timerProgressBar: true
                }).then(function () { tab.cargar(); });
            });
        }
    };

    VC.tabs.rendicion = tab;
})();
