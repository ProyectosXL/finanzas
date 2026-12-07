/**
 * 599-main.js
 * Arranque y cambio de pestaña.
 *
 * Cada pestaña es un objeto en VC.tabs con init(contenedor): se llama cuando
 * llega su HTML de Controller/TabController.php, y la pestaña pide sus datos.
 * La pestaña con la que abre la página la decide el servidor (?tab=, o la
 * primera que el usuario puede ver).
 */
'use strict';

(function () {

    VC.tabActual = null;

    async function abrir(tab) {
        var boton = document.querySelector('.vc-tab[data-tab="' + tab + '"]');
        if (!boton) return;

        VC.tabActual = tab;
        document.querySelectorAll('.vc-tab').forEach(function (b) { b.classList.toggle('active', b === boton); });

        var cont = document.getElementById('vcContenido');
        cont.innerHTML = VC.cargando;

        var fd = new FormData();
        fd.append('tab', tab);

        var r;

        try {
            r = await fetch('Controller/TabController.php', { method: 'POST', body: fd, credentials: 'same-origin' });
        } catch (e) {
            VC.errorEn(cont, { message: 'No se pudo conectar con el servidor.' });
            return;
        }

        cont.innerHTML = await r.text();

        if (!r.ok || !VC.tabs[tab]) return;

        VC.tabs[tab].init(cont);
    }

    VC.abrir = abrir;

    /** La altura de la barra de arriba (sticky): debajo se pegan los encabezados de las tablas */
    function alturaBarra() {
        var barra = document.querySelector('.vc-topbar');
        if (barra) document.documentElement.style.setProperty('--vc-sticky-top', barra.offsetHeight + 'px');
    }

    window.addEventListener('resize', alturaBarra);

    document.addEventListener('DOMContentLoaded', function () {
        alturaBarra();
        document.querySelectorAll('.vc-tab').forEach(function (b) {
            b.addEventListener('click', function () { abrir(b.dataset.tab); });
        });

        var inicial = (window.VC_CONFIG && window.VC_CONFIG.tabInicial)
            || (document.querySelector('.vc-tab') && document.querySelector('.vc-tab').dataset.tab);

        if (inicial) abrir(inicial);
    });
})();
