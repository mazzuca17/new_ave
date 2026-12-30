<div class="modal fade" id="importar" tabindex="-1" role="dialog" aria-labelledby="tituloImportar">
    <div class="modal-dialog modal-xl" role="document" style="max-width: 95%">
        <form class="modal-content bg-white" action="{{ route('docente.calificaciones.importar') }}" method="post" enctype="multipart/form-data" style="max-height: 85vh">
            @csrf
            <input type="hidden" name="materia_ciclo" value="{{ $contexto->materia_ciclo }}">
            <input type="hidden" name="periodo" value="{{ $contexto->periodo_id }}">
            <div class="modal-header">
                <h5 class="modal-title" id="tituloImportar">Importar calificaciones</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Cerrar">&times;</button>
            </div>
            <div class="modal-body" style="overflow: auto; min-height: 0">
                <label for="archivoNotas">Archivo XLSX o CSV de AVE (hasta 4 MB)</label>
                <input type="file" class="form-control-file mb-2" id="archivoNotas" name="archivo" accept=".xlsx,.csv" required>
                <p>Ingresá la nota o elegí un estado en la columna Estado (Pendiente, Ausente o No evaluable). Las celdas vacías conservan las notas existentes.</p>
                <div id="mensajeImportar" role="alert"></div>
                <div id="revisionImportar" hidden>
                    <div class="table-responsive">
                        <table class="table table-sm table-striped" id="cambiosImportar">
                            <thead class="bg-light">
                                <tr>
                                    <th>Fila</th><th>Alumno</th><th>Columna</th><th>Actual</th>
                                    <th>Propuesta</th><th>Estado</th><th>Detalle</th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary btn-sm" type="button" data-dismiss="modal">Cancelar</button>
                <button class="btn btn-outline-primary btn-sm" type="submit">Previsualizar</button>
                <button class="btn btn-primary btn-sm" type="button" id="confirmarImportar" hidden>Confirmar importación</button>
            </div>
        </form>
    </div>
</div>
