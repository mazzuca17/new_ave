function iniciarCalificaciones(contextos, contexto, escala, esquemas, rutas) {
    const buscar = selector => document.querySelector(selector);
    const campos = ['ciclo_id', 'curso_id', 'materia_ciclo', 'periodo_id'];
    const nombres = ['ciclo', 'curso', 'materia', 'periodo'];

    function opciones(indice) {
        const selector = buscar('#' + campos[indice]);
        const disponibles = contextos.filter(fila => campos.slice(0, indice).every(campo =>
            String(fila[campo]) === buscar('#' + campo).value));
        const valores = new Map(disponibles.map(fila => [fila[campos[indice]], fila[nombres[indice]]]));
        selector.replaceChildren(new Option('Seleccioná', ''));
        valores.forEach((nombre, id) => selector.add(new Option(nombre, id)));
        selector.disabled = !valores.size;
        if (valores.size === 1) selector.value = valores.keys().next().value;
    }

    if (!contextos.length) return;
    campos.forEach((campo, indice) => {
        opciones(indice);
        const selector = buscar('#' + campo);
        if (contexto) selector.value = contexto[campo];
        selector.onchange = () => campos.forEach((_, i) => {
            if (i > indice) opciones(i);
        });
    });
    if (!contexto) return;

    const celdas = Array.from(document.querySelectorAll('#planilla input'));
    const guardar = buscar('#guardar');
    const cambios = new Set();
    const mensaje = buscar('#mensaje');
    const esquema = buscar('#esquema');
    let ocupado = false;

    function avisar(destino, texto, error = true) {
        destino.className = texto ? 'alert alert-' + (error ? 'danger' : 'success') : '';
        destino.textContent = texto;
    }

    function actualizarBotones() {
        if (guardar) guardar.disabled = ocupado || !cambios.size;
        document.querySelectorAll('.modal button[type=submit], .modal form button:not([type])')
            .forEach(boton => boton.disabled = ocupado);
        celdas.forEach(celda => celda.readOnly = ocupado);
    }

    async function enviar(url, datos, destino, aceptar, rechazar) {
        if (ocupado) return;
        ocupado = true;
        actualizarBotones();
        avisar(destino, '');
        try {
            const respuesta = await fetch(url, {
                method: 'POST',
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': rutas.token},
                body: JSON.stringify({materia_ciclo: contexto.materia_ciclo, periodo: contexto.periodo_id, ...datos})
            });
            const resultado = await respuesta.json();
            if (respuesta.ok) {
                aceptar(resultado);
            } else {
                if (rechazar) rechazar(resultado.errors || {});
                avisar(destino, Object.values(resultado.errors || {}).flat().join(' ') ||
                    resultado.message || 'No se pudo guardar. Revisá el contexto institucional.');
            }
        } catch {
            avisar(destino, 'No se pudo confirmar el guardado. Revisá la conexión y verificá los datos antes de reintentar.');
        } finally {
            ocupado = false;
            actualizarBotones();
        }
    }

    window.addEventListener('beforeunload', evento => {
        const pendiente = buscar('#individual.show') && (buscar('#valor').value !== actual().value ||
            buscar('#observaciones').value !== actual().dataset.observaciones);
        if (!cambios.size && !ocupado && !pendiente && !buscar('#evaluacion.show #nombre')?.value) return;
        evento.preventDefault();
        evento.returnValue = '';
    });

    if (esquema && (escala || Object.keys(esquemas).length)) {
        const criterio = buscar('#criterio');
        esquema.onchange = () => {
            const criterios = (escala || esquemas[esquema.value]).criterios;
            criterio.replaceChildren(...criterios.map(nombre => new Option(nombre, nombre)));
            buscar('#criterios').hidden = !criterios.length;
        };
        esquema.onchange();
        buscar('#evaluacion form').onsubmit = evento => {
            evento.preventDefault();
            if (cambios.size) {
                avisar(buscar('#evaluacion [role=alert]'), 'Guardá primero los cambios de la planilla.');
                return;
            }
            enviar(rutas.evaluacion, {
                esquema: esquema.value, nombre: buscar('#nombre').value, criterio: criterio.value
            }, buscar('#evaluacion [role=alert]'), () => {
                ocupado = false;
                location.reload();
            });
        };
    }
    if (!guardar) return;

    function valido(valor) {
        if (escala.conceptos.length) return escala.conceptos.some(concepto => concepto.valor === valor);
        const numero = Number(valor.replace(',', '.'));
        return /^-?\d+([.,]\d{1,2})?$/.test(valor) && numero >= escala.minimo && numero <= escala.maximo;
    }

    function marcar(celda) {
        const modificada = celda.value !== celda.defaultValue;
        if (modificada) cambios.add(celda);
        else cambios.delete(celda);
        celda.classList.toggle('modificada', modificada);
        celda.classList.toggle('is-invalid', modificada && !valido(celda.value.trim()));
        guardar.disabled = !cambios.size;
    }

    function guardarNotas(lista, observaciones) {
        const individual = observaciones !== undefined;
        const notas = lista.map(celda => ({
            alumno: celda.dataset.alumno, evaluacion: celda.dataset.evaluacion,
            version: celda.dataset.version, valor: individual ? buscar('#valor').value : celda.value,
            observaciones
        }));
        enviar(rutas.guardar, {notas}, individual ? buscar('#individual [role=alert]') : mensaje, resultado => {
            lista.forEach((celda, indice) => {
                celda.value = notas[indice].valor.trim();
                celda.defaultValue = celda.value;
                celda.dataset.version = resultado.versiones[celda.dataset.alumno + '-' + celda.dataset.evaluacion];
                if (individual) celda.dataset.observaciones = observaciones;
                marcar(celda);
            });
            if (individual) $('#individual').modal('hide');
            avisar(mensaje, 'Calificaciones guardadas.', false);
        }, errores => {
            if (!individual) lista.forEach((celda, i) => {
                if (errores['notas.' + i + '.valor']) celda.classList.add('is-invalid');
            });
        });
    }

    guardar.onclick = () => guardarNotas(Array.from(cambios));
    const alumno = buscar('#alumno');
    const actividad = buscar('#actividad');
    const actual = () => celdas.find(celda => celda.dataset.alumno === alumno.value && celda.dataset.evaluacion === actividad.value);
    let anterior;
    function cargar() {
        anterior = actual();
        buscar('#valor').value = anterior.value;
        buscar('#observaciones').value = actual().dataset.observaciones;
        avisar(buscar('#individual [role=alert]'), '');
    }
    alumno.onchange = actividad.onchange = () => {
        if ((buscar('#valor').value !== anterior.value || buscar('#observaciones').value !== anterior.dataset.observaciones)
            && !confirm('Hay cambios sin guardar. ¿Querés descartarlos?')) {
            alumno.value = anterior.dataset.alumno;
            actividad.value = anterior.dataset.evaluacion;
            return;
        }
        cargar();
    };
    $('#individual').on('show.bs.modal', cargar);
    buscar('#individual form').onsubmit = evento => {
        evento.preventDefault();
        guardarNotas([actual()], buscar('#observaciones').value);
    };

    const columnas = buscar('#planilla tbody tr').cells.length - 1;
    let origen = 0;
    let seleccionando = false;
    function rango(fin) {
        const filas = [];
        const fila = i => Math.floor(i / columnas);
        const columna = i => i % columnas;
        for (let y = Math.min(fila(origen), fila(fin)); y <= Math.max(fila(origen), fila(fin)); y++) {
            const valores = [];
            for (let x = Math.min(columna(origen), columna(fin)); x <= Math.max(columna(origen), columna(fin)); x++) {
                valores.push(celdas[y * columnas + x]);
            }
            filas.push(valores);
        }
        return filas;
    }

    celdas.forEach((celda, indice) => {
        celda.oninput = () => marcar(celda);
        celda.onfocus = () => {
            if (!seleccionando) origen = indice;
            celdas.forEach(c => c.classList.remove('seleccionada'));
            if (seleccionando) rango(indice).flat().forEach(c => c.classList.add('seleccionada'));
            celda.select();
        };
        celda.onkeydown = evento => {
            const pasos = {ArrowUp: -columnas, ArrowDown: columnas, ArrowLeft: -1, ArrowRight: 1,
                Enter: evento.shiftKey ? -columnas : columnas, Tab: evento.shiftKey ? -1 : 1};
            const paso = pasos[evento.key];
            if (!paso) return;
            const destino = celdas[indice + paso];
            if (!destino && evento.key === 'Tab') return;
            evento.preventDefault();
            if (!destino || (['ArrowLeft', 'ArrowRight'].includes(evento.key) &&
                Math.floor(indice / columnas) !== Math.floor((indice + paso) / columnas))) return;
            seleccionando = evento.shiftKey && evento.key.startsWith('Arrow');
            destino.focus();
            seleccionando = false;
        };
        celda.oncopy = evento => {
            evento.preventDefault();
            evento.clipboardData.setData('text/plain', rango(indice).map(fila => fila.map(c => c.value).join('\t')).join('\r\n'));
        };
        celda.onpaste = evento => {
            evento.preventDefault();
            if (ocupado) return;
            const texto = evento.clipboardData.getData('text/plain').replace(/\r?\n$/, '');
            const filas = texto.split(/\r\n|\r|\n/).map(fila => fila.split('\t'));
            if (filas.some((fila, y) => indice + y * columnas >= celdas.length || indice % columnas + fila.length > columnas)) {
                avisar(mensaje, 'El rango excede la planilla. Seleccioná otra celda de inicio.');
                return;
            }
            filas.forEach((fila, y) => fila.forEach((valor, x) => {
                const destino = celdas[indice + y * columnas + x];
                destino.value = valor.trim();
                marcar(destino);
            }));
        };
    });
}
