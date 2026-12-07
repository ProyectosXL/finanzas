/**
 * 599-rendiciones.js
 * Rendiciones realizadas. Una fila por usuario y día (la base no guarda un
 * número de rendición: ver Class/Rendiciones599.php); al hacer clic en una,
 * un diálogo con sus cobros. Exportar baja el detalle, un cobro por fila.
 */
'use strict';

(function () {

    var URL = 'Controller/RendicionesController.php';

    function pesos(n) { return '$ ' + VC.deDe(n); }
    function dolares(n) { return n > 0 ? 'U$S ' + VC.deDe(n) : '—'; }

    /** 2026-12-04 → 04/12/2026 */
    function fechaAR(f) {
        var p = String(f || '').split('-');
        return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0] : f;
    }

    /** 2026-11-27 15:21 → 27/11/2026 15:21; vacío → — */
    function fechaHoraAR(f) {
        if (!f) return '—';
        var p = String(f).split(' ');
        return fechaAR(p[0]) + (p[1] ? ' ' + p[1] : '');
    }

    /** El usuario, o — si el cobro se grabó sin usuario (pantallas viejas) */
    function usuario(u) { return u ? u : '—'; }

    var tab = {
        init: function (cont) {
            this.cont = cont;
            this.rendiciones = [];

            cont.querySelector('#vcFiltrosRendiciones').addEventListener('submit', function (e) {
                e.preventDefault();
                tab.cargar(true);
            });

            cont.querySelector('#vcRnExportar').addEventListener('click', function (e) {
                e.preventDefault();
                VC.exportar('#vcTablaRendicionesDetalle', {
                    name: 'Rendiciones',
                    filename: 'Rendiciones_' + new Date().toISOString().slice(0, 10)
                });
            });

            // Al entrar, sin filtros: el servidor pone los de siempre (los
            // últimos 30 días, todos los usuarios) y los devuelve.
            this.cargar(false);
        },

        cargar: async function (conFiltros) {
            var c = this.cont;
            var cuerpo = c.querySelector('#vcRnCuerpo');
            var datos = { action: 'listar' };

            if (conFiltros) {
                datos.desde = c.querySelector('#vcRnDesde').value;
                datos.hasta = c.querySelector('#vcRnHasta').value;
                datos.usuario = c.querySelector('#vcRnUsuario').value;
            }

            VC.destruirTablas(cuerpo);
            cuerpo.innerHTML = VC.cargando;

            var r = await VC.post(URL, datos);

            if (!r.success) {
                VC.errorEn(cuerpo, r);
                return;
            }

            c.querySelector('#vcRnDesde').value = r.filtros.desde;
            c.querySelector('#vcRnHasta').value = r.filtros.hasta;
            this.llenarUsuarios(r.usuarios, r.filtros.usuario);

            this.rendiciones = r.rendiciones;
            this.dibujar(cuerpo);
        },

        llenarUsuarios: function (usuarios, elegido) {
            var sel = this.cont.querySelector('#vcRnUsuario');
            sel.innerHTML = '<option value="">Todos</option>' + usuarios.map(function (u) {
                return '<option value="' + VC.esc(u) + '">' + VC.esc(u) + '</option>';
            }).join('');
            sel.value = elegido || '';
        },

        dibujar: function (cuerpo) {
            var c = this.cont;
            var rs = this.rendiciones;
            var cobros = 0, total = 0;

            rs.forEach(function (x) { cobros += x.cantidad; total += x.total; });

            c.querySelector('#vcRnCantidad').textContent = VC.deDe(rs.length);
            c.querySelector('#vcRnCobros').textContent = VC.deDe(cobros);
            c.querySelector('#vcRnTotal').textContent = pesos(total);

            var filas = rs.map(function (x, i) {
                var horas = x.desde === x.hasta ? x.desde : x.desde + ' a ' + x.hasta;
                return '<tr class="vc-fila-click" data-i="' + i + '" title="Ver los cobros">'
                    + '<td data-order="' + VC.esc(x.fecha) + '">' + VC.esc(fechaAR(x.fecha)) + '</td>'
                    + '<td>' + VC.esc(horas) + '</td>'
                    + '<td>' + VC.esc(x.usuario) + '</td>'
                    + '<td class="text-end">' + x.cantidad + '</td>'
                    + '<td class="text-end vc-num">' + pesos(x.efectivo) + '</td>'
                    + '<td class="text-end vc-num">' + pesos(x.cheques) + '</td>'
                    + '<td class="text-end vc-num">' + pesos(x.deposito) + '</td>'
                    + '<td class="text-end vc-num">' + dolares(x.dolares) + '</td>'
                    + '<td class="text-end vc-num fw-semibold">' + pesos(x.total) + '</td>'
                    + '</tr>';
            }).join('');

            // El detalle para Exportar: un cobro por fila, oculto
            var detalle = [];
            rs.forEach(function (x) {
                x.cobros.forEach(function (k) {
                    detalle.push('<tr><td>' + VC.esc(fechaAR(x.fecha)) + '</td><td>' + VC.esc(k.hora) + '</td>'
                        + '<td>' + VC.esc(x.usuario) + '</td><td>' + VC.esc(k.id) + '</td>'
                        + '<td>' + VC.esc(k.codCliente) + '</td><td>' + VC.esc(k.cliente) + '</td>'
                        + '<td>' + VC.esc(fechaHoraAR(k.fechaCobro)) + '</td>'
                        + '<td>' + VC.esc(k.cobro) + '</td>'
                        + '<td>' + k.efectivo + '</td><td>' + k.cheques + '</td><td>' + k.deposito + '</td>'
                        + '<td>' + k.dolares + '</td><td>' + k.cotizacion + '</td><td>' + k.total + '</td></tr>');
                });
            });

            cuerpo.innerHTML = '<table class="table table-striped table-bordered table-hover vc-tabla" id="vcTablaRendiciones" data-page-length="50">'
                + '<thead><tr><th>FECHA</th><th>HORA</th><th>RINDIÓ</th><th class="text-end">COBROS</th>'
                + '<th class="text-end">EFECTIVO</th><th class="text-end">CHEQUES</th><th class="text-end">DEPÓSITO</th>'
                + '<th class="text-end">DÓLARES</th><th class="text-end">TOTAL</th></tr></thead>'
                + '<tbody>' + filas + '</tbody></table>'
                + '<table class="d-none" id="vcTablaRendicionesDetalle">'
                + '<thead><tr><th>FECHA RENDICION</th><th>HORA RENDICION</th><th>RINDIO</th><th>NRO. COBRO</th><th>COD. CLIENTE</th>'
                + '<th>CLIENTE</th><th>FECHA Y HORA COBRO</th><th>USUARIO COBRO</th><th>EFECTIVO</th><th>CHEQUES</th><th>DEPOSITO</th><th>DOLARES</th>'
                + '<th>COTIZACION</th><th>TOTAL</th></tr></thead>'
                + '<tbody>' + detalle.join('') + '</tbody></table>';

            $('#vcTablaRendiciones').DataTable({ responsive: true, language: VC.idiomaTabla, order: [] });

            $(cuerpo).off('click', '.vc-fila-click').on('click', '.vc-fila-click', function () {
                tab.verDetalle(tab.rendiciones[this.getAttribute('data-i')]);
            });
        },

        verDetalle: function (x) {
            if (!x) return;

            var hayDolares = x.dolares > 0;
            var hayDeposito = x.deposito > 0;

            var filas = x.cobros.map(function (k) {
                return '<tr>'
                    + '<td>' + VC.esc(k.id) + '</td>'
                    + '<td class="text-start">' + VC.esc(k.cliente) + '</td>'
                    + '<td>' + VC.esc(fechaHoraAR(k.fechaCobro)) + '</td>'
                    + '<td>' + VC.esc(usuario(k.cobro)) + '</td>'
                    + '<td>' + VC.esc(k.hora) + '</td>'
                    + '<td class="text-end vc-num">' + pesos(k.efectivo) + '</td>'
                    + '<td class="text-end vc-num">' + pesos(k.cheques) + '</td>'
                    + (hayDeposito ? '<td class="text-end vc-num">' + pesos(k.deposito) + '</td>' : '')
                    + (hayDolares ? '<td class="text-end vc-num">' + dolares(k.dolares) + '</td>' : '')
                    + '<td class="text-end vc-num fw-semibold">' + pesos(k.total) + '</td>'
                    + '</tr>';
            }).join('');

            var resumen = [
                ['Cobros', String(x.cantidad)],
                ['Efectivo', pesos(x.efectivo)],
                ['Cheques', pesos(x.cheques)]
            ];
            if (hayDeposito) resumen.push(['Depósito', pesos(x.deposito)]);
            if (hayDolares) resumen.push(['Dólares', dolares(x.dolares)]);
            resumen.push(['Total', pesos(x.total)]);

            VC.dialogo({
                title: 'Rendición del ' + fechaAR(x.fecha),
                html: '<div class="vc-swal-sub">Rindió <strong>' + VC.esc(x.usuario) + '</strong></div>'
                    + VC.resumenDialogo(resumen, true)
                    + '<div class="vc-swal-tabla"><table class="table table-sm table-striped mb-0">'
                    + '<thead><tr><th>COBRO</th><th class="text-start">CLIENTE</th><th>COBRADO EL</th><th>COBRÓ</th><th>RENDIDO</th>'
                    + '<th class="text-end">EFECTIVO</th><th class="text-end">CHEQUES</th>'
                    + (hayDeposito ? '<th class="text-end">DEPÓSITO</th>' : '')
                    + (hayDolares ? '<th class="text-end">DÓLARES</th>' : '')
                    + '<th class="text-end">TOTAL</th></tr></thead>'
                    + '<tbody>' + filas + '</tbody></table></div>',
                width: '68em',
                confirmButtonText: 'Cerrar',
                customClass: { confirmButton: 'btn btn-outline-secondary' }
            });
        }
    };

    VC.tabs.rendiciones = tab;
})();
