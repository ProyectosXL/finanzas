/**
 * 599-reporte.js
 * Reporte de remitos 599. Es reporte.js: los datos llegan por AJAX en lugar
 * de venir impresos en la página, y el resto es igual (filtro de período en
 * el navegador, KPIs, tabla y Excel).
 */
'use strict';

(function () {

    var URL = 'Controller/ReporteController.php';

    var datosOriginales = [];
    var datosFiltrados = [];

    function formatearDinero(valor) {
        var numero = parseFloat(valor) || 0;
        return '$' + numero.toLocaleString('es-AR', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    function formatearUSD(valor) {
        var numero = parseFloat(valor) || 0;
        return 'U$S ' + numero.toLocaleString('es-AR', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
    }

    function calcularPorcentaje(remitos, venta) {
        var rem = parseFloat(remitos) || 0;
        var ven = parseFloat(venta) || 0;
        if (ven === 0) return 0;
        return Math.round((rem / ven) * 100);
    }

    var tab = {
        init: async function (cont) {
            this.cont = cont;

            cont.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(function (el) { new bootstrap.Tooltip(el); });
            cont.querySelector('#vcRepAplicar').addEventListener('click', function () { tab.aplicarFiltros(); });
            cont.querySelector('#vcRepLimpiar').addEventListener('click', function () { tab.limpiarFiltros(); });
            cont.querySelector('#vcRepExportar').addEventListener('click', function () { tab.exportarExcel(); });

            var r = await VC.post(URL, { action: 'datos' });

            if (!r.success) {
                cont.querySelector('#vcTbodyReporte').innerHTML = '<tr><td colspan="6"><div class="vc-error">'
                    + VC.esc(r.message || 'No se pudieron cargar los datos.') + '</div></td></tr>';
                return;
            }

            // Como reporte.js: arranca con TODOS los datos, aunque los
            // filtros muestren por defecto enero del año pasado a diciembre.
            datosOriginales = r.datos.slice();
            datosFiltrados = r.datos.slice();
            this.renderizarTabla(datosFiltrados);
            this.calcularKPIs(datosFiltrados);
        },

        renderizarTabla: function (datos) {
            var tbody = this.cont.querySelector('#vcTbodyReporte');

            if (datos.length === 0) {
                tbody.innerHTML = '<tr><td colspan="6" class="text-center">No hay datos disponibles para el período seleccionado</td></tr>';
                return;
            }

            tbody.innerHTML = datos.map(function (registro) {
                var porcentaje = calcularPorcentaje(registro.imp_remitos, registro.imp_venta);

                return '<tr>'
                    + '<td>' + VC.esc(registro.anio) + '</td>'
                    + '<td>' + VC.esc(registro.mes_nombre) + '</td>'
                    + '<td>' + formatearDinero(registro.imp_venta) + '</td>'
                    + '<td>' + formatearDinero(registro.imp_remitos) + '</td>'
                    + '<td><strong>' + porcentaje + '%</strong></td>'
                    + '<td>' + formatearUSD(registro.venta_usd) + '</td>'
                    + '</tr>';
            }).join('');
        },

        calcularKPIs: function (datos) {
            var totalVenta = 0, totalRemitos = 0, totalUSD = 0;

            datos.forEach(function (registro) {
                totalVenta += parseFloat(registro.imp_venta) || 0;
                totalRemitos += parseFloat(registro.imp_remitos) || 0;
                totalUSD += parseFloat(registro.venta_usd) || 0;
            });

            var c = this.cont;
            c.querySelector('#vcKpiVentaTotal').textContent = formatearDinero(totalVenta);
            c.querySelector('#vcKpiRemitosTotal').textContent = formatearDinero(totalRemitos);
            c.querySelector('#vcKpiPorcentajeTotal').textContent = calcularPorcentaje(totalRemitos, totalVenta) + '%';
            c.querySelector('#vcKpiVentaUSD').textContent = formatearUSD(totalUSD);
        },

        aplicarFiltros: function () {
            var c = this.cont;
            var mesDesde = parseInt(c.querySelector('#vcRepMesDesde').value);
            var anioDesde = parseInt(c.querySelector('#vcRepAnioDesde').value);
            var mesHasta = parseInt(c.querySelector('#vcRepMesHasta').value);
            var anioHasta = parseInt(c.querySelector('#vcRepAnioHasta').value);

            datosFiltrados = datosOriginales.filter(function (registro) {
                var fechaRegistro = parseInt(registro.anio) * 100 + parseInt(registro.mes);
                return fechaRegistro >= anioDesde * 100 + mesDesde && fechaRegistro <= anioHasta * 100 + mesHasta;
            });

            this.renderizarTabla(datosFiltrados);
            this.calcularKPIs(datosFiltrados);
        },

        limpiarFiltros: function () {
            var c = this.cont;
            var anioActual = new Date().getFullYear();
            c.querySelector('#vcRepMesDesde').value = '1';
            c.querySelector('#vcRepAnioDesde').value = (anioActual - 1).toString();
            c.querySelector('#vcRepMesHasta').value = '12';
            c.querySelector('#vcRepAnioHasta').value = anioActual.toString();

            datosFiltrados = datosOriginales.slice();
            this.renderizarTabla(datosFiltrados);
            this.calcularKPIs(datosFiltrados);
        },

        exportarExcel: function () {
            $('#vcTablaReporte').table2excel({
                exclude: '.noExl',
                name: 'Reporte de Remitos',
                filename: 'ReporteRemitos_' + new Date().toISOString().slice(0, 10),
                fileext: '.xls'
            });
        }
    };

    VC.tabs.reporte = tab;
})();
