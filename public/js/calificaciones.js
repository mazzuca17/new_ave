function iniciarCalificaciones(contextos, contexto, escala, esquemas, resultados, situaciones, rutas) {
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
    if (!contexto || !buscar('#mensaje')) return;

    const celdas = Array.from(document.querySelectorAll('#planilla .valor'));
    const guardar = buscar('#guardar');
    const cambios = new Set();
    const mensaje = buscar('#mensaje');
    const esquema = buscar('#esquema');
    let ocupado = false;

    $('#cierre').on('show.bs.modal', async function (evento) {
        if (ocupado || cambios.size) {
            evento.preventDefault();
            avisar(mensaje, 'Guardá los cambios antes de revisar el cierre.');
            return;
        }
        const formulario = this.querySelector('form');
        const confirmar = formulario.querySelector('button.btn-primary');
        confirmar.disabled = true;
        try {
            const respuesta = await fetch(location.href, {cache: 'no-store'});
            const pagina = new DOMParser().parseFromString(await respuesta.text(), 'text/html');
            const revision = pagina.querySelector('#cierre form');
            if (!respuesta.ok || !revision) throw new Error();
            formulario.replaceChildren(...revision.childNodes);
            $(this).modal('handleUpdate');
        } catch {
            confirmar.textContent = 'Actualizá la planilla para revisar el cierre';
        }
    });

    function avisar(destino, texto, error = true) {
        destino.className = texto ? 'alert alert-' + (error ? 'danger' : 'success') : '';
        destino.textContent = texto;
    }

    function actualizarBotones() {
        if (guardar) guardar.disabled = ocupado || !cambios.size;
        document.querySelectorAll('.modal button[type=submit], .modal form button:not([type])')
            .forEach(boton => boton.disabled = ocupado);
        document.querySelectorAll('#planilla input, #planilla select').forEach(control => control.disabled = ocupado);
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
        const pendiente = buscar('#individual.show') && modificado(actual());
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
    const importar = buscar('#importar form');
    if (importar) {
        const confirmar = buscar('#confirmarImportar');
        const revision = buscar('#revisionImportar');
        const aviso = buscar('#mensajeImportar');
        const archivo = buscar('#archivoNotas');
        const tabla = jQuery('#cambiosImportar').DataTable({
            pageLength: 10,
            order: [],
            language: {
                search: 'Buscar', lengthMenu: 'Mostrar _MENU_ filas',
                info: 'Filas _START_ a _END_ de _TOTAL_', infoEmpty: 'Sin registros',
                infoFiltered: '(de _MAX_)', zeroRecords: 'Sin coincidencias',
                paginate: {previous: 'Anterior', next: 'Siguiente', first: 'Primera', last: 'Última'}
            }
        });
        let token;
        const texto = jQuery.fn.dataTable.render.text();
        const mostrar = datos => (datos || []).filter(Boolean).join(' · ');

        archivo.onchange = () => {
            token = null;
            confirmar.hidden = revision.hidden = true;
            avisar(aviso, '');
        };

        async function revisarImportacion(aplicar) {
            if (ocupado || cambios.size) {
                avisar(aviso, 'Guardá los cambios de la planilla antes de importar.');
                return;
            }
            const datos = new FormData(importar);
            if (aplicar) datos.append('confirmacion', token);
            archivo.onchange();
            ocupado = archivo.disabled = confirmar.disabled = true;
            actualizarBotones();
            try {
                const respuesta = await fetch(importar.action, {
                    method: 'POST', body: datos, headers: {Accept: 'application/json'}
                });
                const resultado = await respuesta.json();
                if (!respuesta.ok) {
                    throw new Error(resultado.errors?.archivo?.[0] || resultado.message);
                }
                if (aplicar) {
                    location.reload();
                    return;
                }
                const filas = resultado.detalle.map(celda => [
                    celda.fila, celda.alumno, celda.columna, mostrar(celda.anterior),
                    mostrar(celda.nuevo), celda.estado, celda.error || (celda.reemplaza ? 'Reemplaza la nota existente' : '')
                ].map(valor => texto.display(String(valor ?? ''))));
                revision.hidden = false;
                tabla.clear().rows.add(filas).search('').draw();
                token = resultado.confirmacion;
                confirmar.hidden = !token;
                avisar(aviso, resultado.cantidad + (resultado.cantidad === 1 ? ' cambio · ' : ' cambios · ') +
                    resultado.errores + (resultado.errores === 1 ? ' error · ' : ' errores · ') +
                    resultado.detalle.filter(celda => celda.estado === 'Sin cambios').length + ' sin cambios. ' +
                    (resultado.detalle.some(celda => celda.reemplaza) ? 'Se modificarán calificaciones existentes.' : ''),
                    !!resultado.errores);
            } catch (error) {
                avisar(aviso, error.message || 'No se pudo revisar el archivo.');
            } finally {
                ocupado = archivo.disabled = confirmar.disabled = false;
                actualizarBotones();
            }
        }

        importar.onsubmit = evento => {
            evento.preventDefault();
            revisarImportacion(false);
        };
        confirmar.onclick = () => revisarImportacion(true);
    }

    if (!guardar) return;

    const filtro = buscar('#filtro-situacion');
    const filas = Array.from(document.querySelectorAll('#planilla tbody tr'));
    const colores = {aprobado: 'success', no_aprobado: 'danger', pendiente: 'warning', ausente: 'secondary', no_evaluable: 'info'};
    const etiquetas = {aprobado: 'Aprobados', no_aprobado: 'No aprobados', pendiente: 'Pendientes', ausente: 'Ausentes', no_evaluable: 'No evaluables'};
    const estadoCelda = celda => celda.closest('td').querySelector('.estado');
    const justificacion = celda => celda.closest('td').querySelector('.justificacion');
    const pendientes = new Set();
    const errores = new Set();
    let guardados = resultados;
    let visibles = celdas;
    let alumnoDetalle;
    let temporizador;
    let solicitud;

    function elemento(padre, tipo, texto, clase = '') {
        const nodo = document.createElement(tipo);
        nodo.className = clase;
        nodo.textContent = texto;
        padre.append(nodo);
        return nodo;
    }

    function tabla(padre, titulo, encabezados, datos) {
        elemento(padre, 'h5', titulo, 'font-weight-bold mt-3');
        const contenedor = elemento(padre, 'div', '', 'table-responsive');
        const tabla = elemento(contenedor, 'table', '', 'table table-sm table-striped');
        const cabecera = tabla.createTHead().insertRow();
        encabezados.forEach(texto => elemento(cabecera, 'th', texto).scope = 'col');
        const cuerpo = tabla.createTBody();
        datos.forEach(valores => {
            const fila = cuerpo.insertRow();
            valores.forEach(valor => elemento(fila, 'td', valor ?? '—'));
        });
    }

    function presentar(padre, alumno) {
        const resultado = resultados[alumno];
        const valor = resultado.concepto?.label ?? resultado.promedio ?? '—';
        elemento(padre, 'strong', valor);
        if (!resultado.completo && resultado.promedio !== null) elemento(padre, 'small', 'Provisional', 'd-block');
        if (resultado.completo && (resultado.concepto ? resultado.concepto.aprueba == null :
            resultado.promedio !== null && escala.aprobacion == null)) {
            elemento(padre, 'small', 'Aprobación sin configurar', 'd-block');
        }
        if (pendientes.has(alumno)) {
            const texto = errores.has(alumno) ? 'Guardado · Revisá la edición' :
                resultados[alumno] === guardados[alumno] ? 'Guardado · Calculando…' : 'Sin guardar';
            elemento(padre, 'small', texto, 'd-block text-warning font-weight-bold');
        }
    }

    function mostrarDetalle() {
        const resultado = resultados[alumnoDetalle];
        const desglose = buscar('#desglose');
        desglose.replaceChildren();
        const cabecera = elemento(desglose, 'div', '', 'bg-light rounded p-3 d-flex flex-wrap align-items-center justify-content-between');
        const valor = elemento(cabecera, 'div', '');
        elemento(valor, 'div', escala.conceptos.length ? 'Concepto resultante' : 'Promedio');
        presentar(elemento(valor, 'div', '', 'h2 mb-0'), alumnoDetalle);
        elemento(cabecera, 'span', situaciones[resultado.situacion], 'badge p-2 badge-' + colores[resultado.situacion]);
        const conCriterio = resultado.detalle.some(item => item.criterio);
        const conJustificacion = resultado.detalle.some(item => item.justificacion);
        tabla(desglose, 'Evaluaciones', [
            'Evaluación', ...(conCriterio ? ['Criterio'] : []), 'Estado', 'Calificación',
            ...(conJustificacion ? ['Justificación'] : [])
        ], resultado.detalle.map(item => [
            item.nombre, ...(conCriterio ? [item.criterio] : []),
            situaciones[item.estado] ?? 'Calificada', item.valor,
            ...(conJustificacion ? [item.justificacion] : [])
        ]));
        if (resultado.criterios.length) {
            const formato = numero => numero?.toLocaleString('es-AR', {maximumFractionDigits: 6});
            tabla(desglose, 'Desglose por criterio', ['Criterio', 'Ponderación', 'Promedio', 'Aporte'],
                resultado.criterios.map(item => [item.nombre, item.porcentaje + ' %', formato(item.promedio), formato(item.aporte)]));
        }
        elemento(desglose, 'h5', 'Reglas del período', 'font-weight-bold mt-3');
        if (escala.conceptos.length) {
            escala.conceptos.forEach(item => elemento(desglose, 'div', item.valor + ' · ' + item.label + ' · ' +
                (item.aprueba == null ? 'Sin configurar' : Number(item.aprueba) ? 'Aprueba' : 'No aprueba')));
            buscar('#determinacion').hidden = !resultado.completo || cambios.size > 0;
            buscar('#concepto-resultante').value = resultado.concepto?.valor ?? '';
            if (resultado.completo && cambios.size) elemento(desglose, 'p', 'Guardá la planilla para determinar el concepto final.');
        } else {
            elemento(desglose, 'div', escala.criterios.length ? 'Promedio ponderado' : 'Promedio simple');
            elemento(desglose, 'div', escala.aprobacion == null ? 'Aprobación sin configurar' : 'Aprobación desde ' + escala.aprobacion);
            elemento(desglose, 'div', 'Redondeo ' + (escala.redondeo ?? 'sin configurar') + ' · Decimales ' + (escala.decimales ?? 'sin configurar'));
        }
        if (escala.anterior) elemento(desglose, 'p', 'Esquema anterior. Se aplican las reglas registradas para este período.');
    }

    function mostrarResultados() {
        const cantidades = Object.fromEntries(Object.keys(colores).map(estado => [estado, 0]));
        filas.forEach(fila => {
            const alumno = fila.dataset.alumno;
            const estado = resultados[alumno].situacion;
            cantidades[estado]++;
            const badge = fila.querySelector('.badge');
            badge.className = 'badge badge-' + colores[estado];
            badge.textContent = situaciones[estado];
            const promedio = fila.querySelector('.promedio');
            promedio.replaceChildren();
            presentar(promedio, alumno);
            fila.hidden = !!filtro.value && filtro.value !== estado && !pendientes.has(alumno);
        });
        const resumen = buscar('#resumen');
        resumen.replaceChildren();
        Object.keys(colores).forEach(estado => elemento(resumen, 'span', etiquetas[estado] + ' ' + cantidades[estado], 'badge badge-' + colores[estado]));
        visibles = celdas.filter(celda => !celda.closest('tr').hidden);
        if (alumnoDetalle) mostrarDetalle();
    }

    filtro.onchange = () => {
        celdas.forEach(celda => celda.classList.remove('seleccionada'));
        mostrarResultados();
    };
    $('#detalle').on('hidden.bs.modal', () => alumnoDetalle = null);
    filas.forEach(fila => {
        fila.querySelector('[data-detalle]').onclick = () => {
            alumnoDetalle = fila.dataset.alumno;
            buscar('#titulo-detalle').textContent = fila.querySelector('th').textContent;
            avisar(buscar('#detalle [role=alert]'), '');
            mostrarDetalle();
            $('#detalle').modal('show');
        };
    });

    function cargarCelda(celda, estado, valor, motivo) {
        estadoCelda(celda).value = estado;
        celda.value = valor ?? '';
        justificacion(celda).value = motivo ?? '';
    }

    function restaurar(celda) {
        const datos = celda.dataset;
        cargarCelda(celda, datos.estado, datos.valor, datos.observaciones);
        justificacion(celda).hidden = datos.estado !== 'no_evaluable';
    }

    function nota(celda) {
        const {alumno, evaluacion, version} = celda.dataset;
        const estado = estadoCelda(celda).value;
        return {alumno, evaluacion, version, estado, valor: estado ? null : celda.value.trim(),
            observaciones: estado === 'no_evaluable' ? justificacion(celda).value.trim() : undefined};
    }

    function valido({estado, valor, observaciones}) {
        if (estado) return estado !== 'no_evaluable' || !!observaciones;
        if (escala.conceptos.length) return !!valor;
        const numero = Number(valor.replace(',', '.'));
        return /^-?\d+([.,]\d{1,2})?$/.test(valor) && numero >= escala.minimo && numero <= escala.maximo;
    }

    function marcar(celda) {
        const datos = celda.dataset;
        const fila = nota(celda);
        const motivo = justificacion(celda);
        motivo.hidden = fila.estado !== 'no_evaluable';
        const modificada = fila.estado !== datos.estado || (fila.valor ?? '') !== datos.valor ||
            (!motivo.hidden && motivo.value !== datos.observaciones);
        if (modificada) cambios.add(celda);
        else cambios.delete(celda);
        const invalida = modificada && !valido(fila);
        celda.classList.toggle('is-invalid', invalida && !fila.estado);
        motivo.classList.toggle('is-invalid', invalida && !!fila.estado);
        celda.closest('td').classList.toggle('modificada', modificada);
        actualizarBotones();
    }

    function programarVistaPrevia() {
        clearTimeout(temporizador);
        solicitud?.abort();
        pendientes.clear();
        errores.clear();
        cambios.forEach(celda => {
            pendientes.add(celda.dataset.alumno);
            if (!valido(nota(celda))) errores.add(celda.dataset.alumno);
        });
        resultados = {...guardados};
        mostrarResultados();
        const lista = Array.from(cambios).filter(celda => !errores.has(celda.dataset.alumno));
        if (lista.length) temporizador = setTimeout(() => previsualizar(lista), 220);
    }

    async function previsualizar(lista) {
        solicitud = new AbortController();
        const {signal} = solicitud;
        try {
            const respuesta = await fetch(rutas.previsualizar, {
                method: 'POST', signal,
                headers: {'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': rutas.token},
                body: JSON.stringify({materia_ciclo: contexto.materia_ciclo, periodo: contexto.periodo_id, notas: lista.map(nota)})
            });
            const datos = await respuesta.json();
            if (signal.aborted) return;
            if (!respuesta.ok) {
                avisar(mensaje, Object.values(datos.errors || {}).flat().join(' ') || datos.message || 'No se pudo previsualizar.');
                throw new Error();
            }
            resultados = datos.resultados;
            avisar(mensaje, '');
        } catch {
            if (signal.aborted) return;
            lista.forEach(celda => errores.add(celda.dataset.alumno));
            if (!mensaje.textContent) avisar(mensaje, 'No se pudo calcular la vista previa. Revisá la conexión.');
        }
        mostrarResultados();
    }

    function guardarNotas(lista, observaciones) {
        const individual = observaciones !== undefined;
        const notas = lista.map(celda => {
            const fila = nota(celda);
            if (individual) {
                fila.estado = buscar('#estado').value;
                fila.valor = fila.estado ? null : buscar('#valor').value;
                fila.observaciones = observaciones;
            }
            return fila;
        });
        const planilla = buscar('#planilla');
        const {scrollTop, scrollLeft} = planilla;
        enviar(rutas.guardar, {notas}, individual ? buscar('#individual [role=alert]') : mensaje, respuesta => {
            lista.forEach((celda, indice) => {
                const fila = notas[indice];
                const datos = celda.dataset;
                datos.version = respuesta.versiones[datos.alumno + '-' + datos.evaluacion];
                datos.estado = fila.estado;
                datos.valor = fila.valor?.trim() ?? '';
                if (fila.observaciones !== undefined) datos.observaciones = fila.observaciones;
                restaurar(celda);
                marcar(celda);
            });
            guardados = respuesta.resultados;
            programarVistaPrevia();
            planilla.scrollTo(scrollLeft, scrollTop);
            if (individual) $('#individual').modal('hide');
            avisar(mensaje, 'Calificaciones guardadas.', false);
        }, errores => {
            if (!individual) lista.forEach((celda, i) => {
                if (errores['notas.' + i + '.valor']) celda.classList.add('is-invalid');
                if (errores['notas.' + i + '.observaciones']) justificacion(celda).classList.add('is-invalid');
            });
        });
    }

    guardar.onclick = () => guardarNotas(Array.from(cambios));

    function pegar(celda, texto) {
        const valor = texto.trim();
        if (!valor) return restaurar(celda);
        const concepto = escala.conceptos.find(item => item.valor === valor || item.label === valor);
        const estados = {ausente: 'ausente', pendiente: 'pendiente', 'pendiente de calificación': 'pendiente',
            'no evaluable': 'no_evaluable', '@a': 'ausente', '@p': 'pendiente'};
        const motivo = valor.match(/^(?:@N|No evaluable)(?:\s+(.*))?$/i);
        const estado = concepto ? '' : motivo ? 'no_evaluable' : estados[valor.toLowerCase()] ?? '';
        cargarCelda(celda, estado, estado ? '' : concepto?.valor ?? valor, motivo?.[1] ?? celda.dataset.observaciones);
    }

    celdas.forEach(celda => {
        restaurar(celda);
        const selector = estadoCelda(celda);
        const motivo = justificacion(celda);
        selector.onchange = () => {
            if (selector.value) celda.value = '';
            else celda.value = celda.dataset.valor;
            marcar(celda);
            programarVistaPrevia();
            if (!motivo.hidden) motivo.focus();
            else if (!selector.value) celda.focus();
        };
        motivo.oninput = () => {
            marcar(celda);
            programarVistaPrevia();
        };
    });
    mostrarResultados();

    buscar('#detalle form').onsubmit = evento => {
        evento.preventDefault();
        const destino = buscar('#detalle [role=alert]');
        if (cambios.size) return avisar(destino, 'Guardá primero los cambios de la planilla.');
        enviar(rutas.guardar, {resultado: {
            alumno: alumnoDetalle, revision: resultados[alumnoDetalle].revision,
            concepto: buscar('#concepto-resultante').value
        }}, destino, respuesta => {
            Object.assign(guardados, respuesta.resultados);
            resultados = guardados;
            mostrarResultados();
            $('#detalle').modal('hide');
        });
    };

    const alumno = buscar('#alumno');
    const actividad = buscar('#actividad');
    const actual = () => celdas.find(celda => celda.dataset.alumno === alumno.value && celda.dataset.evaluacion === actividad.value);
    const estado = buscar('#estado');
    estado.onchange = () => {
        buscar('#valor').disabled = !!estado.value;
        buscar('#observaciones').required = estado.value === 'no_evaluable';
    };
    const modificado = celda => estado.value !== estadoCelda(celda).value ||
        (!estado.value && buscar('#valor').value !== celda.value) ||
        buscar('#observaciones').value !== (estado.value === "no_evaluable" ? justificacion(celda).value : celda.dataset.observaciones);
    let anterior;
    function cargar() {
        anterior = actual();
        estado.value = estadoCelda(anterior).value;
        estado.onchange();
        buscar('#valor').value = estado.value ? '' : anterior.value;
        buscar('#observaciones').value = estado.value === 'no_evaluable' ? justificacion(anterior).value : anterior.dataset.observaciones;
        avisar(buscar('#individual [role=alert]'), '');
    }
    alumno.onchange = actividad.onchange = () => {
        if (modificado(anterior)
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

    const columnas = buscar('#planilla tbody tr').cells.length - 3;
    let origen = 0;
    let seleccionando = false;
    function rango(fin) {
        const filas = [];
        const fila = i => Math.floor(i / columnas);
        const columna = i => i % columnas;
        for (let y = Math.min(fila(origen), fila(fin)); y <= Math.max(fila(origen), fila(fin)); y++) {
            const valores = [];
            for (let x = Math.min(columna(origen), columna(fin)); x <= Math.max(columna(origen), columna(fin)); x++) {
                valores.push(visibles[y * columnas + x]);
            }
            filas.push(valores);
        }
        return filas;
    }

    celdas.forEach(celda => {
        celda.oninput = () => {
            estadoCelda(celda).value = '';
            marcar(celda);
            programarVistaPrevia();
        };
        celda.onfocus = () => {
            const indice = visibles.indexOf(celda);
            if (!seleccionando) origen = indice;
            celdas.forEach(c => c.classList.remove('seleccionada'));
            if (seleccionando) rango(indice).flat().forEach(c => c.classList.add('seleccionada'));
            celda.select?.();
        };
        celda.onkeydown = evento => {
            const indice = visibles.indexOf(celda);
            if (evento.altKey) return;
            if (evento.key === 'F2') {
                evento.preventDefault();
                estadoCelda(celda).focus();
                return;
            }
            const pasos = {ArrowUp: -columnas, ArrowDown: columnas, ArrowLeft: -1, ArrowRight: 1,
                Enter: evento.shiftKey ? -columnas : columnas, Tab: evento.shiftKey ? -1 : 1};
            const paso = pasos[evento.key];
            if (!paso) return;
            const destino = visibles[indice + paso];
            if (!destino && evento.key === 'Tab') return;
            evento.preventDefault();
            if (!destino || (['ArrowLeft', 'ArrowRight'].includes(evento.key) &&
                Math.floor(indice / columnas) !== Math.floor((indice + paso) / columnas))) return;
            seleccionando = evento.shiftKey && evento.key.startsWith('Arrow');
            destino.focus();
            seleccionando = false;
        };
        celda.oncopy = evento => {
            const indice = visibles.indexOf(celda);
            evento.preventDefault();
            evento.clipboardData.setData('text/plain', rango(indice).map(fila => fila.map(c => estadoCelda(c).value ? estadoCelda(c).selectedOptions[0].text : c.value).join('\t')).join('\r\n'));
        };
        celda.onpaste = evento => {
            const indice = visibles.indexOf(celda);
            evento.preventDefault();
            if (ocupado) return;
            const texto = evento.clipboardData.getData('text/plain').replace(/\r?\n$/, '');
            const filas = texto.split(/\r\n|\r|\n/).map(fila => fila.split('\t'));
            if (filas.some((fila, y) => indice + y * columnas >= visibles.length || indice % columnas + fila.length > columnas)) {
                avisar(mensaje, 'El rango excede la planilla. Seleccioná otra celda de inicio.');
                return;
            }
            filas.forEach((fila, y) => fila.forEach((valor, x) => {
                const destino = visibles[indice + y * columnas + x];
                pegar(destino, valor);
                marcar(destino);
            }));
            programarVistaPrevia();
        };
    });
}
