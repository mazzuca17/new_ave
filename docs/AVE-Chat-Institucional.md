# Chat institucional de AVE

Implementación en `feature/_chat_institucional`. Actualización del 26/12/2026.

## Funcionalidad

- Cada conversación corresponde a una institución y a dos períodos de rol de membresías vigentes. Se ordenan los identificadores de los participantes antes de buscar o crear la conversación. El índice único y la transacción institucional impiden duplicados incluso si ambos usuarios la abren a la vez.
- El panel permite buscar por nombre o contenido. **Nueva** busca destinatarios habilitados por nombre o rol. El historial trae 30 mensajes por página y utiliza los cursores `antes` y `despues`.
- Cada 12 segundos, solo con la pestaña visible y en foco, se consultan los mensajes posteriores al último recibido y los cambios de lectura. La lista se solicita con `If-None-Match`. El servidor vuelve a autorizarla y devuelve HTTP 304 si no cambió. Al recuperar el foco se actualiza el chat. No se usan WebSockets ni dependencias nuevas.
- El texto admite hasta 5.000 caracteres. El servidor normaliza los saltos de línea antes de validar. Se pueden seleccionar y quitar hasta cinco adjuntos de 10 MB cada uno. Se validan nombre, extensión y tipo. `AdjuntosInstitucionalesService` los guarda en el disco privado. Solo las imágenes JPEG, PNG, GIF y WebP con tipo confirmado se muestran dentro del historial. Los demás archivos se descargan por una ruta autenticada.
- Se muestra un contador por conversación. La lectura se confirma hasta el último mensaje recibido cuando la ventana está activa y el usuario está al final del historial. Si está leyendo mensajes anteriores, conserva su posición y aparece **Ver mensajes nuevos**. La confirmación actualiza los estados **Enviado** y **Leído** y retira de la campana solo los avisos de chat correspondientes.
- Un UUID identifica cada intento de envío para que un reintento recupere el mensaje guardado. Se admiten 20 mensajes por minuto por período de rol remitente. Durante cinco segundos se rechaza un envío repetido en la misma conversación, incluso si se cambia el orden de los mismos adjuntos. También hay límites HTTP de 30 aperturas y 60 solicitudes de envío por minuto.
- La vista Blade reutiliza el encabezado, el menú lateral, la tipografía y los iconos de Atlantis. En escritorio muestra dos paneles. En móvil, la flecha junto al avatar permite volver a la lista. Las fechas usan el formato de español de Argentina.

## Autorización

Se reutilizan `AccesoInstitucionalService`, `InstitutionContextService` y `NotificacionesInstitucionalesService`. El chat aplica los permisos de mensajería de AVE y verifica el contexto y la relación de los participantes para listar, abrir, enviar, marcar lectura, descargar adjuntos y mostrar notificaciones.

| Relación | Condición |
| --- | --- |
| Colegio ↔ Colegio, Docente, Alumno o Padre | Misma institución y perfiles vigentes. Padre requiere una responsabilidad familiar efectiva. |
| Docente ↔ Docente | Asignaciones vigentes en una materia compartida del curso correspondiente y ciclo activo. |
| Docente ↔ Alumno | Materia compartida, asignación docente e inscripción vigente en el mismo curso y ciclo activo. |
| Alumno ↔ Alumno y demás combinaciones | Sin autorización según las reglas de mensajería existentes. |
| Superadmin | Excluido. |

La revocación impide el acceso de ambas partes y conserva el historial. Cambiar de institución o rol separa conversaciones, notificaciones y adjuntos. La pestaña anterior descarta el historial y los avisos del chat al detectar el cambio. Una solicitud con contexto desactualizado recibe HTTP 409. Una conversación o un archivo ajeno devuelve HTTP 404.

## Datos QA locales preparados

Se utilizaron las cuentas ficticias preexistentes de AVE-012. Las siguientes credenciales son exclusivamente de prueba en el entorno local.

Contraseña QA común: `AVE012-Ficticia!26`.

| Cuenta | Contextos para probar |
| --- | --- |
| `colegio.multi@example.test` | Colegio A y B, rol Colegio |
| `docente.multi@example.test` | Colegio A y B, rol Docente |
| `alumno.a@example.test` | Colegio A, Alumno |
| `alumno.b@example.test` | Colegio B, Alumno |
| `padre.activo@example.test` | Colegio A, Padre con responsabilidad vigente |
| `padre.a@example.test` | Perfil familiar revocado |
| `global@example.test` | Superadmin |

| Institución | Conversación ficticia | URL desde un contexto autorizado |
| --- | --- | --- |
| AVE012 Colegio A (9142) | Colegio–Docente, 35 mensajes | http://ave.test/chat?conversacion=1 |
| A | Colegio–Alumno A, 4 mensajes | http://ave.test/chat?conversacion=2 |
| A | Colegio–Padre activo, 4 mensajes | http://ave.test/chat?conversacion=3 |
| AVE012 Colegio B (9143) | Colegio–Docente, 35 mensajes | http://ave.test/chat?conversacion=4 |
| B | Colegio–Alumno B, 4 mensajes | http://ave.test/chat?conversacion=5 |

Cada conversación incluye una imagen PNG ficticia, un TXT y mensajes en distintos estados de lectura. En total quedaron **5 conversaciones, 82 mensajes y 10 adjuntos**. Los números de la tabla corresponden a la base local `ave`. Los identificadores del entorno aislado son distintos.

`ChatInstitucionalQaSeeder` requiere los datos ficticios de AVE-012 y valida las cuentas, las instituciones y los permisos vigentes. En el entorno local, `php artisan db:seed --class=ChatInstitucionalQaSeeder` permite preparar las conversaciones que falten. Omite las que ya existen y conserva sus mensajes y lecturas. No crea cuentas ni cambia claves.

## Revisión manual

1. Ingresá en [AVE](http://ave.test/login) con la cuenta Colegio y elegí el Colegio A en el [selector de contexto](http://ave.test/contexto). Abrí [Chat institucional](http://ave.test/chat) desde el menú lateral.
2. Abrí la conversación 1. Verificá la primera página de 30 mensajes y cargá los cinco anteriores. Buscá `Mensaje ficticio 1` y el nombre del docente. Usá **Nueva** y elegí al mismo docente. Se debe abrir la conversación existente.
3. Abrí la conversación 2. Seleccioná dos adjuntos y probá quitarlos con la cruz. Volvé a elegir una imagen y un TXT, escribí un mensaje y envialo. Ingresá como Alumno A desde un perfil de navegador separado. Comprobá el contador y abrí la notificación. Verificá la imagen dentro del historial y la descarga del TXT.
4. Usá los perfiles Colegio y Docente en la conversación 1. Desplazá el historial del docente hacia arriba y enviá otro mensaje desde Colegio. Con la ventana del docente activa, esperá hasta 12 segundos. Debe aparecer **Ver mensajes nuevos** sin mover la lectura. Tocá ese botón y comprobá el cambio de **Enviado** a **Leído** en Colegio. En una pestaña oculta o sin foco no se inician consultas periódicas.
5. Dejando abierto el chat de A, cambiá a Colegio B en otra pestaña de la misma sesión. Al volver, la pestaña anterior debe avisar que cambió el contexto y ocultar los contenidos. Actualizá la página y comprobá las conversaciones 4 y 5. Desde B, [el historial 1](http://ave.test/chat/1/mensajes) y [el historial 2](http://ave.test/chat/2/mensajes) de A deben responder con HTTP 404. Probá también el enlace del archivo de A.
6. Como Alumno A, verificá que **Nueva** excluya a otros alumnos. Como Padre activo, comprobá la conversación 3. El perfil familiar revocado y el Superadmin deben quedar sin acceso al chat.
7. Probá el menú hamburguesa en escritorio y móvil. En móvil elegí una conversación, volvé a la lista con la flecha y buscá un destinatario. Verificá que los textos largos y las imágenes queden dentro del panel.

## Evidencias del 22/12/2026

- En MySQL 8.4.3 aislado de Laragon, puerto 33489 y directorio temporal independiente, se ejecutaron las 58 migraciones desde cero y `RoleSeeder`. La suite completa en una base limpia aprobó **288 pruebas y 21.116 aserciones** en 58,552 segundos. Las cuatro pruebas iniciales del chat aprobaron 310 aserciones. Una ejecución previa con datos QA cargados había afectado una aserción de conteo de `ResponsabilidadesAlumnosTest`.
- `tests/manual/chat-concurrencia.php` usó dos procesos HTTP del kernel Laravel en la misma institución. Las aperturas simultáneas en ambos sentidos devolvieron la misma conversación (13). Dos envíos concurrentes con el mismo UUID devolvieron el mismo mensaje (192). Se comprobó la unicidad en MySQL.
- Las pruebas iniciales cubrieron paginación, lectura, notificaciones, adjuntos, aislamiento institucional, contexto vencido, roles, revocación académica y repetición de mensajes.
- Se ejecutó el seeder dos veces en MySQL aislado y dos veces en la base local. Cada entorno conservó las cinco conversaciones, 82 mensajes y diez adjuntos.
- Tras la validación aislada, la revisión local con `--pretend` confirmó que la migración solo crea `chat_conversaciones`, `chat_mensajes`, `chat_adjuntos`, sus índices y claves foráneas. Se aplicó exclusivamente `2026_12_22_000003_create_chat_institucional.php`. La base local `ave` pasó de 57 a 58 migraciones y conservó 17 usuarios, cinco instituciones, 16 membresías y ocho notificaciones preexistentes.
- En Chrome a 1280 × 900 y 390 × 844 se verificaron el ingreso como Alumno A, la conversación 2 con cuatro mensajes, la imagen privada, el encabezado, el menú lateral y la navegación móvil entre paneles.

## Verificación incremental del 23/12/2026

Se conservó la ejecución completa ya aprobada. Para las nuevas comprobaciones se usó el MySQL de pruebas en `127.0.0.1:33489`, con base `ave` y directorio de datos temporal verificado. La base de Laragon se consultó en modo de solo lectura para confirmar los datos QA. No se volvieron a ejecutar las migraciones ni el seeder.

Se ejecutaron únicamente los seis casos nuevos de `tests/Feature/ChatInstitucionalTest.php`, con filtros de PHPUnit por método. **Pasaron las 6 pruebas y 502 aserciones nuevas**.

| Casos | Aserciones | Resultado |
| --- | ---: | --- |
| Búsqueda literal y por nombre, respuesta condicional, lectura parcial por rol, tipo real de adjuntos, repetición y límites por remitente | 184 | 2 aprobados |
| Cierre de responsabilidad familiar, conservación de historial, docentes con curso y ciclo vigentes | 152 | 2 aprobados |
| Texto con saltos de línea y caracteres acentuados, archivos inválidos por nombre, tipo, tamaño o cantidad, descarga con nombre en español | 166 | 2 aprobados |

### Comprobaciones en Chrome

- En escritorio a 1366 × 880 se abrió una notificación de chat. Se retiró el aviso leído y se conservó el de otro módulo. Un envío superpuesto con la consulta de novedades se mostró una sola vez. El borrador posterior se conservó y el texto con etiquetas se presentó como texto. Se observó HTTP 304 para la lista sin cambios y cero consultas del temporizador al simular pérdida de foco o pestaña oculta.
- Con Docente y Alumno A en sesiones separadas se comprobó que el contador permanecía en uno mientras el alumno revisaba el historial. **Ver mensajes nuevos** quitó el pendiente y el docente recibió **Leído**. A 360 × 800 el documento midió 360 px al abrir y al terminar la transición del menú de Atlantis.
- A 375 × 812 se descartó una selección de seis archivos, se enviaron una imagen y un TXT, se comprobó la vista de la imagen y se descargó el texto original. La posición del historial quedó al final después de cargar la imagen.
- En una segunda pestaña del docente se seleccionó Colegio B. Al volver a la primera, la consulta del chat de A recibió HTTP 409. Quedaron cero mensajes, conversaciones y avisos de chat visibles. El adjunto de A devolvió HTTP 404.
- Pasaron la comprobación de sintaxis de los PHP modificados en esta etapa y `node --check public/js/chat-institucional.js`.

Las capturas locales están en `%TEMP%/ave-chat-0f9399eae8464b0d970888c653c0faf3/`. Las iniciales son `chat-escritorio.png`, `chat-movil-mensajes.png` y `chat-movil-conversaciones.png`. Las verificaciones adicionales quedaron en `chat-qa-menu-escritorio.png`, `chat-qa-menu-movil.png`, `chat-qa-lista-movil.png`, `chat-qa-busqueda-movil.png`, `chat-qa-pendiente-movil.png`, `chat-qa-lectura-movil.png`, `chat-qa-confirmacion-escritorio.png`, `chat-qa-adjuntos-movil.png` y `chat-qa-cambio-contexto.png`.

En la consola aparecieron errores de scripts compartidos en `js/demo.js` (`$.notify is not a function`) y en el inicio del docente (`$ is not defined`). No impidieron las interacciones del chat y quedaron fuera de los cambios del módulo. La aprobación visual final corresponde al responsable del proyecto.

## Aceptación funcional del 26/12/2026

### Aprobadas

Se ejecutó `node --check public/js/chat-institucional.js` y se probó el módulo en Chrome con el marcado de la vista Blade, estilos locales y respuestas HTTP simuladas. La ejecución final terminó sin errores de consola.

- Se abrió una conversación con 30 mensajes y se cargaron los cinco anteriores. Al agregar 61 novedades, una consulta mostraba 65 mensajes en total. Tras corregir la paginación, esa misma consulta mostró los 96. El cliente sigue el cursor mientras haya páginas y el identificador avance.
- Al volver al final del historial se confirmó la lectura hasta el mensaje 96. Se verificó el indicador **Leído** y la eliminación del aviso de chat de la campana, conservando el de otro módulo.
- Se demoró la respuesta de lectura del mensaje 98 y se incorporaron dos mensajes durante el envío. Al liberar la respuesta, el cliente confirmó hasta el 100 sin esperar otra consulta periódica.
- Se quitó un TXT seleccionado, se volvió a elegir y se verificó un único archivo en el formulario enviado. El campo quedó vacío y apareció el mensaje 97.
- En escritorio a 1366 × 880 se revisaron ambas columnas. En móvil a 360 × 800 se verificaron el regreso a la lista, la reapertura de la conversación y el acceso al formulario. El documento midió 360 px de ancho. Las capturas `aceptacion-escritorio.png`, `aceptacion-movil.png` y `aceptacion-lista.png` quedaron en el directorio temporal indicado arriba.

### Bloqueadas

El MySQL aislado de las verificaciones anteriores en `127.0.0.1:33489` devolvió el error de conexión 2003. Quedaron bloqueadas las pruebas de integración del chat, la prueba de concurrencia y la suite completa. La base de desarrollo quedó intacta.

### Pendientes

Verificar con dos sesiones reales la recepción de más de 30 novedades, la lectura simultánea con un envío, la persistencia de adjuntos y la actualización de la campana. Queda pendiente la aprobación visual del responsable con la navegación completa de AVE en escritorio y móvil, según los pasos de **Revisión manual**.
