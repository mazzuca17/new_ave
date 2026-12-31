$(function () {
    const opciones = {
        scrollX: true,
        pageLength: 10,
        lengthMenu: [10, 25, 50, 100],
        language: {
            search: 'Buscar:',
            lengthMenu: 'Mostrar _MENU_ registros',
            info: 'Mostrando _START_ a _END_ de _TOTAL_ registros',
            infoEmpty: 'Sin registros',
            infoFiltered: '(de _MAX_ en total)',
            emptyTable: 'Todavía no hay registros.',
            zeroRecords: 'No se encontraron resultados.',
            paginate: { first: 'Primera', last: 'Última', next: 'Siguiente', previous: 'Anterior' },
            aria: { sortAscending: ': ordenar de menor a mayor', sortDescending: ': ordenar de mayor a menor' }
        }
    };

    const resumenes = $('.resumen-calificaciones').DataTable(opciones);
    $('.modal').on('shown.bs.modal', function () {
        resumenes.tables({ visible: true }).columns.adjust();
    });

    const evaluaciones = $('#evaluaciones-online').DataTable({
        ...opciones,
        order: [],
        columnDefs: [
            { targets: 5, orderable: false, searchable: false },
            { targets: [6, 7, 8, 9], visible: false }
        ]
    });

    $('[data-filtro-evaluacion]').on('change', function () {
        const valor = $.fn.dataTable.util.escapeRegex(this.value);
        evaluaciones.column(this.dataset.filtroEvaluacion).search(valor ? '^' + valor + '$' : '', true, false).draw();
    });

    const tabla = $('#esquemas, #periodos, #cierres, #anuales, #consultas').DataTable({
        ...opciones,
        order: $('#consultas').length ? [] : [[0, 'asc']],
        columnDefs: [{ targets: -1, orderable: false, searchable: false }]
    });

    if (!tabla.tables().count()) return;

    $('[data-actualizar]').on('change', function () {
        this.form.elements.etapa.value = '';
        if (this.name === 'alumno') this.form.elements.ciclo.value = '';
        this.form.submit();
    });

    $('[data-filtro-cierre]').on('change', function () {
        const valor = $.fn.dataTable.util.escapeRegex(this.value);
        tabla.column(this.dataset.filtroCierre).search(valor ? '^' + valor + '$' : '', true, false).draw();
    });

    $('#estado').on('change', function () {
        tabla.column(4).search(this.value ? '^' + this.value + '$' : '', true, false).draw();
    });

    const modal = $('#periodo.modal');
    if (!modal.length) return;

    const formulario = modal.find('form')[0];
    const crear = formulario.action;
    const campos = formulario.elements;
    modal.on('show.bs.modal', function (evento) {
        const datos = evento.relatedTarget ? evento.relatedTarget.dataset : {};
        formulario.action = datos.url || crear;
        campos._method.disabled = !datos.id;
        campos.periodo_id.disabled = !datos.id;
        campos.periodo_id.value = datos.id || '';
        $('#tituloPeriodo').text(datos.id ? 'Editar período' : 'Nuevo período');

        if (this.dataset.recuperar === '1') {
            this.dataset.recuperar = '0';
            return;
        }
        modal.find('.alert').hide();
        campos.name.value = datos.nombre || '';
        campos.orden.value = datos.orden || '';
        campos.start_date.value = datos.inicio || '';
        campos.end_date.value = datos.fin || '';
    });

    if (modal[0].dataset.recuperar === '1') {
        const boton = tabla.rows().nodes().to$().find('button[data-id]').filter(function () {
            return this.dataset.id === campos.periodo_id.value;
        })[0];
        modal.modal('show', boton);
    }
});