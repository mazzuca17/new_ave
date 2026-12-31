$(function () {
    const formulario = document.querySelector('#editor form');
    const preguntas = document.querySelector('#preguntas');
    const asignacion = document.querySelector('#asignacion');
    const versiones = document.querySelector('#versiones');
    let historial;
    const editor = $('#editor');
    const panel = document.querySelector('#confirmacion-editor');
    const guardar = formulario.querySelector('[type=submit]');
    let inicial;
    let salir = false;

    function confirmarEditor(mensaje, accion, ejecutar) {
        const anterior = document.activeElement;
        panel.querySelector('p').textContent = mensaje;
        const aceptar = panel.querySelector('.aceptar');
        aceptar.textContent = accion;
        const volver = panel.querySelector('.volver');
        function mostrar(visible) {
            panel.hidden = !visible;
            formulario.querySelector('nav').inert = visible;
            formulario.querySelector('.modal-body').inert = visible;
            guardar.hidden = visible;
            formulario.querySelector('[data-dismiss]').hidden = visible;
        }
        volver.onclick = () => {
            mostrar(false);
            anterior.focus();
        };
        aceptar.onclick = () => {
            mostrar(false);
            ejecutar();
        };
        mostrar(true);
        volver.focus();
    }

    function estado() {
        return JSON.stringify([asignacion.value, Array.from(new FormData(formulario)), leerPreguntas()]);
    }

    editor.on('hide.bs.modal', evento => {
        if (salir) return;
        const entradaInvalida = Array.from(formulario.querySelectorAll('[type=number]')).some(campo => campo.validity.badInput);
        if (!panel.hidden || inicial !== estado() || entradaInvalida) {
            evento.preventDefault();
            if (panel.hidden) confirmarEditor('Hay cambios sin guardar. ¿Querés descartarlos?', 'Descartar cambios', () => {
                salir = true;
                editor.modal('hide');
            });
        }
    });

    function expandir(pregunta, visible) {
        const boton = pregunta.querySelector('.contraer');
        boton.textContent = visible ? 'Contraer' : 'Expandir';
        boton.setAttribute('aria-expanded', visible);
        pregunta.querySelector('.detalle-pregunta').hidden = !visible;
    }

    function identificarOpciones(pregunta) {
        const opciones = pregunta.querySelector('.opciones');
        opciones.querySelectorAll(".opcion").forEach((opcion, indice) => {
            const letra = String.fromCharCode(65 + indice);
            opcion.querySelector('.letra').textContent = letra;
            opcion.querySelector('input').setAttribute('aria-label', 'Respuesta correcta ' + letra);
            opcion.querySelector('.form-control').setAttribute('aria-label', 'Opción ' + letra);
            opcion.querySelector('.quitar').setAttribute('aria-label', 'Quitar opción ' + letra);
        });
        pregunta.querySelector('.agregar-opcion').disabled = opciones.querySelectorAll(".opcion").length >= 20;
    }

    function agregarOpcion(pregunta, texto = '', correcta = false) {
        const opcion = document.querySelector('#opcion').content.firstElementChild.cloneNode(true);
        const radio = opcion.querySelector('input');
        radio.name = pregunta.dataset.grupo;
        radio.checked = correcta;
        opcion.querySelector('.form-control').value = texto;
        opcion.querySelector('.quitar').onclick = () => {
            if (opcion.nextElementSibling?.classList.contains('invalid-feedback')) opcion.nextElementSibling.remove();
            opcion.remove();
            identificarOpciones(pregunta);
            marcarErrores();
        };
        pregunta.querySelector('.opciones').append(opcion);
        identificarOpciones(pregunta);
    }

    let grupo = 0;
    function agregarPregunta(datos = {}, anterior = null) {
        const pregunta = document.querySelector('#pregunta').content.firstElementChild.cloneNode(true);
        pregunta.dataset.grupo = 'opcion' + ++grupo;
        pregunta.querySelector('textarea').value = datos.enunciado ?? '';
        pregunta.querySelector('[type=number]').value = datos.puntaje ?? 1;
        pregunta.querySelector('.agregar-opcion').onclick = () => {
            agregarOpcion(pregunta);
            pregunta.querySelector('.opciones').lastElementChild.querySelector('.form-control').focus();
        };
        pregunta.querySelector('.contraer').onclick = () => expandir(pregunta, pregunta.querySelector('.detalle-pregunta').hidden);
        pregunta.querySelector('.subir').onclick = () => {
            pregunta.previousElementSibling.before(pregunta);
            numerar();
        };
        pregunta.querySelector('.bajar').onclick = () => {
            pregunta.nextElementSibling.after(pregunta);
            numerar();
        };
        pregunta.querySelector('.duplicar').onclick = () => agregarPregunta(leerPregunta(pregunta), pregunta);
        pregunta.querySelector('.quitar').onclick = () => {
            const quitar = () => {
                pregunta.remove();
                numerar();
                marcarErrores();
                document.querySelector('#agregar').focus();
            };
            const datos = leerPregunta(pregunta);
            if (datos.enunciado || datos.opciones.some(Boolean) || datos.correcta !== null || datos.puntaje !== '1') {
                confirmarEditor('¿Querés eliminar la pregunta ' + (Array.from(preguntas.children).indexOf(pregunta) + 1) +
                    ' y sus opciones?', 'Eliminar pregunta', quitar);
            } else quitar();
        };
        if (anterior) anterior.after(pregunta);
        else preguntas.append(pregunta);
        (datos.opciones ?? ['', '']).forEach((texto, i) => agregarOpcion(pregunta, texto, datos.correcta != null && i === Number(datos.correcta)));
        numerar();
        return pregunta;
    }

    function numerar() {
        Array.from(preguntas.children).forEach((pregunta, i) => {
            pregunta.querySelector('legend').textContent = 'Pregunta ' + (i + 1);
            pregunta.querySelector('.subir').disabled = i === 0;
            pregunta.querySelector('.bajar').disabled = i === preguntas.children.length - 1;
            pregunta.querySelector('.duplicar').disabled = preguntas.children.length >= 100;
        });
        editor.find('#agregar, .agregar').prop('disabled', preguntas.children.length >= 100);
        actualizarResumen();
    }

    function puntajeTotal(lista) {
        const total = lista.reduce((suma, pregunta) => suma + Math.round(pregunta.puntaje * 100), 0);
        return (total / 100).toLocaleString('es-AR');
    }

    function actualizarResumen() {
        const lista = leerPreguntas();
        document.querySelector('#resumen').textContent = lista.length + (lista.length === 1 ? ' pregunta' : ' preguntas') +
            ' · Puntaje total ' + puntajeTotal(lista);
    }

    editor.find('#agregar, .agregar').on('click', () => agregarPregunta().querySelector('textarea').focus());

    $('#editor').on('show.bs.modal', function (evento) {
        formulario.reset();
        document.querySelector('#previa').replaceChildren();
        salir = false;
        guardar.disabled = false;
        editor.find('[href="#configuracion"]').tab('show');
        this.querySelector('.modal-body').scrollTop = 0;
        preguntas.replaceChildren();
        formulario.querySelectorAll('.invalid-feedback').forEach(error => error.remove());
        formulario.querySelectorAll('.is-invalid').forEach(campo => campo.classList.remove('is-invalid'));
        const recuperar = !evento.relatedTarget && borrador;
        const id = recuperar ? borrador.id : evento.relatedTarget.dataset.id;
        document.querySelector('#titulo-editor').textContent = id ? 'Editar evaluación' : 'Nueva evaluación';
        const version = recuperar ? borrador.version : id ? Math.max(...Object.keys(evaluacionesOnline[id])) : '';
        formulario.elements.id.value = id || '';
        formulario.elements.version.value = version;
        if (!id && !recuperar) {
            agregarPregunta();
            inicial = estado();
            marcarErrores();
            return;
        }
        const datos = recuperar ? borrador : evaluacionesOnline[id][version];
        asignacion.value = datos.materia_ciclo + '-' + datos.periodo;
        formulario.querySelectorAll('input[name], textarea[name]').forEach(campo => {
            if (campo.type === 'checkbox') campo.checked = Number(datos[campo.name]) === 1;
            else if (campo.type !== 'hidden') campo.value = datos[campo.name] ?? '';
        });
        const lista = recuperar ? JSON.parse(datos.cuestionario) : datos.preguntas;
        lista.forEach(datos => agregarPregunta(datos));
        inicial = recuperar ? null : estado();
        if (recuperar) mostrarErrores();
        marcarErrores();
    });

    function mostrarErrores() {
        Object.entries(erroresEvaluacion).forEach(([clave, mensajes]) => {
            let [, indice, nombre, opcion] = clave.split('.');
            if (clave === 'opciones' || clave === 'correcta') {
                const numero = mensajes[0].match(/^Pregunta (\d+)/);
                if (numero) {
                    indice = Number(numero[1]) - 1;
                    nombre = clave;
                }
            }
            const pregunta = preguntas.children[indice];
            let campo = formulario.querySelector('[name="' + clave + '"]:not([type=hidden])');
            if (clave === 'materia_ciclo' || clave === 'periodo') campo = asignacion;
            if (pregunta) {
                const opciones = pregunta.querySelector('.opciones');
                campo = {
                    enunciado: pregunta.querySelector('textarea'),
                    puntaje: pregunta.querySelector('[type=number]'),
                    correcta: opciones,
                    opciones: opciones.querySelectorAll(".opcion")[opcion] || opciones
                }[nombre];
            }
            const error = document.createElement('div');
            error.className = 'invalid-feedback';
            error.textContent = mensajes.join(' ');
            if (campo) {
                campo.classList.add('is-invalid');
                const destino = campo.closest('label') || campo;
                destino.after(error);
                error.campo = campo;
            } else {
                document.querySelector(clave.startsWith('cuestionario') || clave.startsWith('preguntas') ? '#edicion-preguntas' : '#errores-editor').prepend(error);
            }
        });
    }

    function marcarErrores() {
        formulario.querySelectorAll('.tab-pane').forEach(pestaña => {
            const error = pestaña.querySelector('.invalid-feedback, :invalid');
            const enlace = formulario.querySelector('[href="#' + pestaña.id + '"]');
            enlace.classList.toggle('con-error', Boolean(error));
            enlace.setAttribute('aria-invalid', Boolean(error));
        });
    }

    function enfocarError() {
        const error = formulario.querySelector('.invalid-feedback, :invalid');
        if (!error) return;
        const campo = error.campo || error;
        const pregunta = campo.closest('fieldset');
        if (pregunta) expandir(pregunta, true);
        const enlace = editor.find('[href="#' + error.closest('.tab-pane').id + '"]');
        enlace.tab('show');
        const control = campo.matches('input, textarea, select') ? campo : campo.querySelector('input') || enlace[0];
        control.focus();
        error.scrollIntoView({ block: 'center' });

    }

    editor.find('[data-toggle=tab]').on('shown.bs.tab', function () {
        formulario.querySelector('.modal-body').scrollTop = 0;
        marcarErrores();
        if (this.hash === '#previa') {
            const datos = Object.fromEntries(new FormData(formulario));
            datos.preguntas = leerPreguntas();
            renderizar(datos, document.querySelector('#previa'));
        }
    });

    formulario.addEventListener('input', evento => {
        const campo = evento.target;
        if (campo.closest('#previa')) return;
        for (const error of formulario.querySelectorAll('.invalid-feedback')) {
            if (error.campo?.contains(campo)) {
                error.campo.classList.remove('is-invalid');
                error.remove();
            }
        }
        if (campo.type === 'number') actualizarResumen();
        marcarErrores();
    });

    if (borrador) editor.one('shown.bs.modal', enfocarError).modal('show');

    function leerPregunta(pregunta) {
        const datos = {
            enunciado: pregunta.querySelector('textarea').value,
            puntaje: pregunta.querySelector('[type=number]').value || null,
            opciones: Array.from(pregunta.querySelectorAll('.opciones .form-control'), campo => campo.value),
            correcta: Array.from(pregunta.querySelectorAll('[type=radio]')).findIndex(radio => radio.checked)
        };
        if (datos.correcta < 0) datos.correcta = null;
        return datos;
    }

    function leerPreguntas() {
        return Array.from(preguntas.children, leerPregunta);
    }

    formulario.onsubmit = () => {
        if (guardar.disabled || !panel.hidden) return false;
        formulario.querySelectorAll(':invalid').forEach(campo => {
            if (campo.classList.contains('is-invalid')) return;
            campo.classList.add('is-invalid');
            const error = document.createElement('div');
            error.className = 'invalid-feedback';
            error.campo = campo;
            error.textContent = campo.validity.valueMissing ? 'Completá este campo.' :
                campo.name === 'intentos' ? 'Ingresá entre 1 y 100 intentos.' :
                campo.name === 'duracion' ? 'Ingresá entre 1 y 525600 minutos.' :
                campo.closest('fieldset') ? 'Ingresá un puntaje entre 0,01 y 9999,99 con hasta dos decimales.' :
                'Revisá el valor ingresado.';
            campo.after(error);
        });
        marcarErrores();
        if (formulario.querySelector(':invalid')) {
            enfocarError();
            return false;
        }
        guardar.disabled = true;
        const [materia, periodo] = asignacion.value.split('-');
        formulario.elements.materia_ciclo.value = materia;
        formulario.elements.periodo.value = periodo;
        formulario.elements.cuestionario.value = JSON.stringify(leerPreguntas());
    };

    $('#vista').on('show.bs.modal', function (evento) {
        this.querySelector('.modal-body').scrollTop = 0;
        historial = evaluacionesOnline[evento.relatedTarget.dataset.id];
        versiones.replaceChildren();
        Object.keys(historial).reverse().forEach(version => versiones.add(new Option(version, version)));
        versiones.onchange();
    });

    versiones.onchange = () => {
        const datos = historial[versiones.value];
        renderizar(datos, document.querySelector('#contenido'));
    };

    function renderizar(datos, contenido) {
        contenido.replaceChildren();
        const agregar = (etiqueta, texto) => {
            const elemento = document.createElement(etiqueta);
            elemento.textContent = texto;
            contenido.append(elemento);
        };
        agregar('h5', datos.titulo);
        agregar('p', datos.instrucciones);
        agregar('p', (datos.duracion ? datos.duracion + ' min' : 'Sin límite de tiempo') +
            ' · Intentos permitidos ' + datos.intentos + ' · Preguntas ' + datos.preguntas.length +
            ' · Puntaje total ' + puntajeTotal(datos.preguntas));
        datos.preguntas.forEach((pregunta, i) => {
            const bloque = document.createElement('fieldset');
            bloque.className = 'bg-white border rounded p-3 mb-3';
            const titulo = document.createElement('legend');
            titulo.className = 'h6 w-auto px-2';
            titulo.textContent = 'Pregunta ' + (i + 1) + ' · ' + (pregunta.puntaje ?? '—') + (Number(pregunta.puntaje) === 1 ? ' punto' : ' puntos');
            bloque.append(titulo);
            const enunciado = document.createElement('p');
            enunciado.textContent = pregunta.enunciado || 'Sin enunciado';
            bloque.append(enunciado);
            pregunta.opciones.forEach((opcion, indice) => {
                const etiqueta = document.createElement('label');
                etiqueta.className = 'd-block';
                const radio = document.createElement('input');
                radio.type = 'radio';
                radio.name = contenido.id + '-' + i;
                if (contenido.id === 'previa') radio.setAttribute('form', 'vista');
                etiqueta.append(radio, ' ' + String.fromCharCode(65 + indice) + '. ', opcion || 'Sin texto');
                if (pregunta.correcta != null && indice === Number(pregunta.correcta)) {
                    const marca = document.createElement('small');
                    marca.className = 'text-muted ml-2';
                    marca.textContent = '✓ Correcta';
                    etiqueta.append(marca);
                }
                bloque.append(etiqueta);
            });
            contenido.append(bloque);
        });
    }

    const mensajes = {
        Publicada: 'La evaluación estará disponible según las fechas configuradas. Una vez publicada, ya no podrás editar su contenido.',
        Cerrada: 'La evaluación dejará de admitir nuevos intentos.',
        Archivada: 'La evaluación quedará archivada de forma definitiva. Podrás consultar sus versiones, pero ya no podrás editarla ni publicarla.'
    };
    const confirmacion = $('#confirmacion');
    const confirmar = document.querySelector('#confirmar');
    $('#evaluaciones-online').on('click', 'button[name=estado]', function () {
        const accion = this;
        const formularioEstado = accion.form;
        confirmacion.find('h5').text(accion.textContent + ' evaluación');
        confirmacion.find('strong').text(formularioEstado.dataset.titulo);
        confirmacion.find('p').text(mensajes[accion.value]);
        confirmar.textContent = accion.textContent;
        confirmar.disabled = false;
        confirmar.onclick = () => {
            if (confirmar.disabled) return;
            confirmar.disabled = true;
            const estado = document.createElement('input');
            estado.type = 'hidden';
            estado.name = 'estado';
            estado.value = accion.value;
            formularioEstado.append(estado);
            formularioEstado.submit();
        };
        confirmacion.modal('show');
    });
});