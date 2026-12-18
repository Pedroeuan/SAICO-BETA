$(function () {
    const tableBody = document.querySelector("#dynamicTable tbody");
    const form = document.getElementById("OC");
    const addRowBtn = document.getElementById("addRowBtn");

    if (!tableBody || !form || !addRowBtn) {
        return;
    }

    const catalogoData = (typeof catalogo !== 'undefined' && Array.isArray(catalogo)) ? catalogo : [];

    function catalogOptions(selectedId = "") {
        const options = catalogoData.map(item => {
            const selected = String(item.idCatalogo_OC) === String(selectedId) ? " selected" : "";
            return `<option value="${item.idCatalogo_OC}" data-descripcion="${item.Descripcion || ""}" data-unidad="${item.Unidad || ""}" data-imagen="${item.Imagen || ""}"${selected}>${item.Nombre}</option>`;
        });

        return ['<option value="">-- Seleccionar --</option>', ...options].join("");
    }

    function showCatalogImage(row) {
        const selectedOption = row.querySelector(".catalogo-select option:checked");
        const image = selectedOption?.dataset.imagen || "";
        const imageElement = row.querySelector(".catalogo-preview-img");
        const placeholder = row.querySelector(".catalogo-preview-placeholder");

        if (image) {
            imageElement.src = `/storage/${image.replace(/^\/+/, "")}`;
            imageElement.style.display = "inline";
            placeholder.style.display = "none";
        } else {
            imageElement.removeAttribute("src");
            imageElement.style.display = "none";
            placeholder.style.display = "block";
        }
    }

    function updateRowNumbers() {
        tableBody.querySelectorAll("tr").forEach((row, index) => {
            row.cells[0].textContent = index + 1;
        });
    }

    function calculateTotals() {
        let subtotalCents = 0;

        tableBody.querySelectorAll("tr").forEach(row => {
            const quantity = Number(row.querySelector(".cantidad-input").value);
            const unitPrice = Number(row.querySelector(".valor-unitario-input").value);
            const lineCents = Number.isFinite(quantity) && Number.isFinite(unitPrice)
                ? Math.round(quantity * unitPrice * 100)
                : 0;

            row.querySelector(".valor-total-input").value = (lineCents / 100).toFixed(2);
            subtotalCents += lineCents;
        });

        const taxCents = Math.round(subtotalCents * 0.16);
        document.querySelector('[name="Subtotal"]').value = (subtotalCents / 100).toFixed(2);
        document.querySelector('[name="IVA"]').value = (taxCents / 100).toFixed(2);
        document.querySelector('[name="Total"]').value = ((subtotalCents + taxCents) / 100).toFixed(2);
    }

    function addRow(detalle = {}) {
        const row = document.createElement("tr");
        row.innerHTML = `
            <td></td>
            <td><input type="text" class="form-control item-input" name="item[]" placeholder="1,2,2 . . . 5.4"></td>
            <td><select class="form-control catalogo-select" name="catalogo[]">${catalogOptions(detalle.catalogo_id || "")}</select></td>
            <td><textarea class="form-control descripcion-input" name="descripcion[]" placeholder="Descripción"></textarea></td>
            <td class="text-center">
                <img class="catalogo-preview-img" src="" alt="Imagen del catálogo" style="width: 52px; height: 52px; object-fit: contain; border-radius: 8px; border: 1px solid #ddd; display: none;">
                <span class="catalogo-preview-placeholder text-muted small" style="display: block;">Sin imagen</span>
            </td>
            <td><input type="number" class="form-control cantidad-input" name="cantidad[]" placeholder="Cantidad" min="0" step="any"></td>
            <td><input type="text" class="form-control unidad-input" name="unidad[]" placeholder="Unidad/Medida"></td>
            <td><input type="number" class="form-control valor-unitario-input" name="valor_unitario[]" placeholder="Valor Unitario" min="0" step="0.01"></td>
            <td><input type="number" class="form-control valor-total-input" name="valor_total[]" placeholder="Valor Total" step="0.01" readonly></td>
            <td><button type="button" class="btn btn-danger btnEliminar" title="Eliminar detalle" aria-label="Eliminar detalle"><i class="fas fa-trash" aria-hidden="true"></i></button></td>
        `;

        row.querySelector(".item-input").value = detalle.item || "";
        row.querySelector(".descripcion-input").value = detalle.descripcion || "";
        row.querySelector(".cantidad-input").value = detalle.cantidad || "";
        row.querySelector(".unidad-input").value = detalle.unidad || "";
        row.querySelector(".valor-unitario-input").value = detalle.valor_unitario || "";
        tableBody.appendChild(row);
        showCatalogImage(row);
        updateRowNumbers();
    }

    tableBody.querySelectorAll("tr").forEach(row => {
        const select = row.querySelector(".catalogo-select");
        const savedCatalogId = select.value;
        select.innerHTML = catalogOptions(savedCatalogId);
        showCatalogImage(row);
    });

    addRowBtn.addEventListener("click", () => addRow());

    tableBody.addEventListener("input", event => {
        if (event.target.matches(".cantidad-input, .valor-unitario-input")) {
            calculateTotals();
        }
    });

    tableBody.addEventListener("change", event => {
        if (!event.target.matches(".catalogo-select")) {
            return;
        }

        const row = event.target.closest("tr");
        const option = event.target.selectedOptions[0];
        row.querySelector(".descripcion-input").value = option.dataset.descripcion || "";
        row.querySelector(".unidad-input").value = option.dataset.unidad || "";
        showCatalogImage(row);
    });

    tableBody.addEventListener("click", event => {
        if (event.target.closest(".btnEliminar")) {
            event.target.closest("tr").remove();
            updateRowNumbers();
            calculateTotals();
        }
    });

    form.addEventListener("keydown", event => {
        if (event.key === "Enter" && event.target.tagName !== "TEXTAREA") {
            event.preventDefault();
        }
    });

    form.addEventListener("submit", () => {
        const detalles = Array.from(tableBody.querySelectorAll("tr"), row => {
            const catalogoSelect = row.querySelector(".catalogo-select");
            const catalogoOption = catalogoSelect?.querySelector("option:checked");

            return {
                item: row.querySelector(".item-input")?.value || "",
                catalogo_id: catalogoSelect?.value || "",
                imagen: catalogoOption?.dataset.imagen || "",
                descripcion: row.querySelector(".descripcion-input").value,
                cantidad: row.querySelector(".cantidad-input").value,
                unidad: row.querySelector(".unidad-input").value,
                valor_unitario: row.querySelector(".valor-unitario-input").value,
                valor_total: row.querySelector(".valor-total-input").value,
            };
        });

        document.getElementById("dynamicTableData").value = JSON.stringify(detalles);
    });

    updateRowNumbers();
    calculateTotals();
});
    /*Selección de Firmas */
    document.addEventListener('DOMContentLoaded', function() {
    const numFirmasSelect = document.getElementById('numFirmas');
    const firmas1 = document.getElementById('firmas1');
    const firmas2 = document.getElementById('firmas2');
    const firmas3 = document.getElementById('firmas3');
    const firmas4 = document.getElementById('firmas4');

    if (!numFirmasSelect || !firmas1 || !firmas2 || !firmas3 || !firmas4) return;

    function mostrarFirmas(valor) {
        firmas1.style.display = valor == '1' ? 'block' : 'none';
        firmas2.style.display = valor == '2' ? 'block' : 'none';
        firmas3.style.display = valor == '3' ? 'block' : 'none';
        firmas4.style.display = valor == '4' ? 'block' : 'none';
    }

    numFirmasSelect.addEventListener('change', function() {
        mostrarFirmas(this.value);
    });

    mostrarFirmas(numFirmasSelect.value || '1');
    });

    /* Contrato existente: habilitar/deshabilitar el campo segun el radio. */
    $(function () {
        const radios = document.querySelectorAll('input[name="TieneContrato"]');
        const campoContrato = document.getElementById('campoContrato');

        if (!radios.length || !campoContrato) {
            return;
        }

        function aplicarEstado(valor, limpiar = false) {
            if (valor === 'si') {
                campoContrato.readOnly = false;
                campoContrato.required = true;
                campoContrato.placeholder = 'Ejemplo: 640853841';

                if (limpiar) {
                    campoContrato.value = '';
                }

                return;
            }

            if (valor === 'n/a') {
                campoContrato.readOnly = true;
                campoContrato.required = false;
                campoContrato.value = 'N/A';
                campoContrato.placeholder = 'N/A';
            }
        }

        radios.forEach(function (radio) {
            radio.addEventListener('change', async function () {
                if (this.value === 'no') {
                    campoContrato.readOnly = true;
                    campoContrato.required = false;
                    campoContrato.placeholder = 'Generando contrato interno...';

                    try {
                        const response = await fetch('/api/siguiente-contrato-interno');
                        const data = await response.json();
                        campoContrato.value = data.siguiente || '';
                    } catch (error) {
                        console.error('Error al obtener el contrato interno:', error);
                        // El backend genera el contrato si el campo llega vacio.
                        campoContrato.value = '';
                        alert('No se pudo generar el contrato interno');
                    }

                    return;
                }

                aplicarEstado(this.value, this.value === 'si');
            });
        });

        // En edicion no se restaura sessionStorage: se toma el valor actual.
        const valorActual = (campoContrato.value || '').trim().toUpperCase();
        const valorInicial = valorActual === 'N/A' ? 'n/a' : 'si';
        const radioInicial = document.querySelector(
            'input[name="TieneContrato"][value="' + valorInicial + '"]'
        );

        if (radioInicial) {
            radioInicial.checked = true;
            aplicarEstado(valorInicial);
        }
    });

    /* Cliente existente: alternar select / input nuevo / N/A. */
    $(function () {
        const radios = document.querySelectorAll('input[name="TieneCliente"]');
        const select = document.getElementById('campoClienteSelect');
        const input = document.getElementById('campoClienteInput');

        if (!radios.length || !select || !input) {
            return;
        }

        function toggleCliente() {
            const seleccionado = document.querySelector('input[name="TieneCliente"]:checked');

            if (!seleccionado) {
                return;
            }

            if (seleccionado.value === 'si') {
                select.style.display = 'block';
                select.disabled = false;
                input.style.display = 'none';
                input.disabled = true;
                input.readOnly = false;
                return;
            }

            select.style.display = 'none';
            select.disabled = true;
            input.style.display = 'block';
            input.disabled = false;

            if (seleccionado.value === 'n/a') {
                input.value = 'N/A';
                input.readOnly = true;
                return;
            }

            input.readOnly = false;

            if (input.value === 'N/A') {
                input.value = '';
            }

            input.focus();
        }

        radios.forEach(function (radio) {
            radio.addEventListener('change', toggleCliente);
        });

        toggleCliente();
    });

    /* Numero de Cotización: alternar campo normal / N/A. */
    $(function () {
        const radios = document.querySelectorAll('input[name="TieneOC"]');
        const input = document.getElementById('campoOCInput');
        const inputNA = document.getElementById('campoOCInputNA');

        if (!radios.length || !input || !inputNA) {
            return;
        }

        function toggleOC() {
            const seleccionado = document.querySelector('input[name="TieneOC"]:checked');

            if (!seleccionado) {
                return;
            }

            if (seleccionado.value === 'si') {
                input.style.display = 'block';
                input.disabled = false;
                inputNA.style.display = 'none';
                inputNA.disabled = true;
                return;
            }

            input.style.display = 'none';
            input.disabled = true;
            inputNA.style.display = 'block';
            inputNA.disabled = false;
            inputNA.value = 'N/A';
            inputNA.readOnly = true;
        }

        radios.forEach(function (radio) {
            radio.addEventListener('change', toggleOC);
        });

        toggleOC();
    });
