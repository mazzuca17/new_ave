<div class="table-responsive ave-eventos-recientes">
    <style>
        .ave-eventos-recientes .table th, .ave-eventos-recientes .table td { color: #fff !important; }
    </style>
    <table class="table text-white" style="color: #fff;">
        <thead>
            <tr>
                <th><b>Nombre<b></th>
                <th><b>Materia<b></th>
                <th><b>Comentarios<b></th>
                <th><b>Curso<b></th>
                <th><b>Fecha<b></th>

            </tr>
        </thead>

        <tbody>
            @foreach ($eventos as $item)
                <tr class="row100 body">
                    <td class="cell100">
                        {{ $item['title'] }}
                    </td>
                    <td class="cell100">
                        {{ $item['materia'] }}
                    </td>
                    <td class="cell100">
                        {{ $item['description'] }}
                    </td>
                    <td class="cell100">
                        {{ $item['curso'] }}
                    </td>
                    <td class="cell100">
                        {{ $item['fecha'] }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
