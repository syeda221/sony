@extends('admin_panel.layout.app')

@section('content')
<style>
    /* Standardized Sale Report Pattern Styling */
    .sale-report-container {
        padding: 10px 14px;
        background: #f1f5f9;
        min-height: calc(100vh - 75px);
    }
    .sale-filter-label {
        margin-right: 4px !important;
        margin-bottom: 0 !important;
        white-space: nowrap;
        font-weight: 700;
        font-size: .78rem;
        color: #475569;
    }
    .summary-pill-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
        overflow-x: auto;
        white-space: nowrap;
    }
    .stat-pill {
        flex: 1 1 0px;
        padding: 6px 10px;
        border-radius: 8px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        text-align: center;
        box-shadow: 0 1px 2px rgba(0,0,0,0.03);
    }
    .stat-pill .stat-label {
        font-size: .60rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        margin-bottom: 1px;
    }
    .stat-pill .stat-val {
        font-size: .88rem;
        font-weight: 800;
        line-height: 1.2;
    }

    /* Mobile Cards Styling */
    .mob-card {
        border-radius: 12px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
    }
    .mob-metric-card {
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        padding: 10px 6px;
        text-align: center;
        height: 100%;
    }
    .mob-metric-label {
        font-size: 11px;
        color: #64748b;
        font-weight: 600;
    }
    .mob-metric-val {
        font-size: 14px;
        font-weight: 800;
    }

    /* Table Styling with Sticky Header */
    .sale-table-wrap {
        height: calc(100vh - 250px);
        max-height: calc(100vh - 250px);
        min-height: 380px;
        overflow-y: auto;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
    }
    .report-table {
        font-size: .78rem;
        margin-bottom: 0;
    }
    .report-table thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #1e293b !important;
        color: #ffffff !important;
        font-size: .75rem;
        font-weight: 700;
        padding: 9px 10px;
        border-bottom: 2px solid #334155;
        white-space: nowrap;
    }

    @media print {
        body { background: #ffffff !important; font-size: 11px; }
        .no-print, header, .sidebar, .navbar, footer, .rt_nav_header { display: none !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto; }
        .card { border: 1px solid #dee2e6 !important; box-shadow: none !important; margin-bottom: 10px !important; }
        .sale-table-wrap { height: auto !important; max-height: none !important; overflow: visible !important; border: none !important; }
        .print-header-box { display: block !important; }
    }
</style>

<div class="sale-report-container">

    @php
        $totalProducts = count($rows);
        $totalOnhandQty = $rows->sum('onhand_qty');
        $inStockCount = $rows->where('onhand_qty', '>', 0)->count();
        $outOfStockCount = $rows->where('onhand_qty', '<=', 0)->count();
        $totalStockValue = $rows->sum(fn($r) => (float)($r->stock_value ?? (max(0, (float)$r->onhand_qty) * (float)($r->purchase_price ?? 0))));
        $selectedWhName = ($warehouseId ?? 'all') === 'all'
            ? 'All Warehouses'
            : (optional($warehouses->firstWhere('id', (int)$warehouseId))->warehouse_name ?? 'Selected Warehouse');
    @endphp

    {{-- PRINT HEADER (Visible only in print) --}}
    <div class="d-none print-header-box text-center mb-3">
        <h3 class="fw-bold mb-0 text-uppercase">{{ \App\Models\Setting::get('company_name', config('app.name', 'Inventory On-Hand Report')) }}</h3>
        <div class="fw-bold mt-1" style="font-size: 14px;">INVENTORY ON-HAND REPORT</div>
        <div class="text-muted" style="font-size: 11px;" id="printMetaLine">
            Warehouse: {{ $selectedWhName }} | Status: All Status | Printed: {{ date('d-M-Y h:i A') }}
        </div>
    </div>

    {{-- DESKTOP FILTER HEADER CARD (d-none d-md-block Standard Pattern) --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                
                {{-- Left Title --}}
                <div class="d-flex align-items-center me-2">
                    <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                        <i class="fas fa-warehouse text-primary me-2"></i>Inventory On-Hand Report
                    </span>
                </div>

                {{-- Warehouse Filter --}}
                @if(isset($warehouses) && $warehouses->count() > 0)
                <form method="GET" action="{{ route('reports.onhand') }}" class="d-flex align-items-center me-2">
                    <select name="warehouse_id" onchange="this.form.submit()" class="form-select form-select-sm" style="height: 34px; font-size: .78rem; border-radius: 6px; border: 1px solid #cbd5e1; min-width: 155px;">
                        <option value="all" {{ ($warehouseId ?? 'all') === 'all' ? 'selected' : '' }}>All Warehouses</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}" {{ (string)($warehouseId ?? 'all') === (string)$wh->id ? 'selected' : '' }}>{{ $wh->warehouse_name }}</option>
                        @endforeach
                    </select>
                </form>
                @endif

                {{-- Stock Status Filter --}}
                <div class="me-2">
                    <select class="form-select form-select-sm stockStatusFilter" style="height: 34px; font-size: .78rem; border-radius: 6px; border: 1px solid #cbd5e1; min-width: 135px;">
                        <option value="all">All Status</option>
                        <option value="in_stock">In Stock</option>
                        <option value="low_stock">Low Stock</option>
                        <option value="out_of_stock">Out of Stock</option>
                    </select>
                </div>

                {{-- Warehouse & Status Filters (Mobile) --}}
                @if(isset($warehouses) && $warehouses->count() > 0)
                <div class="col-6 mb-1">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Warehouse</label>
                    <form method="GET" action="{{ route('reports.onhand') }}">
                        <select name="warehouse_id" onchange="this.form.submit()" class="form-select form-select-sm" style="font-size: 11px; height: 34px; border-radius: 6px;">
                            <option value="all" {{ ($warehouseId ?? 'all') === 'all' ? 'selected' : '' }}>All Warehouses</option>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}" {{ (string)($warehouseId ?? 'all') === (string)$wh->id ? 'selected' : '' }}>{{ $wh->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @endif
                <div class="col-6 mb-1">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Status</label>
                    <select class="form-select form-select-sm stockStatusFilter" style="font-size: 11px; height: 34px; border-radius: 6px;">
                        <option value="all">All Status</option>
                        <option value="in_stock">In Stock</option>
                        <option value="low_stock">Low Stock</option>
                        <option value="out_of_stock">Out of Stock</option>
                    </select>
                </div>

                {{-- Search Input --}}
                <div class="flex-grow-1" style="min-width: 210px; max-width: 340px; margin-right: 10px;">
                    <div class="position-relative">
                        <i class="fas fa-search position-absolute text-muted" style="left: 12px; top: 50%; transform: translateY(-50%); font-size: 12px; pointer-events: none;"></i>
                        <input type="text" class="form-control form-control-sm searchOnhandInput" placeholder="Search Code / Name / Category / Brand…" style="height: 34px; font-size: .80rem; border-radius: 6px; padding-left: 34px; border: 1px solid #cbd5e1;">
                    </div>
                </div>

                {{-- Action Buttons with Spacing --}}
                <div class="d-flex align-items-center ms-auto" style="gap: 10px !important;">
                    <button type="button" class="btn btn-light border btn-sm px-3 fw-bold text-secondary d-inline-flex align-items-center btnResetTrigger" style="height: 34px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                        <i class="fas fa-undo me-1"></i> Reset
                    </button>
                    <button type="button" class="btn btn-outline-success btn-sm px-3 fw-bold d-inline-flex align-items-center btnExportExcel" style="height: 34px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                        <i class="fas fa-file-excel me-1"></i> Excel
                    </button>
                    <div class="btn-group me-2" style="margin-right: 8px !important;">
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold d-inline-flex align-items-center btnPrintReport" style="height: 34px; border-radius: 6px 0 0 6px; font-size: .78rem;">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm dropdown-toggle dropdown-toggle-split" data-bs-toggle="dropdown" aria-expanded="false" style="height: 34px; border-radius: 0 6px 6px 0;">
                            <span class="visually-hidden">Print Options</span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm" style="font-size: .80rem;">
                            <li><a class="dropdown-item btnPrintByStatus" href="#" data-print-status="all"><i class="fas fa-print me-2 text-secondary"></i>Print All Status</a></li>
                            <li><a class="dropdown-item btnPrintByStatus" href="#" data-print-status="in_stock"><i class="fas fa-check-circle me-2 text-success"></i>Print In Stock Only</a></li>
                            <li><a class="dropdown-item btnPrintByStatus" href="#" data-print-status="low_stock"><i class="fas fa-exclamation-triangle me-2 text-warning"></i>Print Low Stock Only</a></li>
                            <li><a class="dropdown-item btnPrintByStatus" href="#" data-print-status="out_of_stock"><i class="fas fa-times-circle me-2 text-danger"></i>Print Out of Stock Only</a></li>
                        </ul>
                    </div>
                    <a href="{{ route('product') }}" class="btn btn-primary btn-sm px-3 fw-bold d-inline-flex align-items-center" style="height: 34px; border-radius: 6px; font-size: .78rem;">
                        <i class="fas fa-arrow-left me-1"></i> Back to Products
                    </a>
                </div>
            </div>
        </div>
    </div>

    {{-- MOBILE FILTER HEADER CARD (d-md-none With Top Margin) --}}
    <div class="card border-0 shadow-sm mb-3 no-print d-md-none mt-2" style="border-radius: 12px;">
        <div class="card-body p-3">
            <div class="row g-2">
                <div class="col-12 mb-1 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark fs-6">
                        <i class="fas fa-warehouse text-primary me-2"></i>Inventory On-Hand
                    </span>
                    <a href="{{ route('product') }}" class="btn btn-outline-secondary btn-sm" style="font-size: 11px;">
                        <i class="fas fa-arrow-left me-1"></i> Back
                    </a>
                </div>

                {{-- Warehouse & Status Filters (Mobile) --}}
                @if(isset($warehouses) && $warehouses->count() > 0)
                <div class="col-6 mb-1">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Warehouse</label>
                    <form method="GET" action="{{ route('reports.onhand') }}">
                        <select name="warehouse_id" onchange="this.form.submit()" class="form-select form-select-sm" style="font-size: 11px; height: 34px; border-radius: 6px;">
                            <option value="all" {{ ($warehouseId ?? 'all') === 'all' ? 'selected' : '' }}>All Warehouses</option>
                            @foreach($warehouses as $wh)
                                <option value="{{ $wh->id }}" {{ (string)($warehouseId ?? 'all') === (string)$wh->id ? 'selected' : '' }}>{{ $wh->warehouse_name }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                @endif
                <div class="col-6 mb-1">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Status</label>
                    <select class="form-select form-select-sm stockStatusFilter" style="font-size: 11px; height: 34px; border-radius: 6px;">
                        <option value="all">All Status</option>
                        <option value="in_stock">In Stock</option>
                        <option value="low_stock">Low Stock</option>
                        <option value="out_of_stock">Out of Stock</option>
                    </select>
                </div>

                {{-- Search Input --}}
                <div class="col-12 mb-2">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Search Inventory</label>
                    <input type="text" class="form-control form-control-sm searchOnhandInput" placeholder="Search Code / Name / Brand / UOM…" style="font-size: 11px; height: 34px; border-radius: 6px; border: 1px solid #cbd5e1;">
                </div>

                {{-- Action Buttons Row --}}
                <div class="col-12">
                    <div class="d-flex align-items-center justify-content-center gap-2 pt-1" style="gap: 10px !important;">
                        <button type="button" class="btn btn-light border btn-sm flex-fill fw-bold text-secondary btnResetTrigger" style="font-size: 11px; margin-right: 8px !important;">
                            <i class="fas fa-undo me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-outline-success btn-sm flex-fill fw-bold btnExportExcel" style="font-size: 11px; margin-right: 8px !important;">
                            <i class="fas fa-file-excel me-1"></i> Excel
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm flex-fill fw-bold btnPrintReport" style="font-size: 11px;">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- DESKTOP SUMMARY METRIC PILL BAR (d-none d-md-block) --}}
    <div class="card border-0 shadow-sm mb-2 d-none d-md-block" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Total Products</div>
                    <div class="stat-val text-dark" id="pillTotalProducts">{{ number_format($totalProducts) }}</div>
                </div>

                <div class="stat-pill" style="background: #f0f9ff; border-color: #bae6fd;">
                    <div class="stat-label text-info">Total On-Hand Qty</div>
                    <div class="stat-val text-primary" id="pillTotalQty">{{ rtrim(rtrim(number_format($totalOnhandQty, 3, '.', ''), '0'), '.') }}</div>
                </div>

                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success">In Stock Items</div>
                    <div class="stat-val text-success" id="pillInStock">{{ number_format($inStockCount) }}</div>
                </div>

                <div class="stat-pill" style="background: #fef2f2; border-color: #fca5a5;">
                    <div class="stat-label text-danger">Out Of Stock</div>
                    <div class="stat-val text-danger" id="pillOutOfStock">{{ number_format($outOfStockCount) }}</div>
                </div>

                <div class="stat-pill" style="background: #fffbeb; border-color: #fcd34d;">
                    <div class="stat-label text-warning" style="color: #b45309 !important;">Est. Stock Value</div>
                    <div class="stat-val" style="color: #b45309;" id="pillTotalValue">Rs. {{ number_format($totalStockValue, 2) }}</div>
                </div>

            </div>
        </div>
    </div>

    {{-- MOBILE SUMMARY METRIC GRID (2 Columns col-6 d-md-none) --}}
    <div class="row g-2 mb-3 d-md-none no-print px-1">
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-boxes text-muted me-1"></i>Total Products</span>
                <div class="mob-metric-val text-dark mt-1">{{ number_format($totalProducts) }}</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-cubes text-primary me-1"></i>On-Hand Qty</span>
                <div class="mob-metric-val text-primary mt-1">{{ rtrim(rtrim(number_format($totalOnhandQty, 3, '.', ''), '0'), '.') }}</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-check-circle text-success me-1"></i>In Stock</span>
                <div class="mob-metric-val text-success mt-1">{{ number_format($inStockCount) }}</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-times-circle text-danger me-1"></i>Out of Stock</span>
                <div class="mob-metric-val text-danger mt-1">{{ number_format($outOfStockCount) }}</div>
            </div>
        </div>
    </div>

    {{-- DESKTOP TABLE VIEW (d-none d-md-block) --}}
    <div class="card border-0 shadow-sm mb-3 rounded-3 bg-white d-none d-md-block">
        <div class="card-body p-0">
            <div class="sale-table-wrap">
                <table class="table table-bordered table-hover align-middle mb-0 report-table" id="onhandTable">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 40px;">#</th>
                            <th style="width: 110px;">CODE</th>
                            <th>ITEM NAME</th>
                            <th style="width: 145px;">WAREHOUSE</th>
                            <th style="width: 125px;">CATEGORY</th>
                            <th style="width: 115px;">BRAND</th>
                            <th style="width: 80px;">UOM</th>
                            <th class="text-end" style="width: 110px;">ON-HAND QTY</th>
                            <th class="text-end" style="width: 135px;">STOCK VALUE</th>
                            <th class="text-center" style="width: 110px;">STATUS</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $i => $r)
                            @php
                                $qtyNum = (float)$r->onhand_qty;
                                $qtyVal = rtrim(rtrim(number_format($qtyNum, 3, '.', ''), '0'), '.');
                                $qtyVal = $qtyVal === '' ? '0' : $qtyVal;
                                $alertQty = (float)($r->alert_quantity ?? 0);
                                $stockStatus = $qtyNum <= 0 ? 'out_of_stock' : ($alertQty > 0 && $qtyNum <= $alertQty ? 'low_stock' : 'in_stock');
                                $rowValue = (float)($r->stock_value ?? (max(0, $qtyNum) * (float)($r->purchase_price ?? 0)));
                                $whLabel = $r->warehouse_name ?? '-';
                            @endphp
                            <tr data-status="{{ $stockStatus }}" data-qty="{{ $qtyNum }}" data-value="{{ $rowValue }}" data-search="{{ strtolower($r->item_code . ' ' . $r->item_name . ' ' . $whLabel . ' ' . ($r->category_name ?? '') . ' ' . $r->brand_name . ' ' . $r->unit_name) }}">
                                <td class="text-center text-muted fw-bold row-sno">{{ $i + 1 }}</td>
                                <td><span class="font-monospace text-primary fw-bold">{{ $r->item_code }}</span></td>
                                <td class="fw-semibold text-dark">{{ $r->item_name }}</td>
                                <td class="text-dark"><span class="badge bg-light text-dark border">{{ $whLabel }}</span></td>
                                <td class="text-muted">{{ $r->category_name ?: '-' }}</td>
                                <td class="text-muted">{{ $r->brand_name ?: '-' }}</td>
                                <td><span class="badge bg-light text-dark border">{{ $r->unit_name ?: '-' }}</span></td>
                                <td class="text-end fw-bold {{ $qtyNum > 0 ? 'text-success' : 'text-danger' }}">
                                    {{ $qtyVal }}
                                </td>
                                <td class="text-end fw-semibold text-dark">
                                    {{ number_format($rowValue, 2) }}
                                    @if(!empty($r->has_scheme_discount))
                                        <span class="badge bg-info-subtle text-info border border-info-subtle d-block mt-1" style="font-size: 9px;">After Scheme</span>
                                    @endif
                                </td>
                                <td class="text-center">
                                    @if($stockStatus === 'out_of_stock')
                                        <span class="badge bg-danger text-white">Out of Stock</span>
                                    @elseif($stockStatus === 'low_stock')
                                        <span class="badge bg-warning text-dark">Low Stock</span>
                                    @else
                                        <span class="badge bg-success text-white">In Stock</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="text-center text-muted py-4">No Inventory Data Found</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- MOBILE CARDS CONTAINER (d-md-none) --}}
    <div class="d-md-none" id="onhandMobileContainer">
        @forelse($rows as $i => $r)
            @php
                $qtyNum = (float)$r->onhand_qty;
                $qtyVal = rtrim(rtrim(number_format($qtyNum, 3, '.', ''), '0'), '.');
                $qtyVal = $qtyVal === '' ? '0' : $qtyVal;
                $alertQty = (float)($r->alert_quantity ?? 0);
                $stockStatus = $qtyNum <= 0 ? 'out_of_stock' : ($alertQty > 0 && $qtyNum <= $alertQty ? 'low_stock' : 'in_stock');
                $rowValue = (float)($r->stock_value ?? (max(0, $qtyNum) * (float)($r->purchase_price ?? 0)));
                $whLabel = $r->warehouse_name ?? '-';
            @endphp
            <div class="mob-card p-2.5 p-2 mb-2 mob-onhand-card" data-status="{{ $stockStatus }}" data-search="{{ strtolower($r->item_code . ' ' . $r->item_name . ' ' . $whLabel . ' ' . ($r->category_name ?? '') . ' ' . $r->brand_name . ' ' . $r->unit_name) }}">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <div class="d-flex align-items-center gap-1">
                        <span class="badge bg-light text-muted border" style="font-size: 10px;">#{{ $i + 1 }}</span>
                        <span class="badge bg-light text-primary border font-monospace fw-bold" style="font-size: 11px;">{{ $r->item_code }}</span>
                    </div>
                    <div>
                        @if($stockStatus === 'out_of_stock')
                            <span class="badge bg-danger text-white" style="font-size: 10px;">Out of Stock</span>
                        @elseif($stockStatus === 'low_stock')
                            <span class="badge bg-warning text-dark" style="font-size: 10px;">Low Stock</span>
                        @else
                            <span class="badge bg-success text-white" style="font-size: 10px;">In Stock</span>
                        @endif
                    </div>
                </div>
                <div class="mb-1">
                    <strong class="text-dark d-block" style="font-size: 12.5px; line-height: 1.2;">{{ $r->item_name }}</strong>
                    <small class="text-muted" style="font-size: 11px;">WH: {{ $whLabel }} | Cat: {{ $r->category_name ?: '-' }} | Brand: {{ $r->brand_name ?: '-' }} | UOM: {{ $r->unit_name ?: '-' }}</small>
                </div>
                <div class="border-top pt-2 mt-1">
                    <div class="d-flex justify-content-between align-items-center" style="font-size: 11px;">
                        <span class="text-muted fw-bold">On-Hand Qty: <strong class="{{ $qtyNum > 0 ? 'text-success' : 'text-danger' }}">{{ $qtyVal }} {{ $r->unit_name }}</strong></span>
                        <span class="text-dark fw-bold">Val: Rs. {{ number_format($rowValue, 2) }}</span>
                    </div>
                </div>
            </div>
        @empty
            <div class="card border-0 shadow-sm rounded-3 text-center py-4 bg-white">
                <div class="card-body py-4 text-muted">
                    <i class="fas fa-folder-open fa-2x mb-2 text-secondary"></i>
                    <p class="small fw-bold mb-0">No Inventory Data Found</p>
                </div>
            </div>
        @endforelse
    </div>

</div>
@endsection

@section('js')
<script>
    $(document).ready(function() {
        
        function applyOnhandFilters() {
            let val = ($('.searchOnhandInput').first().val() || '').toLowerCase().trim();
            let statusVal = $('.stockStatusFilter').first().val() || 'all';
            let visCount = 0, visQty = 0, visIn = 0, visOut = 0, visVal = 0;

            $('#onhandTable tbody tr').each(function() {
                if ($(this).find('.row-sno').length === 0) return;
                let searchStr = $(this).attr('data-search') || $(this).text().toLowerCase();
                let rowStatus = $(this).attr('data-status') || '';
                let matchText = searchStr.indexOf(val) > -1;
                let matchStatus = (statusVal === 'all') || (rowStatus === statusVal);
                let show = matchText && matchStatus;
                $(this).toggle(show);
                if (show) {
                    visCount++;
                    $(this).find('.row-sno').text(visCount);
                    let q = parseFloat($(this).attr('data-qty') || 0);
                    let v = parseFloat($(this).attr('data-value') || 0);
                    visQty += q;
                    visVal += v;
                    if (q > 0) visIn++; else visOut++;
                }
            });

            $('.mob-onhand-card').each(function() {
                let searchStr = $(this).attr('data-search') || $(this).text().toLowerCase();
                let rowStatus = $(this).attr('data-status') || '';
                let matchText = searchStr.indexOf(val) > -1;
                let matchStatus = (statusVal === 'all') || (rowStatus === statusVal);
                $(this).toggle(matchText && matchStatus);
            });

            $('#pillTotalProducts').text(visCount.toLocaleString());
            $('#pillTotalQty').text(Number(visQty.toFixed(3)).toString());
            $('#pillInStock').text(visIn.toLocaleString());
            $('#pillOutOfStock').text(visOut.toLocaleString());
            $('#pillTotalValue').text('Rs. ' + visVal.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 }));

            let statusLabels = { all: 'All Status', in_stock: 'In Stock', low_stock: 'Low Stock', out_of_stock: 'Out of Stock' };
            $('#printMetaLine').text('Warehouse: {{ $selectedWhName }} | Status: ' + (statusLabels[statusVal] || 'All Status') + ' | Printed: {{ date("d-M-Y h:i A") }}');
        }

        // Real-time Search & Status Handler for Desktop & Mobile
        $('.searchOnhandInput').on('input', function() {
            $('.searchOnhandInput').val($(this).val());
            applyOnhandFilters();
        });

        $('.stockStatusFilter').on('change', function() {
            $('.stockStatusFilter').val($(this).val());
            applyOnhandFilters();
        });

        // Reset Handler
        $('.btnResetTrigger').on('click', function() {
            $('.searchOnhandInput').val('');
            $('.stockStatusFilter').val('all');
            applyOnhandFilters();
        });

        // Print Handler (Current filtered view)
        $('.btnPrintReport').on('click', function() {
            applyOnhandFilters();
            window.print();
        });

        // Print by specific status (All / In Stock / Low Stock / Out of Stock)
        $(document).on('click', '.btnPrintByStatus', function(e) {
            e.preventDefault();
            let targetStatus = $(this).data('print-status') || 'all';
            $('.stockStatusFilter').val(targetStatus);
            applyOnhandFilters();
            window.print();
        });

        // Export Excel CSV Handler
        $('.btnExportExcel').on('click', function() {
            let csv = [];
            csv.push(['#', 'Code', 'Item Name', 'Warehouse', 'Category', 'Brand', 'UOM', 'On-Hand Qty', 'Stock Value', 'Status'].join(','));
            
            $('#onhandTable tbody tr').each(function() {
                if ($(this).is(':visible')) {
                    let row = [];
                    $(this).find('td').each(function() {
                        let text = $(this).text().trim().replace(/After Scheme/g, '').trim().replace(/,/g, '').replace(/\s+/g, ' ');
                        row.push('"' + text + '"');
                    });
                    if (row.length > 1) csv.push(row.join(','));
                }
            });

            let blob = new Blob([csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
            let link = document.createElement('a');
            link.href = URL.createObjectURL(blob);
            link.download = 'Inventory_Onhand_Report.csv';
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
        });

    });
</script>
@endsection
