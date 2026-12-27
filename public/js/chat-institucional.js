(function () {
    'use strict';
    const raiz = document.getElementById('chat-institucional');
    if (!raiz) return;
    const porId = id => document.getElementById('chat-' + id);
    const lista = porId('lista'), historial = porId('historial'), formulario = porId('formulario');
    const contexto = raiz.dataset;
    let conversacion = null, generacion = 0, buscandoDestinatarios = false, consultando = false;
    let primero = 0, ultimo = 0, pendienteHasta = 0, envio = null, bloqueado = false, cargaInicial = false;
    let enviando = false, leyendo = false, versionLista = 0, etiqueta = null;
    const nodos = new Map();
    const activa = () => !bloqueado && !document.hidden && document.hasFocus();
    const alFinal = () => historial.scrollHeight - historial.scrollTop - historial.clientHeight < 40;
    const fecha = valor => valor ? new Date(valor).toLocaleString('es-AR', {day:'2-digit', month:'short', hour:'2-digit', minute:'2-digit'}) : '';
    const iniciales = nombre => nombre.split(/\s+/).slice(0, 2).map(palabra => palabra[0]).join('').toUpperCase();
    function elemento(etiqueta, clase, texto) {
        const nodo = document.createElement(etiqueta);
        nodo.className = clase || '';
        if (texto !== undefined) nodo.textContent = texto;
        return nodo;
    }
    function error(mensaje) {
        porId('error').textContent = mensaje;
        porId('error').classList.toggle('d-none', !mensaje);
    }
    async function solicitar(ruta, opciones = {}) {
        if (bloqueado) throw new Error('Actualizá la página para continuar.');
        const respuesta = await fetch(contexto.url + ruta, {...opciones, cache:'no-store', headers: {
            'Accept':'application/json', 'X-CSRF-TOKEN':contexto.csrf,
            'X-Context-School':contexto.school, 'X-Context-Role':contexto.role, 'X-Context-Token':contexto.token,
            ...opciones.headers
        }});
        if (respuesta.status === 304) return respuesta;
        if (!respuesta.ok || respuesta.redirected) {
            if ([401,403,409,419].includes(respuesta.status) || respuesta.redirected) {
                bloqueado = true;
                cerrar();
                lista.replaceChildren();
                actualizarCampana(null, Infinity);
                porId('buscar').value = '';
                porId('buscar').disabled = porId('nueva').disabled = true;
                throw new Error('Tu sesión o el contexto institucional cambiaron. Actualizá la página.');
            }
            const datos = await respuesta.json().catch(() => ({}));
            const fallo = new Error('No se pudo completar la solicitud. Volvé a intentar.');
            fallo.estado = respuesta.status;
            if (respuesta.status === 404) fallo.message = 'La conversación ya no está disponible.';
            if (respuesta.status === 422) fallo.message = datos.errors ? Object.values(datos.errors).flat().join(' ') : datos.message;
            if (respuesta.status === 429) fallo.message = 'Envío repetido o demasiado frecuente. Esperá unos segundos.';
            throw fallo;
        }
        return respuesta;
    }
    function seleccionar() {
        for (const boton of lista.querySelectorAll('button[data-id]')) {
            boton.setAttribute('aria-current', String(Number(boton.dataset.id) === conversacion));
        }
    }
    function cerrar() {
        generacion++;
        conversacion = null;
        seleccionar();
        cargaInicial = leyendo = enviando = false;
        envio = null;
        primero = ultimo = pendienteHasta = 0;
        nodos.clear();
        historial.replaceChildren(elemento('p','chat-vacio','Seleccioná una conversación.'));
        raiz.classList.remove('chat-abierto');
        formulario.reset();
        mostrarAdjuntos();
        porId('enviar').disabled = false;
        porId('recientes').classList.add('d-none');
        formulario.classList.add('d-none');
        porId('avatar').classList.add('d-none');
        porId('nombre').textContent = 'Mensajes';
        porId('rol').textContent = '';
    }
    function cambiarModo(nueva) {
        buscandoDestinatarios = nueva;
        porId('nueva').querySelector('span').textContent = nueva ? 'Volver' : 'Nueva';
        porId('nueva').querySelector('i').className = 'fas mr-1 ' + (nueva ? 'fa-arrow-left' : 'fa-plus');
        porId('buscar').value = '';
        porId('buscar').placeholder = nueva ? 'Buscar nombre o rol' : 'Buscar nombre o mensaje';
        porId('buscar').setAttribute('aria-label', porId('buscar').placeholder);
        lista.replaceChildren();
        etiqueta = null;
    }
    async function cargarLista() {
        const version = ++versionLista;
        const modo = buscandoDestinatarios;
        const q = porId('buscar').value;
        const ruta = (modo ? '/destinatarios' : '/conversaciones') + '?q=' + encodeURIComponent(q);
        const respuesta = await solicitar(ruta, {headers: etiqueta ? {'If-None-Match': etiqueta} : {}});
        if (respuesta.status === 304) return;
        const datos = await respuesta.json();
        if (version !== versionLista || modo !== buscandoDestinatarios || q !== porId('buscar').value || bloqueado) return;
        etiqueta = respuesta.headers.get('ETag');
        lista.replaceChildren();
        if (!datos.length) lista.append(elemento('p','p-3 text-muted',modo ? 'No hay destinatarios disponibles.' : 'No hay conversaciones.'));
        for (const fila of datos) {
            const persona = modo ? fila : fila.persona;
            const boton = elemento('button','btn btn-block m-0 p-3 border-bottom d-flex align-items-center');
            boton.type = 'button';
            if (!modo) boton.dataset.id = fila.id;
            boton.append(elemento('span','chat-avatar mr-2',iniciales(persona.nombre)));
            const texto = elemento('div','flex-grow-1 chat-resumen');
            texto.append(elemento('strong','d-block',persona.nombre), elemento('small','d-block text-muted',persona.rol));
            if (!modo) texto.append(elemento('small','d-block text-muted text-truncate',fila.ultimo), elemento('small','text-muted',fecha(fila.fecha)));
            boton.append(texto);
            if (fila.pendientes) boton.append(elemento('span','badge badge-primary ml-2',String(fila.pendientes)));
            boton.addEventListener('click', async () => {
                try {
                    let id = fila.id;
                    if (modo) {
                        boton.disabled = true;
                        const respuesta = await solicitar('/conversaciones',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({destinatario:id})});
                        id = (await respuesta.json()).id;
                        if (!boton.isConnected) return;
                        cambiarModo(false);
                    }
                    await abrir(id);
                } catch (e) { error(e.message); }
                finally { boton.disabled = false; }
            });
            lista.append(boton);
        }
        seleccionar();
    }
    function mensaje(datos) {
        const fila = elemento('div','chat-burbuja mb-2 ' + (datos.propio ? 'chat-propio' : 'mr-auto'));
        if (datos.contenido !== null) fila.append(elemento('div','chat-texto',datos.contenido));
        for (const adjunto of datos.adjuntos) {
            const enlace = elemento('a','d-block mt-2',adjunto.nombre);
            enlace.href = adjunto.url;
            if (adjunto.imagen) {
                const imagen = elemento('img','chat-imagen mt-2');
                imagen.src = adjunto.url + '?imagen=1';
                imagen.alt = adjunto.nombre;
                imagen.loading = 'lazy';
                enlace.prepend(imagen);
            }
            fila.append(enlace);
        }
        const pie = elemento('small','text-muted d-block text-right mt-1',fecha(datos.fecha));
        if (datos.propio) {
            const lectura = elemento('span','ml-2',datos.leido ? 'Leído' : 'Enviado');
            pie.append(lectura);
            if (!datos.leido) nodos.set(datos.id, lectura);
        }
        fila.append(pie);
        return fila;
    }
    function actualizarCampana(id, hasta) {
        const menu = document.querySelector('[aria-labelledby="notifDropdown"]');
        if (!menu) return;
        const centro = menu.querySelector('.notif-center');
        const selector = id === null ? '[data-notificacion-institucional]' : '[data-chat-conversacion]';
        for (const aviso of centro.querySelectorAll(selector)) {
            if (id === null || (Number(aviso.dataset.chatConversacion) === id && Number(aviso.dataset.chatMensaje) <= hasta)) aviso.remove();
        }
        const cantidad = centro.querySelectorAll('a[href]').length;
        const indicador = document.querySelector('#notifDropdown .notification');
        if (indicador) {
            indicador.textContent = cantidad;
            indicador.classList.toggle('d-none', !cantidad);
        }
        menu.querySelector('.dropdown-title').textContent = 'Tienes ' + cantidad + ' nuevas notificaciones';
        if (!cantidad && !centro.children.length) centro.append(elemento('a','dropdown-item text-muted','No hay notificaciones'));
    }
    function verificarAcceso(fallo, version) {
        if (fallo.estado === 404 && version === generacion) {
            const boton = lista.querySelector('[data-id="' + conversacion + '"]');
            if (boton) boton.remove();
            versionLista++;
            etiqueta = null;
            actualizarCampana(conversacion, Infinity);
            cerrar();
        }
    }
    async function marcarLeido() {
        if (!pendienteHasta || !conversacion || leyendo || !activa() || !alFinal()) return;
        const id = conversacion, version = generacion, hasta = pendienteHasta;
        leyendo = true;
        try {
            await solicitar('/' + id + '/lectura',{method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({hasta})});
            actualizarCampana(id, hasta);
            if (version !== generacion) return;
            if (pendienteHasta === hasta) {
                pendienteHasta = 0;
                porId('recientes').classList.add('d-none');
            } else if (pendienteHasta > hasta) {
                leyendo = false;
                await marcarLeido();
            }
            return true;
        } catch (e) {
            verificarAcceso(e, version);
            throw e;
        } finally {
            if (version === generacion) leyendo = false;
        }
    }
    async function cargarMensajes(modo) {
        const id = conversacion, version = generacion;
        if (!id) return;
        let datos;
        const mensajes = [];
        let cursor = ultimo;
        try {
            do {
                const ruta = '/' + id + '/mensajes' + (modo === 'antes' ? '?antes=' + primero : modo === 'despues' ? '?despues=' + cursor : '');
                datos = await (await solicitar(ruta)).json();
                if (version !== generacion || bloqueado) return;
                mensajes.push(...datos.mensajes);
                if (modo !== 'despues' || !datos.mas || !datos.mensajes.length) break;
                const siguiente = datos.mensajes[datos.mensajes.length - 1].id;
                if (siguiente <= cursor) break;
                cursor = siguiente;
            } while (cursor > ultimo);
        }
        catch (e) { verificarAcceso(e, version); throw e; }
        porId('nombre').textContent = datos.persona.nombre;
        porId('rol').textContent = datos.persona.rol;
        porId('avatar').textContent = iniciales(datos.persona.nombre);
        porId('avatar').classList.remove('d-none');
        if (modo === 'inicial') formulario.classList.remove('d-none');
        const altura = historial.scrollHeight;
        const seguir = alFinal();
        const fragmento = document.createDocumentFragment();
        for (const dato of mensajes) {
            if (modo === 'despues' && dato.id <= ultimo) continue;
            fragmento.append(mensaje(dato));
            if (!dato.propio && !dato.leido) pendienteHasta = Math.max(pendienteHasta, dato.id);
            primero = primero ? Math.min(primero,dato.id) : dato.id;
            ultimo = Math.max(ultimo,dato.id);
        }
        if (modo === 'antes' || modo === 'inicial') {
            const anterior = porId('anteriores');
            if (anterior) anterior.remove();
            if (datos.mas) {
                const boton = elemento('button','btn btn-link btn-sm mb-2','Cargar mensajes anteriores');
                boton.id = 'chat-anteriores';
                boton.onclick = async () => {
                    boton.disabled = true;
                    try { await cargarMensajes('antes'); } catch(e) { error(e.message); }
                    finally { boton.disabled = false; }
                };
                fragmento.prepend(boton);
            }
            historial.prepend(fragmento);
        } else historial.append(fragmento);
        for (const [mensajeId, nodo] of nodos) {
            if (mensajeId <= datos.leido_hasta) {
                nodo.textContent = 'Leído';
                nodos.delete(mensajeId);
            }
        }
        if (modo === 'antes') historial.scrollTop += historial.scrollHeight - altura;
        else if (modo === 'inicial' || seguir) {
            historial.scrollTop = historial.scrollHeight;
            let posicion = historial.scrollTop;
            for (const imagen of historial.querySelectorAll('img:not([data-scroll])')) {
                imagen.dataset.scroll = '1';
                imagen.addEventListener('load', () => {
                    if (version === generacion && Math.abs(historial.scrollTop - posicion) < 2) {
                        historial.scrollTop = historial.scrollHeight;
                        posicion = historial.scrollTop;
                    }
                }, {once: true});
            }
        }
        if (pendienteHasta && !alFinal()) porId('recientes').classList.remove('d-none');
        if (modo !== 'antes') await marcarLeido();
    }
    historial.onscroll = async () => {
        if (!alFinal() || cargaInicial) return;
        try {
            if (await marcarLeido() && !buscandoDestinatarios) await cargarLista();
        } catch (e) { error(e.message); }
    };
    porId('recientes').onclick = () => {
        historial.scrollTop = historial.scrollHeight;
    };
    async function abrir(id) {
        if (bloqueado) return;
        if (conversacion === id && !formulario.classList.contains('d-none')) return cargarLista();
        error('');
        cerrar();
        conversacion = id;
        seleccionar();
        historial.replaceChildren();
        raiz.classList.add('chat-abierto');
        const version = generacion;
        cargaInicial = true;
        try {
            await cargarMensajes('inicial');
        } catch (e) {
            if (version === generacion) cerrar();
            error(e.message);
        } finally {
            if (version === generacion) cargaInicial = false;
        }
        if (!bloqueado && !buscandoDestinatarios) await cargarLista();
    }
    porId('volver').onclick = cerrar;
    porId('nueva').onclick = async () => {
        cambiarModo(!buscandoDestinatarios);
        porId('buscar').focus();
        try { await cargarLista(); } catch(e) { error(e.message); }
    };
    let demora;
    porId('buscar').oninput = () => {
        clearTimeout(demora);
        demora = setTimeout(() => cargarLista().catch(e => error(e.message)), 300);
    };
    function mostrarAdjuntos() {
        const archivos = Array.from(porId('adjuntos').files);
        porId('archivos').textContent = archivos.map(archivo => archivo.name).join(', ');
        porId('seleccion').classList.toggle('d-none', !archivos.length);
        porId('seleccion').classList.toggle('d-flex', !!archivos.length);
        envio = null;
    }
    porId('adjuntos').onchange = mostrarAdjuntos;
    porId('quitar').onclick = () => {
        porId('adjuntos').value = '';
        mostrarAdjuntos();
        porId('contenido').focus();
    };
    porId('contenido').oninput = () => { envio = null; };
    formulario.onsubmit = async evento => {
        evento.preventDefault();
        if (enviando || bloqueado || !conversacion || cargaInicial) return;
        if (!porId('contenido').value.trim() && !porId('adjuntos').files.length) {
            error('Ingresá un mensaje o un adjunto.');
            return;
        }
        if (porId('adjuntos').files.length > 5 || Array.from(porId('adjuntos').files).some(archivo => archivo.size > 10 * 1024 * 1024)) {
            error('Podés adjuntar hasta cinco archivos de 10 MB cada uno.');
            return;
        }
        enviando = true;
        const id = conversacion, version = generacion;
        const datos = new FormData(formulario);
        if (!porId('adjuntos').files.length) datos.delete('adjuntos[]');
        if (!envio) {
            const bytes = crypto.getRandomValues(new Uint8Array(16));
            bytes[6] = (bytes[6] & 15) | 64;
            bytes[8] = (bytes[8] & 63) | 128;
            const hex = Array.from(bytes, byte => byte.toString(16).padStart(2,'0')).join('');
            envio = hex.slice(0,8)+'-'+hex.slice(8,12)+'-'+hex.slice(12,16)+'-'+hex.slice(16,20)+'-'+hex.slice(20);
        }
        const intento = envio;
        datos.set('envio_id',intento);
        porId('enviar').disabled = true;
        try {
            await solicitar('/' + id + '/mensajes',{method:'POST',body:datos});
            if (version === generacion) {
                if (intento === envio) {
                    formulario.reset();
                    mostrarAdjuntos();
                }
                error('');
                await cargarMensajes('despues');
                if (version === generacion) historial.scrollTop = historial.scrollHeight;
            }
            if (!buscandoDestinatarios && !bloqueado) await cargarLista();
        } catch(e) {
            verificarAcceso(e, version);
            error(e.message);
        } finally {
            if (version === generacion) {
                enviando = false;
                porId('enviar').disabled = false;
            }
        }
    };
    async function actualizar() {
        if (consultando || enviando || cargaInicial || !activa()) return;
        consultando = true;
        try {
            if (conversacion) await cargarMensajes('despues');
            if (!buscandoDestinatarios && activa() && !enviando) await cargarLista();
        } catch(e) { error(e.message); }
        finally { consultando = false; }
    }
    const inicio = contexto.conversacion ? abrir(Number(contexto.conversacion)) : cargarLista();
    inicio.catch(e => error(e.message));
    setInterval(actualizar, 12000);
    window.addEventListener('focus',actualizar);
    document.addEventListener('visibilitychange',actualizar);
})();
