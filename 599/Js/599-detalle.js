/**
 * 599-detalle.js
 * Detalle de remitos 599. Es la pantalla de consultaDeRemitos.php: el filtro
 * se manda al servidor (antes recargaba la página por GET) y la tabla se
 * dibuja acá, con los mismos valores y los mismos íconos de estado.
 */
'use strict';

(function () {

    var URL = 'Controller/DetalleController.php';

    var ICONOS = {
        ANULADO: ['bi-x-square-fill', 'anulado', 'Anulado'],
        COBRADO: ['bi-plus-square-fill', 'cobrado', 'Cobrado'],
        RENDIDO: ['bi-check-square-fill', 'rendido', 'Rendido'],
        DEBE: ['bi-dash-square-fill', 'debe', 'Debe']
    };

    function celdaEstado(estado) {
        var i = ICONOS[estado];

        // Un estado que no es ninguno de los cuatro (CASE sin ELSE: NULL) no
        // tenia celda en la pantalla vieja; aca va vacia para no romper la tabla.
        if (!i) return '<td></td>';

        return '<td class="centro"><i class="bi ' + i[0] + ' vc-estado-icono ' + i[1]
            + '" data-bs-toggle="tooltip" title="' + i[2] + '"></i></td>';
    }

    var tab = {
        init: function (cont) {
            this.cont = cont;

            cont.querySelector('#vcFiltrosDetalle').addEventListener('submit', function (e) {
                e.preventDefault();
                tab.cargar(true);
            });

            cont.querySelector('#vcDeExportar').addEventListener('click', function (e) {
                e.preventDefault();
                VC.exportar('#vcTablaDetalle', { name: 'Worksheet Name', filename: 'Remitos' });
            });

            this.cargar(false);
        },

        cargar: async function (conFiltros) {
            var c = this.cont;
            var cuerpo = c.querySelector('#vcDeCuerpo');
            var datos = { action: 'listar' };

            if (conFiltros) {
                datos.desde = c.querySelector('#vcDeDesde').value;
                datos.hasta = c.querySelector('#vcDeHasta').value;
                datos.selectEstado = c.querySelector('#vcDeEstado').value;
                datos.selectTalonario = c.querySelector('#vcDeTalonario').value;
            }

            VC.destruirTablas(cuerpo);
            cuerpo.innerHTML = VC.cargando;

            var r = await VC.post(URL, datos);

            if (!r.success) {
                VC.errorEn(cuerpo, r);
                return;
            }

            c.querySelector('#vcDeDesde').value = r.filtros.desde;
            c.querySelector('#vcDeHasta').value = r.filtros.hasta;
            c.querySelector('#vcDeEstado').value = r.filtros.selectEstado;
            c.querySelector('#vcDeTalonario').value = r.filtros.selectTalonario;

            var filas = r.remitos.map(function (x) {
                return '<tr>'
                    + '<td>' + VC.esc(x.fecha) + '</td>'
                    + '<td>' + VC.esc(x.cliente) + '</td>'
                    + '<td>' + VC.esc(x.remito) + '</td>'
                    + '<td>' + VC.esc(x.monto) + '</td>'
                    + '<td>' + VC.esc(x.unidades) + '</td>'
                    + '<td>' + VC.esc(x.guia) + '</td>'
                    + '<td>' + VC.esc(x.vendedor) + '</td>'
                    + celdaEstado(x.estado)
                    + '</tr>';
            }).join('');

            cuerpo.innerHTML = '<table class="table table-striped table-bordered vc-tabla" id="vcTablaDetalle" data-page-length="100">'
                + '<thead><tr><th>FECHA</th><th>CLIENTE</th><th>REMITO</th><th>MONTO</th><th>UNIDADES</th>'
                + '<th>NRO. GUÍA</th><th>VENDEDOR</th><th>ESTADO</th></tr></thead>'
                + '<tbody>' + filas + '</tbody></table>';

            $('#vcTablaDetalle').DataTable({ responsive: true });

            cuerpo.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) {
                new bootstrap.Tooltip(el);
            });
        }
    };

    VC.tabs.detalle = tab;
})();
