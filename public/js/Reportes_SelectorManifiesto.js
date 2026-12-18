/* Selector del manifiesto con presentación de cada equipo en dos líneas. */
(function () {
    'use strict';

    if (window.__pautSelectorManifiesto) return;
    window.__pautSelectorManifiesto = true;

    function crearSelector(select) {
        if (select.dataset.selectorManifiesto === '1' || select.multiple) return;
        select.dataset.selectorManifiesto = '1';

        const contenedor = document.createElement('div');
        contenedor.className = 'paut-select-manifiesto';
        select.parentNode.insertBefore(contenedor, select);
        contenedor.appendChild(select);
        select.classList.add('paut-select-oculto');
        select.tabIndex = -1;

        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'paut-select-boton';
        boton.setAttribute('aria-haspopup', 'listbox');
        boton.setAttribute('aria-expanded', 'false');
        boton.setAttribute('aria-label', select.dataset.etiqueta || 'Seleccionar equipo');

        const contenido = document.createElement('span');
        contenido.className = 'paut-select-contenido';
        const linea1 = document.createElement('span');
        linea1.className = 'paut-select-linea1';
        const linea2 = document.createElement('span');
        linea2.className = 'paut-select-linea2';
        contenido.append(linea1, linea2);

        const flecha = document.createElement('span');
        flecha.className = 'paut-select-flecha';
        flecha.setAttribute('aria-hidden', 'true');
        flecha.textContent = '▾';

        boton.append(contenido, flecha);

        const panel = document.createElement('div');
        panel.className = 'paut-select-panel';
        panel.hidden = true;
        panel.setAttribute('role', 'listbox');

        contenedor.append(boton, panel);

        function opcionActual() {
            return select.selectedOptions[0] || null;
        }

        function actualizarBoton() {
            const opcion = opcionActual();
            const vacio = !select.value || !opcion;
            contenedor.classList.toggle('paut-sin-seleccion', vacio);
            if (vacio) {
                linea1.textContent = select.dataset.placeholder || 'Seleccione un equipo';
                linea2.textContent = '';
                linea2.hidden = true;
                boton.title = linea1.textContent;
                return;
            }
            linea1.textContent = opcion.dataset.nombre || opcion.textContent.trim();
            linea2.textContent = '';
            linea2.hidden = true;
            boton.title = opcion.dataset.detalle || linea1.textContent;
        }

        function construirPanel() {
            panel.replaceChildren();
            Array.from(select.options).forEach(function (opcion) {
                const activa = opcion.value === select.value;
                const item = document.createElement('button');
                item.type = 'button';
                item.className = 'paut-select-opcion' + (activa ? ' paut-activa' : '') + (opcion.value ? '' : ' paut-opcion-vacia');
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', String(activa));

                if (!opcion.value) {
                    item.textContent = opcion.textContent;
                } else {
                    const cuerpo = document.createElement('span');
                    cuerpo.className = 'paut-opcion-cuerpo';
                    const nombre = document.createElement('strong');
                    nombre.textContent = opcion.dataset.nombre || opcion.textContent.trim();
                    cuerpo.appendChild(nombre);
                    const detalle = opcion.dataset.detalle || '';
                    if (detalle) {
                        const linea = document.createElement('small');
                        linea.textContent = detalle;
                        cuerpo.appendChild(linea);
                    }
                    item.appendChild(cuerpo);
                }

                item.addEventListener('click', function () {
                    if (select.value !== opcion.value) {
                        select.value = opcion.value;
                        select.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    actualizarBoton();
                    cerrar();
                    boton.focus();
                });
                panel.appendChild(item);
            });
        }

        function colocarPanel() {
            const caja = boton.getBoundingClientRect();
            const ancho = Math.max(caja.width, 320);
            panel.style.width = ancho + 'px';
            panel.style.left = Math.min(caja.left, window.innerWidth - ancho - 8) + 'px';
            panel.style.top = (caja.bottom + 4) + 'px';
            const alto = Math.min(panel.scrollHeight, 300);
            if (caja.bottom + alto + 12 > window.innerHeight && caja.top > alto + 12) {
                panel.style.top = (caja.top - alto - 4) + 'px';
            }
        }

        function reposicionar() {
            if (!panel.hidden) colocarPanel();
        }

        function abrir() {
            construirPanel();
            panel.hidden = false;
            boton.setAttribute('aria-expanded', 'true');
            contenedor.classList.add('paut-abierto');
            colocarPanel();
            document.addEventListener('click', fuera, true);
            document.addEventListener('keydown', tecla);
            window.addEventListener('resize', reposicionar);
            window.addEventListener('scroll', reposicionar, true);
        }

        function cerrar() {
            panel.hidden = true;
            boton.setAttribute('aria-expanded', 'false');
            contenedor.classList.remove('paut-abierto');
            document.removeEventListener('click', fuera, true);
            document.removeEventListener('keydown', tecla);
            window.removeEventListener('resize', reposicionar);
            window.removeEventListener('scroll', reposicionar, true);
        }

        function fuera(evento) {
            if (!contenedor.contains(evento.target) && !panel.contains(evento.target)) cerrar();
        }

        function tecla(evento) {
            if (evento.key === 'Escape') {
                cerrar();
                boton.focus();
            }
        }

        boton.addEventListener('click', function () {
            if (panel.hidden) abrir();
            else cerrar();
        });
        select.addEventListener('change', actualizarBoton);

        // Al abrir con teclado, las flechas recorren las opciones.
        boton.addEventListener('keydown', function (evento) {
            if (evento.key !== 'ArrowDown' || !panel.hidden) return;
            evento.preventDefault();
            abrir();
        });

        actualizarBoton();
    }

    window.pautInicializarSelectores = function (raiz) {
        (raiz || document).querySelectorAll('select.paut-selector-mejorado').forEach(crearSelector);
    };

    document.addEventListener('DOMContentLoaded', function () {
        window.pautInicializarSelectores();
    });
})();
