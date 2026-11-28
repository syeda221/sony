@extends('admin_panel.layout.app')
@section('content')
    <div class="card shadow-sm border-0">
        <div class="card-header">
            <h5>➕ New Stock Transfer</h5>
        </div>
        <div class="card-body">
            <form action="{{ route('stock_transfers.store') }}" method="POST" id="transfer_form">
                @csrf
                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                @endif

                <div class="mb-3">
                    <label>From Warehouse</label>
                    <select name="from_warehouse_id" id="from_warehouse_id" class="form-control" required>
                        <option value="">Select Warehouse</option>
                        @foreach ($warehouses as $warehouse)
                            <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_name }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="mb-3">
                    <div class="row">
                        <div class="col-lg-6">
                            <label class="form-label fw-bold">To Warehouse</label>
                            <select name="to_warehouse_id" id="to_warehouse_id" class="form-control" required>
                                <option value="">Select Destination Warehouse</option>
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label fw-bold" for="toShop">Or Transfer to Shop</label>
                            <div class="form-check form-switch pt-2">
                                <input class="form-check-input" type="checkbox" name="to_shop" value="1" id="toShop">
                                <label class="form-check-label ms-2" for="toShop">Transfer Directly to Shop</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label fw-bold mb-0">Products to Transfer</label>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btn_add_row">
                        <i class="fas fa-plus"></i> Add Another Product
                    </button>
                </div>

                <table class="table table-bordered text-center align-middle" id="product_table">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 40%;">Product</th>
                            <th style="width: 15%;">Available Stock</th>
                            <th style="width: 15%;">Transfer Qty</th>
                            <th style="width: 15%;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="product_body">
                        <tr class="product_row">
                            <td>
                                <select name="product_id[]" class="form-control product-select" required>
                                    <option value="">Select Warehouse First</option>
                                </select>
                                <div class="invalid-feedback product-error"
                                    style="display:none; font-size: 0.85rem; text-align: left;">
                                    Product already selected
                                </div>
                            </td>
                            <td>
                                <input type="number" name="available_stock[]" class="form-control stock" readonly placeholder="0">
                            </td>
                            <td>
                                <input type="number" name="quantity[]" class="form-control quantity" required min="1" placeholder="Qty">
                                <div class="invalid-feedback stock-error"
                                    style="display:none; font-size: 0.85rem; text-align: left;">
                                    Insufficient Stock
                                </div>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-danger remove-row">Remove</button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                {{-- Serial Selection Modal/Panel --}}
                <div id="serial_panel" class="card border-warning mb-3" style="display:none;">
                    <div class="card-header bg-warning text-dark fw-bold">
                        🔢 Select Serials to Transfer — <span id="serial_product_name"></span>
                        <span class="badge bg-dark ms-2" id="serial_selected_count">0 selected</span>
                    </div>
                    <div class="card-body" style="max-height: 300px; overflow-y: auto;">
                        <div id="serial_loading" class="text-center text-muted py-3" style="display:none;">
                            <span class="spinner-border spinner-border-sm"></span> Loading serials...
                        </div>
                        <div id="serial_empty" class="text-center text-danger py-3" style="display:none;">
                            No available serials found in this warehouse.
                        </div>
                        <div id="serial_list" class="row g-2"></div>
                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center">
                        <div>
                            <button type="button" class="btn btn-sm btn-outline-secondary me-1" id="btn_select_all_serials">Select All</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn_clear_serials">Clear All</button>
                        </div>
                        <div>
                            <span class="text-muted small" id="serial_confirm_msg"></span>
                            <button type="button" class="btn btn-sm btn-success ms-2" id="btn_confirm_serials">✔ Confirm Selection</button>
                        </div>
                    </div>
                    {{-- Hidden inputs for selected serial IDs (populated by JS) --}}
                    <div id="serial_hidden_inputs"></div>
                </div>

                <div class="mb-3">
                    <label>Remarks</label>
                    <textarea name="remarks" class="form-control"></textarea>
                </div>

                <button type="submit" class="btn btn-success" id="btn_submit" disabled>Transfer Stock</button>
            </form>
        </div>
    </div>
@endsection
<script src="{{ asset('assets/js/jquery.min.js') }}"></script>

<script>
$(document).ready(function() {
    let availableProducts = [];

    // State for serial panel
    let serialPanelProductId   = null;   // which product is currently open in the serial panel
    let serialPanelRow         = null;   // which table row
    let confirmedSerials       = {};     // { productId: [{ id, serial_number, cost_price }, ...] }

    // ─────────────────────────────────────────────────────────────
    // Toggle Shop vs Warehouse
    // ─────────────────────────────────────────────────────────────
    $('#toShop').on('change', function() {
        var toWhSelect = $('#to_warehouse_id');
        if ($(this).is(':checked')) {
            toWhSelect.val('').prop('disabled', true).prop('required', false);
        } else {
            toWhSelect.prop('disabled', false).prop('required', true);
        }
        validateForm();
    });

    // ─────────────────────────────────────────────────────────────
    // 1. Fetch Products when Source Warehouse Changes
    // ─────────────────────────────────────────────────────────────
    $('#from_warehouse_id').change(function() {
        var warehouseId = $(this).val();

        // Reset everything
        availableProducts = [];
        confirmedSerials = {};
        clearSerialPanel();
        updateAllProductDropdowns();

        if (!warehouseId) return;

        // Prevent selecting same warehouse as destination
        $('#to_warehouse_id option').each(function() {
            if ($(this).val() == warehouseId && $(this).val() !== '') {
                $(this).prop('disabled', true);
                if ($('#to_warehouse_id').val() == warehouseId) {
                    $('#to_warehouse_id').val('');
                }
            } else {
                $(this).prop('disabled', false);
            }
        });

        $.ajax({
            url: "{{ route('get.products.by.warehouse') }}",
            data: { warehouse_id: warehouseId },
            success: function(products) {
                availableProducts = products;
                updateAllProductDropdowns();
            },
            error: function() {
                alert('Error fetching products for this warehouse');
            }
        });
    });

    $('#to_warehouse_id').change(function() {
        validateForm();
    });

    // ─────────────────────────────────────────────────────────────
    // Update all product dropdowns
    // ─────────────────────────────────────────────────────────────
    function updateAllProductDropdowns() {
        $('.product-select').each(function() {
            var currentVal = $(this).val();
            var options = '<option value="">Select Product</option>';

            if (availableProducts.length === 0) {
                options = '<option value="">No available stock in this warehouse</option>';
            } else {
                availableProducts.forEach(function(p) {
                    var selected = (p.id == currentVal) ? 'selected' : '';
                    options += `<option value="${p.id}" data-tracking="${p.tracking_type || ''}" ${selected}>${p.item_name} (Stock: ${p.available_stock})</option>`;
                });
            }
            $(this).html(options);

            var matching = availableProducts.find(p => p.id == currentVal);
            if (!matching) {
                $(this).closest('tr').find('.stock').val('');
                $(this).closest('tr').find('.quantity').val('').removeAttr('max');
            } else {
                $(this).closest('tr').find('.stock').val(matching.available_stock);
                $(this).closest('tr').find('.quantity').attr('max', matching.available_stock);
            }
        });
        validateForm();
    }

    // ─────────────────────────────────────────────────────────────
    // 2. Product selected → show stock, open serial panel if serial product
    // ─────────────────────────────────────────────────────────────
    $(document).on('change', '.product-select', function() {
        var currentRow    = $(this).closest('tr');
        var selectedPid   = $(this).val();
        var fromWarehouse = $('#from_warehouse_id').val();

        // Hide serial panel when product changes
        clearSerialPanel();

        if (selectedPid && fromWarehouse) {
            var matching = availableProducts.find(p => p.id == selectedPid);
            if (matching) {
                currentRow.find('.stock').val(matching.available_stock);
                currentRow.find('.quantity').attr('max', matching.available_stock);
            }

            $.ajax({
                url: "{{ route('warehouse.stock.quantity') }}",
                method: 'GET',
                data: { warehouse_id: fromWarehouse, product_id: selectedPid },
                success: function(response) {
                    var avail = response.quantity !== undefined ? response.quantity : (response.total_pieces || 0);
                    currentRow.find('.stock').val(avail);
                    currentRow.find('.quantity').attr('max', avail);
                    if (avail <= 0) {
                        currentRow.find('.stock').addClass('text-danger fw-bold');
                    } else {
                        currentRow.find('.stock').removeClass('text-danger fw-bold');
                    }
                    validateForm();

                    // --- Open Serial Panel if serial-tracked product ---
                    var selectedOption = currentRow.find('.product-select option:selected');
                    var trackingType   = selectedOption.data('tracking');

                    // Also check from availableProducts array (in case data-tracking not set)
                    var productData = availableProducts.find(p => p.id == selectedPid);
                    if (productData && productData.tracking_type) {
                        trackingType = productData.tracking_type;
                    }

                    if (trackingType === 'serial' && avail > 0) {
                        openSerialPanel(selectedPid, productData ? productData.item_name : 'Product', fromWarehouse, currentRow);
                    }
                }
            });
        } else {
            currentRow.find('.stock').val('');
            currentRow.find('.quantity').removeAttr('max');
            validateForm();
        }

        // Auto-add new row if it's the last one and product selected
        if ($('#product_body tr:last').is(currentRow) && selectedPid) {
            addNewRow();
        }
    });

    // ─────────────────────────────────────────────────────────────
    // Serial Panel Functions
    // ─────────────────────────────────────────────────────────────
    function openSerialPanel(productId, productName, warehouseId, row) {
        serialPanelProductId = productId;
        serialPanelRow       = row;

        $('#serial_product_name').text(productName);
        $('#serial_list').html('');
        $('#serial_loading').show();
        $('#serial_empty').hide();
        $('#serial_panel').show();
        updateSerialSelectedCount(productId);

        $.ajax({
            url: "{{ route('get.serials.by.warehouse') }}",
            method: 'GET',
            data: { warehouse_id: warehouseId, product_id: productId },
            success: function(serials) {
                $('#serial_loading').hide();
                if (!serials || serials.length === 0) {
                    $('#serial_empty').show();
                    return;
                }

                var alreadyConfirmed = confirmedSerials[productId]
                    ? confirmedSerials[productId].map(s => s.id)
                    : [];

                var html = '';
                serials.forEach(function(s) {
                    var checked = alreadyConfirmed.includes(s.id) ? 'checked' : '';
                    var cost    = s.cost_price ? ' — Cost: Rs ' + parseFloat(s.cost_price).toLocaleString() : '';
                    html += `
                        <div class="col-md-4 col-sm-6">
                            <div class="form-check border rounded p-2 serial-card ${checked ? 'bg-success bg-opacity-10 border-success' : ''}">
                                <input class="form-check-input serial-checkbox" type="checkbox"
                                    value="${s.id}"
                                    data-serial="${s.serial_number}"
                                    data-cost="${s.cost_price || 0}"
                                    id="serial_${s.id}"
                                    ${checked}>
                                <label class="form-check-label ms-1" for="serial_${s.id}">
                                    <strong>${s.serial_number}</strong>
                                    <small class="text-muted d-block">${cost}</small>
                                </label>
                            </div>
                        </div>`;
                });
                $('#serial_list').html(html);
                updateSerialSelectedCount(productId);
            },
            error: function() {
                $('#serial_loading').hide();
                $('#serial_list').html('<div class="text-danger">Error loading serials. Please try again.</div>');
            }
        });
    }

    // Count checked serials and update badge + hidden inputs
    function updateSerialSelectedCount(productId) {
        var count = $('.serial-checkbox:checked').length;
        $('#serial_selected_count').text(count + ' selected');
        $('#serial_confirm_msg').text(count > 0 ? count + ' serial(s) will be transferred.' : '');

        // Highlight cards
        $('.serial-checkbox').each(function() {
            var card = $(this).closest('.serial-card');
            if ($(this).is(':checked')) {
                card.addClass('bg-success bg-opacity-10 border-success');
            } else {
                card.removeClass('bg-success bg-opacity-10 border-success');
            }
        });
    }

    $(document).on('change', '.serial-checkbox', function() {
        updateSerialSelectedCount(serialPanelProductId);
    });

    // Select All
    $('#btn_select_all_serials').on('click', function() {
        $('.serial-checkbox').prop('checked', true);
        updateSerialSelectedCount(serialPanelProductId);
    });

    // Clear All
    $('#btn_clear_serials').on('click', function() {
        $('.serial-checkbox').prop('checked', false);
        updateSerialSelectedCount(serialPanelProductId);
    });

    // Confirm serial selection — set qty in row + hidden inputs
    $('#btn_confirm_serials').on('click', function() {
        var selectedSerials = [];
        $('.serial-checkbox:checked').each(function() {
            selectedSerials.push({
                id:            parseInt($(this).val()),
                serial_number: $(this).data('serial'),
                cost_price:    $(this).data('cost')
            });
        });

        if (selectedSerials.length === 0) {
            alert('Please select at least one serial to transfer.');
            return;
        }

        // Store confirmed
        confirmedSerials[serialPanelProductId] = selectedSerials;

        // Update qty in the row
        if (serialPanelRow) {
            serialPanelRow.find('.quantity').val(selectedSerials.length).attr('max', selectedSerials.length);
            serialPanelRow.find('.stock').val(serialPanelRow.find('.stock').val()); // keep
        }

        // Rebuild hidden inputs for this product
        rebuildHiddenSerialInputs();

        // Show confirmation badge in row
        if (serialPanelRow) {
            var serialNumList = selectedSerials.map(s => s.serial_number).join(', ');
            var existingBadge = serialPanelRow.find('.serial-badge');
            if (existingBadge.length) {
                existingBadge.html('✅ <strong>' + selectedSerials.length + ' serial(s):</strong> ' + serialNumList);
            } else {
                serialPanelRow.find('td:first').append(
                    '<div class="serial-badge mt-1 text-start small text-success">✅ <strong>' + selectedSerials.length + ' serial(s):</strong> ' + serialNumList + '</div>'
                );
            }
        }

        // Close panel
        clearSerialPanel();
        validateForm();
    });

    function clearSerialPanel() {
        $('#serial_panel').hide();
        $('#serial_list').html('');
        $('#serial_product_name').text('');
        $('#serial_selected_count').text('0 selected');
        serialPanelProductId = null;
        serialPanelRow       = null;
    }

    // Rebuild ALL hidden serial inputs from confirmedSerials
    function rebuildHiddenSerialInputs() {
        var container = $('#serial_hidden_inputs');
        container.html('');
        Object.keys(confirmedSerials).forEach(function(pid) {
            var serials = confirmedSerials[pid];
            serials.forEach(function(s) {
                container.append(
                    `<input type="hidden" name="selected_serials[${pid}][]" value="${s.id}">`
                );
            });
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 3. Validate Form
    // ─────────────────────────────────────────────────────────────
    function validateForm() {
        let isValid = true;
        let productCounts = {};
        let hasAtLeastOne = false;

        var fromWh  = $('#from_warehouse_id').val();
        var toWh    = $('#to_warehouse_id').val();
        var toShop  = $('#toShop').is(':checked');

        if (!fromWh) isValid = false;
        if (!toShop && !toWh) isValid = false;
        if (!toShop && fromWh && toWh && fromWh == toWh) isValid = false;

        // Count product occurrences
        $('.product-select').each(function() {
            let val = $(this).val();
            if (val) productCounts[val] = (productCounts[val] || 0) + 1;
        });

        // Validate duplicates
        $('.product-select').each(function() {
            let val      = $(this).val();
            let errorDiv = $(this).next('.product-error');
            if (val && productCounts[val] > 1) {
                $(this).addClass('is-invalid');
                errorDiv.show();
                isValid = false;
            } else {
                $(this).removeClass('is-invalid');
                errorDiv.hide();
            }
        });

        // Validate quantities
        $('.quantity').each(function() {
            var entered        = parseFloat($(this).val()) || 0;
            var max            = parseFloat($(this).attr('max')) || 0;
            var productSelected = $(this).closest('tr').find('.product-select').val();
            var errorDiv       = $(this).next('.stock-error');

            if (productSelected) {
                if (entered > 0) hasAtLeastOne = true;
                if (entered > max) {
                    $(this).addClass('is-invalid');
                    errorDiv.text('Insufficient Stock! Available: ' + max).show();
                    isValid = false;
                } else if (entered <= 0 && $(this).prop('required')) {
                    isValid = false;
                } else {
                    $(this).removeClass('is-invalid');
                    errorDiv.hide();
                }
            }
        });

        if (!hasAtLeastOne) isValid = false;

        $('#btn_submit').prop('disabled', !isValid);
    }

    $(document).on('input', '.quantity', validateForm);
    $(document).on('change', '.product-select', validateForm);

    // ─────────────────────────────────────────────────────────────
    // 4. Remove Row
    // ─────────────────────────────────────────────────────────────
    $(document).on('click', '.remove-row', function() {
        var row = $(this).closest('tr');
        var pid = row.find('.product-select').val();

        // Clear confirmed serials for this product
        if (pid && confirmedSerials[pid]) {
            delete confirmedSerials[pid];
            rebuildHiddenSerialInputs();
        }

        if ($('#product_body tr').length > 1) {
            row.remove();
        } else {
            row.find('select').val('');
            row.find('input').val('');
            row.find('.stock').val('');
            row.find('.quantity').removeClass('is-invalid');
            row.find('.serial-badge').remove();
        }

        clearSerialPanel();
        validateForm();
    });

    // ─────────────────────────────────────────────────────────────
    // 5. Add New Row
    // ─────────────────────────────────────────────────────────────
    function addNewRow() {
        var options = '<option value="">Select Product</option>';
        if (availableProducts.length > 0) {
            availableProducts.forEach(function(p) {
                options += `<option value="${p.id}" data-tracking="${p.tracking_type || ''}">${p.item_name} (Stock: ${p.available_stock})</option>`;
            });
        } else {
            options = '<option value="">Select Warehouse First</option>';
        }

        var row = `
            <tr class="product_row">
                <td>
                    <select name="product_id[]" class="form-control product-select" required>
                        ${options}
                    </select>
                    <div class="invalid-feedback product-error" style="display:none; font-size: 0.85rem; text-align: left;">
                        Product already selected
                    </div>
                </td>
                <td>
                    <input type="number" name="available_stock[]" class="form-control stock" readonly placeholder="0">
                </td>
                <td>
                    <input type="number" name="quantity[]" class="form-control quantity" required min="1" placeholder="Qty">
                    <div class="invalid-feedback stock-error" style="display:none; font-size: 0.85rem; text-align: left;">
                        Insufficient Stock
                    </div>
                </td>
                <td>
                    <button type="button" class="btn btn-sm btn-danger remove-row">Remove</button>
                </td>
            </tr>
        `;
        $('#product_body').append(row);
    }

    $('#btn_add_row').on('click', function() {
        addNewRow();
    });
});
</script>
