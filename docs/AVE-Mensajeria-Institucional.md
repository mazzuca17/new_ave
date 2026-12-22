# AVE — Mensajería institucional

Rama `feature/_mensajeria_institucional`. Bases funcionales AVE-012 y AVE-013.

## Implementación

- Se reutilizaron `EmailController`, `Emails`, las rutas `/mensajes` y los servicios de acceso, adjuntos y notificaciones institucionales. Se corrigieron la referencia al asunto en el detalle recibido, la búsqueda de enviados y la exposición de HTML sin escapar. Los tres tests previos de mensajería aprobaban antes del cambio (198 aserciones). Los cuerpos de mensajes se presentan como texto escapado, incluyendo los mensajes históricos que contienen etiquetas HTML.
- Bandejas recibidos, enviados y borradores, búsqueda por asunto, contenido y participantes según bandeja, filtro por adjuntos y lectura, paginación de diez registros, redacción, respuesta, reenvío, selección múltiple, estados de lectura individuales y eliminación de la bandeja recibida. Se mantienen los destinatarios grupales autorizados y la compatibilidad con el envío previo de un destinatario.
- La autorización conserva la matriz de AVE-012: Colegio puede contactar integrantes vigentes, Docente y Alumno pueden contactar al Colegio y los participantes académicos habilitados por sus vínculos, Padre puede contactar al Colegio con responsabilidad vigente. Se excluye al Superadmin. Las consultas de mensajes y adjuntos exigen institución activa y participación. Los borradores son privados del remitente.
- Los adjuntos se almacenan en disco privado mediante el servicio existente. Se permiten hasta diez archivos por carga de 2 MB cada uno (JPG, PNG, PDF, DOC y DOCX). Las imágenes JPEG y PNG se muestran dentro del detalle previa verificación del MIME y autorización. El reenvío genera copias protegidas independientes. Las notificaciones de envío se registran en el canal interno de base de datos.
- Las vistas reutilizan Atlantis, Bootstrap y el layout institucional, con avatares, badges, estados vacíos y controles adaptables al ancho disponible.
- Migración aditiva `2026_12_22_000001_add_draft_to_emails.php`: incorpora `is_draft` con valor predeterminado falso e índice por institución, remitente y estado. Permite persistir borradores en el modelo existente y mantener los mensajes históricos como enviados. El esquema anterior continúa admitiendo envíos y bandejas recibidos/enviados. La interfaz informa que los borradores requieren aplicar la migración.

## Validación automatizada

PHP 8.3.36, PHPUnit 9.6.22 y MySQL 8.4.3 de Laragon. Se verificó la disponibilidad del puerto 43312, se inicializó un directorio temporal, se inició MySQL con escucha en loopback y se confirmó `@@port` y `@@datadir` antes de preparar la base `ave` aislada. Se ejecutaron las migraciones y el catálogo de roles en esa instancia. Las variables de conexión se limitaron a los procesos de prueba. La instancia se apagó al finalizar.

| Validación | Resultado |
| --- | --- |
| Regresión focalizada `AislamientoInstitucionalTest` | 33 aprobadas, 2.188 aserciones |
| Suite completa PHPUnit | 281 aprobadas, 18.889 aserciones |
| Sintaxis PHP de los archivos modificados | Correcta |
| `git diff --check` | Correcto, avisos de conversión LF/CRLF |

Los nuevos escenarios verifican privacidad y envío de borradores, destinatarios múltiples y deduplicación, escape de contenido, lectura, filtros y paginación, reenvío con copia de adjuntos, acceso a imágenes inline y rechazo de IDs ajenos. Las regresiones abarcan también roles, vigencia, aislamiento entre instituciones, notificaciones y rollback de adjuntos.

## Datos QA locales

Se ejecutó dos veces `php artisan db:seed --class=MensajeriaInstitucionalQaSeeder` sobre la base local existente. El seeder valida que las instituciones y cuentas correspondan a los fixtures ficticios AVE-012 antes de crear datos. Se verificaron 12 mensajes en A (9142), con 36 registros de destinatarios, y 12 mensajes en B (9143), con 24 registros de destinatarios. La segunda ejecución conservó las cantidades. Los mensajes alternan estados de lectura y tienen asuntos `QA Mensajería A 01` a `12` y `QA Mensajería B 01` a `12`.

Todas las cuentas ficticias siguientes utilizan la contraseña de QA `AVE012-Ficticia!26`.

| Usuario | Contexto |
| --- | --- |
| colegio.multi@example.test | Colegio A y B |
| docente.multi@example.test | Docente A y B |
| alumno.a@example.test | Alumno A |
| alumno.b@example.test | Alumno B |
| padre.activo@example.test | Padre A, responsabilidad vigente |
| global@example.test | Superadmin global |

### Preparación local para aceptación (22/12/2026)

Con autorización expresa posterior, se verificó el entorno `local`, MySQL 8.4.3, base `ave`, puerto 3306 y directorio `C:\laragon\data\mysql-8.4`. El ensayo `php artisan migrate --path=database/migrations/2026_12_22_000001_add_draft_to_emails.php --pretend` produjo exclusivamente dos sentencias `ALTER TABLE`: agregar `is_draft` con valor predeterminado 0 y agregar el índice compuesto. Se ejecutó el mismo comando sin `--pretend`. Migración registrada en lote 13 (50,69 ms).

Se compararon cantidades y huellas SHA-256 de todas las filas ordenadas por ID antes y después de la migración, excluyendo únicamente la nueva columna de la comparación de `emails`. Coincidieron las huellas de los 24 mensajes, 60 destinatarios, cero adjuntos y 17 usuarios. Luego se amplió el seeder y se ejecutó dos veces. Ambas ejecuciones finalizaron correctamente y las cantidades y huellas de las cuatro tablas coincidieron entre ejecuciones. La huella de los 17 usuarios también coincidió con la inicial.

| Resultado local | Colegio A | Colegio B | Total |
| --- | ---: | ---: | ---: |
| Mensajes enviados | 14 | 14 | 28 |
| Borradores | 1 | 1 | 2 |
| Destinatarios de enviados | 38 | 26 | 64 |
| Estados sin leer de enviados | 20 | 14 | 34 |
| Destinatarios de borradores | 1 | 1 | 2 |
| Adjuntos PNG privados | 1 | 1 | 2 |

Los PNG se generaron mediante GD, se guardaron con el servicio de adjuntos y se verificaron en disco: MIME `image/png`, dimensiones 640 × 360. Los IDs de adjuntos son 15 (A) y 16 (B). El seeder conserva los fixtures existentes y agrega ejemplos con asunto identificable de borrador, respuesta e imagen en cada institución.

### URLs exactas de aceptación local

Usar `http://localhost/login` y las credenciales ficticias de la tabla anterior. Elegir el contexto correspondiente cuando se solicite. Si Laragon está configurado con el virtual host `ave.test`, utilizar ese host con las mismas rutas.

| Cuenta QA | URL exacta | Pasos | Resultado esperado |
| --- | --- | --- | --- |
| docente.multi, A | http://localhost/mensajes | Buscar `QA Mensajería A`, filtrar sin leer, avanzar de página sin filtro de lectura. | Mensajes A, paginación y contador correctos. |
| docente.multi, A | http://localhost/mensajes/64 | Abrir mensaje inicialmente sin leer, marcar sin leer y responder. | Lectura individual actualizada y respuesta al Colegio. |
| colegio.multi, A | http://localhost/mensajes/enviados | Buscar asuntos A y recorrer páginas. | Enviados de A, sin registros de B. |
| colegio.multi, A | http://localhost/mensajes/89 | Abrir respuesta ficticia del docente. | Asunto `Re: QA Mensajería A 01`, texto y remitente del docente. |
| colegio.multi, A | http://localhost/mensajes/borradores/88 | Editar destinatario, asunto y cuerpo, guardar, verificar bandeja y enviar. | Borrador privado hasta enviarse, luego visible en enviados. |
| colegio.multi, B | http://localhost/mensajes/borradores/91 | Abrir borrador B y verificar destinatario docente. | Borrador B disponible exclusivamente para su remitente en B. |
| docente.multi, A | http://localhost/mensajes/90 | Revisar imagen y descargar. | PNG inline y descarga autorizada. |
| docente.multi, A | http://localhost/adjuntos/mensaje/15?imagen=1 | Abrir directamente la imagen. | PNG 640 × 360 visible. |
| docente.multi, B | http://localhost/mensajes/93 | Revisar imagen B y abrir http://localhost/adjuntos/mensaje/16?imagen=1. | PNG B visible. |
| docente.multi, A | http://localhost/mensajes/93 | Intentar acceder al mensaje B y a http://localhost/adjuntos/mensaje/16?imagen=1. | Acceso rechazado. |
| colegio.multi, A | http://localhost/mensajes/crear | Enviar a docente y alumno A, adjuntando un PNG ficticio. | Entrega a ambos y adjunto protegido. |
| alumno.a | http://localhost/mensajes/64 | Abrir recibido A y probar http://localhost/mensajes/76. | A visible, B rechazado. |
| alumno.b | http://localhost/mensajes/76 | Abrir recibido B y probar http://localhost/mensajes/64. | B visible, A rechazado. |
| padre.activo, A | http://localhost/mensajes/crear | Revisar destinatarios y enviar al Colegio. | Únicamente contactos habilitados por su rol. |
| global | http://localhost/mensajes | Intentar entrar directamente. | Acceso bloqueado para Superadmin. |

La revisión interactiva continúa a cargo del responsable. Los borradores ya están habilitados en el esquema local. Se aplicó exclusivamente la migración nueva, sin modificar migraciones históricas ni ejecutar operaciones de reconstrucción de la base.

## Comprobación manual de aceptación

Ingresar en `http://localhost/login` (APP_URL local) o en el virtual host `http://ave.test/login` utilizado en AVE-012. Usar sesiones independientes para cada cuenta y seleccionar el contexto indicado. Operar únicamente sobre los fixtures anteriores.

| Ruta relativa | Pasos y resultado esperado |
| --- | --- |
| `/mensajes` | Como docente.multi en A, comprobar los mensajes QA de A, los estados de lectura y el contador. Buscar `QA Mensajería A`, filtrar leídos y sin leer, recorrer ambas páginas y entrar a un mensaje sin leer. Marcarlo sin leer y verificar el contador. |
| `/mensajes/enviados` | Como colegio.multi en A, buscar el asunto QA y pasar a la página 2. Abrir un detalle y comprobar los estados individuales de los destinatarios. |
| `/mensajes/crear` | Como colegio.multi en A, seleccionar docente y alumno A, redactar texto ficticio y enviar. Confirmar recepción en ambas sesiones y comprobar que alumno B no aparece entre los destinatarios. |
| `/mensajes/64`, `/mensajes/76` | Como docente.multi en A, comprobar el mensaje QA de A y el rechazo de la URL de B. Cambiar de contexto y repetir a la inversa. Como Colegio usar `/mensajes/enviados/64` y `/mensajes/enviados/76`. |
| `/mensajes/64` | Como docente.multi en A, responder y reenviar a un destinatario habilitado. Verificar los asuntos Re: y RV: y la recepción en el contexto correcto. |
| `/mensajes/crear` y detalle del mensaje nuevo | Adjuntar un JPG o PNG válido y un PDF ficticio. Confirmar imagen inline y descarga. Copiar la URL del archivo y abrirla en sesión de alumno B o sin sesión. Debe rechazarse el acceso. Activar el filtro Con adjuntos. Reenviar y comprobar que la copia se puede descargar por su nuevo destinatario. |
| `/mensajes/crear`, `/mensajes/borradores` | Guardar un borrador, editarlo, comprobar que los destinatarios no lo reciben, enviarlo y verificar que desaparece de borradores. Crear otro y descartarlo. |
| `/mensajes/crear` | Como padre.activo en A, comprobar que sólo aparecen los contactos Colegio habilitados. Como global, comprobar que el acceso a `/mensajes` está bloqueado y no aparece el enlace institucional. |
| Todas las bandejas | En escritorio 1440 × 900 y móvil 390 × 844, comprobar el encabezado y sidebar compartidos, hamburguesa, botones, avatares, badges, campos, selección múltiple, paginación, estados vacíos y ajuste de imágenes sin desplazamiento horizontal. |

La revisión interactiva de escritorio y móvil queda pendiente del responsable del proyecto. Las pruebas automatizadas ejercitaron el HTML y las rutas reales, sin una sesión visual de navegador.

Se preservó la modificación local preexistente en `database/migrations/2023_01_04_174405_create_students.php`. Sin cambios de rama, commits ni push.

## Correcciones visuales de mensajería (22/12/2026, revisión anterior)

- Redacción, edición de borradores y reenvío comparten un selector de destinatarios con búsqueda por nombre, apellido y rol, casillas, avatares, grupos autorizados con cantidades y etiquetas removibles. El contador calcula personas únicas, incluso cuando se superponen grupos y personas. El servidor conserva la resolución y deduplicación de destinatarios y los permisos institucionales.
- El envío múltiple o grupal pide confirmación con la cantidad de destinatarios únicos. Guardar un borrador no pide confirmación de envío.
- La navegación identifica la bandeja activa también en sus detalles y al editar un borrador. El detalle presenta fecha, resumen e indicadores individuales de lectura, fecha de lectura cuando existe, avatares y retorno a la bandeja. Las listas muestran indicadores de lectura.
- Se utilizaron el layout compartido, las clases de Bootstrap 4.1.3 y los estilos e iconos de Atlantis. El selector dispone de un área desplazable y las etiquetas se ajustan al ancho disponible.

### Validación de esta revisión

Se reutilizó la instancia MySQL descartable de la validación anterior (puerto 33486, directorio temporal ave-mensajeria), verificando el esquema existente y el aislamiento respecto de Laragon. No se ejecutaron migraciones ni seeders. Se ampliaron las comprobaciones de renderizado, aislamiento del selector, borradores y estados de lectura en AislamientoInstitucionalTest.

### Revisión visual manual pendiente

Ingresar con la cuenta QA Colegio A y revisar en escritorio (1440 × 900) y móvil (390 × 844):

- /mensajes/crear: buscar por nombre o rol, seleccionar personas y grupos superpuestos, comprobar el contador único, quitar etiquetas y cancelar la confirmación de envío. Guardar un borrador de prueba sin confirmación de envío.
- /mensajes/borradores/88: comprobar la selección precargada y la bandeja Borradores activa.
- /mensajes/enviados/64: verificar el resumen de lectura, avatares, estados y retorno a Enviados.
- /mensajes/64 (como docente.multi en A): verificar el detalle recibido, estado de lectura y retorno a Recibidos.
- /mensajes, /mensajes/enviados y /mensajes/borradores: verificar navegación, encabezado, sidebar, hamburguesa y ausencia de desplazamiento horizontal.

La aprobación visual interactiva corresponde al responsable del proyecto.
Resultados: suite completa PHPUnit, 281 pruebas y 18.903 aserciones aprobadas. Regresión focalizada final, 33 pruebas y 2.202 aserciones aprobadas, incluyendo selección grupal e individual superpuesta. Sintaxis JavaScript y git diff --check correctos. La instancia aislada se apagó al finalizar.
## Ajuste final del selector y del detalle (22/12/2026)

- El selector de redacción, reenvío y edición de borradores usa un campo de correo compacto con búsqueda integrada, etiquetas removibles con avatar o iniciales y un desplegable inicialmente cerrado. Se abre al enfocar o buscar y se cierra al elegir una persona, pulsar Escape o hacer clic afuera.
- Los grupos se agregan desde un selector independiente y tienen etiquetas propias. El contador y la confirmación contemplan personas únicas aunque coincidan grupos e individuos. Se conservan los campos to[] y la validación, resolución y deduplicación institucional del servidor. Guardar borradores conserva la selección sin confirmar un envío.
- Búsqueda sin distinción de acentos o mayúsculas por nombre, apellido y rol. Se presentan 20 resultados por página, con navegación anterior/siguiente y flechas arriba/abajo y Enter para seleccionar. La paginación se realiza en el navegador sobre el conjunto de contactos autorizados que la vista ya recibe. No requiere una consulta nueva ni dependencias adicionales.
- Las bandejas, la redacción y los detalles utilizan el contenedor principal de Atlantis, que reserva el espacio del encabezado fijo. Se ajustaron los márgenes del detalle, la sección de destinatarios y la navegación, con estilos limitados a mensajería.

### Comprobación manual actualizada

En escritorio y móvil, revisar /mensajes/crear, /mensajes/borradores/88, /mensajes/enviados/64 y /mensajes/64 con los contextos QA previamente documentados. Verificar que el campo aparece compacto al ingresar, que la búsqueda abre el desplegable, que se cierra al elegir o al pulsar afuera, que los grupos se agregan por separado y que el contador no duplica personas. Probar flechas, Enter, Escape, Tab, eliminación de etiquetas, cancelación de envío masivo y recuperación de un borrador. Revisar que la navegación se mantenga debajo del encabezado y que el detalle y las etiquetas se adapten al ancho disponible.

La aprobación visual interactiva final corresponde al responsable del proyecto.
### Evidencias del ajuste final

| Validación | Resultado |
| --- | --- |
| Suite completa PHPUnit | 281 pruebas, 18.911 aserciones aprobadas |
| AislamientoInstitucionalTest | 33 pruebas, 2.210 aserciones aprobadas |
| Chrome headless, escritorio 1280 px y móvil 390 px | 49 comprobaciones aprobadas |
| Sintaxis JavaScript y git diff --check | Correctos |

En Chrome se utilizaron los HTML reales de redacción y detalle rendereados durante las pruebas de Laravel, con los recursos locales y datos adicionales ficticios para comprobar la paginación. Se verificaron apertura y cierre, selección con teclado y clic, etiquetas, grupos superpuestos, confirmación cancelable, guardado de borrador, segunda página, ajuste horizontal, separación del encabezado fijo y barra superior móvil expandida. No se realizaron envíos desde el navegador.

Las pruebas de PHP se ejecutaron reutilizando el esquema existente de MySQL aislado en el puerto 33486, en un directorio temporal independiente de Laragon. Se apagó la instancia al finalizar. Se preservaron los datos QA locales y no se ejecutaron migraciones ni seeders. Sin cambios de rama, commits ni push.