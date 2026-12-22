document.addEventListener('DOMContentLoaded', function () {
    const selector = document.getElementById('selector-destinatarios');
    const campo = document.getElementById('campo-destinatarios');
    const buscador = document.getElementById('buscar-destinatarios');
    const desplegable = document.getElementById('desplegable-destinatarios');
    const resultados = document.getElementById('resultados-destinatarios');
    const grupos = document.getElementById('grupo-destinatarios');
    const valores = document.getElementById('valores-destinatarios');
    const datos = JSON.parse(document.getElementById('datos-destinatarios').textContent);
    const opciones = new Map([...datos.personas, ...datos.grupos].map(opcion => [opcion.valor, opcion]));
    const seleccion = new Set(Array.from(valores.querySelectorAll('input'), campo => campo.value));
    const porPagina = 20;
    let coincidencias = [];
    let pagina = 0;
    let activo = -1;

    function normalizar(texto) {
        return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
    }

    function destinatariosUnicos() {
        const ids = new Set();
        seleccion.forEach(valor => {
            const opcion = opciones.get(valor);
            (opcion.integrantes || [valor]).forEach(id => ids.add(id));
        });
        return ids;
    }

    function avatar(persona) {
        const elemento = document.createElement(persona.avatar ? 'img' : 'span');
        elemento.className = 'mensajeria-avatar rounded-circle mr-2 flex-shrink-0';
        if (persona.avatar) {
            elemento.src = persona.avatar;
            elemento.alt = '';
        } else {
            elemento.classList.add('bg-primary', 'text-white', 'd-inline-flex', 'align-items-center', 'justify-content-center');
            elemento.textContent = persona.iniciales;
            elemento.setAttribute('aria-hidden', 'true');
        }
        return elemento;
    }

    function etiqueta(opcion) {
        const boton = document.createElement('button');
        boton.type = 'button';
        boton.className = 'mensajeria-etiqueta btn btn-sm btn-outline-primary d-inline-flex align-items-center mr-1 my-1';
        boton.setAttribute('aria-label', 'Quitar ' + opcion.nombre);
        if (opcion.integrantes) {
            const icono = document.createElement('i');
            icono.className = 'fas fa-users mr-2';
            icono.setAttribute('aria-hidden', 'true');
            boton.appendChild(icono);
        } else {
            boton.appendChild(avatar(opcion));
        }
        const nombre = document.createElement('span');
        nombre.textContent = opcion.nombre;
        boton.appendChild(nombre);
        const quitar = document.createElement('span');
        quitar.className = 'ml-2';
        quitar.textContent = '×';
        quitar.setAttribute('aria-hidden', 'true');
        boton.appendChild(quitar);
        boton.addEventListener('click', function () {
            seleccion.delete(opcion.valor);
            actualizar();
            (opcion.integrantes ? grupos : buscador).focus();
            cerrar();
        });
        return boton;
    }

    function actualizar() {
        const etiquetas = document.getElementById('etiquetas-destinatarios');
        const etiquetasGrupos = document.getElementById('etiquetas-grupos');
        etiquetas.textContent = '';
        if (etiquetasGrupos) etiquetasGrupos.textContent = '';
        valores.textContent = '';
        seleccion.forEach(valor => {
            const opcion = opciones.get(valor);
            (opcion.integrantes ? etiquetasGrupos : etiquetas).appendChild(etiqueta(opcion));
            const campo = document.createElement('input');
            campo.type = 'hidden';
            campo.name = 'to[]';
            campo.value = valor;
            valores.appendChild(campo);
        });
        if (grupos) {
            Array.from(grupos.options).forEach(opcion => {
                opcion.disabled = seleccion.has(opcion.value);
            });
        }
        const total = destinatariosUnicos().size;
        document.getElementById('cantidad-destinatarios').textContent =
            total + (total === 1 ? ' destinatario único seleccionado' : ' destinatarios únicos seleccionados');
    }

    function cerrar() {
        desplegable.hidden = true;
        buscador.setAttribute('aria-expanded', 'false');
        buscador.removeAttribute('aria-activedescendant');
        activo = -1;
    }

    function seleccionar(persona) {
        seleccion.add(persona.valor);
        actualizar();
        buscador.value = '';
        buscador.focus();
        cerrar();
    }

    function marcarActivo(indice) {
        activo = indice;
        Array.from(resultados.children).forEach((fila, posicion) => {
            fila.classList.toggle('bg-light', posicion === activo);
            fila.setAttribute('aria-selected', String(posicion === activo));
        });
        const fila = resultados.children[activo];
        if (fila) {
            buscador.setAttribute('aria-activedescendant', fila.id);
            fila.scrollIntoView({ block: 'nearest' });
        } else {
            buscador.removeAttribute('aria-activedescendant');
        }
    }

    function mostrarPagina() {
        resultados.textContent = '';
        activo = -1;
        buscador.removeAttribute('aria-activedescendant');
        const personas = coincidencias.slice(pagina * porPagina, (pagina + 1) * porPagina);
        personas.forEach(persona => {
            const fila = document.createElement('div');
            fila.id = 'destinatario-' + persona.valor;
            fila.className = 'mensajeria-resultado d-flex align-items-center p-2 border-bottom';
            fila.tabIndex = -1;
            fila.setAttribute('role', 'option');
            fila.setAttribute('aria-selected', 'false');
            fila.appendChild(avatar(persona));
            const texto = document.createElement('div');
            texto.className = 'mensajeria-nombre';
            texto.textContent = persona.nombre;
            const roles = document.createElement('small');
            roles.className = 'd-block text-muted';
            roles.textContent = persona.roles;
            texto.appendChild(roles);
            fila.appendChild(texto);
            fila.addEventListener('pointerdown', evento => {
                if (evento.pointerType === 'mouse') evento.preventDefault();
            });
            fila.addEventListener('click', () => seleccionar(persona));
            resultados.appendChild(fila);
        });
        resultados.scrollTop = 0;
        const paginas = Math.ceil(coincidencias.length / porPagina);
        document.getElementById('sin-destinatarios').hidden = coincidencias.length !== 0;
        document.getElementById('paginas-destinatarios').hidden = paginas <= 1;
        document.getElementById('pagina-destinatarios').textContent = (pagina + 1) + ' de ' + paginas;
        document.getElementById('destinatarios-anterior').disabled = pagina === 0;
        document.getElementById('destinatarios-siguiente').disabled = pagina + 1 >= paginas;
    }

    function abrir() {
        const consulta = normalizar(buscador.value.trim());
        coincidencias = datos.personas.filter(persona => !seleccion.has(persona.valor) &&
            normalizar(persona.nombre + ' ' + persona.roles).includes(consulta));
        pagina = 0;
        desplegable.hidden = false;
        buscador.setAttribute('aria-expanded', 'true');
        mostrarPagina();
    }

    function cambiarPagina(direccion) {
        buscador.focus();
        pagina += direccion;
        mostrarPagina();
    }

    buscador.addEventListener('focus', function () {
        if (desplegable.hidden) abrir();
    });
    buscador.addEventListener('click', function () {
        if (desplegable.hidden) abrir();
    });
    buscador.addEventListener('input', abrir);
    campo.addEventListener('click', function (evento) {
        if (evento.target === campo || evento.target.id === 'etiquetas-destinatarios') buscador.focus();
    });
    document.addEventListener('pointerdown', function (evento) {
        if (!campo.contains(evento.target) && !desplegable.contains(evento.target)) cerrar();
    });
    selector.addEventListener('focusout', function (evento) {
        if (!campo.contains(evento.relatedTarget) && !desplegable.contains(evento.relatedTarget)) cerrar();
    });
    desplegable.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            buscador.focus();
            cerrar();
        }
    });
    buscador.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape') {
            cerrar();
            return;
        }
        if (evento.key === 'Enter') {
            evento.preventDefault();
            if (!desplegable.hidden && activo >= 0) seleccionar(coincidencias[pagina * porPagina + activo]);
            return;
        }
        if (evento.key !== 'ArrowDown' && evento.key !== 'ArrowUp') return;
        evento.preventDefault();
        if (desplegable.hidden) abrir();
        if (!coincidencias.length) return;
        if (evento.key === 'ArrowDown') {
            if (activo + 1 < resultados.children.length) marcarActivo(activo + 1);
            else if ((pagina + 1) * porPagina < coincidencias.length) {
                cambiarPagina(1);
                marcarActivo(0);
            }
        } else if (activo > 0) {
            marcarActivo(activo - 1);
        } else if (activo === 0 && pagina > 0) {
            cambiarPagina(-1);
            marcarActivo(resultados.children.length - 1);
        } else {
            marcarActivo(resultados.children.length - 1);
        }
    });
    document.getElementById('destinatarios-anterior').addEventListener('click', () => cambiarPagina(-1));
    document.getElementById('destinatarios-siguiente').addEventListener('click', () => cambiarPagina(1));
    if (grupos) {
        grupos.addEventListener('change', function () {
            if (!grupos.value) return;
            seleccion.add(grupos.value);
            grupos.value = '';
            actualizar();
            cerrar();
        });
    }
    selector.closest('form').addEventListener('submit', function (evento) {
        if (evento.submitter && evento.submitter.hasAttribute('formaction')) return;
        const total = destinatariosUnicos().size;
        const grupal = Array.from(seleccion).some(valor => opciones.get(valor).integrantes);
        if ((total > 1 || grupal) && !window.confirm('¿Confirmás el envío a ' + total + ' destinatarios?')) {
            evento.preventDefault();
        }
    });
    actualizar();
});
