/**
 * 599-cheques.js
 * Cheques recibidos. Es la pantalla de reporteDeCheques.php: el filtro se
 * manda al servidor (antes recargaba la página por GET) y la tabla se dibuja
 * acá, con los mismos valores ya formateados por el servidor.
 */
'use strict';

(function () {

    var URL = 'Controller/ChequesController.php';

    var tab = {
        init: function (cont) {
            this.cont = cont;

            cont.querySelector('#vcFiltrosCheques').addEventListener('submit', function (e) {
                e.preventDefault();
                tab.cargar(true);
            });

            cont.querySelector('#vcChExportar').addEventListener('click', function (e) {
                e.preventDefault();
                VC.exportar('#vcTablaCheques', {
                    name: 'Reporte de Cheques',
                    filename: 'ReporteCheques_' + new Date().toISOString().slice(0, 10)
                });
            });

            // Al entrar, sin filtros: el servidor pone los de siempre (los
            // últimos 7 días contando hoy, todos los estados) y los devuelve.
            this.cargar(false);
        },

        cargar: async function (conFiltros) {
            var c = this.cont;
            var cuerpo = c.querySelector('#vcChCuerpo');
            var datos = { action: 'listar' };

            if (conFiltros) {
                datos.desde = c.querySelector('#vcChDesde').value;
                datos.hasta = c.querySelector('#vcChHasta').value;
                datos.selectEstado = c.querySelector('#vcChEstado').value;
            }

            VC.destruirTablas(cuerpo);
            cuerpo.innerHTML = VC.cargando;

            var r = await VC.post(URL, datos);

            if (!r.success) {
                VC.errorEn(cuerpo, r);
                return;
            }

            c.querySelector('#vcChDesde').value = r.filtros.desde;
            c.querySelector('#vcChHasta').value = r.filtros.hasta;
            c.querySelector('#vcChEstado').value = r.filtros.selectEstado;

            var filas = r.cheques.map(function (x) {
                return '<tr>'
                    + '<td>' + VC.esc(x.fechaCobro) + '</td>'
                    + '<td>' + VC.esc(x.id) + '</td>'
                    + '<td>' + VC.esc(x.cliente) + '</td>'
                    + '<td>' + VC.esc(x.banco) + '</td>'
                    + '<td>' + VC.esc(x.monto) + '</td>'
                    + '<td>' + VC.esc(x.numCheque) + '</td>'
                    + '<td>' + VC.esc(x.fechaCheque) + '</td>'
                    + '<td class="centro">' + (x.rendido
                        ? '<div class="vc-rendido"><i class="bi bi-check-circle-fill vc-check-rendido"></i>'
                          + '<div><div class="vc-rendido-usuario">' + VC.esc(x.rendidoPor || '—') + '</div>'
                          + '<div class="vc-rendido-fecha">' + VC.esc(VC.fechaHoraAR(x.fechaRendido)) + '</div></div></div>'
                        : '') + '</td>'
                    + '</tr>';
            }).join('');

            cuerpo.innerHTML = '<table class="table table-striped table-bordered vc-tabla" id="vcTablaCheques" data-page-length="100">'
                + '<thead><tr><th>FECHA COBRO</th><th>NRO. INTERNO</th><th>CLIENTE</th><th>BANCO EMISOR</th>'
                + '<th>IMPORTE</th><th>NRO. CHEQUE</th><th>FECHA VENCIMIENTO</th><th>RENDIDO</th></tr></thead>'
                + '<tbody>' + filas + '</tbody></table>';

            // order: [] muestra el orden del servidor (fecha del cheque, la mas
            // nueva primero); sin eso DataTables reordena por la primera columna
            $('#vcTablaCheques').DataTable({ responsive: true, language: VC.idiomaTabla, order: [] });
        }
    };

    VC.tabs.cheques = tab;
})();
