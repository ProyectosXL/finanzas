/**
 * 599-comun.js
 * Lo que comparten todas las pestañas: el pedido al servidor, el escape del
 * HTML, el formato de números y la exportación a Excel.
 *
 * FORMATO: se respeta el de cada pantalla vieja. Las que usaban 'de-De' y las
 * que usaban 'es-AR' dan lo mismo (punto de miles, sin decimales), pero se
 * dejan las dos funciones para que cada pestaña diga cuál usaba.
 */
'use strict';

var VC = window.VC || {};
window.VC = VC;

VC.tabs = VC.tabs || {};

/* ── Pedidos ─────────────────────────────────────────────────────────────── */

/**
 * POST con FormData; devuelve el JSON con _status. Los arreglos van como
 * clave[]=valor. Las negativas del servidor (401, 403, 422, 500) también
 * vienen en JSON con success = false y message.
 */
VC.post = async function (url, datos) {
    var fd = new FormData();

    Object.keys(datos || {}).forEach(function (k) {
        var v = datos[k];

        if (Array.isArray(v)) {
            v.forEach(function (x) { fd.append(k + '[]', x); });
        } else if (v !== undefined && v !== null) {
            fd.append(k, v);
        }
    });

    var r;

    try {
        r = await fetch(url, { method: 'POST', body: fd, credentials: 'same-origin' });
    } catch (e) {
        return { success: false, _status: 0, message: 'No se pudo conectar con el servidor.' };
    }

    var texto = await r.text();

    try {
        var json = JSON.parse(texto);
        json._status = r.status;
        return json;
    } catch (e) {
        return { success: false, _status: r.status, message: 'Respuesta inválida del servidor (' + r.status + ').' };
    }
};

/** Muestra la negativa del servidor. Con 401 avisa que hay que volver a entrar. */
VC.mostrarError = function (r, titulo) {
    var msg = (r && r.message) ? r.message : 'Ocurrió un error inesperado.';

    if (r && r._status === 401) {
        titulo = 'La sesión expiró';
    } else if (r && r._status === 403) {
        titulo = 'Sin permiso';
    }

    return VC.dialogo({ icon: 'error', title: titulo || 'Error', text: msg, confirmButtonText: 'Entendido' });
};

/* ── Diálogos con el estilo de la app ──
   SweetAlert con botones de Bootstrap y la clase vc-swal (Css/599.css). */

VC.swalBase = {
    buttonsStyling: false,
    reverseButtons: true,
    customClass: {
        popup: 'vc-swal',
        title: 'vc-swal-titulo',
        htmlContainer: 'vc-swal-cuerpo',
        actions: 'vc-swal-acciones',
        confirmButton: 'btn btn-primary',
        cancelButton: 'btn btn-outline-secondary',
        validationMessage: 'vc-swal-validacion'
    }
};

/** Swal.fire con el estilo de la app; opciones pisa lo que haga falta */
VC.dialogo = function (opciones) {
    var o = Object.assign({}, VC.swalBase, opciones);
    o.customClass = Object.assign({}, VC.swalBase.customClass, opciones.customClass || {});
    return Swal.fire(o);
};

/**
 * Un resumen de dos columnas para el cuerpo de un diálogo.
 * @param {Array} filas [[etiqueta, valor], ...] (el valor ya formateado)
 * @param {boolean} enLinea Todo en una fila, para los diálogos anchos
 */
VC.resumenDialogo = function (filas, enLinea) {
    if (enLinea) {
        return '<dl class="vc-swal-resumen en-linea">' + filas.map(function (f) {
            return '<div><dt>' + VC.esc(f[0]) + '</dt><dd>' + VC.esc(f[1]) + '</dd></div>';
        }).join('') + '</dl>';
    }

    return '<dl class="vc-swal-resumen">' + filas.map(function (f) {
        return '<dt>' + VC.esc(f[0]) + '</dt><dd>' + VC.esc(f[1]) + '</dd>';
    }).join('') + '</dl>';
};

/** Mensaje de error dentro de un contenedor (para las cargas de datos) */
VC.errorEn = function (el, r) {
    el.innerHTML = '<div class="vc-error"><i class="bi bi-exclamation-octagon"></i> '
        + VC.esc(r && r.message ? r.message : 'No se pudieron cargar los datos.') + '</div>';
};

VC.cargando = '<div class="vc-cargando"><div class="vc-spinner"></div></div>';

/* ── Formato ─────────────────────────────────────────────────────────────── */

VC.esc = function (s) {
    return String(s === null || s === undefined ? '' : s)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
};

/** Número entero con punto de miles, como el toLocaleString('de-De') de las pantallas viejas */
VC.deDe = function (n) {
    return Number(n).toLocaleString('de-De', { style: 'decimal', maximumFractionDigits: 0, minimumFractionDigits: 0 });
};

/** Lo mismo con 'es-AR', para las pantallas que lo usaban */
VC.esAR = function (n) {
    return Number(n).toLocaleString('es-AR', { style: 'decimal', maximumFractionDigits: 0, minimumFractionDigits: 0 });
};

/** '2026-11-27 15:21' o '2026-11-27' → '27/11/2026 15:21' / '27/11/2026'; vacío → '—' */
VC.fechaHoraAR = function (f) {
    if (!f) return '—';
    var p = String(f).split(' ');
    var d = p[0].split('-');
    var dia = d.length === 3 ? d[2] + '/' + d[1] + '/' + d[0] : p[0];
    return dia + (p[1] ? ' ' + p[1] : '');
};

/** La fecha de hoy como AAAA-MM-DD, armada como en cargaCobranza.js */
VC.hoy = function () {
    var date = new Date();
    var y = date.toLocaleString('default', { year: 'numeric' });
    var m = date.toLocaleString('default', { month: '2-digit' });
    var d = date.toLocaleString('default', { day: '2-digit' });
    return y + '-' + m + '-' + d;
};

/* ── Excel ───────────────────────────────────────────────────────────────── */

/**
 * Exporta una tabla con table2excel, con las mismas opciones que usaba cada
 * pantalla vieja. Antes copia el valor de los input number al atributo, como
 * hacían todas.
 */
VC.exportar = function (selector, opciones) {
    $('input[type=number]').each(function () {
        this.setAttribute('value', $(this).val());
    });

    $(selector).table2excel($.extend({ exclude: '.noExl', fileext: '.xls' }, opciones));
};

/* ── DataTables ──────────────────────────────────────────────────────────── */

/** Destruye las DataTables de un contenedor antes de volver a dibujarlo */
VC.destruirTablas = function (el) {
    $(el).find('table').each(function () {
        if ($.fn.DataTable.isDataTable(this)) $(this).DataTable().destroy();
    });
};

/**
 * Las filas de una tabla que pasan el filtro de búsqueda, de TODAS las
 * páginas. Con DataTables, las filas de las otras páginas no están en el
 * DOM: buscarlas con querySelectorAll solo encuentra la página visible
 * (era el error de "seleccionar todos" y de los totales).
 */
VC.filasTabla = function (tabla) {
    if (!tabla) return [];

    if ($.fn.DataTable.isDataTable(tabla)) {
        return $(tabla).DataTable().rows({ search: 'applied' }).nodes().toArray();
    }

    return Array.prototype.slice.call(tabla.querySelectorAll('tbody tr'));
};

/** El idioma que usaban Rendición y Cheques recibidos */
VC.idiomaTabla = {
    lengthMenu: 'Mostrar _MENU_ registros por página',
    zeroRecords: 'No se encontraron resultados',
    info: 'Mostrando página _PAGE_ de _PAGES_',
    infoEmpty: 'No hay registros disponibles',
    infoFiltered: '(filtrado de _MAX_ registros totales)',
    search: 'Buscar:',
    paginate: { first: 'Primero', last: 'Último', next: 'Siguiente', previous: 'Anterior' }
};
