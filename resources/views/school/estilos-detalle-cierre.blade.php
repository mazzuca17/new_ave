@push('styles')
<style>
    .detalle-cierre .modal-content {
        max-height: 85vh;
        max-height: 85dvh;
    }
    .detalle-cierre .modal-header,
    .detalle-cierre .modal-footer {
        flex-shrink: 0;
        padding: .65rem 1rem;
    }
    .detalle-cierre .modal-body {
        min-height: 0;
        padding-top: 0;
        overflow-y: auto;
        overflow-wrap: anywhere;
    }
    .detalle-cierre .table-responsive { overflow: visible; }
    .detalle-cierre .table td,
    .detalle-cierre .table th {
        height: auto;
        padding: .4rem .5rem !important;
    }
    .detalle-cierre .table th {
        position: sticky;
        white-space: nowrap;
        top: 0;
        z-index: 1;
        background: #f5f5f5;
    }
    #consultas .badge, #resumen .badge, .detalle-cierre .badge {
        white-space: normal;
        background: #f1f3f5;
        color: #495057 !important;
    }
    #consultas .badge-danger, .detalle-cierre .badge-danger { background: #f9ecec; color: #8a3434 !important; }
    #consultas .badge-warning, .detalle-cierre .badge-warning { background: #faf5e8; color: #765c23 !important; }
    @media (max-width: 575.98px) {
        .detalle-cierre .modal-body { padding: 0 .5rem .5rem; }
        .detalle-cierre .table td,
        .detalle-cierre .table th {
            font-size: 13px;
            padding: .3rem .2rem !important;
        }
    }
</style>
@endpush
