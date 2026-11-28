@extends('admin_panel.layout.app')
@section('content')
    <div class="card shadow-sm border-0">
        <div class="card-header">
            <h5 class="mb-0">➕ New Stock Transfer</h5>
        </div>
        <div class="card-body">
            <form action="{{ route('stock_transfers.store') }}" method="POST" id="transfer_form">
                @csrf
                <input type="hidden" name="explicit_serial_mode" value="1">

                @if (session('success'))
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        {{ session('success') }}
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif
                @if (session('error'))
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        {{ session('error') }}
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif
                @if ($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <ul class="mb-0">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="close" data-dismiss="alert" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endif

                <div class="mb-3">
                    <label class="font-weight-bold">From Warehouse</label>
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
                            <label class="form-label font-weight-bold">To Warehouse</label>
                            <select name="to_warehouse_id" id="to_warehouse_id" class="form-control" required>
                                <option value="">Select Destination Warehouse</option>
                                @foreach ($warehouses as $warehouse)
                                    <option value="{{ $warehouse->id }}">{{ $warehouse->warehouse_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-lg-6">
                            <label class="form-label font-weight-bold" for="toShop">Or Transfer to Shop</label>
                            <div class="form-check pt-2">
                                <input class="form-check-input" type="checkbox" name="to_shop" value="1" id="toShop">
                                <label class="form-check-label ml-1" for="toShop">Transfer Directly to Shop</label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label font-weight-bold mb-0">Products to Transfer</label>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="btn_add_row">
                        <i class="fas fa-plus"></i> Add Another Product
                    </button>
                </div>

                <table class="table table-bordered text-center align-middle" id="product_table">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45%;">Product</th>
                            <th style="width: 18%;">Available Stock</th>
                            <th style="width: 22%;">Transfer Qty</th>
                            <th style="width: 15%;">Action</th>
                        </tr>
                    </thead>
                    <tbody id="product_body">
                        <tr class="product_row">
                            <td>
                                <select name="product_id[]" class="form-control product-select">
                                    <option value="">Select Warehouse First</option>
                                </select>
                                <div class="invalid-feedback product-error text-left" style="display:none; font-size: 0.85rem;">
                                    Product already selected
                                </div>
                                <div class="serial-row-info mt-2 text-left" style="display:none;">
                                    <button type="button" class="btn btn-sm btn-warning btn-open-serials font-weight-bold">
                                        🔢 Select Serials
                                    </button>
                                    <span class="serial-summary small ml-2"></span>
                                </div>
                            </td>
                            <td>
                                <input type="number" name="available_stock[]" class="form-control stock" readonly placeholder="0">
                            </td>
                            <td>
                                <input type="number" name="quantity[]" class="form-control quantity" min="1" placeholder="Qty">
                                <div class="serial-qty-hint text-left mt-1" style="display:none;">
                                    <a href="javascript:void(0)" class="small font-weight-bold text-primary open-serial-link">⬇ Select serials below</a>
                                </div>
                                <div class="invalid-feedback stock-error text-left" style="display:none; font-size: 0.85rem;">
                                    Insufficient Stock
                                </div>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-danger remove-row">Remove</button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                {{-- Serial Selection Panel --}}
                <div id="serial_panel" class="card border-warning mb-3 shadow-sm" style="display:none;">
                    <div class="card-header bg-warning text-dark font-weight-bold d-flex justify-content-between align-items-center">
                        <div>
                            🔢 Select Serials to Transfer — <span id="serial_product_name"></span>
                            <span class="badge badge-dark ml-2" id="serial_selected_count">0 selected</span>
                        </div>
                        <button type="button" class="close" id="btn_close_serial_panel" aria-label="Close">
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                    <div class="card-body">
                        <div class="alert alert-light border py-2 px-3 mb-2 small text-dark">
                            Tick the serial number(s) you want to transfer, then click <strong>✔ Confirm Selection</strong> — Transfer Qty will fill automatically.
                        </div>
                        <div class="mb-2" id="serial_search_wrap" style="display:none;">
                            <input type="text" id="serial_search_input" class="form-control form-control-sm" placeholder="🔍 Search serial number...">
                        </div>
                        <div style="max-height: 280px; overflow-y: auto; overflow-x: hidden;">
                            <div id="serial_loading" class="text-center text-muted py-3" style="display:none;">
                                <span class="spinner-border spinner-border-sm"></span> Loading serials...
                            </div>
                            <div id="serial_empty" class="text-center text-danger py-3" style="display:none;">
                                No available serials found in this warehouse.
                            </div>
                            <div id="serial_list" class="row"></div>
                        </div>
                    </div>
                    <div class="card-footer d-flex justify-content-between align-items-center flex-wrap">
                        <div>
                            <button type="button" class="btn btn-sm btn-outline-secondary mr-1" id="btn_select_all_serials">Select All</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btn_clear_serials">Clear All</button>
                        </div>
                        <div>
                            <span class="text-muted small mr-2" id="serial_confirm_msg"></span>
                            <button type="button" class="btn btn-sm btn-success" id="btn_confirm_serials">✔ Confirm Selection</button>
                        </div>
                    </div>
                </div>

                {{-- Hidden inputs for selected serial IDs (populated by JS) --}}
                <div id="serial_hidden_inputs"></div>

                <div class="mb-3">
                    <label class="font-weight-bold">Remarks</label>
                    <textarea name="remarks" class="form-control" rows="2"></textarea>
                </div>

                <button type="submit" class="btn btn-success" id="btn_submit" disabled>Transfer Stock</button>
            </form>
        </div>
    </div>
@endsection

@section('scripts')
<script>
$(document).ready(function() {
    let availableProducts    = [];
    let serialPanelProductId = null;
    let serialPanelRow       = null;
    let confirmedSerials     = {}; // { productId: [{ id, serial_number, cost_price }, ...] }

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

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
    $('#from_warehouse_id').on('change', function() {
        var warehouseId = $(this).val();

        // Reset all product rows & serial state cleanly
        availableProducts = [];
        confirmedSerials  = {};
        rebuildHiddenSerialInputs();
        clearSerialPanel();

        $('.product_row').each(function() {
            resetRowState($(this));
        });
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
            method: 'GET',
            dataType: 'json',
            data: { warehouse_id: warehouseId },
            success: function(products) {
                availableProducts = Array.isArray(products) ? products : [];
                updateAllProductDropdowns();
            },
            error: function(xhr) {
                console.error('getProductsByWarehouse error:', xhr.status, xhr.responseText);
                alert('Error fetching products for this warehouse');
            }
        });
    });

    $('#to_warehouse_id').on('change', function() {
        validateForm();
    });

    function resetRowState(row) {
        var prevPid = row.data('prev-pid');
        if (prevPid && confirmedSerials[prevPid]) {
            delete confirmedSerials[prevPid];
            rebuildHiddenSerialInputs();
        }
        row.data('prev-pid', '');
        row.data('tracking', 'simple');
        row.find('.stock').val('').removeClass('text-danger font-weight-bold');
        row.find('.quantity')
            .val('')
            .prop('readonly', false)
            .attr('placeholder', 'Qty')
            .removeAttr('max')
            .removeClass('is-invalid')
            .css({ 'background-color': '', 'cursor': '' });
        row.find('.serial-qty-hint').hide();
        row.find('.stock-error').hide();
        row.find('.serial-row-info').hide();
        row.find('.serial-summary').text('').removeClass('text-success text-danger');
        row.find('.btn-open-serials').text('🔢 Select Serials');
    }

    function updateAllProductDropdowns() {
        $('.product-select').each(function() {
            var currentVal = $(this).val();
            var html = '<option value="">Select Product</option>';

            if (availableProducts.length === 0) {
                html = '<option value="">No available stock in this warehouse</option>';
            } else {
                availableProducts.forEach(function(p) {
                    var selected = (String(p.id) === String(currentVal)) ? 'selected' : '';
                    html += `<option value="${escapeHtml(p.id)}" data-tracking="${escapeHtml(p.tracking_type || 'simple')}" ${selected}>${escapeHtml(p.item_name)} (Stock: ${escapeHtml(p.available_stock)})</option>`;
                });
            }
            $(this).html(html);

            var row      = $(this).closest('tr');
            var matching = availableProducts.find(p => String(p.id) === String(currentVal));
            if (!matching) {
                row.find('.stock').val('');
                row.find('.quantity').val('').removeAttr('max');
            } else {
                row.find('.stock').val(matching.available_stock);
                row.find('.quantity').attr('max', matching.available_stock);
            }
        });
        validateForm();
    }

    // ─────────────────────────────────────────────────────────────
    // 2. Product Selected in a Row
    // ─────────────────────────────────────────────────────────────
    $(document).on('change', '.product-select', function() {
        var currentRow    = $(this).closest('tr');
        var selectedPid   = $(this).val();
        var fromWarehouse = $('#from_warehouse_id').val();

        // Clear any serial panel currently open and clean previous product state on this row
        clearSerialPanel();
        resetRowState(currentRow);

        if (selectedPid && fromWarehouse) {
            currentRow.data('prev-pid', selectedPid);

            var productData  = availableProducts.find(p => String(p.id) === String(selectedPid));
            var trackingType = (productData && productData.tracking_type)
                ? productData.tracking_type
                : ($(this).find('option:selected').data('tracking') || 'simple');
            currentRow.data('tracking', trackingType);

            if (productData) {
                currentRow.find('.stock').val(productData.available_stock);
                currentRow.find('.quantity').attr('max', productData.available_stock);
            }

            if (trackingType === 'serial') {
                setupSerialRowUi(currentRow, selectedPid);
            }

            $.ajax({
                url: "{{ route('warehouse.stock.quantity') }}",
                method: 'GET',
                dataType: 'json',
                data: { warehouse_id: fromWarehouse, product_id: selectedPid },
                success: function(response) {
                    // Guard against stale response if user already changed product
                    if (String(currentRow.find('.product-select').val()) !== String(selectedPid)) {
                        return;
                    }

                    var avail = response.quantity !== undefined ? response.quantity : (response.total_pieces || 0);
                    currentRow.find('.stock').val(avail);
                    currentRow.find('.quantity').attr('max', avail);

                    if (avail <= 0) {
                        currentRow.find('.stock').addClass('text-danger font-weight-bold');
                    } else {
                        currentRow.find('.stock').removeClass('text-danger font-weight-bold');
                    }

                    var resolvedTracking = response.tracking_type || trackingType;
                    currentRow.data('tracking', resolvedTracking);

                    if (resolvedTracking === 'serial' && avail > 0) {
                        setupSerialRowUi(currentRow, selectedPid);
                        openSerialPanel(
                            selectedPid,
                            productData ? productData.item_name : currentRow.find('.product-select option:selected').text(),
                            fromWarehouse,
                            currentRow
                        );
                    }
                    validateForm();
                },
                error: function() {
                    // Fall back cleanly to cached availableProducts data
                    if (trackingType === 'serial' && productData && productData.available_stock > 0) {
                        openSerialPanel(selectedPid, productData.item_name, fromWarehouse, currentRow);
                    }
                    validateForm();
                }
            });

            // Auto-add new blank row if user filled the last row
            if ($('#product_body tr:last').is(currentRow)) {
                addNewRow();
            }
        }

        validateForm();
    });

    function setupSerialRowUi(row, pid) {
        var qtyInput = row.find('.quantity');
        qtyInput.prop('readonly', true)
            .attr('placeholder', 'Select serials ↓')
            .css('cursor', 'pointer');

        var serials = confirmedSerials[String(pid)] || [];
        row.find('.serial-row-info').show();
        row.find('.serial-qty-hint').show();

        if (serials.length > 0) {
            qtyInput.val(serials.length).css('background-color', '#eefaf1');
            var listStr = serials.map(s => s.serial_number).join(', ');
            row.find('.btn-open-serials').text('✏️ Change Serials (' + serials.length + ')');
            row.find('.open-serial-link').text('✏️ Edit serials (' + serials.length + ')');
            row.find('.serial-summary')
                .removeClass('text-danger')
                .addClass('text-success font-weight-bold')
                .text('Selected: ' + listStr);
        } else {
            qtyInput.val('').css('background-color', '#fff8db');
            row.find('.btn-open-serials').text('🔢 Select Serials');
            row.find('.open-serial-link').text('⬇ Select serials below');
            row.find('.serial-summary')
                .removeClass('text-success font-weight-bold')
                .addClass('text-danger')
                .text('Please select serial number(s)');
        }
    }

    function openRowSerialPicker(row) {
        var pid         = row.find('.product-select').val();
        var warehouseId = $('#from_warehouse_id').val();
        if (!pid || !warehouseId) return;

        var productData = availableProducts.find(p => String(p.id) === String(pid));
        var name        = productData ? productData.item_name : row.find('.product-select option:selected').text();
        openSerialPanel(pid, name, warehouseId, row);
    }

    // Re-open or scroll to serial picker from row button, Qty box, or hint link
    $(document).on('click', '.btn-open-serials, .open-serial-link', function() {
        openRowSerialPicker($(this).closest('tr'));
    });

    $(document).on('click', '.quantity', function() {
        var row = $(this).closest('tr');
        if (row.data('tracking') === 'serial') {
            openRowSerialPicker(row);
        }
    });

    // ─────────────────────────────────────────────────────────────
    // Serial Panel Functions
    // ─────────────────────────────────────────────────────────────
    function openSerialPanel(productId, productName, warehouseId, row) {
        serialPanelProductId = String(productId);
        serialPanelRow       = row;

        $('#serial_product_name').text(productName);
        $('#serial_list').html('');
        $('#serial_search_input').val('');
        $('#serial_search_wrap').hide();
        $('#serial_loading').show();
        $('#serial_empty').hide();
        $('#serial_panel').show();
        updateSerialSelectedCount();

        // Scroll smoothly so the serial checkboxes & Confirm button are immediately visible
        setTimeout(function() {
            var $panel = $('#serial_panel');
            if ($panel.is(':visible') && $panel.offset()) {
                $('html, body').stop().animate({
                    scrollTop: Math.max(0, $panel.offset().top - 100)
                }, 250);
            }
        }, 50);

        $.ajax({
            url: "{{ route('get.serials.by.warehouse') }}",
            method: 'GET',
            dataType: 'json',
            data: { warehouse_id: warehouseId, product_id: productId },
            success: function(serials) {
                $('#serial_loading').hide();
                if (!Array.isArray(serials) || serials.length === 0) {
                    $('#serial_empty').show();
                    return;
                }

                if (serials.length > 6) {
                    $('#serial_search_wrap').show();
                }

                var alreadyConfirmed = (confirmedSerials[serialPanelProductId] || []).map(s => String(s.id));
                var $list = $('#serial_list').empty();

                serials.forEach(function(s) {
                    var isChecked = alreadyConfirmed.includes(String(s.id));
                    var costText  = s.cost_price ? ('Cost: Rs ' + parseFloat(s.cost_price).toLocaleString()) : '';
                    var variant   = s.variant_key ? (' | ' + s.variant_key) : '';

                    var $col = $('<div class="col-md-4 col-sm-6 mb-2 serial-item"></div>')
                        .attr('data-search', String(s.serial_number || '').toLowerCase());

                    var $card = $('<div class="border rounded p-2 serial-card" style="cursor:pointer;"></div>');
                    if (isChecked) {
                        $card.addClass('border-success').css('background-color', '#eefaf1');
                    }

                    var $checkWrap = $('<div class="form-check mb-0"></div>');
                    var $cb = $('<input class="form-check-input serial-checkbox" type="checkbox">')
                        .attr('id', 'serial_' + s.id)
                        .val(s.id)
                        .data('serial', s.serial_number)
                        .data('cost', s.cost_price || 0)
                        .prop('checked', isChecked);

                    var $lbl = $('<label class="form-check-label ml-1 w-100" style="cursor:pointer;"></label>')
                        .attr('for', 'serial_' + s.id)
                        .append($('<strong></strong>').text(s.serial_number))
                        .append($('<small class="text-muted d-block"></small>').text(costText + variant));

                    $checkWrap.append($cb).append($lbl);
                    $card.append($checkWrap);
                    $col.append($card);
                    $list.append($col);
                });

                updateSerialSelectedCount();
            },
            error: function(xhr) {
                $('#serial_loading').hide();
                console.error('getSerialsByWarehouse error:', xhr.status, xhr.responseText);
                $('#serial_list').html('<div class="col-12 text-danger">Error loading serials. Please try again.</div>');
            }
        });
    }

    // Search/filter serials inside panel
    $('#serial_search_input').on('input', function() {
        var term = $(this).val().trim().toLowerCase();
        $('#serial_list .serial-item').each(function() {
            var match = !term || String($(this).data('search')).includes(term);
            $(this).toggle(match);
        });
    });

    // Clicking anywhere on card (outside checkbox/label) toggles checkbox
    $(document).on('click', '.serial-card', function(e) {
        if ($(e.target).is('input, label')) return;
        var $cb = $(this).find('.serial-checkbox');
        $cb.prop('checked', !$cb.prop('checked')).trigger('change');
    });

    function updateSerialSelectedCount() {
        var count = $('.serial-checkbox:checked').length;
        $('#serial_selected_count').text(count + ' selected');
        $('#serial_confirm_msg').text(count > 0 ? (count + ' serial(s) will be transferred.') : 'Select serial(s) to transfer');

        $('.serial-checkbox').each(function() {
            var $card = $(this).closest('.serial-card');
            if ($(this).is(':checked')) {
                $card.addClass('border-success').css('background-color', '#eefaf1');
            } else {
                $card.removeClass('border-success').css('background-color', '');
            }
        });
    }

    $(document).on('change', '.serial-checkbox', function() {
        updateSerialSelectedCount();
    });

    $('#btn_select_all_serials').on('click', function() {
        $('#serial_list .serial-item:visible .serial-checkbox').prop('checked', true);
        updateSerialSelectedCount();
    });

    $('#btn_clear_serials').on('click', function() {
        $('.serial-checkbox').prop('checked', false);
        updateSerialSelectedCount();
    });

    $('#btn_close_serial_panel').on('click', function() {
        clearSerialPanel();
    });

    // Confirm serial selection
    $('#btn_confirm_serials').on('click', function() {
        if (!serialPanelProductId) return;

        var selectedSerials = [];
        $('.serial-checkbox:checked').each(function() {
            selectedSerials.push({
                id:            parseInt($(this).val(), 10),
                serial_number: $(this).data('serial'),
                cost_price:    $(this).data('cost')
            });
        });

        if (selectedSerials.length === 0) {
            alert('Please select at least one serial number to transfer.');
            return;
        }

        confirmedSerials[serialPanelProductId] = selectedSerials;
        rebuildHiddenSerialInputs();

        if (serialPanelRow) {
            setupSerialRowUi(serialPanelRow, serialPanelProductId);
        }

        clearSerialPanel();
        validateForm();
    });

    function clearSerialPanel() {
        $('#serial_panel').hide();
        $('#serial_list').html('');
        $('#serial_product_name').text('');
        $('#serial_selected_count').text('0 selected');
        $('#serial_confirm_msg').text('');
        $('#serial_search_input').val('');
        $('#serial_search_wrap').hide();
        serialPanelProductId = null;
        serialPanelRow       = null;
    }

    function rebuildHiddenSerialInputs() {
        var $container = $('#serial_hidden_inputs').empty();
        // Collect only currently active product IDs in table rows
        var activePids = new Set();
        $('.product-select').each(function() {
            var val = $(this).val();
            if (val) activePids.add(String(val));
        });

        Object.keys(confirmedSerials).forEach(function(pid) {
            if (!activePids.has(String(pid))) {
                delete confirmedSerials[pid];
                return;
            }
            (confirmedSerials[pid] || []).forEach(function(s) {
                $('<input type="hidden">')
                    .attr('name', 'selected_serials[' + pid + '][]')
                    .val(s.id)
                    .appendTo($container);
            });
        });
    }

    // ─────────────────────────────────────────────────────────────
    // 3. Validate Form
    // ─────────────────────────────────────────────────────────────
    function validateForm() {
        let isValid       = true;
        let productCounts = {};
        let hasAtLeastOne = false;

        var fromWh = $('#from_warehouse_id').val();
        var toWh   = $('#to_warehouse_id').val();
        var toShop = $('#toShop').is(':checked');

        if (!fromWh) isValid = false;
        if (!toShop && !toWh) isValid = false;
        if (!toShop && fromWh && toWh && fromWh == toWh) isValid = false;

        $('.product-select').each(function() {
            let val = $(this).val();
            if (val) productCounts[val] = (productCounts[val] || 0) + 1;
        });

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

        $('.product_row').each(function() {
            var $row            = $(this);
            var productSelected = $row.find('.product-select').val();
            var $qtyInput       = $row.find('.quantity');
            var errorDiv        = $row.find('.stock-error');
            var trackingType    = $row.data('tracking') || 'simple';

            if (!productSelected) {
                $qtyInput.removeClass('is-invalid');
                errorDiv.hide();
                return;
            }

            var entered = parseFloat($qtyInput.val()) || 0;
            var max     = parseFloat($qtyInput.attr('max')) || 0;

            if (trackingType === 'serial') {
                var picked = confirmedSerials[String(productSelected)] || [];
                if (picked.length === 0) {
                    isValid = false;
                    return;
                }
                entered = picked.length;
            }

            if (entered > 0) {
                hasAtLeastOne = true;
            } else {
                isValid = false;
            }

            if (entered > max) {
                $qtyInput.addClass('is-invalid');
                errorDiv.text('Insufficient Stock! Available: ' + max).show();
                isValid = false;
            } else {
                $qtyInput.removeClass('is-invalid');
                errorDiv.hide();
            }
        });

        if (!hasAtLeastOne) isValid = false;

        $('#btn_submit').prop('disabled', !isValid);
        return isValid;
    }

    $(document).on('input', '.quantity', validateForm);

    // Strip any empty product rows cleanly before submit & ensure hidden inputs match
    $('#transfer_form').on('submit', function(e) {
        if (!validateForm()) {
            e.preventDefault();
            return false;
        }

        // Remove blank trailing rows (where no product was selected)
        $('.product_row').each(function() {
            if (!$(this).find('.product-select').val()) {
                if ($('.product_row').length > 1) {
                    $(this).remove();
                }
            }
        });

        rebuildHiddenSerialInputs();
    });

    // ─────────────────────────────────────────────────────────────
    // 4. Remove Row
    // ─────────────────────────────────────────────────────────────
    $(document).on('click', '.remove-row', function() {
        var row = $(this).closest('tr');
        var pid = row.find('.product-select').val();

        if (serialPanelRow && serialPanelRow.is(row)) {
            clearSerialPanel();
        }

        if ($('#product_body tr').length > 1) {
            row.remove();
            if (pid && confirmedSerials[pid]) {
                delete confirmedSerials[pid];
            }
        } else {
            row.find('select').val('');
            resetRowState(row);
        }

        rebuildHiddenSerialInputs();
        validateForm();
    });

    // ─────────────────────────────────────────────────────────────
    // 5. Add New Row
    // ─────────────────────────────────────────────────────────────
    function addNewRow() {
        var options = '<option value="">Select Product</option>';
        if (availableProducts.length > 0) {
            availableProducts.forEach(function(p) {
                options += `<option value="${escapeHtml(p.id)}" data-tracking="${escapeHtml(p.tracking_type || 'simple')}">${escapeHtml(p.item_name)} (Stock: ${escapeHtml(p.available_stock)})</option>`;
            });
        } else {
            options = '<option value="">Select Warehouse First</option>';
        }

        var row = `
            <tr class="product_row">
                <td>
                    <select name="product_id[]" class="form-control product-select">
                        ${options}
                    </select>
                    <div class="invalid-feedback product-error text-left" style="display:none; font-size: 0.85rem;">
                        Product already selected
                    </div>
                    <div class="serial-row-info mt-2 text-left" style="display:none;">
                        <button type="button" class="btn btn-sm btn-warning btn-open-serials font-weight-bold">
                            🔢 Select Serials
                        </button>
                        <span class="serial-summary small ml-2"></span>
                    </div>
                </td>
                <td>
                    <input type="number" name="available_stock[]" class="form-control stock" readonly placeholder="0">
                </td>
                <td>
                    <input type="number" name="quantity[]" class="form-control quantity" min="1" placeholder="Qty">
                    <div class="serial-qty-hint text-left mt-1" style="display:none;">
                        <a href="javascript:void(0)" class="small font-weight-bold text-primary open-serial-link">⬇ Select serials below</a>
                    </div>
                    <div class="invalid-feedback stock-error text-left" style="display:none; font-size: 0.85rem;">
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
@endsection
