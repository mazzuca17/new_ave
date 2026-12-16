(function () {
    const contexto = Object.freeze(Object.assign({}, document.currentScript.dataset));
    const campos = {
        context_school_id: contexto.school,
        context_role_id: contexto.role,
        context_token: contexto.token
    };
    const cabeceras = {
        'X-Context-School': contexto.school,
        'X-Context-Role': contexto.role,
        'X-Context-Token': contexto.token
    };

    function esEscrituraLocal(url, metodo) {
        return new URL(url, document.baseURI).origin === window.location.origin
            && !['GET', 'HEAD', 'OPTIONS'].includes((metodo || 'GET').toUpperCase());
    }

    function prepararFormulario(formulario) {
        if (!esEscrituraLocal(formulario.action, formulario.method)) return;
        Object.keys(campos).forEach(function (nombre) {
            if (!formulario.querySelector('[name="' + nombre + '"]')) {
                const campo = document.createElement('input');
                campo.type = 'hidden';
                campo.name = nombre;
                campo.value = campos[nombre];
                formulario.appendChild(campo);
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(prepararFormulario);
    });
    document.addEventListener('submit', function (evento) {
        prepararFormulario(evento.target);
    }, true);

    const abrir = XMLHttpRequest.prototype.open;
    const enviar = XMLHttpRequest.prototype.send;
    const establecerCabecera = XMLHttpRequest.prototype.setRequestHeader;
    const solicitudes = new WeakMap();

    XMLHttpRequest.prototype.open = function (metodo, url) {
        const resultado = abrir.apply(this, arguments);
        solicitudes.set(this, { escritura: esEscrituraLocal(url, metodo), cabeceras: new Set() });
        return resultado;
    };
    XMLHttpRequest.prototype.setRequestHeader = function (nombre, valor) {
        const solicitud = solicitudes.get(this);
        if (solicitud) solicitud.cabeceras.add(nombre.toLowerCase());
        return establecerCabecera.call(this, nombre, valor);
    };
    XMLHttpRequest.prototype.send = function () {
        const solicitud = solicitudes.get(this);
        if (solicitud && solicitud.escritura) {
            Object.keys(cabeceras).forEach((nombre) => {
                if (!solicitud.cabeceras.has(nombre.toLowerCase())) {
                    establecerCabecera.call(this, nombre, cabeceras[nombre]);
                }
            });
        }
        return enviar.apply(this, arguments);
    };

    const fetchOriginal = window.fetch;
    if (fetchOriginal) {
        window.fetch = function (recurso, opciones) {
            const solicitud = recurso instanceof Request ? recurso : null;
            const configuracion = Object.assign({}, opciones);
            if (esEscrituraLocal(solicitud ? solicitud.url : recurso,
                configuracion.method || (solicitud && solicitud.method))) {
                const headers = new Headers(configuracion.headers || (solicitud && solicitud.headers));
                Object.keys(cabeceras).forEach(function (nombre) {
                    if (!headers.has(nombre)) headers.set(nombre, cabeceras[nombre]);
                });
                configuracion.headers = headers;
            }
            return fetchOriginal.call(this, recurso, configuracion);
        };
    }
})();
