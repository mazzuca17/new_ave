function configurarEsquema(formulario) {
    formulario.querySelectorAll('fieldset').forEach(seccion => {
        const campo = seccion.dataset.escala ? 'escala' : 'modalidad';
        const selector = formulario.elements[campo];
        const actualizar = () => {
            seccion.disabled = selector.value !== seccion.dataset[campo];
            seccion.hidden = seccion.disabled;
            seccion.classList.toggle('d-none', seccion.disabled);
        };
        selector.addEventListener('change', actualizar);
        actualizar();

        const agregar = seccion.querySelector('[data-agregar]');
        if (!agregar) return;

        const actualizarBotones = () => {
            const botones = seccion.querySelectorAll('[data-quitar]');
            botones.forEach(boton => boton.disabled = botones.length <= 2);
        };
        actualizarBotones();
        let indice = seccion.querySelectorAll('[data-fila]').length;
        agregar.addEventListener('click', () => {
            const fila = seccion.querySelector('[data-fila]').cloneNode(true);
            fila.querySelectorAll('input').forEach(entrada => {
                entrada.name = entrada.name.replace(/\[\d+\]/, '[' + indice + ']');
                if (entrada.type === 'checkbox') entrada.checked = false;
                else if (entrada.type !== 'hidden') entrada.value = '';
            });
            indice++;
            agregar.before(fila);
            actualizarBotones();
            fila.querySelector('input').focus();
        });
        seccion.addEventListener('click', evento => {
            if (evento.target.matches('[data-quitar]') && seccion.querySelectorAll('[data-fila]').length > 2) {
                evento.target.closest('[data-fila]').remove();
                actualizarBotones();
            }
        });
    });
}

const formularioEsquema = document.getElementById('esquema');
if (formularioEsquema) configurarEsquema(formularioEsquema);

if (document.getElementById('modalEsquema')) {
    $(function () {
        const modal = $('#modalEsquema');
        const cuerpo = modal.find('.modal-body');
        const tabla = $('#esquemas').DataTable();
        let solicitud;
        let guardando = false;

        function mostrarErrores(xhr) {
            const errores = xhr.responseJSON?.errors;
            const mensajes = errores ? Object.values(errores).flat() : ['No se pudo completar la solicitud.'];
            cuerpo.find('.alert-danger').text(mensajes.join(' ')).removeClass('d-none');
            modal[0].scrollTop = 0;
        }

        $('.page-inner').on('click', '[data-esquema]', function (evento) {
            const enlace = $(this);
            evento.preventDefault();
            modal.find('.modal-title').text(enlace.data('esquema'));
            cuerpo.html('<div class="alert alert-danger d-none" role="alert"></div>');
            modal.modal('show');
            solicitud = $.get(enlace.attr('href')).done(html => {
                cuerpo.append(html);
                const formulario = cuerpo.find('form')[0];
                if (formulario) configurarEsquema(formulario);
                modal.modal('handleUpdate');
            }).fail(mostrarErrores);
        });

        modal.on('hide.bs.modal', function (evento) {
            if (guardando) evento.preventDefault();
        });

        modal.on('hidden.bs.modal', function () {
            solicitud.abort();
            cuerpo.empty();
        });

        cuerpo.on('submit', 'form', function (evento) {
            evento.preventDefault();
            if (guardando) return;
            guardando = true;
            const guardar = $(this).find('[type=submit]');
            guardar.prop('disabled', true);
            cuerpo.find('.alert-danger').addClass('d-none');
            $.ajax({
                type: 'POST',
                url: this.action,
                data: $(this).serialize(),
                headers: { Accept: 'application/json' }
            }).done(html => {
                tabla.clear().rows.add($(html).filter('tr')).draw(false);
                const pagina = tabla.page.info();
                if (pagina.pages && pagina.page >= pagina.pages) tabla.page('last').draw('page');
                guardando = false;
                modal.modal('hide');
            }).fail(mostrarErrores).always(() => {
                guardando = false;
                guardar.prop('disabled', false);
            });
        });
    });
}
