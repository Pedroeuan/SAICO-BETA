@php
    $linealIdealPendiente = session('oc_lineal_ideal_pendiente');
@endphp

@if (is_array($linealIdealPendiente) && !empty($linealIdealPendiente['idOC']))
    <form id="formResolverLinealIdeal" action="{{ route('OC.resolverLinealIdeal') }}" method="POST" style="display: none;">
        @csrf
        <input type="hidden" name="decision" id="decisionLinealIdeal" value="">
    </form>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const pendiente = @json($linealIdealPendiente);
            const reportes = Array.isArray(pendiente.reportes) ? pendiente.reportes : [];
            const idOCActuales = Array.isArray(pendiente.idOC_actuales) ? pendiente.idOC_actuales : [];
            const total = Number(pendiente.total || reportes.length || 0);

            const escapeHtml = (valor) => String(valor ?? '').replace(/[&<>"']/g, (caracter) => ({
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#039;'
            }[caracter]));

            const listaReportes = reportes.length
                ? '<ul style="text-align:left; margin: 10px 0 0 18px; padding: 0;">' + reportes.map((reporte) => {
                    const numero = reporte.No_Reporte || ('Reporte #' + reporte.idReportes);
                    const cliente = reporte.Cliente
                        ? ' <span style="color:#6c757d;">(' + escapeHtml(reporte.Cliente) + ')</span>'
                        : '';
                    return '<li>' + escapeHtml(numero) + cliente + '</li>';
                }).join('') + '</ul>'
                : '';

            const textoActuales = idOCActuales.length
                ? '<p style="margin-top:8px; font-size:13px;">Actualmente están vinculados a: <strong>' +
                    idOCActuales.map((id) => 'OC #' + escapeHtml(id)).join(', ') +
                    '</strong> (registro automático).</p>'
                : '<p style="margin-top:8px; font-size:13px;">Actualmente no tienen una OC válida vinculada.</p>';

            Swal.fire({
                title: 'Reportes encontrados',
                html: '<div style="text-align:left;">' +
                    '<p>El contrato <strong>' + escapeHtml(pendiente.contrato) + '</strong> se encontró en <strong>' +
                    total + '</strong> registro(s) de <code>lineal_ideal</code> que aún no apuntan a la cotización <strong>OC #' +
                    escapeHtml(pendiente.idOC) + '</strong>.</p>' +
                    listaReportes +
                    textoActuales +
                    '<p style="margin-top:10px; font-size:13px; color:#6c757d;">Si eliges "No actualizar", la cotización se guardará sin modificar <code>lineal_ideal</code>.</p>' +
                    '</div>',
                icon: 'question',
                showDenyButton: true,
                showCancelButton: false,
                confirmButtonText: 'Sí, actualizar',
                denyButtonText: 'No actualizar',
                allowOutsideClick: false,
                allowEscapeKey: false
            }).then((result) => {
                const decision = result.isConfirmed ? 'si' : 'no';
                const form = document.getElementById('formResolverLinealIdeal');
                const input = document.getElementById('decisionLinealIdeal');

                if (form && input) {
                    input.value = decision;
                    form.submit();
                }
            });
        });
    </script>
@endif
