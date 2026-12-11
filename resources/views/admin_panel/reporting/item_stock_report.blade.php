@extends('admin_panel.layout.app')

@section('content')
<style>
    /* ── ERP Item Stock & Movement Ledger System ── */
    :root {
        --rpt-primary:    #4f46e5;
        --rpt-primary-lt: #eef2ff;
        --rpt-success:    #059669;
        --rpt-success-lt: #ecfdf5;
        --rpt-warning:    #d97706;
        --rpt-warning-lt: #fffbeb;
        --rpt-danger:     #dc2626;
        --rpt-danger-lt:  #fef2f2;
        --rpt-info:       #0284c7;
        --rpt-info-lt:    #e0f2fe;
        --rpt-border:     #e2e8f0;
        --rpt-bg:         #f8fafc;
        --rpt-card-bg:    #ffffff;
        --rpt-text:       #1e293b;
        --rpt-muted:      #64748b;
        --rpt-radius:     12px;
        --rpt-shadow:     0 1px 3px rgba(0,0,0,.06), 0 4px 16px rgba(0,0,0,.04);
    }

    .rpt-page { background: var(--rpt-bg); min-height: calc(100vh - 80px); padding: 20px 0; }

    /* Report Mode Selector Pills */
    .mode-pills { display: flex; gap: 8px; margin-bottom: 16px; }
    .mode-pill {
        padding: 8px 18px; border-radius: 20px; border: 1px solid var(--rpt-border);
        background: #fff; font-size: .82rem; font-weight: 700; color: var(--rpt-muted);
        cursor: pointer; transition: all .15s ease; display: inline-flex; align-items: center; gap: 6px;
    }
    .mode-pill.active, .mode-pill:hover { background: var(--rpt-primary); color: #fff; border-color: var(--rpt-primary); box-shadow: 0 4px 12px rgba(79,70,229,.2); }

    /* Filter Card */
    .rpt-filter-card {
        background: #ffffff; border-radius: var(--rpt-radius); border: 1px solid var(--rpt-border);
        box-shadow: var(--rpt-shadow); padding: 16px 20px; margin-bottom: 20px;
    }
    .rpt-flabel { font-size: .7rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; color: var(--rpt-muted); margin-bottom: 4px; display: block; }
    .rpt-finput { width: 100%; height: 38px; border: 1px solid var(--rpt-border); border-radius: 8px; font-size: .84rem; padding: 0 10px; color: var(--rpt-text); outline: none; background: #fff; }

    /* KPI Summary Cards */
    .kpi-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; margin-bottom: 20px; }
    .kpi-card {
        border-radius: var(--rpt-radius); padding: 16px 20px; color: #fff;
        display: flex; align-items: center; justify-content: space-between;
        box-shadow: var(--rpt-shadow); transition: transform .2s ease;
    }
    .kpi-card:hover { transform: translateY(-2px); }

    /* Badges & Tables */
    .badge-adj-plus  { background: var(--rpt-success-lt); color: var(--rpt-success); border: 1px solid #a7f3d0; border-radius: 12px; padding: 2px 8px; font-weight: 700; font-size: .74rem; }
    .badge-adj-minus { background: var(--rpt-danger-lt);  color: var(--rpt-danger);  border: 1px solid #fecaca; border-radius: 12px; padding: 2px 8px; font-weight: 700; font-size: .74rem; }

    .status-healthy { background: #dcfce7; color: #166534; border: 1px solid #bbf7d0; border-radius: 12px; padding: 2px 8px; font-size: .7rem; font-weight: 700; }
    .status-low     { background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 12px; padding: 2px 8px; font-size: .7rem; font-weight: 700; }
    .status-out     { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; border-radius: 12px; padding: 2px 8px; font-size: .7rem; font-weight: 700; }

    #stockTable th { background: #f8fafc !important; color: #475569 !important; font-size: .68rem; text-transform: uppercase; font-weight: 700; letter-spacing: .5px; padding: 10px 12px; }
    #stockTable td { font-size: .8rem; vertical-align: middle; padding: 9px 12px; }

    /* Select2 styling matching ERP form controls */
    .select2-container .select2-selection--single {
        height: 38px !important;
        border: 1px solid var(--rpt-border) !important;
        border-radius: 8px !important;
        display: flex !important;
        align-items: center !important;
        background: #fff !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
        line-height: 36px !important;
        padding-left: 10px !important;
        color: var(--rpt-text) !important;
        font-size: .84rem !important;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
        height: 36px !important;
        right: 8px !important;
    }
    .select2-container--default.select2-container--disabled .select2-selection--single {
        background-color: #f1f5f9 !important;
        cursor: not-allowed !important;
        opacity: 0.8 !important;
    }

    @media (max-width: 768px) {
        .kpi-grid { grid-template-columns: repeat(2, 1fr) !important; }
        .mode-pills { flex-wrap: wrap; }
    }

    /* ── Print Layout ── */
    #itemStockPrintContainer { display: none; }

    @page { margin: 8mm; }

    @media print {
        /* Hide everything except the printable container so pages paginate correctly */
        body.printing-item-stock > *:not(#itemStockPrintContainer) { display: none !important; }
        body.printing-item-stock #itemStockPrintContainer {
            display: block !important;
            position: static !important;
            width: 100% !important;
            background: #fff !important;
            color: #000 !important;
            padding: 0 !important;
        }

        #itemStockPrintContainer { color: #000; font-size: 11px; }

        /* Print Header */
        #itemStockPrintContainer .print-header { text-align: center; margin-bottom: 12px; border-bottom: 2px solid #000; padding-bottom: 8px; }
        #itemStockPrintContainer .print-header h1 { font-size: 18px; margin: 0 0 3px; text-transform: uppercase; letter-spacing: .5px; }
        #itemStockPrintContainer .print-company { font-size: 10.5px; color: #222; line-height: 1.45; }
        #itemStockPrintContainer .print-header h2 { font-size: 12.5px; margin: 6px 0 4px; }
        #itemStockPrintContainer .print-meta { font-size: 10.5px; color: #444; margin-top: 3px; }
        #itemStockPrintContainer .print-filters { font-size: 10.5px; margin-top: 5px; text-align: left; }

        /* Print Tables */
        #itemStockPrintContainer table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 9.5px; }
        #itemStockPrintContainer th,
        #itemStockPrintContainer td { border: 1px solid #777; padding: 3.5px 5px; vertical-align: top; word-break: break-word; }
        #itemStockPrintContainer th {
            background: #e9ecef !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
            text-transform: uppercase;
            font-size: 9px;
            letter-spacing: .3px;
            text-align: left;
        }
        #itemStockPrintContainer td.text-end,
        #itemStockPrintContainer th.text-end { text-align: right; }
        #itemStockPrintContainer td.text-center,
        #itemStockPrintContainer th.text-center { text-align: center; }
        #itemStockPrintContainer tfoot td {
            font-weight: bold;
            background: #f3f4f6 !important;
            -webkit-print-color-adjust: exact !important;
            print-color-adjust: exact !important;
        }
        #itemStockPrintContainer tr { page-break-inside: avoid; }

        /* Serial Number Section — always starts on a fresh page */
        #itemStockPrintContainer .serial-section { margin-top: 0; page-break-before: always; break-before: page; }
        #itemStockPrintContainer .serial-section > h3 { font-size: 12px; margin: 10px 0 4px; border-bottom: 1px solid #999; padding-bottom: 3px; }
        #itemStockPrintContainer .serial-group { margin-bottom: 12px; }
        #itemStockPrintContainer .serial-group h4 { font-size: 10.5px; margin: 8px 0 3px; }
        #itemStockPrintContainer .serial-group h4 code { font-size: 10px; border: 1px solid #ccc; padding: 1px 4px; border-radius: 3px; }
        #itemStockPrintContainer .serial-empty { font-size: 10px; color: #555; margin: 4px 0; }
        #itemStockPrintContainer .print-no-data { text-align: center; padding: 30px; color: #555; }
    }
</style>

<div class="rpt-page">
<div class="container-fluid px-3">

    {{-- Page Header & Mode Switcher --}}
    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-dark mb-0"><i class="fas fa-boxes-stacked text-primary me-2"></i>Item Stock &amp; Ledger Report</h4>
            <small class="text-muted">Detailed inventory movements, explicit Stock Adjustments (+/-), and Valuation Summary</small>
        </div>

        {{-- Mode Pills --}}
        <div class="mode-pills">
            <div class="mode-pill active" data-mode="summary">
                <i class="fas fa-chart-pie"></i> Valuation &amp; Stock Summary
            </div>
            <div class="mode-pill" data-mode="ledger">
                <i class="fas fa-file-invoice-dollar"></i> Detailed Movement Ledger
            </div>
        </div>
    </div>

    {{-- KPI Summary Cards --}}
    <div class="kpi-grid">
        <div class="kpi-card" style="background: linear-gradient(135deg, #4f46e5 0%, #3b82f6 100%);">
            <div>
                <div style="font-size:.7rem; font-weight:700; text-transform:uppercase; opacity:.85;">Grand Stock Value</div>
                <div class="fs-4 fw-bold mt-1" id="kpiGrandStockValue">Rs 0.00</div>
                <div class="mt-1" id="kpiGrandRebateNote" style="font-size:.72rem; opacity:.92; display:none;"></div>
            </div>
            <div style="font-size:24px; opacity:.8;"><i class="fas fa-coins"></i></div>
        </div>

        <div class="kpi-card" style="background: linear-gradient(135deg, #10b981 0%, #059669 100%);">
            <div>
                <div class="text-uppercase fw-bold text-muted" style="font-size: 0.75rem; letter-spacing: 0.5px;">Current Total Stock</div>
                <div class="fs-4 fw-bold mt-1" id="kpiTotalStock">0 Units</div>
            </div>
            <div style="font-size:24px; opacity:.8;"><i class="fas fa-cubes"></i></div>
        </div>

        <div class="kpi-card" style="background: linear-gradient(135deg, #d97706 0%, #b45309 100%);">
            <div>
                <div class="text-uppercase fw-bold text-muted" style="font-size: 0.75rem; letter-spacing: 0.5px;">Net Adjustments</div>
                <div class="fs-4 fw-bold mt-1" id="kpiNetAdjustments">0 Units</div>
            </div>
            <div style="font-size:24px; opacity:.8;"><i class="fas fa-sliders-h"></i></div>
        </div>

        <div class="kpi-card" style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%);">
            <div>
                <div style="font-size:.7rem; font-weight:700; text-transform:uppercase; opacity:.85;">Total Sold Amount</div>
                <div class="fs-4 fw-bold mt-1" id="kpiSoldAmount">Rs 0.00</div>
            </div>
            <div style="font-size:24px; opacity:.8;"><i class="fas fa-shopping-cart"></i></div>
        </div>
    </div>

    {{-- Filter Panel --}}
    <div class="rpt-filter-card">
        <form id="stockFilterForm" class="row g-2 align-items-end">
            <input type="hidden" name="report_mode" id="report_mode" value="summary">

            {{-- Category --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Category</label>
                <select name="category_id" id="category_id" class="rpt-finput">
                    <option value="all">-- All Categories --</option>
                    @foreach($categories as $cat)
                        <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                    @endforeach
                </select>
            </div>

            {{-- Warehouse --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Warehouse</label>
                <select name="warehouse_id" id="warehouse_id" class="rpt-finput">
                    @if(isset($warehouses) && count($warehouses) > 0)
                        <option value="all">-- All Warehouses --</option>
                        @foreach($warehouses as $wh)
                            <option value="{{ $wh->id }}">{{ $wh->name ?? $wh->warehouse_name }}</option>
                        @endforeach
                    @else
                        <option value="all">-- Main Stock --</option>
                    @endif
                </select>
            </div>

            {{-- Unit Mode Filter --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Unit / Size Type</label>
                <select name="unit_type" id="unit_type" class="rpt-finput">
                    <option value="all">All Units (Pcs / Kg / M²)</option>
                    <option value="cartons_pcs">Pieces &amp; Cartons</option>
                    <option value="weight_kg">Weight Units (Kg / Gm)</option>
                    <option value="area_m2">Area Units (M² / Feet)</option>
                </select>
            </div>

            {{-- Product --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Search Product</label>
                <select name="product_id" id="product_id" class="form-control select2">
                    <option value="all">-- All Products --</option>
                </select>
            </div>

            {{-- Product Variant --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Product Variant</label>
                <select name="variant_key" id="variant_key" class="form-control select2" disabled>
                    <option value="all">-- All Variants --</option>
                </select>
            </div>

            {{-- Stock Status --}}
            <div class="col-md-2">
                <label class="rpt-flabel">Stock Status</label>
                <select name="stock_status" id="stock_status" class="rpt-finput">
                    <option value="all">-- All Stock --</option>
                    <option value="in_stock">Available</option>
                    <option value="out_of_stock">Out of Stock</option>
                </select>
            </div>

            {{-- Buttons --}}
            <div class="col-md-4 text-end d-flex gap-2 flex-wrap">
                <button type="button" id="btnSearch" class="btn btn-primary btn-sm flex-fill fw-bold" style="height:38px; border-radius:8px;">
                    <i class="fas fa-search me-1"></i> Apply Filter
                </button>
                <button type="button" id="btnExportCsv" class="btn btn-outline-secondary btn-sm fw-bold" style="height:38px; border-radius:8px;">
                    <i class="fas fa-file-excel me-1"></i> Export
                </button>
                <button type="button" id="btnPrintReport" class="btn btn-outline-dark btn-sm fw-bold" style="height:38px; border-radius:8px;" title="Print currently filtered stock report">
                    <i class="fas fa-print me-1"></i> Print
                </button>
            </div>
        </form>
    </div>

    {{-- Data Table Card --}}
    <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
        <div class="card-body p-0">
            
            <div id="loader" style="display:none; text-align:center; padding:30px;">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2 text-muted small">Generating detailed stock report...</p>
            </div>

            <div class="table-responsive">
                <table id="stockTable" class="table table-hover align-middle mb-0 nowrap" style="width:100%;">
                    <thead id="tableHeader">
                        {{-- Rendered dynamically based on Summary vs Ledger mode --}}
                    </thead>
                    <tbody id="reportBody">
                        {{-- Filled by AJAX --}}
                    </tbody>
                    <tfoot id="tableFooter">
                        {{-- Grand Totals --}}
                    </tfoot>
                </table>
            </div>

        </div>
    </div>

</div>
</div>

{{-- Hidden printable copy of the currently filtered report (rendered on Print) --}}
<div id="itemStockPrintContainer" class="item-stock-print-only"></div>

{{-- ══════════════════════════════════════════════════════════════
     PRODUCT MOVEMENT & STOCK AUDIT HISTORY MODAL
══════════════════════════════════════════════════════════════ --}}
<div class="modal fade" id="productHistoryModal" tabindex="-1" aria-labelledby="productHistoryModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:14px; overflow:hidden;">
            
            {{-- Modal Header --}}
            <div class="modal-header border-bottom bg-white px-4 py-3">
                <div class="d-flex align-items-center justify-content-between w-100 me-3 flex-wrap gap-2">
                    <div>
                        <h5 class="modal-title fw-bold text-dark mb-0" id="productHistoryModalLabel">
                            <i class="fas fa-boxes-stacked text-primary me-2"></i>Product Stock Details &amp; History
                        </h5>
                        <small class="text-muted" id="historyModalSub">Complete audit breakdown of serial numbers, batches, warehouse distribution &amp; movements timeline</small>
                    </div>
                    <div id="modalSummaryBadges" class="d-flex align-items-center gap-2 flex-wrap">
                        {{-- Populated dynamically --}}
                    </div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            {{-- Navigation Tabs --}}
            <div class="bg-light border-bottom px-4 pt-2">
                <ul class="nav nav-tabs border-bottom-0" id="historyModalTabs" role="tablist" style="gap:6px;">
                    <li class="nav-item">
                        <a class="nav-link active fw-bold py-2 px-3" id="tab-serials-link" data-target="#tab-serials" href="#tab-serials" role="tab" style="border-radius:8px 8px 0 0; font-size:.82rem;">
                            <i class="fas fa-barcode text-primary me-1"></i> Serial Numbers <span class="badge bg-primary text-white ms-1" id="badgeSerialsCount">0</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-bold py-2 px-3" id="tab-batches-link" data-target="#tab-batches" href="#tab-batches" role="tab" style="border-radius:8px 8px 0 0; font-size:.82rem;">
                            <i class="fas fa-layer-group text-warning me-1"></i> Batches <span class="badge bg-warning text-dark ms-1" id="badgeBatchesCount">0</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-bold py-2 px-3" id="tab-warehouse-link" data-target="#tab-warehouse" href="#tab-warehouse" role="tab" style="border-radius:8px 8px 0 0; font-size:.82rem;">
                            <i class="fas fa-warehouse text-info me-1"></i> Warehouse Stock <span class="badge bg-info text-white ms-1" id="badgeWarehouseCount">0</span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link fw-bold py-2 px-3" id="tab-movements-link" data-target="#tab-movements" href="#tab-movements" role="tab" style="border-radius:8px 8px 0 0; font-size:.82rem;">
                            <i class="fas fa-history text-secondary me-1"></i> Movement Timeline <span class="badge bg-secondary text-white ms-1" id="badgeMovementsCount">0</span>
                        </a>
                    </li>
                </ul>
            </div>

            {{-- Modal Body with Tab Contents --}}
            <div class="modal-body p-0" style="max-height:500px; overflow-y:auto; background:#f8fafc;">
                <div class="tab-content" id="historyModalTabContent">
                    
                    {{-- TAB 1: SERIAL NUMBERS --}}
                    <div class="tab-pane fade show active" id="tab-serials" role="tabpanel">
                        <div class="p-3 bg-white border-bottom d-flex align-items-center justify-content-between gap-2">
                            <div class="input-group input-group-sm w-50">
                                <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                                <input type="text" id="searchSerialsInput" class="form-control border-start-0" placeholder="Filter Serial Number, Batch or Warehouse...">
                            </div>
                            <span class="text-muted small" id="serialsCountHelper"></span>
                        </div>
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 text-nowrap" style="font-size:.82rem;">
                                <thead class="bg-white sticky-top shadow-sm">
                                    <tr>
                                        <th class="ps-4" style="width:40px;">#</th>
                                        <th>Serial Number</th>
                                        <th>Batch No</th>
                                        <th>Expiry Date</th>
                                        <th>Warehouse</th>
                                        <th>Cost Price</th>
                                        <th class="text-center">Status</th>
                                        <th>Date Registered</th>
                                        <th>Remarks</th>
                                        <th>Invoice</th>
                                    </tr>
                                </thead>
                                <tbody id="serialsTableBody">
                                    {{-- Populated via AJAX --}}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- TAB 2: BATCHES --}}
                    <div class="tab-pane fade" id="tab-batches" role="tabpanel" style="display:none;">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 text-nowrap" style="font-size:.82rem;">
                                <thead class="bg-white sticky-top shadow-sm">
                                    <tr>
                                        <th class="ps-4" style="width:40px;">#</th>
                                        <th>Batch No</th>
                                        <th>Warehouse</th>
                                        <th>MFG Date</th>
                                        <th>Expiry Date</th>
                                        <th class="text-center">Current Qty</th>
                                        <th class="text-end">Cost Price (Rs)</th>
                                        <th class="text-center">Status</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody id="batchesTableBody">
                                    {{-- Populated via AJAX --}}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- TAB 3: WAREHOUSE STOCK --}}
                    <div class="tab-pane fade" id="tab-warehouse" role="tabpanel" style="display:none;">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 text-nowrap" style="font-size:.82rem;">
                                <thead class="bg-white sticky-top shadow-sm">
                                    <tr>
                                        <th class="ps-4" style="width:40px;">#</th>
                                        <th>Warehouse Name</th>
                                        <th class="text-center">Cartons / Boxes Qty</th>
                                        <th class="text-center fw-bold text-primary">Total Stock / Pieces</th>
                                        <th>Remarks</th>
                                    </tr>
                                </thead>
                                <tbody id="warehouseTableBody">
                                    {{-- Populated via AJAX --}}
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- TAB 4: MOVEMENT TIMELINE --}}
                    <div class="tab-pane fade" id="tab-movements" role="tabpanel" style="display:none;">
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0 text-nowrap" style="font-size:.82rem;">
                                <thead class="bg-white sticky-top shadow-sm">
                                    <tr>
                                        <th class="ps-4">Date &amp; Time</th>
                                        <th>Movement Type</th>
                                        <th>Reference</th>
                                        <th class="text-center">Quantity (Units)</th>
                                        <th>Note / Reason</th>
                                    </tr>
                                </thead>
                                <tbody id="historyModalBody">
                                    {{-- Populated via AJAX --}}
                                </tbody>
                            </table>
                        </div>
                    </div>

                </div>
            </div>

            {{-- Modal Footer --}}
            <div class="modal-footer bg-white py-2 px-4 border-top d-flex align-items-center justify-content-between">
                <div class="text-muted small" id="modalFooterInfo">
                    <i class="fas fa-info-circle me-1 text-primary"></i> Click any tab to switch between Serials, Batches, Warehouse Stock and Timeline.
                </div>
                <button type="button" class="btn btn-secondary btn-sm px-4 fw-bold" data-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

{{-- =======================================================================
     REMAINING SERIAL NUMBERS MODAL
======================================================================== --}}
<div class="modal fade" id="productRemainingSerialsModal" tabindex="-1" aria-labelledby="productRemainingSerialsModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius:14px; overflow:hidden;">

            <div class="modal-header border-bottom bg-white px-4 py-3">
                <div class="d-flex flex-column gap-1 w-100 me-3">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h5 class="modal-title fw-bold text-dark mb-0" id="productRemainingSerialsModalLabel">
                            <i class="fas fa-barcode text-success me-2"></i>Remaining Serial Numbers
                        </h5>
                        <small class="text-muted">Only available / remaining serial numbers currently in stock</small>
                    </div>
                    <div id="remainingSerialsBadges" class="d-flex align-items-center gap-2 flex-wrap"></div>
                </div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>

            <div class="modal-body p-0" style="max-height:500px; overflow-y:auto; background:#f8fafc;">
                <div class="p-3 bg-white border-bottom d-flex align-items-center justify-content-between gap-2 flex-wrap">
                    <div class="input-group input-group-sm" style="max-width: 360px;">
                        <span class="input-group-text bg-light border-end-0"><i class="fas fa-search text-muted"></i></span>
                        <input type="text" id="searchRemainingSerialsInput" class="form-control border-start-0" placeholder="Search serial number, vendor, warehouse or batch...">
                    </div>
                    <span class="text-muted small" id="remainingSerialsCountHelper"></span>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" style="font-size:.82rem;">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4" style="width:50px;">#</th>
                                <th>Serial Number</th>
                                <th>Product / Variant</th>
                                <th>Vendor</th>
                                <th>Warehouse</th>
                                <th>Batch No</th>
                                <th>Expiry</th>
                                <th>Cost Price</th>
                                <th class="text-center">Status</th>
                                <th>Added Date</th>
                                <th>Remarks</th>
                                <th>Invoice</th>
                            </tr>
                        </thead>
                        <tbody id="remainingSerialsTableBody">
                            <tr><td colspan="12" class="text-center py-4 text-muted">Loading...</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="modal-footer bg-white py-2 px-4 border-top d-flex align-items-center justify-content-between">
                <div class="text-muted small">
                    <i class="fas fa-info-circle me-1 text-success"></i> Showing only serial numbers with <strong>Available</strong> status.
                </div>
                <button type="button" class="btn btn-secondary btn-sm px-4 fw-bold" data-dismiss="modal">Close</button>
            </div>

        </div>
    </div>
</div>

@endsection

@section('js')
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />

<script>
$(document).ready(function() {

    let currentReportData = [];
    let allReportData = [];

    // Custom Tab Switcher inside Modal
    $(document).on('click', '#historyModalTabs a', function (e) {
        e.preventDefault();
        $('#historyModalTabs a').removeClass('active');
        $(this).addClass('active');

        let targetId = $(this).attr('href') || $(this).data('target');
        $('#historyModalTabContent .tab-pane').removeClass('show active').hide();
        $(targetId).addClass('show active').show();
    });

    // Real-time Serial Search Filter
    $(document).on('keyup', '#searchSerialsInput', function () {
        let query = $(this).val().toLowerCase().trim();
        let rows = $('#serialsTableBody tr');
        let matched = 0;
        rows.each(function () {
            let text = $(this).text().toLowerCase();
            if (text.indexOf(query) > -1) {
                $(this).show();
                matched++;
            } else {
                $(this).hide();
            }
        });
        if (query.length > 0) {
            $('#serialsCountHelper').text(`Showing ${matched} of ${rows.length} serials`);
        } else {
            $('#serialsCountHelper').text('');
        }
    });

    // Real-time Remaining Serials Search Filter
    $(document).on('keyup', '#searchRemainingSerialsInput', function () {
        let query = $(this).val().toLowerCase().trim();
        let rows = $('#remainingSerialsTableBody tr[data-serial-row="1"]');
        let matched = 0;
        rows.each(function () {
            let text = $(this).text().toLowerCase();
            if (text.indexOf(query) > -1) {
                $(this).show();
                matched++;
            } else {
                $(this).hide();
            }
        });
        if (query.length > 0) {
            $('#remainingSerialsCountHelper').text(`Showing ${matched} of ${rows.length} remaining serials`);
        } else {
            $('#remainingSerialsCountHelper').text('');
        }
    });

    // View Remaining Serial Numbers Modal
    $(document).on('click', '.view-serials-btn', function () {
        let productId = $(this).data('id');
        let productName = $(this).data('name');

        $('#productRemainingSerialsModalLabel').html('<i class="fas fa-barcode text-success me-2"></i>Remaining Serials: ' + $('<div>').text(productName).html());
        $('#searchRemainingSerialsInput').val('');
        $('#remainingSerialsCountHelper').text('');
        $('#remainingSerialsBadges').html('');
        $('#remainingSerialsTableBody').html('<tr><td colspan="12" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading remaining serial numbers...</td></tr>');

        $('#productRemainingSerialsModal').modal('show');

        $.ajax({
            url: "/report/item-stock-history/" + productId,
            type: "GET",
            success: function (res) {
                if (!res.success) {
                    $('#remainingSerialsTableBody').html('<tr><td colspan="12" class="text-center py-4 text-danger">Could not fetch serial numbers.</td></tr>');
                    return;
                }

                let allSerials = res.serials || [];
                let remainingSerials = allSerials.filter(function (s) {
                    return s.status === 'available';
                });

                let availableSerialsCount = remainingSerials.length;
                let nonSerialStock = res.non_serial_stock !== undefined ? res.non_serial_stock : Math.max(0, (res.total_stock || 0) - availableSerialsCount);

                $('#remainingSerialsBadges').html(`
                    <span class="badge bg-light text-dark border px-2 py-1"><i class="fas fa-barcode text-primary me-1"></i>Code: ${res.item_code || '-'}</span>
                    <span class="badge bg-primary text-white px-2 py-1"><i class="fas fa-cubes me-1"></i>Total Remaining Stock: ${(res.total_stock || 0).toLocaleString()} ${res.unit_name || ''}</span>
                    <span class="badge bg-success text-white px-2 py-1"><i class="fas fa-check-circle me-1"></i>Remaining Serials: ${availableSerialsCount.toLocaleString()}</span>
                    <span class="badge bg-warning text-dark border px-2 py-1"><i class="fas fa-box-open me-1"></i>Without Serial: ${nonSerialStock.toLocaleString()}</span>
                `);

                let tbody = $('#remainingSerialsTableBody');
                tbody.empty();

                if (remainingSerials.length > 0) {
                    $.each(remainingSerials, function (i, s) {
                        let variantLabel = (s.variant_key && s.variant_key !== '-') ? ` <span class="badge bg-light text-secondary border ms-1">${$('<div>').text(s.variant_key).html()}</span>` : '';
                        let safeSn = $('<div>').text(s.serial_number).html();
                        let safeProd = $('<div>').text(productName).html();
                        let safeVendor = $('<div>').text(s.vendor_name || '-').html();
                        let safeWh = $('<div>').text(s.warehouse_name || 'Main Stock').html();
                        let safeBatch = $('<div>').text(s.batch_no || '-').html();

                        let costVal = parseFloat(s.cost_price) || 0;
                        let rebVal = parseFloat(s.rebate_amount) || 0;
                        let costHtml = rebVal > 0
                            ? `<small class="text-muted text-decoration-line-through d-block" style="font-size:.7rem;">Rs ${(costVal + rebVal).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}</small>
                               <span class="text-success fw-bold">Rs ${costVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}</span>
                               <small class="text-success d-block" style="font-size:.68rem;">(-Rs ${rebVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})} Reb)</small>`
                            : `Rs ${costVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}`;

                        let safeRemarks = $('<div>').text(s.remarks || '-').html();
                        let saleInvHtml = (s.sale_invoice_no && s.sale_invoice_no !== '-')
                            ? (s.sale_id
                                ? `<a href="/sales/${s.sale_id}/invoice" target="_blank" class="badge bg-danger text-white text-decoration-none">${$('<div>').text(s.sale_invoice_no).html()}</a>`
                                : `<span class="badge bg-danger text-white">${$('<div>').text(s.sale_invoice_no).html()}</span>`)
                            : '<span class="text-muted">-</span>';

                        tbody.append(`
                            <tr data-serial-row="1">
                                <td class="ps-4 text-muted" style="font-size:.75rem;">${i + 1}</td>
                                <td><code class="fw-bold text-success px-2 py-1 bg-light border rounded" style="font-size:.84rem;">${safeSn}</code></td>
                                <td class="fw-semibold text-dark">${safeProd}${variantLabel}</td>
                                <td class="fw-semibold text-primary">${safeVendor}</td>
                                <td class="fw-semibold text-secondary">${safeWh}</td>
                                <td><span class="badge bg-light text-dark border">${safeBatch}</span></td>
                                <td><span class="badge bg-warning text-dark border">${s.expiry_date || '-'}</span></td>
                                <td class="fw-bold text-dark">${costHtml}</td>
                                <td class="text-center"><span class="badge bg-success px-2 py-1"><i class="fas fa-check-circle me-1"></i> Remaining</span></td>
                                <td class="text-muted" style="font-size:.78rem;">${s.created_at || '-'}</td>
                                <td class="text-muted small">${safeRemarks}</td>
                                <td>${saleInvHtml}</td>
                            </tr>
                        `);
                    });
                } else {
                    tbody.html('<tr><td colspan="12" class="text-center py-4 text-muted"><i class="fas fa-info-circle me-1"></i> No remaining serial numbers in stock for this product.</td></tr>');
                }
            },
            error: function () {
                $('#remainingSerialsTableBody').html('<tr><td colspan="12" class="text-center py-4 text-danger">Error fetching serial numbers.</td></tr>');
            }
        });
    });

    // Select2 Product Search
    $('#product_id').select2({
        placeholder: "-- All Products --",
        allowClear: true,
        width: '100%',
        ajax: {
            url: "{{ route('products.search') }}",
            dataType: 'json',
            delay: 250,
            data: function (params) {
                return { q: params.term };
            },
            processResults: function (data) {
                return {
                    results: $.map(data, function (item) {
                        return {
                            id: item.id,
                            text: item.item_code + ' - ' + item.item_name
                        }
                    })
                };
            },
            cache: true
        }
    });

    // Select2 Variant Filter
    $('#variant_key').select2({
        placeholder: "-- All Variants --",
        allowClear: true,
        width: '100%'
    });

    $('#product_id').on('select2:unselect', function () {
        $(this).val('all').trigger('change');
    });

    $('#variant_key').on('select2:unselect', function () {
        $(this).val('all').trigger('change');
    });

    // When Product changes, fetch variants dynamically
    $('#product_id').on('change', function () {
        let productId = $(this).val();
        let variantSelect = $('#variant_key');

        variantSelect.empty();
        variantSelect.append('<option value="all">-- All Variants --</option>');

        if (productId && productId !== 'all') {
            variantSelect.prop('disabled', true);
            $.ajax({
                url: "/report/product-variants/" + productId,
                type: "GET",
                success: function (res) {
                    if (res.success && res.has_variants && res.variants && res.variants.length > 0) {
                        $.each(res.variants, function (i, v) {
                            variantSelect.append(new Option(v.text, v.key, false, false));
                        });
                        variantSelect.prop('disabled', false);
                    } else {
                        variantSelect.empty();
                        variantSelect.append('<option value="all">-- No Variants (Standard Item) --</option>');
                        variantSelect.prop('disabled', true);
                    }
                    variantSelect.val('all').trigger('change.select2');
                },
                error: function () {
                    variantSelect.prop('disabled', true);
                }
            });
        } else {
            variantSelect.prop('disabled', true);
            variantSelect.val('all').trigger('change.select2');
        }
    });

    // Report Mode Pill Toggle
    $('.mode-pill').on('click', function () {
        $('.mode-pill').removeClass('active');
        $(this).addClass('active');
        $('#report_mode').val($(this).data('mode'));
        fetchStockReport();
    });

    // Search Click
    $('#btnSearch').on('click', function () {
        fetchStockReport();
    });

    // Stock Status filter applies instantly (no server round-trip needed)
    $('#stock_status').on('change', function () {
        applyStockStatusFilter();
    });

    // Initial Load
    fetchStockReport();

    function fetchStockReport() {
        $('#loader').show();
        $('#reportBody').empty();

        let mode = $('#report_mode').val();
        renderTableHeader(mode);

        $.ajax({
            url: "{{ route('report.item_stock.fetch') }}",
            type: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                category_id: $('#category_id').val(),
                product_id:  $('#product_id').val(),
                variant_key: $('#variant_key').val(),
                warehouse_id: $('#warehouse_id').val(),
                unit_type:   $('#unit_type').val(),
                report_mode: mode
            },
            success: function (res) {
                $('#loader').hide();
                allReportData = res.data || [];
                currentReportData = allReportData;

                // Update KPIs
                $('#kpiGrandStockValue').text('Rs ' + (res.grand_total || 0).toLocaleString(undefined, {minimumFractionDigits: 2}));
                let totalReb = parseFloat(res.total_rebate) || 0;
                if (totalReb > 0) {
                    $('#kpiGrandRebateNote').text('Rebate Less: -Rs ' + totalReb.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})).show();
                } else {
                    $('#kpiGrandRebateNote').hide().text('');
                }
                
                let totalStock = res.total_current_stock || 0;
                $('#kpiTotalStock').text(totalStock.toLocaleString() + ' Units');
                
                let netAdj = res.total_adjustments_qty || 0;
                let netAdjStr = (netAdj >= 0 ? '+' : '') + netAdj.toLocaleString() + ' Units';
                $('#kpiNetAdjustments').text(netAdjStr);
                
                $('#kpiSoldAmount').text('Rs ' + (res.total_sold_amount || 0).toLocaleString(undefined, {minimumFractionDigits: 2}));

                applyStockStatusFilter();
            },
            error: function () {
                $('#loader').hide();
                alert('Error loading stock report data.');
            }
        });
    }

    // Filter already-loaded rows by Stock Status (applies to table, print and export)
    function applyStockStatusFilter() {
        let status = ($('#stock_status').val() || 'all').toString();
        let data = allReportData || [];

        if (status === 'in_stock') {
            // Low stock is treated as Available (only true zero stock is Out of Stock)
            data = data.filter(function (r) {
                return r.status !== 'out_of_stock';
            });
        } else if (status === 'out_of_stock') {
            data = data.filter(function (r) { return r.status === 'out_of_stock'; });
        }

        currentReportData = data;
        renderTableBody(currentReportData, $('#report_mode').val() || 'summary');
    }

    function renderTableHeader(mode) {
        let thead = $('#tableHeader');
        thead.empty();

        if (mode === 'summary') {
            // Valuation & Stock Summary Columns
            thead.append(`
                <tr>
                    <th style="width:40px;">#</th>
                    <th style="width:100px;">Item Code</th>
                    <th>Item / Variant Name</th>
                    <th>Category</th>
                    <th style="width:100px;">Unit Type</th>
                    <th class="text-center" style="width:120px;">Stock Balance</th>
                    <th class="text-center" style="width:110px;">Cartons / Loose</th>
                    <th class="text-end" style="width:110px;">Avg Cost (Rs)</th>
                    <th class="text-end" style="width:120px;">Rebate (Less)</th>
                    <th class="text-end" style="width:140px;">Stock Value (Rs)</th>
                    <th class="text-center" style="width:100px;">Status</th>
                    <th class="text-center" style="width:105px;">History</th>
                </tr>
            `);
        } else {
            // Detailed Movement Ledger Columns
            thead.append(`
                <tr>
                    <th style="width:30px;">#</th>
                    <th style="width:90px;">Item Code</th>
                    <th>Item / Variant Name</th>
                    <th class="text-end">Opening</th>
                    <th class="text-end">Purchased (+)</th>
                    <th class="text-end">Sold (-)</th>
                    <th class="text-end">Sale Return (+)</th>
                    <th class="text-end">Purch Return (-)</th>
                    <th class="text-center" style="background:#fffbeb !important; color:#b45309 !important;">Adjustments (+/-)</th>
                    <th class="text-end fw-bold" style="background:#eef2ff !important; color:#4f46e5 !important;">Closing Stock</th>
                    <th class="text-end">Rebate (Less)</th>
                    <th class="text-end">Stock Value (Rs)</th>
                    <th class="text-center" style="width:105px;">History</th>
                </tr>
            `);
        }
    }

    function renderTableBody(data, mode) {
        let tbody  = $('#reportBody');
        let tfooter= $('#tableFooter');
        tbody.empty();
        tfooter.empty();

        if (!data || data.length === 0) {
            tbody.append(`<tr><td colspan="13" class="text-center py-5 text-muted">No stock data found for the selected filters.</td></tr>`);
            return;
        }

        let totalValue = 0;
        let totalRebate = 0;

        $.each(data, function (i, row) {
            let stockVal = parseFloat(row.stock_value) || 0;
            let rebVal = parseFloat(row.rebate_amount) || 0;
            totalValue += stockVal;
            totalRebate += rebVal;

            let rebateHtml = rebVal > 0
                ? `<span class="badge rounded-pill border px-2 py-1" style="background-color:#ecfdf5; color:#047857; border-color:#a7f3d0 !important; font-size:11px; font-weight:700;"><i class="fas fa-tags me-1" style="font-size:10px;"></i>-Rs ${rebVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>`
                : `<span class="text-muted">—</span>`;

            let stockValueHtml = rebVal > 0
                ? `<small class="text-muted text-decoration-line-through d-block" style="font-size:.7rem;">Rs ${(stockVal + rebVal).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</small>
                   <span class="text-success fw-bold">Rs ${stockVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>
                   <small class="text-success d-block" style="font-size:.68rem;">(-${rebVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})} Reb)</small>`
                : `Rs ${stockVal.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

            let historyBtn = `
                <div class="d-inline-flex align-items-center gap-1">
                    <button type="button" class="btn btn-outline-success btn-sm view-serials-btn" data-id="${row.id}" data-name="${row.item_name}" style="padding:2px 7px; font-size:.75rem;" title="View Remaining Serial Numbers">
                        <i class="fas fa-barcode"></i>
                    </button>
                    <button type="button" class="btn btn-outline-primary btn-sm view-history-btn" data-id="${row.id}" data-name="${row.item_name}" style="padding:2px 7px; font-size:.75rem;" title="View Serial, Batch & Movement History">
                        <i class="fas fa-history"></i>
                    </button>
                </div>
            `;

            if (mode === 'summary') {
                let statusBadge = '<span class="status-healthy"><i class="fas fa-check-circle me-1"></i> Available</span>';
                if (row.status === 'out_of_stock') {
                    statusBadge = '<span class="status-out"><i class="fas fa-times-circle me-1"></i> Out of Stock</span>';
                }

                let rowHtml = `
                <tr>
                    <td class="text-muted" style="font-size:.72rem;">${i + 1}</td>
                    <td><code style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:4px; padding:1px 5px; font-size:.72rem;">${row.item_code || ''}</code></td>
                    <td class="fw-semibold">${row.item_name}</td>
                    <td>${row.category_name}</td>
                    <td><span class="badge bg-light text-dark border">${row.unit_name}</span></td>
                    <td class="text-center fw-bold text-primary">${row.formatted_stock}</td>
                    <td class="text-center fw-semibold text-secondary">${row.carton_display || '—'}</td>
                    <td class="text-end">Rs ${parseFloat(row.average_price).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
                    <td class="text-end">${rebateHtml}</td>
                    <td class="text-end fw-bold text-dark">${stockValueHtml}</td>
                    <td class="text-center">${statusBadge}</td>
                    <td class="text-center">${historyBtn}</td>
                </tr>`;
                tbody.append(rowHtml);

            } else {
                // Detailed Movement Ledger Row
                let adjVal = parseFloat(row.adjustments) || 0;
                let adjBadge = '<span class="text-muted">—</span>';
                if (adjVal > 0) {
                    adjBadge = `<span class="badge-adj-plus">+${adjVal} ${row.unit_name}</span>`;
                } else if (adjVal < 0) {
                    adjBadge = `<span class="badge-adj-minus">${adjVal} ${row.unit_name}</span>`;
                }

                let rowHtml = `
                <tr>
                    <td class="text-muted" style="font-size:.72rem;">${i + 1}</td>
                    <td><code style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:4px; padding:1px 5px; font-size:.72rem;">${row.item_code || ''}</code></td>
                    <td class="fw-semibold">${row.item_name}</td>
                    <td class="text-end text-muted">${parseFloat(row.initial_stock).toLocaleString()}</td>
                    <td class="text-end text-success">+${parseFloat(row.purchased).toLocaleString()}</td>
                    <td class="text-end text-danger">-${parseFloat(row.sold).toLocaleString()}</td>
                    <td class="text-end text-success">+${parseFloat(row.returned_qty).toLocaleString()}</td>
                    <td class="text-end text-danger">-${parseFloat(row.purch_returned_qty).toLocaleString()}</td>
                    <td class="text-center" style="background:#fffbeb !important;">${adjBadge}</td>
                    <td class="text-end fw-bold text-primary" style="background:#eef2ff !important;">${row.formatted_stock}</td>
                    <td class="text-end">${rebateHtml}</td>
                    <td class="text-end fw-bold">${stockValueHtml}</td>
                    <td class="text-center">${historyBtn}</td>
                </tr>`;
                tbody.append(rowHtml);
            }
        });

        // Table Footer Summary
        let footerRebateHtml = totalRebate > 0
            ? `<span class="text-success">-Rs ${totalRebate.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>`
            : `<span class="text-muted">Rs 0.00</span>`;
        let footerTotalHtml = totalRebate > 0
            ? `<small class="text-muted text-decoration-line-through d-block" style="font-size:.72rem;">Rs ${(totalValue + totalRebate).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</small>
               <span class="text-primary fs-6">Rs ${totalValue.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>`
            : `<span class="text-primary fs-6">Rs ${totalValue.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2})}</span>`;

        if (mode === 'summary') {
            tfooter.append(`
                <tr class="bg-light fw-bold">
                    <td colspan="8" class="text-end">Grand Stock Valuation Total:</td>
                    <td class="text-end">${footerRebateHtml}</td>
                    <td class="text-end">${footerTotalHtml}</td>
                    <td colspan="2"></td>
                </tr>
            `);
        } else {
            tfooter.append(`
                <tr class="bg-light fw-bold">
                    <td colspan="10" class="text-end">Grand Stock Valuation Total:</td>
                    <td class="text-end">${footerRebateHtml}</td>
                    <td class="text-end">${footerTotalHtml}</td>
                    <td></td>
                </tr>
            `);
        }
    }

    // View Product History & Audit Breakdown Modal
    $(document).on('click', '.view-history-btn', function () {
        let productId = $(this).data('id');
        let productName = $(this).data('name');

        $('#productHistoryModalLabel').html('<i class="fas fa-boxes-stacked text-primary me-2"></i>' + productName);
        $('#searchSerialsInput').val('');
        $('#serialsCountHelper').text('');

        // Reset tab view
        $('#historyModalTabs a').removeClass('active');
        $('#tab-serials-link').addClass('active');
        $('#historyModalTabContent .tab-pane').removeClass('show active').hide();
        $('#tab-serials').addClass('show active').show();

        // Loading spinners
        $('#serialsTableBody').html('<tr><td colspan="10" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading serial numbers...</td></tr>');
        $('#batchesTableBody').html('<tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading batch details...</td></tr>');
        $('#warehouseTableBody').html('<tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading warehouse stock...</td></tr>');
        $('#historyModalBody').html('<tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-spinner fa-spin me-2"></i>Loading movement timeline...</td></tr>');

        $('#productHistoryModal').modal('show');

        $.ajax({
            url: "/report/item-stock-history/" + productId,
            type: "GET",
            success: function (res) {
                if (!res.success) {
                    alert('Could not fetch product history.');
                    return;
                }

                let serialsCount   = res.serials ? res.serials.length : 0;
                let batchesCount   = res.batches ? res.batches.length : 0;
                let warehouseCount = res.warehouse_stocks ? res.warehouse_stocks.length : 0;
                let movementsCount = res.history ? res.history.length : 0;

                // Badges counts
                $('#badgeSerialsCount').text(serialsCount);
                $('#badgeBatchesCount').text(batchesCount);
                $('#badgeWarehouseCount').text(warehouseCount);
                $('#badgeMovementsCount').text(movementsCount);

                let expiryList = [];
                if (res.batches && res.batches.length > 0) {
                    $.each(res.batches, function(i, b) {
                        if (b.expiry_date && b.expiry_date !== '-') {
                            expiryList.push(b.expiry_date);
                        }
                    });
                }
                let expiryBadgeHtml = '';
                if (expiryList.length > 0) {
                    expiryBadgeHtml = `<span class="badge bg-warning text-dark border px-2 py-1"><i class="fas fa-calendar-alt me-1"></i>Expiry: ${expiryList[0]}</span>`;
                }

                let availableSerialsCount = res.available_serials_count !== undefined ? res.available_serials_count : 0;
                let nonSerialStock = res.non_serial_stock !== undefined ? res.non_serial_stock : Math.max(0, (res.total_stock || 0) - availableSerialsCount);

                $('#modalSummaryBadges').html(`
                    <span class="badge bg-light text-dark border px-2 py-1"><i class="fas fa-barcode text-primary me-1"></i>Code: ${res.item_code || '-'}</span>
                    <span class="badge bg-light text-dark border px-2 py-1"><i class="fas fa-layer-group text-success me-1"></i>Category: ${res.category_name || '-'}</span>
                    ${expiryBadgeHtml}
                    <span class="badge bg-primary text-white px-2 py-1"><i class="fas fa-cubes me-1"></i>Total Stock: ${(res.total_stock || 0).toLocaleString()} ${res.unit_name || ''}</span>
                    <span class="badge bg-success text-white px-2 py-1"><i class="fas fa-check-circle me-1"></i>With Serial: ${availableSerialsCount.toLocaleString()}</span>
                    <span class="badge bg-warning text-dark border px-2 py-1"><i class="fas fa-box-open me-1"></i>Without Serial: ${nonSerialStock.toLocaleString()}</span>
                `);

                // 1. Serials
                let sTbody = $('#serialsTableBody');
                sTbody.empty();
                if (serialsCount > 0) {
                    $.each(res.serials, function (i, s) {
                        let stBadge = '<span class="badge bg-success px-2 py-1"><i class="fas fa-check-circle me-1"></i> Available</span>';
                        if (s.status === 'sold') {
                            stBadge = '<span class="badge bg-danger px-2 py-1"><i class="fas fa-shopping-cart me-1"></i> Sold</span>';
                        } else if (s.status === 'returned') {
                            stBadge = '<span class="badge bg-warning text-dark px-2 py-1"><i class="fas fa-undo me-1"></i> Returned</span>';
                        } else if (s.status !== 'available') {
                            stBadge = `<span class="badge bg-secondary px-2 py-1">${s.status.toUpperCase()}</span>`;
                        }

                        let sCostVal = parseFloat(s.cost_price) || 0;
                        let sRebVal = parseFloat(s.rebate_amount) || 0;
                        let sCostHtml = sRebVal > 0
                            ? `<small class="text-muted text-decoration-line-through d-block" style="font-size:.7rem;">Rs ${(sCostVal + sRebVal).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}</small>
                               <span class="text-success fw-bold">Rs ${sCostVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}</span>
                               <small class="text-success d-block" style="font-size:.68rem;">(-Rs ${sRebVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})} Reb)</small>`
                            : `Rs ${sCostVal.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}`;

                        let saleInvHtml = (s.sale_invoice_no && s.sale_invoice_no !== '-')
                            ? (s.sale_id
                                ? `<a href="/sales/${s.sale_id}/invoice" target="_blank" class="badge bg-danger text-white text-decoration-none">${$('<div>').text(s.sale_invoice_no).html()}</a>`
                                : `<span class="badge bg-danger text-white">${$('<div>').text(s.sale_invoice_no).html()}</span>`)
                            : '<span class="text-muted">-</span>';

                        sTbody.append(`
                            <tr>
                                <td class="ps-4 text-muted" style="font-size:.75rem;">${i + 1}</td>
                                <td><code class="fw-bold text-primary px-2 py-1 bg-light border rounded" style="font-size:.84rem;">${s.serial_number}</code></td>
                                <td><span class="badge bg-light text-dark border">${s.batch_no}</span></td>
                                <td><span class="badge bg-warning text-dark border">${s.expiry_date || '-'}</span></td>
                                <td class="fw-semibold text-secondary">${s.warehouse_name}</td>
                                <td class="fw-bold text-dark">${sCostHtml}</td>
                                <td class="text-center">${stBadge}</td>
                                <td class="text-muted" style="font-size:.78rem;">${s.created_at}</td>
                                <td class="text-muted small">${s.remarks}</td>
                                <td>${saleInvHtml}</td>
                            </tr>
                        `);
                    });
                } else {
                    sTbody.html('<tr><td colspan="10" class="text-center py-4 text-muted"><i class="fas fa-info-circle me-1"></i> No serial numbers registered for this item.</td></tr>');
                }

                // 2. Batches
                let bTbody = $('#batchesTableBody');
                bTbody.empty();
                if (batchesCount > 0) {
                    $.each(res.batches, function (i, b) {
                        let bBadge = '<span class="badge bg-success px-2 py-1"><i class="fas fa-check-circle me-1"></i> Active</span>';
                        if (b.status === 'expired') {
                            bBadge = '<span class="badge bg-danger px-2 py-1"><i class="fas fa-times-circle me-1"></i> Expired</span>';
                        } else if (b.status === 'near_expiry') {
                            bBadge = '<span class="badge bg-warning text-dark px-2 py-1"><i class="fas fa-exclamation-triangle me-1"></i> Near Expiry</span>';
                        }

                        bTbody.append(`
                            <tr>
                                <td class="ps-4 text-muted" style="font-size:.75rem;">${i + 1}</td>
                                <td><code class="fw-bold text-dark px-2 py-1 bg-light border rounded" style="font-size:.84rem;">${b.batch_no}</code></td>
                                <td class="fw-semibold text-secondary">${b.warehouse_name}</td>
                                <td class="text-muted" style="font-size:.78rem;">${b.mfg_date}</td>
                                <td class="fw-semibold text-dark" style="font-size:.78rem;">${b.expiry_date}</td>
                                <td class="text-center fw-bold text-primary fs-6">${b.qty}</td>
                                <td class="text-end fw-bold text-dark">Rs ${b.cost_price.toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2})}</td>
                                <td class="text-center">${bBadge}</td>
                                <td class="text-muted small">${b.remarks}</td>
                            </tr>
                        `);
                    });
                } else {
                    bTbody.html('<tr><td colspan="9" class="text-center py-4 text-muted"><i class="fas fa-info-circle me-1"></i> No batch records found for this item.</td></tr>');
                }

                // 3. Warehouse Stock
                let wTbody = $('#warehouseTableBody');
                wTbody.empty();
                if (warehouseCount > 0) {
                    $.each(res.warehouse_stocks, function (i, w) {
                        wTbody.append(`
                            <tr>
                                <td class="ps-4 text-muted" style="font-size:.75rem;">${i + 1}</td>
                                <td class="fw-bold text-dark"><i class="fas fa-warehouse text-primary me-2"></i>${w.warehouse_name}</td>
                                <td class="text-center fw-semibold text-secondary">${w.boxes_quantity}</td>
                                <td class="text-center fw-bold text-primary fs-6">${w.formatted_stock}</td>
                                <td class="text-muted small">${w.remarks}</td>
                            </tr>
                        `);
                    });
                } else {
                    wTbody.html('<tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-info-circle me-1"></i> No warehouse breakdown found for this item.</td></tr>');
                }

                // 4. Movement Timeline
                let mTbody = $('#historyModalBody');
                mTbody.empty();
                if (movementsCount > 0) {
                    $.each(res.history, function (i, m) {
                        mTbody.append(`
                            <tr>
                                <td class="ps-4 text-muted" style="font-size:.78rem;">${m.date}</td>
                                <td><span class="badge bg-${m.type_badge} px-2 py-1">${m.type}</span></td>
                                <td><code class="text-dark bg-light px-2 py-1 border rounded">${m.ref_type}</code></td>
                                <td class="text-center fw-bold fs-6">${m.qty > 0 ? '+' : ''}${m.qty}</td>
                                <td style="font-size:.78rem; color:#475569;">${m.note}</td>
                            </tr>
                        `);
                    });
                } else {
                    mTbody.html('<tr><td colspan="5" class="text-center py-4 text-muted"><i class="fas fa-info-circle me-1"></i> No stock movements recorded for this item yet.</td></tr>');
                }

                // Auto-select tab with data
                if (serialsCount > 0) {
                    $('#tab-serials-link').trigger('click');
                } else if (batchesCount > 0) {
                    $('#tab-batches-link').trigger('click');
                } else if (warehouseCount > 0) {
                    $('#tab-warehouse-link').trigger('click');
                } else {
                    $('#tab-movements-link').trigger('click');
                }
            },
            error: function () {
                alert('Error loading history details.');
            }
        });
    });

    // ═════════════════════════════════════════════════════════════
    // PRINT REPORT  (With Serial Number / Without Serial Number)
    // Prints exactly the currently filtered report data.
    // ═════════════════════════════════════════════════════════════
    function escHtml(str) {
        return String(str == null ? '' : str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function stripTags(str) {
        let tmp = document.createElement('div');
        tmp.innerHTML = String(str == null ? '' : str);
        return tmp.textContent || tmp.innerText || '';
    }

    function fmtMoney(v) {
        let n = parseFloat(v) || 0;
        return n.toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function fmtNum(v) {
        let n = parseFloat(v) || 0;
        return n.toLocaleString();
    }

    function getPrintFilters() {
        let categoryVal = $('#category_id').val();
        let categoryText = ($('#category_id option:selected').text() || '').trim();
        let warehouseVal = $('#warehouse_id').val();
        let warehouseText = ($('#warehouse_id option:selected').text() || '').trim();
        let unitVal = $('#unit_type').val() || 'all';
        let productVal = $('#product_id').val();
        let productText = ($('#product_id option:selected').text() || '').trim();
        let variantVal = ($('#variant_key').val() || 'all').toString().trim();
        let variantText = ($('#variant_key option:selected').text() || '').trim();
        let statusVal = ($('#stock_status').val() || 'all').toString().trim();

        let unitLabels = {
            all: 'All Units (Pcs / Kg / M²)',
            cartons_pcs: 'Pieces & Cartons',
            weight_kg: 'Weight Units (Kg / Gm)',
            area_m2: 'Area Units (M² / Feet)'
        };

        let statusLabels = {
            all: 'All Stock',
            in_stock: 'Available',
            out_of_stock: 'Out of Stock'
        };

        return {
            category: (!categoryVal || categoryVal === 'all') ? 'All Categories' : (categoryText || 'All Categories'),
            warehouse: (!warehouseVal || warehouseVal === 'all') ? 'All Warehouses / Main Stock' : (warehouseText || 'All Warehouses'),
            unit_type: unitLabels[unitVal] || unitVal,
            product: (!productVal || productVal === 'all') ? 'All Products' : (productText || 'All Products'),
            variant: (!variantVal || variantVal === 'all' || variantVal === '') ? 'All Variants' : (variantText || variantVal),
            stock_status: statusLabels[statusVal] || statusVal
        };
    }

    // ── Summary Mode Printable Table ──
    function renderPrintSummaryTable(data, withPrices) {
        let totalValue = 0;
        let totalRebate = 0;
        let bodyHtml = '';

        $.each(data, function (i, row) {
            let stockVal = parseFloat(row.stock_value) || 0;
            let rebVal = parseFloat(row.rebate_amount) || 0;
            totalValue += stockVal;
            totalRebate += rebVal;

            let statusLabel = 'Available';
            if (row.status === 'out_of_stock') statusLabel = 'Out of Stock';

            let priceCells = '';
            if (withPrices) {
                priceCells = `
                    <td class="text-end">Rs ${fmtMoney(row.average_price)}</td>
                    <td class="text-end">Rs ${fmtMoney(stockVal)}</td>`;
            }

            bodyHtml += `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td>${escHtml(row.item_code || '')}</td>
                    <td>${escHtml(row.item_name || '')}</td>
                    <td>${escHtml(row.category_name || '')}</td>
                    <td>${escHtml(row.warehouse_name || '—')}</td>
                    <td class="text-center">${escHtml(row.formatted_stock || '')}</td>
                    ${priceCells}
                    <td class="text-center">${escHtml(statusLabel)}</td>
                </tr>`;
        });

        let priceHead = withPrices ? `
                        <th style="width:75px;" class="text-end">Avg Cost (Rs)</th>
                        <th style="width:90px;" class="text-end">Stock Value (Rs)</th>` : '';

        let priceFoot = withPrices ? `
                <tfoot>
                    <tr>
                        <td colspan="7" class="text-end">Grand Stock Valuation Total:</td>
                        <td class="text-end"><span>Rs ${fmtMoney(totalValue)}</span></td>
                        <td></td>
                    </tr>
                </tfoot>` : '';

        return `
            <table>
                <thead>
                    <tr>
                        <th style="width:26px;">#</th>
                        <th style="width:80px;">Item Code</th>
                        <th>Item / Variant Name</th>
                        <th>Category</th>
                        <th style="width:110px;">Warehouse</th>
                        <th style="width:90px;" class="text-center">Stock Balance</th>
                        ${priceHead}
                        <th style="width:70px;" class="text-center">Status</th>
                    </tr>
                </thead>
                <tbody>${bodyHtml}</tbody>
                ${priceFoot}
            </table>`;
    }

    // ── Detailed Movement Ledger Printable Table ──
    function renderPrintLedgerTable(data, withPrices) {
        let totalValue = 0;
        let totalRebate = 0;
        let bodyHtml = '';

        $.each(data, function (i, row) {
            let stockVal = parseFloat(row.stock_value) || 0;
            let rebVal = parseFloat(row.rebate_amount) || 0;
            totalValue += stockVal;
            totalRebate += rebVal;

            let adjVal = parseFloat(row.adjustments) || 0;
            let adjTxt = adjVal > 0 ? '+' + fmtNum(adjVal) : (adjVal < 0 ? fmtNum(adjVal) : '—');

            let purchasedVal = parseFloat(row.purchased) || 0;
            let soldVal = parseFloat(row.sold) || 0;
            let returnedVal = parseFloat(row.returned_qty) || 0;
            let purchReturnedVal = parseFloat(row.purch_returned_qty) || 0;

            let purchasedTxt = purchasedVal !== 0 ? '+' + fmtNum(purchasedVal) : fmtNum(0);
            let soldTxt = soldVal !== 0 ? '-' + fmtNum(soldVal) : fmtNum(0);
            let returnedTxt = returnedVal !== 0 ? '+' + fmtNum(returnedVal) : fmtNum(0);
            let purchReturnedTxt = purchReturnedVal !== 0 ? '-' + fmtNum(purchReturnedVal) : fmtNum(0);

            let priceCells = '';
            if (withPrices) {
                priceCells = `
                    <td class="text-end">Rs ${fmtMoney(stockVal)}</td>`;
            }

            bodyHtml += `
                <tr>
                    <td class="text-center">${i + 1}</td>
                    <td>${escHtml(row.item_code || '')}</td>
                    <td>${escHtml(row.item_name || '')}</td>
                    <td>${escHtml(row.warehouse_name || '—')}</td>
                    <td class="text-end">${fmtNum(row.initial_stock)}</td>
                    <td class="text-end">${purchasedTxt}</td>
                    <td class="text-end">${soldTxt}</td>
                    <td class="text-end">${returnedTxt}</td>
                    <td class="text-end">${purchReturnedTxt}</td>
                    <td class="text-center">${adjTxt}</td>
                    <td class="text-end">${escHtml(row.formatted_stock || fmtNum(row.balance))}</td>
                    ${priceCells}
                </tr>`;
        });

        let priceHead = withPrices ? `
                        <th class="text-end">Stock Value (Rs)</th>` : '';

        let priceFoot = withPrices ? `
                <tfoot>
                    <tr>
                        <td colspan="11" class="text-end">Grand Stock Valuation Total:</td>
                        <td class="text-end"><span>Rs ${fmtMoney(totalValue)}</span></td>
                    </tr>
                </tfoot>` : '';

        return `
            <table>
                <thead>
                    <tr>
                        <th style="width:24px;">#</th>
                        <th style="width:70px;">Item Code</th>
                        <th>Item / Variant Name</th>
                        <th>Warehouse</th>
                        <th class="text-end">Opening</th>
                        <th class="text-end">Purchased (+)</th>
                        <th class="text-end">Sold (-)</th>
                        <th class="text-end">Sale Return (+)</th>
                        <th class="text-end">Purch Return (-)</th>
                        <th class="text-center">Adjustments (+/-)</th>
                        <th class="text-end">Closing Stock</th>
                        ${priceHead}
                    </tr>
                </thead>
                <tbody>${bodyHtml}</tbody>
                ${priceFoot}
            </table>`;
    }

    // ── Serial Numbers Filtering (matches current warehouse / variant filters) ──
    function filterSerialsForPrint(serials, warehouseName, variantKey) {
        let list = (serials || []).filter(function (s) {
            return String(s.status || '').toLowerCase() === 'available';
        });

        if (warehouseName) {
            list = list.filter(function (s) {
                return String(s.warehouse_name || 'Main Stock').trim() === warehouseName;
            });
        }

        if (variantKey && variantKey !== 'all' && variantKey !== '') {
            let vk = variantKey.trim();
            let vkNoSpace = vk.replace(/\s+/g, '');
            let vkName = vk.split('|')[0].trim();
            list = list.filter(function (s) {
                let sv = String(s.variant_key || '').trim();
                let svNoSpace = sv.replace(/\s+/g, '');
                let svName = sv.split('|')[0].trim();
                return sv === vk || svNoSpace === vkNoSpace || sv === vkName || svName === vkName;
            });
        }

        return list;
    }

    // Fetch available serial numbers per listed product (honoring current filters)
    async function collectSerialsForPrint(rows) {
        let productIds = [];
        $.each(rows, function (i, row) {
            if (row.id && productIds.indexOf(row.id) === -1) productIds.push(row.id);
        });

        let warehouseId = $('#warehouse_id').val();
        let warehouseName = '';
        if (warehouseId && warehouseId !== 'all') {
            warehouseName = ($('#warehouse_id option:selected').text() || '').trim();
        }
        let variantKey = ($('#variant_key').val() || 'all').toString().trim();

        let serialsMap = {};

        await Promise.all(productIds.map(async function (productId) {
            try {
                let res = await $.ajax({
                    url: "/report/item-stock-history/" + productId,
                    type: "GET"
                });
                let serials = (res && res.success && res.serials) ? res.serials : [];
                serialsMap[productId] = filterSerialsForPrint(serials, warehouseName, variantKey);
            } catch (e) {
                console.error('Serial fetch failed for product ' + productId, e);
                serialsMap[productId] = [];
            }
        }));

        return serialsMap;
    }

    // ── Serial Numbers Appendix (printed when "With Serial Number" is chosen) ──
    function renderSerialPrintSection(rows, serialsMap, withPrices, pageHeaderHtml) {
        let groups = [];
        let seen = {};

        $.each(rows, function (i, row) {
            let pid = row.id;
            if (!pid || seen[pid]) return;
            seen[pid] = true;
            groups.push(row);
        });

        let html = `<div class="serial-section">`
            + (pageHeaderHtml || '')
            + `<h3>Serial Number Listing (Available / In-Stock)</h3>`;
        let totalSerials = 0;

        $.each(groups, function (g, row) {
            let serials = serialsMap[row.id] || [];
            totalSerials += serials.length;

            html += `
                <div class="serial-group">
                    <h4><code>${escHtml(row.item_code || '')}</code> ${escHtml(row.item_name || '')}
                        <span style="font-weight:normal; color:#555;">— Serials: ${serials.length.toLocaleString()}</span>
                    </h4>`;

            if (serials.length > 0) {
                let sBody = '';
                $.each(serials, function (i, s) {
                    let costCell = withPrices
                        ? `<td class="text-end">Rs ${fmtMoney(s.cost_price)}</td>`
                        : '';
                    sBody += `
                        <tr>
                            <td class="text-center">${i + 1}</td>
                            <td><strong>${escHtml(s.serial_number || '-')}</strong></td>
                            <td>${escHtml(s.variant_key && s.variant_key !== '-' ? s.variant_key : '-')}</td>
                            <td>${escHtml(s.batch_no || '-')}</td>
                            <td>${escHtml(s.warehouse_name || 'Main Stock')}</td>
                            ${costCell}
                        </tr>`;
                });

                let costHead = withPrices ? `<th class="text-end">Cost Price (Rs)</th>` : '';

                html += `
                    <table>
                        <thead>
                            <tr>
                                <th style="width:30px;" class="text-center">#</th>
                                <th>Serial Number</th>
                                <th>Variant</th>
                                <th>Batch No</th>
                                <th>Warehouse</th>
                                ${costHead}
                            </tr>
                        </thead>
                        <tbody>${sBody}</tbody>
                    </table>`;
            } else {
                html += `<p class="serial-empty">No available serial number in stock for this item (with currently applied filters).</p>`;
            }

            html += `</div>`;
        });

        if (groups.length === 0) {
            html += `<p class="serial-empty">No items to print.</p>`;
        } else if (totalSerials === 0) {
            html += `<p class="serial-empty" style="margin-top:6px;"><em>No available serial numbers found for the listed items with currently applied filters.</em></p>`;
        }

        html += `</div>`;
        return html;
    }

    async function printItemStockReport(withSerials, withPrices) {
        let data = currentReportData || [];
        if (data.length === 0) {
            if (window.Swal) Swal.fire('No Data', 'No report data to print for the selected filters.', 'info');
            else alert('No report data to print.');
            return;
        }

        let mode = $('#report_mode').val() || 'summary';
        let filters = getPrintFilters();
        let modeLabel = mode === 'ledger' ? 'Detailed Movement Ledger' : 'Valuation & Stock Summary';
        let printTypeLabel = withSerials ? 'With Serial Number' : 'Without Serial Number';
        let priceTypeLabel = withPrices ? 'With Price' : 'Without Price';
        @php
            $shopName = \App\Models\Setting::get('company_name', config('app.name', 'Innotech'));
            $shopAddress = \App\Models\Setting::get('company_address', '');
            $shopPhone = \App\Models\Setting::get('company_phone', '');
        @endphp
        let shopName = @json($shopName);
        let shopAddress = @json($shopAddress);
        let shopPhone = @json($shopPhone);

        let shopHeadHtml = `
            <h1>${escHtml(shopName)}</h1>
            ${shopAddress ? `<div class="print-company">${escHtml(shopAddress)}</div>` : ''}
            ${shopPhone ? `<div class="print-company"><strong>Contact:</strong> ${escHtml(shopPhone)}</div>` : ''}
        `;

        // Build main printable table
        let mainTable = (mode === 'ledger')
            ? renderPrintLedgerTable(data, withPrices)
            : renderPrintSummaryTable(data, withPrices);

        // Optional serial number listing
        let serialSection = '';
        if (withSerials) {
            let serialsMap = await collectSerialsForPrint(data);
            let serialPageHeader = `
                <div class="print-header">
                    ${shopHeadHtml}
                    <h2>Item Stock Report — Serial Number Listing</h2>
                </div>`;
            serialSection = renderSerialPrintSection(data, serialsMap, withPrices, serialPageHeader);
        }

        let filtersHtml = `
            <strong>Filters:</strong>
            Category: ${escHtml(filters.category)}
            &nbsp;|&nbsp; Warehouse: ${escHtml(filters.warehouse)}
            &nbsp;|&nbsp; Unit / Size Type: ${escHtml(filters.unit_type)}
            &nbsp;|&nbsp; Product: ${escHtml(filters.product)}
            &nbsp;|&nbsp; Variant: ${escHtml(filters.variant)}
            &nbsp;|&nbsp; Stock Status: ${escHtml(filters.stock_status)}
        `;

        let printedOn = new Date().toLocaleString();

        let html = `
            <div class="print-header">
                ${shopHeadHtml}
                <h2>Item Stock Report — ${escHtml(modeLabel)}</h2>
                <h2 style="font-size:11px;">Print ${escHtml(printTypeLabel)} / ${escHtml(priceTypeLabel)}</h2>
                <div class="print-meta"><strong>Printed:</strong> ${escHtml(printedOn)} &nbsp;|&nbsp; <strong>Total Items:</strong> ${data.length.toLocaleString()}</div>
                <div class="print-filters">${filtersHtml}</div>
            </div>
            <section class="print-main">${mainTable}</section>
            ${serialSection}
        `;

        // Print via a dedicated hidden iframe (isolated document → no blank pages,
        // no interference from the app layout, and reliable multi-page pagination)
        printHtmlInIframe(html);
    }

    function printHtmlInIframe(bodyHtml) {
        let printCss = `
            @page { margin: 8mm; }
            * { box-sizing: border-box; }
            html, body { margin: 0; padding: 0; background: #fff; color: #000; }
            body { font-family: Arial, Helvetica, sans-serif; font-size: 11px; padding: 10px; }
            .print-header { text-align: center; margin-bottom: 12px; border-bottom: 2px solid #000; padding-bottom: 8px; }
            .print-header h1 { font-size: 18px; margin: 0 0 3px; text-transform: uppercase; letter-spacing: .5px; }
            .print-company { font-size: 10.5px; color: #222; line-height: 1.45; }
            .print-header h2 { font-size: 12.5px; margin: 6px 0 4px; }
            .print-meta { font-size: 10.5px; color: #444; margin-top: 3px; }
            .print-filters { font-size: 10.5px; margin-top: 5px; text-align: left; }
            table { width: 100%; border-collapse: collapse; margin-top: 8px; font-size: 9.5px; }
            th, td { border: 1px solid #777; padding: 3.5px 5px; vertical-align: top; word-break: break-word; }
            th {
                background: #e9ecef !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
                text-transform: uppercase;
                font-size: 9px;
                letter-spacing: .3px;
                text-align: left;
            }
            td.text-end, th.text-end { text-align: right; }
            td.text-center, th.text-center { text-align: center; }
            tfoot td {
                font-weight: bold;
                background: #f3f4f6 !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
            tr { page-break-inside: avoid; break-inside: avoid; }
            .serial-section { page-break-before: always; break-before: page; margin-top: 0; }
            .serial-section > h3 { font-size: 12px; margin: 10px 0 4px; border-bottom: 1px solid #999; padding-bottom: 3px; }
            .serial-group { margin-bottom: 12px; }
            .serial-group h4 { font-size: 10.5px; margin: 8px 0 3px; }
            .serial-group h4 code { font-size: 10px; border: 1px solid #ccc; padding: 1px 4px; border-radius: 3px; }
            .serial-empty { font-size: 10px; color: #555; margin: 4px 0; }
        `;

        let existing = document.getElementById('itemStockPrintFrame');
        if (existing) existing.remove();

        let frame = document.createElement('iframe');
        frame.id = 'itemStockPrintFrame';
        frame.setAttribute('aria-hidden', 'true');
        frame.style.position = 'fixed';
        frame.style.right = '0';
        frame.style.bottom = '0';
        frame.style.width = '0';
        frame.style.height = '0';
        frame.style.border = '0';
        frame.style.opacity = '0';
        frame.style.pointerEvents = 'none';
        document.body.appendChild(frame);

        let doc = frame.contentWindow.document;
        doc.open();
        doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Item Stock Report</title>'
            + '<style>' + printCss + '</style></head><body>' + bodyHtml + '</body></html>');
        doc.close();

        let printed = false;
        let doPrint = function () {
            if (printed) return;
            printed = true;
            try {
                let win = frame.contentWindow;
                win.focus();
                win.onafterprint = function () { frame.remove(); };
                win.print();
            } catch (e) {
                console.error('Iframe print failed, falling back to window.print()', e);
                window.print();
            }
            // Cleanup safety net (keeps the frame alive long enough for the print dialog)
            window.setTimeout(function () {
                if (frame.parentNode) frame.remove();
            }, 120000);
        };

        // Give the isolated document a tick to lay out before printing
        if (frame.contentWindow.document.readyState === 'complete') {
            window.setTimeout(doPrint, 200);
        } else {
            frame.onload = function () { window.setTimeout(doPrint, 200); };
            window.setTimeout(doPrint, 800);
        }
    }

    // Print button → ask: Serial Number (with/without) + Price (with/without)
    $('#btnPrintReport').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!currentReportData || currentReportData.length === 0) {
            if (window.Swal) Swal.fire('No Data', 'No report data to print. Apply filters and try again.', 'info');
            else alert('No report data to print.');
            return;
        }

        if (window.Swal) {
            Swal.fire({
                title: 'Print Stock Report',
                html: `
                    <div style="text-align:left; font-size:13.5px; margin-top:6px;">
                        <div style="font-weight:700; color:#334155; margin-bottom:6px;">
                            <i class="fas fa-barcode" style="color:#4f46e5;"></i> Serial Number
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; padding:7px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; cursor:pointer;">
                            <input type="radio" name="printSerialOption" value="with" checked style="margin:0; accent-color:#4f46e5;">
                            <span>With Serial Number</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; padding:7px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:12px; cursor:pointer;">
                            <input type="radio" name="printSerialOption" value="without" style="margin:0; accent-color:#4f46e5;">
                            <span>Without Serial Number</span>
                        </label>

                        <div style="font-weight:700; color:#334155; margin-bottom:6px;">
                            <i class="fas fa-money-bill-wave" style="color:#059669;"></i> Price
                        </div>
                        <label style="display:flex; align-items:center; gap:8px; padding:7px 10px; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:6px; cursor:pointer;">
                            <input type="radio" name="printPriceOption" value="with" checked style="margin:0; accent-color:#059669;">
                            <span>With Price</span>
                        </label>
                        <label style="display:flex; align-items:center; gap:8px; padding:7px 10px; border:1px solid #e2e8f0; border-radius:8px; cursor:pointer;">
                            <input type="radio" name="printPriceOption" value="without" style="margin:0; accent-color:#059669;">
                            <span>Without Price</span>
                        </label>
                    </div>`,
                showCancelButton: true,
                confirmButtonText: '<i class="fas fa-print me-1"></i> Print',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#4f46e5',
                focusConfirm: false,
                preConfirm: function () {
                    let serialEl = document.querySelector('input[name="printSerialOption"]:checked');
                    let priceEl = document.querySelector('input[name="printPriceOption"]:checked');
                    return {
                        withSerials: (serialEl && serialEl.value === 'with'),
                        withPrices: !priceEl || priceEl.value === 'with'
                    };
                }
            }).then(async function (result) {
                try {
                    if (result.isConfirmed && result.value) {
                        await printItemStockReport(result.value.withSerials, result.value.withPrices);
                    }
                } catch (err) {
                    console.error(err);
                    Swal.fire('Print Error', 'Could not prepare printable report. Please try again.', 'error');
                }
            });
        } else {
            // Fallback if SweetAlert2 isn't available
            let withSerials = confirm('Print WITH serial number?\\n\\nOK = With Serial Number, Cancel = Without Serial Number');
            let withPrices = confirm('Print WITH price?\\n\\nOK = With Price, Cancel = Without Price');
            printItemStockReport(withSerials, withPrices);
        }
    });

    // Export CSV
    $('#btnExportCsv').on('click', function () {
        if (!currentReportData || currentReportData.length === 0) {
            alert('No report data to export.');
            return;
        }

        let csv = 'Item Code,Item Name,Category,Unit,Current Stock,Cartons,Avg Price (Rs),Rebate (Rs),Stock Value (Rs)\n';
        $.each(currentReportData, function (i, r) {
            csv += `"${r.item_code || ''}","${r.item_name}","${r.category_name}","${r.unit_name}","${r.balance}","${r.cartons}","${r.average_price}","${r.rebate_amount || 0}","${r.stock_value}"\n`;
        });

        let blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
        let link = document.createElement("a");
        link.href = URL.createObjectURL(blob);
        link.download = "Item_Stock_Report_" + new Date().toISOString().slice(0,10) + ".csv";
        link.click();
    });

});
</script>
@endsection
