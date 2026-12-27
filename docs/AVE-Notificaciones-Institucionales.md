# Notificaciones institucionales de AVE

## Idioma predeterminado de AVE Core

Laravel usa español (`es`) como idioma predeterminado y de respaldo en `config/app.php`. Carbon toma el idioma de Laravel. La campana y el historial muestran las fechas relativas con mayúscula inicial. Los catálogos de `resources/lang/es` cubren autenticación, recuperación de contraseña, paginación, validación y el contador de notificaciones nuevas.

## Comportamiento

La campana y el historial usan las notificaciones de Laravel y los permisos del contexto activo. El servicio agrupa los avisos visibles por tipo e identificador del mensaje, comunicado o mensaje de chat. Si alguna copia sigue sin leer, el grupo cuenta una vez. El marcado individual actualiza todas las copias visibles de ese aviso. Los mensajes distintos de una misma conversación cuentan por separado.

El historial en `/notifications` envía el formulario a `POST /notifications/{id}/leida` con CSRF y contexto. El servicio devuelve 404 si el aviso queda fuera del conjunto visible. Los avisos antiguos de mensajería sin URL usan el identificador del mensaje recibido. Marcar un mensaje como leído desde la bandeja también actualiza su aviso.

La campana se recalcula al cargar la página y al volver desde la caché de navegación. Si el chat detecta un contexto vencido, retira los avisos institucionales de la página y recalcula el indicador.

## Pruebas aprobadas

El 26/12/2026 se renderizaron los fragmentos Blade de la campana y del historial con datos simulados y el reloj de Carbon fijado. Ambas vistas mostraron «Hace 29 segundos», «Hace 38 minutos» y «Hace 1 segundo». Se verificaron las variantes del contador para cero, una y tres notificaciones, las etiquetas de lectura, la paginación y un mensaje de validación. PHP 8.3.36 validó la sintaxis de la configuración, los cinco catálogos y ambas vistas compiladas.

- PHP 8.3.36 validó la sintaxis de los seis archivos PHP modificados y las tres vistas Blade compiladas. Pasaron `node --check public/js/chat-institucional.js` y `git diff --check`.
- Ocho comprobaciones del servicio con SQLite en memoria. De 11 filas quedaron cuatro avisos visibles. Se verificaron cinco rechazos 404, lectura parcial de duplicados, marcado repetido, lectura individual de chat, cambio de institución, rol sin acceso y lectura por recurso. Se usaron modelos reales y se simularon las consultas de visibilidad de chat y comunicados y la condición de superadministrador.
- Chrome headless con fragmentos Blade, Bootstrap y Atlantis locales y datos simulados. A 1366 × 880 y 390 × 844 el indicador mostró tres avisos, el historial presentó tres botones y un badge de lectura y el menú quedó dentro de la pantalla. Se verificó el ajuste de un asunto largo sin desbordamiento horizontal. En móvil se activó `topbar_open` y se forzó la apertura del menú.

## Pruebas bloqueadas

La suite de integración requiere MySQL con una base llamada `ave`. Sin una instancia aislada verificada, quedó bloqueada la ejecución de PHPUnit, incluida la regresión `AislamientoInstitucionalTest::test_bandejas_y_notificaciones_separan_dos_instituciones_del_mismo_usuario`. Esta prueba cubre el total del historial, el rechazo de un aviso ajeno y el marcado de las copias propias.

## Validación pendiente

Confirmar los textos en una sesión autenticada. Abrí la campana y seleccioná el enlace al historial para comparar la fecha relativa de una misma notificación en ambas vistas.

1. En una instancia aislada, generar un aviso de cada tipo y repetir una entrega. Comparar la campana con `/notifications`. Marcar un aviso y comprobar que el contador baje una sola vez y que los demás sigan pendientes.
2. Abrir los enlaces a `/mensajes/{id}`, `/comunicados/{id}` y `/chat?conversacion={id}`. Verificar el destino y la lectura al llegar al final de la conversación. Comprobar el caso de un mensaje antiguo sin URL.
3. Cambiar institución y rol con el mismo usuario. Revisar la campana, volver con el navegador y probar un formulario anterior en otra pestaña. Confirmar que el contexto vencido impida el marcado.
4. Revisar la navegación completa en escritorio y móvil con sesión autenticada, incluida la apertura de la barra superior, el menú, el estado vacío y la paginación.

## Validación integral final — 27/12/2026

- MySQL 8.4.3 aislado, puerto 43312.
- Suite general: 294 pruebas y 21.627 aserciones aprobadas.
- Cero errores, fallos u omisiones.
- Corrección de la preparación del catálogo global de roles
  en las pruebas afectadas, sin modificar reglas de negocio.
- Base de desarrollo y configuración local preservadas.
- Validación realizada sobre la rama conjunta de chat
  y notificaciones institucionales.
