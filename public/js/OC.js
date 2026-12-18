
    /*Seleccion de Firmas */
    document.addEventListener('DOMContentLoaded', function() {
    const numFirmasLocal = localStorage.getItem(document.querySelectorAll("form")[1].id+'_numFirmas');
    const numFirmasSelect = document.getElementById('numFirmas');
    const firmas1 = document.getElementById('firmas1');
    const firmas2 = document.getElementById('firmas2');
    const firmas3 = document.getElementById('firmas3');
    const firmas4 = document.getElementById('firmas4');


    //numFirmasSelect.value = numFirmasLocal;

    numFirmasSelect.value = numFirmasLocal || numFirmasSelect.value || '1';
    
    numFirmasSelect.addEventListener('change', function() {
        if (this.value == '1') {
            firmas1.style.display = 'block';
            firmas2.style.display = 'none';
            firmas3.style.display = 'none';
            firmas4.style.display = 'none';
        }
        else if (this.value == '2') {
            firmas1.style.display = 'none';
            firmas2.style.display = 'block';
            firmas3.style.display = 'none';
            firmas4.style.display = 'none';
        }
        else if (this.value == '3') {
            firmas1.style.display = 'none';
            firmas2.style.display = 'none';
            firmas3.style.display = 'block';
            firmas4.style.display = 'none';
        } else if (this.value == '4') {
            firmas1.style.display = 'none';
            firmas2.style.display = 'none';
            firmas3.style.display = 'none';
            firmas4.style.display = 'block';
        }
    });

    // Inicializar la visibilidad de las secciones de firmas
    if (numFirmasSelect.value == '1') {
        firmas1.style.display = 'block';
        firmas2.style.display = 'none';
        firmas3.style.display = 'none';
        firmas4.style.display = 'none';
    }
    else if (numFirmasSelect.value == '2') {
        firmas1.style.display = 'none';
        firmas2.style.display = 'block';
        firmas3.style.display = 'none';
        firmas4.style.display = 'none';
    }
    else if (numFirmasSelect.value == '3') {
        firmas1.style.display = 'none';
        firmas2.style.display = 'none';
        firmas3.style.display = 'block';
        firmas4.style.display = 'none';
    } else if (numFirmasSelect.value == '4') {
        firmas1.style.display = 'none';
        firmas2.style.display = 'none';
        firmas3.style.display = 'none';
        firmas4.style.display = 'block';
    }
    });
/*CLIENTE */
/*check del cliente, si y no */
document.addEventListener('DOMContentLoaded', function () {

    const radios = document.querySelectorAll('input[name="TieneCliente"]');
    const select = document.getElementById('campoClienteSelect');
    const input  = document.getElementById('campoClienteInput');

    function toggleCliente() {
        const valor = document.querySelector('input[name="TieneCliente"]:checked').value;
        //console.log('Valor seleccionado:', valor);
        if (valor === 'si') {
            // Mostrar select
            select.style.display = 'block';
            input.style.display  = 'none';

            input.value = '';   // limpiar input

        } else if (valor === 'no') {
            // Mostrar input vaci­o
            select.style.display = 'none';
            input.style.display  = 'block';

            select.value = '';  // limpiar select
            input.value  = '';  // aseguramos vaci­o
            input.focus();      // cursor automatico
        }
        else if (valor === 'n/a'){
            // Mostrar input vaci­o
            select.style.display = 'none';
            input.style.display  = 'block';

            input.value  = 'N/A';  // aseguramos vaci­o
            input.readOnly = true; // hacer el input de solo lectura
            input.focus();      // cursor automatico
        }
    }

    radios.forEach(radio => {
        radio.addEventListener('change', toggleCliente);
    });

    toggleCliente(); // ejecutar al cargar
});
/*OC original*/
/*check del OC, si y no */
document.addEventListener('DOMContentLoaded', function () {

    const radios = document.querySelectorAll('input[name="TieneOCOriginal"]');
    const select = document.getElementById('campoOCOriginal');
    const input  = document.getElementById('campoOCInputNA2');

    function toggleOCOriginal() {
        const valor = document.querySelector('input[name="TieneOCOriginal"]:checked').value;

        if (valor === 'si') {
            select.style.display = 'block';
            select.disabled = false;
            input.style.display = 'none';
            input.disabled = true;
            input.value = '';
        } else if (valor === 'n/a') {
            select.style.display = 'none';
            select.disabled = true;
            input.style.display = 'block';
            input.disabled = false;
            input.value = 'N/A';
            input.readOnly = true;
            input.focus();
        }
    }

    radios.forEach(radio => {
        radio.addEventListener('change', toggleOCOriginal);
    });

    toggleOCOriginal(); // ejecutar al cargar
});
/*OC */
/*check del OC, si y no */
document.addEventListener('DOMContentLoaded', function () {

    const radios = document.querySelectorAll('input[name="TieneOC"]');
    const select = document.getElementById('campoOCInput');
    const input  = document.getElementById('campoOCInputNA');

    function toggleOC() {
        const valor = document.querySelector('input[name="TieneOC"]:checked').value;
        //console.log('Valor seleccionado:', valor);
        if (valor === 'si') {
            // Mostrar campo editable
            select.style.display = 'block';
            input.style.display  = 'none';

            select.disabled = false;
            input.disabled = true;
            input.value = '';   // limpiar input

        } /*else if (valor === 'no') {
            // Mostrar input vaci­o
            select.style.display = 'none';
            input.style.display  = 'block';

            select.value = '';  // limpiar select
            input.value  = '';  // aseguramos vaci­o
            input.focus();      // cursor automatico
        }*/
        else if (valor === 'n/a'){
            select.style.display = 'none';
            select.disabled = true;
            input.disabled = false;
            input.style.display  = 'block';

            input.value  = 'N/A';  // aseguramos vaci­o
            input.readOnly = true; // hacer el input de solo lectura
            input.focus();      // cursor automatico
        }
    }

    radios.forEach(radio => {
        radio.addEventListener('change', toggleOC);
    });

    toggleOC(); // ejecutar al cargar
});

/*check del contrato, si y no */
document.addEventListener("DOMContentLoaded", function () {

    const radios = document.getElementsByName("TieneContrato");
    const campoContrato = document.getElementById("campoContrato");

    radios.forEach(radio => {
        radio.addEventListener("change", async function () {

            // Guardar seleccion
            sessionStorage.setItem("TieneContrato", this.value);

            if (this.value === "si") {
                //console.log("Seleccionado: si");
                campoContrato.readOnly = false;
                campoContrato.required = true;
                campoContrato.value = "";
                campoContrato.placeholder = "Ejemplo: 640853841";
                return;
            }

            if (this.value === "no") {
                //console.log("Seleccionado: no");
                campoContrato.readOnly = true;
                campoContrato.required = false;
                campoContrato.placeholder = "Generando contrato interno...";

                try {
                    const response = await fetch('/api/siguiente-contrato-interno');
                    const data = await response.json();

                    const nuevoContrato = data.siguiente;
                    campoContrato.value = nuevoContrato;

                } catch (error) {
                    console.error("Error al obtener el contrato interno:", error);
                    alert("No se pudo generar el contrato interno");
                }
            }
            if( this.value === "n/a") {
                //console.log("Seleccionado: n/a");
                campoContrato.readOnly = true;
                campoContrato.required = false;
                campoContrato.value = "N/A";
                campoContrato.placeholder = "N/A";
            }
        });
    });

    // Restaurar seleccion al recargar
    const seleccionado = sessionStorage.getItem("TieneContrato");

    if (seleccionado) {
        const radioGuardado = [...radios].find(r => r.value === seleccionado);

        if (radioGuardado) {
            radioGuardado.checked = true;
            radioGuardado.dispatchEvent(new Event("change"));
        }
    }
});

    /*Prevenir el Enter*/
    document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('input, select, button, textarea').forEach(function (element) {
        if (element.tagName !== 'TEXTAREA') {
            element.addEventListener('keydown', function (event) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    }
                });
            }
        });
    });
    
    $('#dynamicTable').on('keydown', 'input', function(e) {
        if (e.key === 'Enter') {
            e.preventDefault();
        }
    });

    /*Prevenir el Enter*/
    document.getElementById('OC').addEventListener('keydown', function(event) {
            if (event.key === 'Enter') {
                event.preventDefault();
            }
    });

    $(document).ready(function() {
        var rowCount = 0;

        function updateRowNumbers() {
            $('#dynamicTable tbody tr').each(function(index) {
                $(this).find('td:first').text(index + 1);
            });
            rowCount = $('#dynamicTable tbody tr').length;
        }

        function calculateTotals() {
            var subtotalCents = 0;

            $('#dynamicTable tbody tr').each(function() {
                var quantity = Number($(this).find('.cantidad-input').val());
                var unitPrice = Number($(this).find('.valor-unitario-input').val());
                var lineCents = Number.isFinite(quantity) && Number.isFinite(unitPrice)
                    ? Math.round(quantity * unitPrice * 100)
                    : 0;

                $(this).find('.valor-total-input').val((lineCents / 100).toFixed(2));
                subtotalCents += lineCents;
            });

            var taxCents = Math.round(subtotalCents * 0.16);
            $('input[name="Subtotal"]').val((subtotalCents / 100).toFixed(2));
            $('input[name="IVA"]').val((taxCents / 100).toFixed(2));
            $('input[name="Total"]').val(((subtotalCents + taxCents) / 100).toFixed(2));
        }

        // Datos del catalogo pasados desde la vista Blade
        var catalogoData = (typeof catalogo !== 'undefined') ? catalogo : [];
        //console.log("Datos del catalogo:", catalogoData); // Verificar los datos del catalogo   

        $('#addRowBtn').click(function() {
            rowCount++;
            var newRow = `<tr>
                <td>${rowCount}</td>
                <td><input type="text" class="form-control" name="item[]" placeholder="1,2,2 . . . 5.4" value="${rowCount}"></td>
                <td>
                    <select class="form-control catalogo-select" name="catalogo[]">
                        <option value="">-- Seleccionar --</option>
                        ${catalogoData.map(item => `<option value="${item.idCatalogo_OC}" data-descripcion="${item.Descripcion}" data-unidad="${item.Unidad}" data-imagen="${item.Imagen || ''}">${item.Nombre}</option>`).join('')}
                    </select>
                </td>
                <td><textarea class="form-control descripcion-input" name="descripcion[]" placeholder="Descripcion"></textarea></td>
                <td class="text-center">
                    <img class="catalogo-preview-img" src="" alt="Imagen del catÃƒÆ’Ã‚Â¡logo" style="width: 52px; height: 52px; object-fit: contain; border-radius: 8px; border: 1px solid #ddd; display: none;">
                    <span class="catalogo-preview-placeholder text-muted small" style="display: block;">Sin imagen</span>
                </td>
                <td><input type="number" class="form-control cantidad-input" name="cantidad[]" placeholder="Cantidad" min="0" step="any"></td>
                <td><input type="text" class="form-control unidad-input" name="unidad[]" placeholder="Unidad/Medida"></td>
                <td><input type="number" class="form-control valor-unitario-input" name="valor_unitario[]" placeholder="Valor Unitario" min="0" step="0.01"></td>
                <td><input type="number" class="form-control valor-total-input" name="valor_total[]" placeholder="Valor Total" step="0.01" readonly></td>
                <td><button type="button" class="btn btn-danger btnEliminar"><i class="fa fa-times" aria-hidden="true"></i></button></td>
            </tr>`;
            $('#dynamicTable tbody').append(newRow);
            calculateTotals();
        });

        $('#dynamicTable').on('input', '.cantidad-input, .valor-unitario-input', calculateTotals);

        // Autocompletar descripcion, unidad e imagen al seleccionar del catalogo
        $('#dynamicTable').on('change', '.catalogo-select', function() {
            var selectedOption = $(this).find('option:selected');
            var descripcion = selectedOption.data('descripcion') || '';
            var unidad = selectedOption.data('unidad') || '';
            var imagen = selectedOption.data('imagen') || '';
            var row = $(this).closest('tr');
            var img = row.find('.catalogo-preview-img');
            var placeholder = row.find('.catalogo-preview-placeholder');

            row.find('.descripcion-input').val(descripcion);
            row.find('.unidad-input').val(unidad);

            if (imagen) {
                var imagePath = '/storage/' + imagen.replace(/^\/+/, '');
                img.attr('src', imagePath).show();
                placeholder.hide();
            } else {
                img.hide().removeAttr('src');
                placeholder.show();
            }
        });

        $('#dynamicTable').on('click', '.btnEliminar', function() {
            $(this).closest('tr').remove();
            updateRowNumbers();
            calculateTotals();
        });

        calculateTotals();
    });

        document.getElementById('OC').addEventListener('submit', function(e) {
            const tableBody = document.querySelector("#dynamicTable tbody");
            const rows = tableBody.querySelectorAll("tr");
            const tableData = [];

            rows.forEach(row => {
                const item = row.querySelector('input[name="item[]"]')?.value || '';
                const catalogoSelect = row.querySelector('select[name="catalogo[]"]');
                const catalogo = catalogoSelect?.value || '';
                // Obtener la ruta de la imagen del catalogo seleccionado
                const catalogoOption = catalogoSelect?.querySelector('option:checked');
                const imagen = catalogoOption?.dataset.imagen || '';
                const descripcion = row.querySelector('.descripcion-input')?.value || '';
                const cantidad = row.querySelector('input[name="cantidad[]"]')?.value || '';
                const unidad = row.querySelector('input[name="unidad[]"]')?.value || '';
                const valor_unitario = row.querySelector('input[name="valor_unitario[]"]')?.value || '';
                const valor_total = row.querySelector('input[name="valor_total[]"]')?.value || '';

                tableData.push({
                    item: item,
                    catalogo: catalogo,
                    imagen: imagen,
                    descripcion: descripcion,
                    cantidad: cantidad,
                    unidad: unidad,
                    valor_unitario: valor_unitario,
                    valor_total: valor_total,
                });
            });

            document.getElementById('dynamicTableData').value = JSON.stringify(tableData);
        });

        //AGREGAR LOCALSTORAGE
