# Comunicados institucionales

## Alcance funcional

El módulo incorpora un muro institucional de comunicados con publicaciones destacadas, borradores, edición, archivado y restauración, búsqueda por título o contenido y paginación de 10 publicaciones. El detalle dispone de comentarios paginados, imágenes JPG/PNG visibles en el comunicado y adjuntos descargables. Se admiten hasta 10 archivos de 2 MB por comunicado, en los formatos JPG, JPEG, PNG, PDF, DOC y DOCX. Colegio puede retirar adjuntos y descartar borradores.

| Rol activo | Acceso |
| --- | --- |
| Colegio | Muro completo de la institución, creación, edición, publicación, borradores, archivado, restauración y comentarios habilitados. |
| Docente, Alumno | Muro y detalle de publicaciones vigentes dirigidas al usuario, su rol o sus cursos autorizados. Comentarios si la publicación los admite. |
| Padre | Igual que los demás lectores, sujeto a responsabilidad efectiva en la institución. La selección por curso utiliza los alumnos bajo su responsabilidad efectiva. |
| Superadmin, sin contexto vigente | Acceso institucional rechazado. |

El selector compartido con Mensajería permite elegir personas, grupos por rol, cursos completos o un rol dentro de un curso. Las selecciones son acumulativas y la cantidad de usuarios se deduplica. Para dirigirse exclusivamente a alumnos de un curso, seleccionar el grupo `Curso - Alumno`. Los cursos corresponden al ciclo activo de la institución. Docentes se vinculan por materias asignadas, alumnos por inscripción vigente y padres por responsabilidad efectiva. La audiencia se evalúa al consultar, de modo que los cambios de contexto, matrícula, rol o responsabilidad afectan el acceso. Colegio puede consultar todos los comunicados de su institución.

Los comentarios pueden habilitarse o cerrarse desde la edición. Al cerrar los comentarios se conservan los existentes. Los borradores y archivados se mantienen disponibles para Colegio. El archivado retira la publicación y sus archivos del acceso de lectores. La notificación interna se genera al publicar y para los nuevos destinatarios al ampliar la audiencia. Se marca leída al abrir el detalle y se filtra por el contexto y acceso actuales. Las nuevas incorporaciones a un grupo pueden consultar las publicaciones vigentes que les correspondan.

## Implementación

- Rutas `comunicados.*` con autenticación, institución y contexto institucional, incluido el token de contexto para escrituras.
- `ComunicadoController` y `ComunicadosInstitucionalesService` centralizan consultas autorizadas, validación y resolución del público. Se reutilizan `AccesoInstitucionalService`, `InstitutionContextService`, `ResponsabilidadAlumnoService`, `AdjuntosInstitucionalesService` y `NotificacionesInstitucionalesService`.
- La migración `2026_12_22_000002_create_comunicados.php` crea `comunicados`, `comunicados_adjuntos` y `comunicados_comentarios`. Los destinatarios se conservan como una selección JSON de claves. La referencia institucional utiliza `RESTRICT` para preservar el ciclo de vida histórico del Colegio.
- Archivos privados en `storage/app/private/ave012/comunicados`. Cada descarga y vista inline verifica el contexto, la visibilidad de la publicación y la pertenencia del adjunto. Se emiten encabezados de caché privada y protección MIME. Los archivos nuevos se limpian si falla la transacción y los eliminados se retiran después de confirmar.
- Vistas Blade en `resources/views/comunicados`, con layout y navegación compartidos, Atlantis, Bootstrap 4.1.3, Lato y selector de destinatarios existente. El contenido y los comentarios se renderizan como texto escapado.

## Preparación QA

Para preparar la aceptación manual local, verificar primero que la conexión corresponda a la base `ave` de Laragon, que el esquema anterior esté vigente y que la migración nueva esté pendiente. El seeder depende de los fixtures reconocibles de `Ave012QaSeeder` y del catálogo de roles institucionales existente.

```powershell
php artisan migrate --path=database/migrations/2026_12_22_000002_create_comunicados.php
php artisan db:seed --class=ComunicadosInstitucionalesQaSeeder
```

`ComunicadosInstitucionalesQaSeeder` identifica ambas instituciones ficticias y el Colegio QA. Crea 14 comunicados por institución, incluidos un destacado con imagen y comentario, un PDF protegido dirigido a alumnos, audiencias por rol y curso, comentarios abiertos/cerrados, un borrador y un archivado. Se puede ejecutar reiteradamente sin duplicar los fixtures identificados por institución, autor y título. Los seeders no envían notificaciones.

El 22/12/2026 se verificó la conexión efectiva a MySQL de Laragon (base `ave`, puerto 3306). La migración estaba pendiente y sus tres tablas no existían. La simulación con `--pretend` confirmó que el método `up` solo crea las tablas, índices y claves foráneas del módulo. Se aplicó exclusivamente esa migración y se ejecutó el seeder dos veces. Ambas ejecuciones finalizaron con 28 comunicados, 4 adjuntos y 2 comentarios. Las cantidades de registros de todas las tablas preexistentes se conservaron, con el incremento de una fila en el registro de migraciones (56 a 57). Se conservaron los 17 usuarios, las 5 instituciones, las 16 membresías y las 8 notificaciones existentes.

## Revisión manual

### Cuentas ficticias existentes

Ingresar en [http://ave.test/login](http://ave.test/login), verificado con HTTP 200. Utilizar perfiles de navegador independientes o cerrar sesión entre usuarios. La contraseña común de estas cuentas exclusivamente ficticias es `AVE012-Ficticia!26`. Se comprobó que coincide con los hashes existentes de las siete cuentas, sin cambiar contraseñas.

| Usuario | Contextos disponibles |
| --- | --- |
| `colegio.multi@example.test` | Colegio A y B |
| `docente.multi@example.test` | Docente A y B |
| `alumno.a@example.test` | Alumno A, Curso A |
| `alumno.b@example.test` | Alumno B, Curso B |
| `padre.activo@example.test` | Padre A, responsabilidad efectiva sobre Alumno A |
| `padre.a@example.test` | Sin responsabilidad efectiva ni contexto institucional vigente |
| `global@example.test` | Superadmin global |

Elegir la institución y el rol en [http://ave.test/contexto](http://ave.test/contexto). AVE012 Colegio A tiene ID 9142 (Curso A, ID 2493) y AVE012 Colegio B, ID 9143 (Curso B, ID 2494). El usuario con un único contexto Alumno ingresa directamente.

### Ejemplos disponibles y URLs

Los IDs corresponden a los registros efectivamente creados en esta base local. Colegio puede consultar todos los ejemplos de su institución.

| Ejemplo | Institución A | Institución B | Resultado esperado para lectores |
| --- | --- | --- | --- |
| 01 · General, destacado, imagen y comentario | [A 01](http://ave.test/comunicados/1) | [B 01](http://ave.test/comunicados/15) | Visible a todos los roles institucionales autorizados; primero en el muro; permite comentar. |
| 02 · Alumnos, PDF | [A 02](http://ave.test/comunicados/2) | [B 02](http://ave.test/comunicados/16) | Solo Alumno de la institución; comentarios cerrados. |
| 03 · Alumno y Padre del curso | [A 03](http://ave.test/comunicados/3) | [B 03](http://ave.test/comunicados/17) | Alumno del curso y Padre con responsabilidad efectiva; permite comentar. Docente queda excluido. |
| 04 · Docentes | [A 04](http://ave.test/comunicados/4) | [B 04](http://ave.test/comunicados/18) | Solo Docente de la institución; comentarios cerrados. |
| 05 · Curso completo | [A 05](http://ave.test/comunicados/5) | [B 05](http://ave.test/comunicados/19) | Alumno, Docente asignado y Padre autorizado del curso; permite comentar. |
| 06 a 12 · Generales | [A](http://ave.test/comunicados?q=QA%20Comunicados%20A) | [B](http://ave.test/comunicados?q=QA%20Comunicados%20B) | Comentarios habilitados en 07, 09 y 11; cerrados en 06, 08, 10 y 12. |
| 13 · Borrador | [A 13](http://ave.test/comunicados/13) | [B 13](http://ave.test/comunicados/27) | Acceso exclusivo de Colegio. |
| 14 · Archivado | [A 14](http://ave.test/comunicados/14) | [B 14](http://ave.test/comunicados/28) | Acceso exclusivo de Colegio. |

### Guion de aceptación

1. **Muro y búsqueda.** Como Colegio A, abrir [el muro](http://ave.test/comunicados) y buscar [QA Comunicados A](http://ave.test/comunicados?q=QA%20Comunicados%20A). Debe haber 12 publicaciones vigentes, 10 en la primera página (01 destacada al comienzo) y 2 en la [segunda página](http://ave.test/comunicados?q=QA%20Comunicados%20A&page=2). Buscar [QA Comunicados B](http://ave.test/comunicados?q=QA%20Comunicados%20B) dentro de A debe devolver un estado vacío. Cambiar a B y repetir.
2. **Audiencia.** Abrir las URLs de la tabla con cada cuenta. En A, Docente ve 10 publicaciones, Alumno 11 y Padre activo 10. En B, Docente ve 10 y Alumno 11. Para todas las cuentas, abrir un comunicado de la otra institución debe retornar 404 al tener un contexto válido. Padre sin contexto y Superadmin deben quedar sin acceso institucional. Un lector tampoco puede abrir [la creación](http://ave.test/comunicados/crear) ni [la edición](http://ave.test/comunicados/1/editar).
3. **Imágenes y PDF.** Alumno A puede abrir [imagen A](http://ave.test/comunicados/1/adjuntos/1?imagen=1) en línea y [PDF A](http://ave.test/comunicados/2/adjuntos/2) como descarga. Alumno B puede abrir [imagen B](http://ave.test/comunicados/15/adjuntos/3?imagen=1) y [PDF B](http://ave.test/comunicados/16/adjuntos/4). Los PDF muestran un documento ficticio con su letra correspondiente. Docente A y Padre activo A deben obtener 404 al intentar descargar el PDF A; Alumno A debe obtener 404 con ambos archivos B. Probar [un adjunto de otro comunicado](http://ave.test/comunicados/1/adjuntos/2), que también debe devolver 404, aun como Colegio A. Sin sesión, las URLs privadas deben requerir autenticación.
4. **Comentarios.** Como Alumno A, abrir [A 01](http://ave.test/comunicados/1), comprobar el comentario inicial y escribir un comentario ficticio. En [A 02](http://ave.test/comunicados/2) debe aparecer “Comentarios cerrados” y no debe estar disponible el formulario. Como Colegio A, editar el comunicado 01, deshabilitar comentarios y guardar; al volver con Alumno A se conservan los comentarios anteriores y se impide agregar nuevos. Restablecer la opción al concluir.
5. **Redacción y notificaciones.** Como Colegio A, abrir [Crear comunicado](http://ave.test/comunicados/crear), ingresar título y contenido con el prefijo QA Manual, seleccionar Alumno A y el grupo Curso A - Alumno, verificar que el contador deduplica destinatarios, adjuntar una imagen y un PDF de prueba, y guardar como borrador. Desde [Borradores](http://ave.test/comunicados?estado=borradores), abrir el nuevo registro, editar y publicar. Alumno A debe recibir una notificación interna, verla en la campana y marcarla como leída al abrir el detalle. Docente A y Alumno B quedan excluidos. Ampliar la audiencia a Docente A y guardar; debe notificarse el nuevo destinatario. Verificar el acceso previo al borrador con la URL de detalle que se obtiene al guardarlo.
6. **Estados.** Verificar [el borrador A 13](http://ave.test/comunicados/13/editar) desde Colegio y comprobar que su detalle devuelve 404 para lectores. Desde [Archivados](http://ave.test/comunicados?estado=archivados), consultar [A 14](http://ave.test/comunicados/14) y restaurarlo; debe volver al muro. Archivarlo nuevamente para recuperar el estado inicial. Archivar también el comunicado creado en el paso anterior y comprobar que los lectores pierden acceso al detalle y sus adjuntos. Crear y descartar un segundo borrador QA Manual para comprobar la eliminación de borradores.

Se verificaron las audiencias usando el servicio institucional sobre los registros locales, incluidos los vínculos por curso y la responsabilidad efectiva del Padre A. Los cuatro archivos existen en almacenamiento privado y sus tipos MIME reales coinciden con PNG y PDF.

Con una sesión HTTP real de Alumno A en `ave.test` se obtuvo 200 en el muro, el detalle A 01, la imagen A y el PDF A (con tipos MIME correctos). Se obtuvo 404 en A 04, B 01, A 13, A 14, la imagen B y el adjunto asociado a otro comunicado. La creación devolvió 403. Los pasos interactivos de edición, publicación, comentarios y notificaciones se dejan para la aceptación manual, utilizando únicamente publicaciones ficticias.

Revisar en escritorio (1440 × 900) y móvil (390 × 844) el encabezado y sidebar comunes, la hamburguesa, la posición del contenido, los badges, las acciones, el selector, los estados vacíos, la paginación y el ajuste de imágenes. La aprobación visual interactiva final corresponde al responsable del proyecto.

## Validación

Durante la validación original se utilizaron pruebas transaccionales contra MySQL aislado de Laragon (puerto 33486, directorio temporal independiente). Se preservó la modificación local histórica de `2023_01_04_174405_create_students.php`. En esa etapa no se aplicaron migraciones sobre la base de desarrollo; la posterior preparación manual local se registra en la sección Preparación QA. La suite completa aprobada no se repitió para esta preparación.

| Evidencia | Resultado |
| --- | --- |
| Suite completa PHPUnit | 284 pruebas, 19.968 aserciones aprobadas. |
| `ComunicadosInstitucionalesTest` tras el ajuste visual | 3 pruebas, 228 aserciones aprobadas. Incluye borradores, archivos privados, audiencia de curso, roles, comentarios, notificaciones reales, paginación, archivado y rechazo de recursos ajenos. |
| Renderizado adicional de muro, redacción y detalle | 3 rutas HTTP correctas, 64 aserciones aprobadas. |
| Chrome headless (1280 y 390 px) | Seis vistas comprobadas. Contenido debajo del encabezado fijo, sidebar presente, ausencia de desbordamiento horizontal y selección de grupos funcional en el formulario. Se utilizó la clase `content` de la versión efectiva de Atlantis para respetar su margen superior. |
| Seeder QA | Dos ejecuciones correctas sobre los fixtures AVE-012, con 28 comunicados, 2 adjuntos y 2 comentarios al finalizar. Los archivos QA se guardaron en un directorio temporal separado. |
| Sintaxis PHP y `git diff --check` | Correctos. |

La aprobación visual interactiva sigue a cargo del responsable. Sin cambios de rama, commits ni push.
