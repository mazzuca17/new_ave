# Instrucciones de desarrollo para AVE

## Alcance

Estas instrucciones aplican al repositorio completo y a sus subdirectorios.

Antes de comenzar una tarea:

1. Revisar las instrucciones globales y del directorio aplicables.
2. Limitar el relevamiento al alcance de la tarea.
3. Evitar repetir relevamientos que ya estén documentados y sigan vigentes.
4. Verificar si la funcionalidad ya existe total o parcialmente en `develop` o en PR históricos relevantes.

## Arquitectura

AVE es una aplicación Laravel 8 MVC desarrollada con PHP, Blade, JavaScript y MySQL.

Respetar la arquitectura, nomenclatura, estructura y estilo existentes del módulo involucrado.

No asumir la existencia de DTO, servicios, entidades u otras capas si no existen en el módulo involucrado. Seguir los patrones efectivamente utilizados por ese módulo.

No introducir refactorizaciones amplias ni modificar funcionalidades ajenas a la tarea.

## Entorno local

El entorno de desarrollo utiliza Windows y Laragon, con Apache, PHP y MySQL provistos por Laragon.

Debe mantenerse una única base de datos local denominada `ave`, usando la configuración de charset y collation compatible con el proyecto.

No crear bases de datos adicionales, usuarios adicionales de MySQL ni ambientes paralelos sin autorización expresa.

## Repositorio y ramas

Repositorio: `mazzuca17/new_ave`.

Las ramas de trabajo deben utilizar el formato:

```text
feature/_modulo_o_tarea_nueva
```

Las ramas feature deben crearse desde `develop` y solo pueden crearse o seleccionarse cuando el ticket lo autorice expresamente.

La integración hacia `develop` y posteriormente hacia `main` se realiza manualmente.

No realizar commits, pushes, merges, rebases ni operaciones equivalentes sin autorización explícita.

## Convenciones de código

- Mantener los nombres y el idioma utilizados por el módulo.
- No traducir identificadores existentes.
- No introducir nombres en inglés cuando el código existente utiliza español.
- Respetar los patrones actuales de controladores, modelos, middleware, vistas Blade, JavaScript y tests.
- No agregar comentarios innecesarios.
- Los comentarios, mensajes de error y logs nuevos deben seguir el idioma predominante del módulo.
- Evitar cambios de formato o modificaciones ajenas al ticket.

## Seguridad, roles y aislamiento

Priorizar:

- Validación de entradas.
- Protección de credenciales, claves, tokens y datos sensibles.
- Autorización mediante los roles y permisos existentes.
- Uso correcto del middleware de autenticación y autorización.
- Aislamiento de datos entre instituciones.
- Verificación de la institución asociada en consultas y operaciones.
- Ausencia de comunicaciones externas no solicitadas.

No exponer contraseñas, claves, tokens ni datos sensibles en informes, logs o respuestas.

## Base de datos, migraciones y seeders

Antes de ejecutar migraciones o seeders:

1. Revisar sus dependencias y orden de ejecución.
2. Verificar si la base está vacía o contiene datos que deban conservarse.
3. Confirmar que no existan operaciones destructivas.
4. Identificar inconsistencias conocidas y documentar su impacto.
5. Ejecutar únicamente los seeders necesarios y compatibles con el alcance.

No modificar migraciones existentes ni ejecutar operaciones destructivas sobre la base de datos, incluyendo `migrate:fresh`, `migrate:reset`, `migrate:refresh`, rollbacks o comandos equivalentes, salvo autorización específica.

## Dependencias y configuración

Priorizar soluciones simples, mantenibles y proporcionales a las necesidades reales del proyecto.

Evitar actualizaciones de PHP, Laravel, Composer, NPM o dependencias, así como instalaciones de paquetes innecesarias.

No modificar configuraciones ajenas a la tarea. Los cambios locales de `.env` deben permanecer fuera del control de versiones.

## Validación

No considerar una funcionalidad terminada sin evidencias de validación.

Antes de finalizar una tarea:

1. Revisar los archivos modificados.
2. Ejecutar las validaciones relevantes.
3. Probar manualmente la funcionalidad afectada cuando corresponda.
4. Verificar migraciones, permisos, rutas, autenticación y aislamiento institucional cuando sean parte del alcance.
5. Confirmar que no se hayan introducido cambios ajenos.
6. Revisar el estado final de Git.

No ejecutar pruebas que eliminen o modifiquen datos de desarrollo sin autorización.

## Autorizaciones

No repetir solicitudes de autorización para acciones expresamente autorizadas en el ticket.

Solicitar autorización únicamente cuando la acción no esté contemplada por el ticket, exista un riesgo material no previsto o sea necesaria una operación destructiva.

Respetar siempre las confirmaciones obligatorias de las herramientas.

## Comunicación e informes

Explicar brevemente:

- Qué se modificó.
- Por qué se modificó.
- Cómo funciona.
- Qué conceptos técnicos están involucrados.
- Qué validaciones aportan evidencia del resultado.

Mantener los informes y las propuestas concisos.


## Consistencia visual y experiencia de usuario

Toda interfaz nueva o modificada debe respetar la identidad
visual y las convenciones de diseño existentes en AVE.

Antes de implementar una vista, revisar los layouts, componentes,
estilos y pantallas equivalentes del proyecto.

Reutilizar los recursos existentes y evitar introducir diseños
independientes, estilos duplicados o dependencias innecesarias.

Mantener coherencia en navegación, tipografía, colores, botones,
formularios, tablas, alertas, espaciados y estados vacíos.

La consistencia visual y el comportamiento responsive forman
parte de los criterios de aceptación de cada funcionalidad.

No considerar validada una interfaz únicamente porque las
pruebas automatizadas hayan sido aprobadas.

Mantener Atlantis, Bootstrap 4.1.3, Lato, la paleta y la iconografía
existentes, tomando las pantallas actuales de AVE como referencia.
No modificar estilos globales de otros módulos ni incorporar nuevas
fuentes, frameworks o dependencias para resolver diferencias visuales.

Las pantallas globales y de error deben poder renderizarse sin
institución ni rol activo; las de error, también sin sesión autenticada.
Conservar los layouts institucionales donde se exige contexto, sin
debilitar permisos ni modificar reglas de negocio para reutilizarlos.

Registrar la revisión visual de escritorio y móvil. Si no hay navegador,
entregar rutas y pasos de comprobación y dejar pendiente la aprobación
visual, aunque la compilación y las pruebas automatizadas pasen.

Las correcciones visuales acotadas deben usar clases o estilos limitados a las
pantallas afectadas. Diferenciar acciones principales, secundarias y destructivas,
separar enlaces consecutivos y presentar estados vacíos y badges consistentes.
Reutilizar Bootstrap 4.1.3; no cargar versiones alternativas para componentes locales.

Toda pantalla autenticada de AVE debe reutilizar la estructura común de navegación
del sistema, incluyendo el encabezado completo y el sidebar funcional.
No se permite crear encabezados alternativos ni duplicar componentes de navegación.
Las diferencias por rol o contexto deben resolverse mediante condiciones dentro de
los componentes compartidos, conservando su estructura visual.
El botón hamburguesa debe abrir y cerrar el sidebar mediante el comportamiento
original de Atlantis, tanto en escritorio como en móvil; no se permite ocultarlo
ni reemplazarlo por un elemento decorativo en pantallas autenticadas.
Sin contexto institucional activo, conservar el sidebar y mostrar únicamente las
opciones globales disponibles. Con institución y rol seleccionados, mostrar además
las opciones autorizadas correspondientes, sin modificar las reglas de acceso.


## Metodología de trabajo

Priorizar la ejecución de bloques funcionales completos en lugar de fragmentar innecesariamente las tareas.

Cuando un ticket autorice expresamente el relevamiento, implementación y validación:

- Ejecutar todas las etapas sin solicitar confirmaciones intermedias.
- Aprovechar relevamientos, documentación y pruebas existentes.
- Evitar repetir análisis que continúen vigentes.
- Resolver directamente errores menores dentro del alcance autorizado.
- Agrupar cambios relacionados.
- Ejecutar pruebas focalizadas durante la implementación y la suite completa al finalizar.
- Consolidar la documentación y las evidencias en un único informe final.
- Mantener informes concisos y evitar repetir información.

Detenerse únicamente ante decisiones funcionales no definidas, riesgos materiales, operaciones destructivas o modificaciones fuera del alcance autorizado.

La validación visual final del frontend estará a cargo del responsable del proyecto. Mantener obligatoriamente la identidad visual existente y proporcionar las rutas necesarias para su revisión manual.

No realizar commits, pushes, merges ni cambios de rama sin autorización expresa.

## Consistencia visual obligatoria para nuevos módulos

Todos los listados administrativos y de consulta deben utilizar DataTables con los estilos y controles compartidos de AVE, al 100 % del ancho disponible, con búsqueda, ordenamiento y paginación. Ofrecer 10, 25, 50 o 100 registros por página y mostrar 10 por defecto. La excepción son las planillas editables que requieren navegación entre celdas.

Usar como referencia directa las pantallas aprobadas de esquemas de calificación, períodos, cierres y planilla docente. Reutilizar DataTables al ancho disponible, filtros, paginación, botones y badges de AVE. Mantener fondos blancos y grises y la tipografía original.

Presentar consultas y formularios en modales Bootstrap sin superposición, con altura máxima del 85 % de la ventana, cuerpo desplazable y encabezados de tabla fijos. Usar filas compactas, detalle por acción y fechas dd/mm/aaaa. Mostrar nombres y versiones legibles en los historiales. Comparar ambos perfiles autenticados en escritorio al 100 % y móvil con varios registros.

## Jerarquía visual de formularios y editores en modales

- Tomar como referencia los modales de Calificaciones. Usar fondo blanco en el cuerpo, los formularios, los bloques y los campos. Reservar el gris claro para bordes suaves y separadores.
- Aplicar 24 px de padding uniforme al cuerpo en escritorio y 16 px en móvil. Separar las secciones entre 20 y 24 px con líneas horizontales discretas.
- Usar títulos principales de 18 a 20 px semibold, títulos de sección y de bloque de 16 px semibold o negrita en gris oscuro y etiquetas de 13 a 14 px con peso medio.
- Alinear etiquetas, campos y botones. Usar la navegación de Atlantis para las pestañas, con la activa bien diferenciada e indicadores de error discretos solo después de detectar errores de validación.
- Mantener el máximo del 85 % de la altura de la ventana y el scroll interno, con encabezado, pestañas y pie visibles. Revisar cada pestaña en escritorio y móvil.
