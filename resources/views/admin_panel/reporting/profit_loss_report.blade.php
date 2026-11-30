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
        .no-print, header, .sidebar, .navbar, footer { display: none !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; }
        .card { border: 1px solid #dee2e6 !important; box-shadow: none !important; margin-bottom: 10px !important; }
    }
</style>

<div class="sale-report-container">

    {{-- DESKTOP FILTER HEADER CARD (d-none d-md-block Standard Pattern) --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <form id="profitLossFormDesk">
                
                {{-- Top Section: Left Title, Mid Dates with Gap, Last Buttons --}}
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-2 pb-2 border-bottom">
                    
                    {{-- Left Title --}}
                    <div class="d-flex align-items-center me-3">
                        <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                            <i class="fas fa-chart-pie text-primary me-2"></i>Profit & Loss Analysis
                        </span>
                    </div>

                    {{-- Mid Dates with Explicit Spacing Gap --}}
                    <div class="d-flex align-items-center me-auto flex-wrap" style="gap: 16px !important;">
                        <div class="d-flex align-items-center gap-1">
                            <label for="start_date_desk" class="sale-filter-label mb-0 ms-1 me-1">From:</label>
                            <input type="datetime-local" id="start_date_desk" class="form-control form-control-sm fw-bold startDateInput" value="{{ request('start_date') ? date('Y-m-d\TH:i', strtotime(request('start_date'))) : date('Y-m-d\T00:00') }}" style="height: 32px; width: 175px; font-size: .78rem; border-radius: 6px;">
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <label for="end_date_desk" class="sale-filter-label mb-0 ms-2 me-1">To:</label>
                            <input type="datetime-local" id="end_date_desk" class="form-control form-control-sm fw-bold endDateInput" value="{{ request('end_date') ? date('Y-m-d\TH:i', strtotime(request('end_date'))) : date('Y-m-d\T23:59') }}" style="height: 32px; width: 175px; font-size: .78rem; border-radius: 6px;">
                        </div>
                    </div>

                    {{-- Last Buttons with X-Axis Gap --}}
                    <div class="d-flex align-items-center ms-auto" style="gap: 10px !important;">
                        <button type="button" class="btn btn-primary btn-sm px-3 fw-bold d-inline-flex align-items-center btnSearchTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                            <i class="fas fa-search me-1"></i> Search
                        </button>
                        <button type="button" class="btn btn-light border btn-sm px-3 fw-bold text-secondary d-inline-flex align-items-center btnResetTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                            <i class="fas fa-undo me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold d-inline-flex align-items-center btnPrintReport" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                    </div>
                </div>

                {{-- Bottom Section: Category, Customer, Product --}}
                <div class="row g-2">
                    <div class="col-md-4">
                        <label for="category_id_desk" class="sale-filter-label mb-1">Category:</label>
                        <select id="category_id_desk" class="form-select form-select-sm select2 categorySelect">
                            <option value="all">All Categories</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="customer_id_desk" class="sale-filter-label mb-1">Customer:</label>
                        <select id="customer_id_desk" class="form-select form-select-sm select2 customerSelect">
                            <option value="all">All Customers</option>
                            @foreach($customers as $cus)
                                <option value="{{ $cus->id }}">{{ $cus->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label for="product_id_desk" class="sale-filter-label mb-1">Product:</label>
                        <select id="product_id_desk" class="form-select form-select-sm select2 productSelect">
                            <option value="all">All Products</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}">{{ $prod->item_code }} - {{ $prod->item_name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

            </form>
        </div>
    </div>

    {{-- MOBILE FILTER HEADER CARD (d-md-none With Top Margin) --}}
    <div class="card border-0 shadow-sm mb-3 no-print d-md-none mt-2" style="border-radius: 12px;">
        <div class="card-body p-3">
            <form id="profitLossFormMob">
                <div class="row g-2">
                    <div class="col-12 mb-1">
                        <span class="fw-bold text-dark fs-6">
                            <i class="fas fa-chart-pie text-primary me-2"></i>Profit & Loss
                        </span>
                    </div>

                    {{-- 1. Start & End Date --}}
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">From</label>
                        <input type="datetime-local" id="start_date_mob" class="form-control form-control-sm startDateInput" value="{{ request('start_date') ? date('Y-m-d\TH:i', strtotime(request('start_date'))) : date('Y-m-d\T00:00') }}" style="font-size: 11px;">
                    </div>
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">To</label>
                        <input type="datetime-local" id="end_date_mob" class="form-control form-control-sm endDateInput" value="{{ request('end_date') ? date('Y-m-d\TH:i', strtotime(request('end_date'))) : date('Y-m-d\T23:59') }}" style="font-size: 11px;">
                    </div>

                    {{-- 2. Category --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Category</label>
                        <select class="form-select form-select-sm select2 categorySelect">
                            <option value="all">All Categories</option>
                            @foreach($categories as $cat)
                                <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 3. Customer --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Customer</label>
                        <select class="form-select form-select-sm select2 customerSelect">
                            <option value="all">All Customers</option>
                            @foreach($customers as $cus)
                                <option value="{{ $cus->id }}">{{ $cus->customer_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 4. Product --}}
                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Product</label>
                        <select class="form-select form-select-sm select2 productSelect">
                            <option value="all">All Products</option>
                            @foreach($products as $prod)
                                <option value="{{ $prod->id }}">{{ $prod->item_code }} - {{ $prod->item_name }}</option>
                            @endforeach
                        </select>
                    </div>

                    {{-- 5. Full Width Search Button --}}
                    <div class="col-12 my-2">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold rounded-3 shadow-sm btnSearchTrigger" style="background-color: #3b82f6; border-color: #3b82f6; font-size: 13px;">
                            <i class="fas fa-search me-1"></i> Search Report
                        </button>
                    </div>

                    {{-- 6. Centralized Reset & Print Actions With Horizontal Gap --}}
                    <div class="col-12">
                        <div class="d-flex align-items-center justify-content-center gap-2 pt-1" style="gap: 10px !important;">
                            <button type="button" class="btn btn-light border btn-sm flex-fill fw-bold text-secondary btnResetTrigger" style="font-size: 11px; margin-right: 8px !important;">
                                <i class="fas fa-undo me-1"></i> Reset
                            </button>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-fill fw-bold btnPrintReport" style="font-size: 11px;">
                                <i class="fas fa-print me-1"></i> Print
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- DESKTOP SUMMARY METRIC PILL BAR (d-none d-md-block) --}}
    <div class="card border-0 shadow-sm mb-2 d-none d-md-block" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-secondary">Gross Sales</div>
                    <div class="stat-val text-dark" id="cardGrossSales">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #fffbeb; border-color: #fde68a;">
                    <div class="stat-label" style="color: #b45309;">Total Discounts</div>
                    <div class="stat-val" style="color: #d97706;" id="cardTotalDiscount">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #f5f3ff; border-color: #ddd6fe;">
                    <div class="stat-label" style="color: #6d28d9;">Net Sales</div>
                    <div class="stat-val" style="color: #6d28d9;" id="cardNetSales">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #fff7ed; border-color: #fed7aa;">
                    <div class="stat-label" style="color: #c2410c;">Cost of Goods (COGS)</div>
                    <div class="stat-val" style="color: #c2410c;" id="cardCogs">Rs 0.00</div>
                </div>

                <div class="stat-pill" id="cardGrossProfitWrap" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success" id="cardGrossProfitLabel">Gross Profit</div>
                    <div class="stat-val text-success" id="cardGrossProfit">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #ecfdf5; border-color: #a7f3d0;" id="cardIncentiveIncomeWrap" title="Backup & Annual Claims Received from Vendors">
                    <div class="stat-label" style="color: #059669;"><i class="fas fa-hand-holding-usd me-1"></i>Incentives Income</div>
                    <div class="stat-val" style="color: #047857;" id="cardIncentiveIncome">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;" id="cardPurchaseDiscountWrap" title="Purchase Order Discount Received from Vendors">
                    <div class="stat-label" style="color: #15803d;"><i class="fas fa-tags me-1"></i>Purchase Discount</div>
                    <div class="stat-val" style="color: #166534;" id="cardPurchaseDiscount">Rs 0.00</div>
                </div>

                <div class="stat-pill" style="background: #fef2f2; border-color: #fca5a5;">
                    <div class="stat-label text-danger">Total Expenses</div>
                    <div class="stat-val text-danger" id="cardExpenses">Rs 0.00</div>
                </div>

                <div class="stat-pill" id="cardNetProfitWrap" style="background: #f0f9ff; border-color: #bae6fd;">
                    <div class="stat-label text-primary" id="cardNetProfitLabel">Net Profit / Loss</div>
                    <div class="stat-val text-primary" id="cardNetProfit">Rs 0.00</div>
                </div>

            </div>
        </div>
    </div>

    {{-- MOBILE SUMMARY METRIC GRID (2 Columns + Full-Width Net Profit d-md-none) --}}
    <div class="row g-2 mb-3 d-md-none no-print px-1">
        <div class="col-6">
            <div class="mob-metric-card p-2">
                <span class="mob-metric-label" style="font-size: 11px;"><i class="fas fa-shopping-bag text-secondary me-1"></i>Gross Sales</span>
                <div class="mob-metric-val text-dark mt-1" id="mobCardGrossSales" style="font-size: 14px;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" style="background: #fffbeb; border-color: #fde68a;">
                <span class="mob-metric-label" style="font-size: 11px; color: #b45309;"><i class="fas fa-tags me-1"></i>Discounts</span>
                <div class="mob-metric-val mt-1" id="mobCardTotalDiscount" style="font-size: 14px; color: #d97706;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" style="background: #f5f3ff; border-color: #ddd6fe;">
                <span class="mob-metric-label" style="font-size: 11px; color: #6d28d9;"><i class="fas fa-receipt me-1"></i>Net Sales</span>
                <div class="mob-metric-val mt-1" id="mobCardNetSales" style="font-size: 14px; color: #6d28d9;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" style="background: #fff7ed; border-color: #fed7aa;">
                <span class="mob-metric-label" style="font-size: 11px; color: #c2410c;"><i class="fas fa-boxes me-1"></i>Cost (COGS)</span>
                <div class="mob-metric-val mt-1" id="mobCardCogs" style="font-size: 14px; color: #c2410c;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" id="mobCardGrossProfitWrap">
                <span class="mob-metric-label" style="font-size: 11px;"><i class="fas fa-chart-bar me-1"></i>Gross Profit/Loss</span>
                <div class="mob-metric-val text-success mt-1" id="mobCardGrossProfit" style="font-size: 14px;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" style="background: #ecfdf5; border-color: #a7f3d0;">
                <span class="mob-metric-label" style="font-size: 11px; color: #059669;"><i class="fas fa-hand-holding-usd me-1"></i>Incentives Income</span>
                <div class="mob-metric-val mt-1" id="mobCardIncentiveIncome" style="font-size: 14px; color: #047857;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2" style="background: #f0fdf4; border-color: #86efac;">
                <span class="mob-metric-label" style="font-size: 11px; color: #15803d;"><i class="fas fa-tags me-1"></i>Purchase Disc</span>
                <div class="mob-metric-val mt-1" id="mobCardPurchaseDiscount" style="font-size: 14px; color: #166534;">Rs 0</div>
            </div>
        </div>
        <div class="col-6">
            <div class="mob-metric-card p-2">
                <span class="mob-metric-label" style="font-size: 11px;"><i class="fas fa-arrow-down text-danger me-1"></i>Total Expenses</span>
                <div class="mob-metric-val text-danger mt-1" id="mobCardExpenses" style="font-size: 14px;">Rs 0</div>
            </div>
        </div>
        <div class="col-12 mt-2">
            <div class="mob-metric-card p-2" id="mobCardNetProfitWrap" style="background: #f0f9ff; border-color: #bae6fd;">
                <span class="mob-metric-label text-primary" style="font-size: 11px;"><i class="fas fa-balance-scale me-1"></i>Net Profit / Loss</span>
                <div class="mob-metric-val text-primary mt-1" id="mobCardNetProfit" style="font-size: 15px;">Rs 0</div>
            </div>
        </div>
    </div>

    <div id="loader" style="display:none; text-align:center; padding: 20px;">
        <div class="spinner-border text-primary" role="status"></div>
        <div class="small text-muted mt-2">Calculating Profit & Loss Data…</div>
    </div>

    {{-- Content Layout --}}
    <div class="row g-3 mb-3">
        
        {{-- Item Profitability Table --}}
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm rounded-3 bg-white">
                <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="fw-bold text-dark fs-6"><i class="fas fa-table me-2 text-primary"></i>Item Profitability</span>
                </div>
                <div class="card-body p-0">
                    
                    {{-- DESKTOP TABLE VIEW (d-none d-md-block) --}}
                    <div class="d-none d-md-block">
                        <div class="sale-table-wrap border-0 rounded-0">
                            <table id="profitTable" class="table table-bordered table-hover align-middle mb-0 report-table" style="width:100%;">
                                <thead>
                                    <tr>
                                        <th style="width: 100px;">CODE</th>
                                        <th>PRODUCT</th>
                                        <th class="text-center" style="width: 75px;">QTY</th>
                                        <th class="text-center" style="width: 80px;">RET</th>
                                        <th class="text-end" style="width: 110px;">REVENUE</th>
                                        <th class="text-end" style="width: 110px;">COGS</th>
                                        <th class="text-end" style="width: 120px;">PROFIT</th>
                                    </tr>
                                </thead>
                                <tbody id="profitBody"></tbody>
                            </table>
                        </div>
                    </div>

                    {{-- MOBILE CARDS CONTAINER (d-md-none) --}}
                    <div class="d-md-none p-2" id="mobProfitContainer">
                    </div>

                </div>
            </div>
        </div>

        {{-- Top 5 Profit Share Chart --}}
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm rounded-3 bg-white h-100">
                <div class="card-header bg-light py-2 px-3">
                    <span class="fw-bold text-dark fs-6"><i class="fas fa-chart-pie me-2 text-purple" style="color: #8b5cf6;"></i>Top 5 Profit Share</span>
                </div>
                <div class="card-body d-flex flex-column justify-content-center align-items-center p-3">
                    <div id="noChartData" class="text-muted small py-4">Fetch data to see chart</div>
                    <canvas id="profitChart" style="max-height: 250px; width:100%; display:none;"></canvas>
                </div>
            </div>
        </div>

    </div>

    {{-- Top 10 Customers --}}
    <div class="card border-0 shadow-sm mb-3 rounded-3 bg-white">
        <div class="card-header bg-light py-2 px-3 d-flex justify-content-between align-items-center">
            <span class="fw-bold text-dark fs-6"><i class="fas fa-trophy me-2 text-warning"></i>Top 10 Customers by Profit</span>
            <span class="badge bg-secondary text-white small" id="customerCount">0 customers</span>
        </div>
        <div class="card-body p-0">
            
            {{-- DESKTOP TABLE VIEW (d-none d-md-block) --}}
            <div class="d-none d-md-block">
                <div class="sale-table-wrap border-0 rounded-0" style="height: auto; max-height: 350px;">
                    <table class="table table-bordered table-hover align-middle mb-0 report-table" id="topCustomersTableContent">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 40px;">#</th>
                                <th>CUSTOMER NAME</th>
                                <th class="text-end" style="width: 140px;">REVENUE</th>
                                <th class="text-end" style="width: 150px;">LEDGER BALANCE</th>
                                <th class="text-end" style="width: 150px;">NET PROFIT</th>
                            </tr>
                        </thead>
                        <tbody id="topCustomersBody">
                            <tr><td colspan="5" class="text-center text-muted py-4 small">Fetch data to see top customers</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- MOBILE CARDS CONTAINER (d-md-none) --}}
            <div class="d-md-none p-2" id="mobTopCustomersContainer">
            </div>

        </div>
    </div>

    {{-- Serial Number-wise Profit --}}
    <div class="card border-0 shadow-sm mb-3 rounded-3 bg-white">
        <div class="card-header bg-light py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span class="fw-bold text-dark fs-6"><i class="fas fa-barcode me-2 text-primary"></i>Serial Number-wise Profit & Loss</span>
            <div class="d-flex align-items-center gap-2">
                <input type="text" id="serialSearchInput" class="form-control form-control-sm" placeholder="Search serial, product, customer..." style="width: 220px; font-size: 12px;">
                <span class="badge bg-primary text-white small" id="serialCount">0 serials</span>
            </div>
        </div>
        <div class="card-body p-0">

            {{-- DESKTOP TABLE VIEW (d-none d-md-block) --}}
            <div class="d-none d-md-block">
                <div class="sale-table-wrap border-0 rounded-0" style="height: auto; max-height: 400px;">
                    <table class="table table-bordered table-hover align-middle mb-0 report-table" id="serialProfitTableContent">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 40px;">#</th>
                                <th>SERIAL NUMBER</th>
                                <th>PRODUCT</th>
                                <th>CUSTOMER / INVOICE</th>
                                <th class="text-end" style="width: 130px;">SALE PRICE</th>
                                <th class="text-end" style="width: 130px;">COST (COGS)</th>
                                <th class="text-end" style="width: 140px;">NET PROFIT</th>
                            </tr>
                        </thead>
                        <tbody id="serialProfitBody">
                            <tr><td colspan="7" class="text-center text-muted py-4 small">Fetch data to see serial number-wise profit</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- MOBILE CARDS CONTAINER (d-md-none) --}}
            <div class="d-md-none p-2" id="mobSerialProfitContainer">
            </div>

        </div>
    </div>

</div>
@endsection

@section('js')
<script src="{{ asset('assets/vendors/chartjs/chart.umd.min.js') }}"></script>
<script>
$(document).ready(function() {
    if ($('.select2').length > 0) {
        $('.select2').select2({ width: '100%' });
    }

    // Sync Inputs between Desktop & Mobile
    $('.startDateInput').on('change', function() { $('.startDateInput').val($(this).val()); });
    $('.endDateInput').on('change', function() { $('.endDateInput').val($(this).val()); });
    $('.categorySelect').on('change', function() { $('.categorySelect').val($(this).val()); });
    $('.customerSelect').on('change', function() { $('.customerSelect').val($(this).val()); });
    $('.productSelect').on('change', function() { $('.productSelect').val($(this).val()); });

    var profitTable = $('#profitTable').DataTable({
        paging: true,
        pageLength: 15,
        searching: true,
        ordering: true,
        order: [[6, 'desc']],
        language: { search: '', searchPlaceholder: 'Search items...' },
        columns: [
            { data: 'item_code' },
            { data: 'item_name' },
            { data: 'sold_qty', className: 'text-center' },
            { data: 'returned_qty', className: 'text-center' },
            { data: 'revenue', className: 'text-end' },
            { data: 'cogs', className: 'text-end' },
            { data: 'profit', className: 'text-end' }
        ]
    });

    var myChart = null;

    function fmt(n) {
        return Math.round(parseFloat(n)).toLocaleString(undefined, {minimumFractionDigits: 0, maximumFractionDigits: 0});
    }

    $('.btnSearchTrigger').click(fetchReport);

    $('.btnResetTrigger').on('click', function() {
        $('.startDateInput').val('{{ date("Y-m-d\T00:00") }}');
        $('.endDateInput').val('{{ date("Y-m-d\T23:59") }}');
        $('.categorySelect, .customerSelect, .productSelect').val('all').trigger('change');
        fetchReport();
    });

    $('.btnPrintReport').on('click', () => window.print());

    function fetchReport() {
        $('#loader').show();

        let startDate = $('.startDateInput').val();
        let endDate   = $('.endDateInput').val();
        let catId     = $('.categorySelect').val();
        let custId    = $('.customerSelect').val();
        let prodId    = $('.productSelect').val();

        $.ajax({
            url: "{{ route('report.profit_loss.fetch') }}",
            type: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                start_date: startDate,
                end_date: endDate,
                product_id: prodId,
                category_id: catId,
                customer_id: custId
            },
            success: function(response) {
                $('#loader').hide();
                renderReport(response);
            },
            error: function(xhr) {
                $('#loader').hide();
                let errMsg = 'Could not fetch report data';
                if (xhr && xhr.responseJSON && xhr.responseJSON.message) {
                    errMsg += ': ' + xhr.responseJSON.message;
                }
                alert(errMsg);
            }
        });
    }

    function renderReport(data) {
        // Table
        profitTable.clear();
        let chartLabels = [];
        let chartData = [];
        let mobHtml = '';

        data.products.forEach(function(r, idx) {
            let profitColor = parseFloat(r.profit) >= 0 ? '#059669' : '#dc2626';
            
            let itemNameHtml = `
                <div>
                    <div class="fw-bold text-dark" style="font-size:12.5px;">${r.item_name}</div>
                    ${r.unit_badge ? `<span class="badge bg-light text-secondary border px-1.5 py-0.5 mt-1" style="font-size:10px; font-weight:600;"><i class="fas fa-tag me-1 text-primary"></i>${r.unit_badge}</span>` : ''}
                </div>
            `;

            profitTable.row.add({
                item_code: '<span class="fw-semibold text-primary font-monospace small">' + r.item_code + '</span>',
                item_name: itemNameHtml,
                sold_qty: '<span class="fw-bold text-dark">' + r.sold_qty + '</span>',
                returned_qty: '<span class="text-danger fw-bold">' + (r.returned_qty || 0) + '</span>',
                revenue: 'Rs ' + fmt(r.revenue),
                cogs: '<div class="fw-bold text-dark">Rs ' + fmt(r.cogs) + '</div><div class="text-muted" style="font-size:10px;">@ Rs ' + (parseFloat(r.avg_cost) || 0).toFixed(2) + '/pc</div>',
                profit: '<span style="color:' + profitColor + '; font-weight:700;">Rs ' + fmt(r.profit) + '</span>'
            });

            if (chartLabels.length < 5 && parseFloat(r.profit) > 0) {
                chartLabels.push(r.item_name.length > 18 ? r.item_name.substring(0, 18) + '…' : r.item_name);
                chartData.push(r.profit);
            }

            // Mobile Card
            mobHtml += `
                <div class="mob-card p-2.5 p-2 mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <div class="d-flex align-items-center gap-1">
                            <span class="badge bg-light text-muted border" style="font-size: 10px;">#${idx+1}</span>
                            <span class="badge bg-light text-primary border font-monospace fw-bold" style="font-size: 11px;">${r.item_code}</span>
                            ${r.unit_badge ? `<span class="badge bg-light text-secondary border px-1" style="font-size: 9.5px;">${r.unit_badge}</span>` : ''}
                        </div>
                        <strong style="color:${profitColor}; font-size:12px;">Profit: Rs ${fmt(r.profit)}</strong>
                    </div>
                    <div class="fw-bold text-dark mb-1" style="font-size:12.5px;">${r.item_name}</div>
                    <div class="border-top pt-2 mt-1">
                        <div class="row g-1 text-center" style="font-size: 10.5px;">
                            <div class="col-3 border-end"><span class="text-muted d-block">Qty</span><strong>${r.sold_qty}</strong></div>
                            <div class="col-3 border-end"><span class="text-muted d-block">Ret</span><strong class="text-danger">${r.returned_qty||0}</strong></div>
                            <div class="col-3 border-end"><span class="text-muted d-block">Revenue</span><strong>Rs ${fmt(r.revenue)}</strong></div>
                            <div class="col-3"><span class="text-muted d-block">COGS</span><strong>Rs ${fmt(r.cogs)}</strong><span class="text-muted d-block" style="font-size:9.5px;">@Rs ${(parseFloat(r.avg_cost)||0).toFixed(1)}</span></div>
                        </div>
                    </div>
                </div>`;
        });
        profitTable.draw();
        $('#mobProfitContainer').html(mobHtml || '<div class="text-center text-muted py-3 small">No item profitability data</div>');

        // Cards (Desktop & Mobile)
        let grossSales  = parseFloat(data.total_gross_sales || 0);
        let discounts   = parseFloat(data.total_discounts_allowed || 0);
        let netSales    = parseFloat(data.net_sales || 0);
        let cogs        = parseFloat(data.total_cogs || 0);
        let grossProfit = parseFloat(data.total_gross_profit || 0);
        let incentives  = parseFloat(data.vendor_incentive_income || 0);
        let purchaseDisc = parseFloat(data.purchase_discount_received || 0);
        let expenses    = parseFloat(data.total_expenses || 0);
        let netProfit   = parseFloat(data.net_profit || 0);

        $('#cardGrossSales, #mobCardGrossSales').text('Rs ' + fmt(grossSales));
        $('#cardTotalDiscount, #mobCardTotalDiscount').text('Rs ' + fmt(discounts));
        $('#cardNetSales, #mobCardNetSales').text('Rs ' + fmt(netSales));
        $('#cardCogs, #mobCardCogs').text('Rs ' + fmt(cogs));
        $('#cardIncentiveIncome, #mobCardIncentiveIncome').text('Rs ' + fmt(incentives));
        $('#cardPurchaseDiscount, #mobCardPurchaseDiscount').text('Rs ' + fmt(purchaseDisc));
        let incDetails = 'Backup Received: Rs ' + fmt(data.backup_income || 0) + ' | Annual Rebate Received: Rs ' + fmt(data.annual_income || 0);
        $('#cardIncentiveIncomeWrap').attr('title', incDetails);
        $('#cardExpenses, #mobCardExpenses').text('Rs ' + fmt(expenses));

        // Gross Profit / Loss styling
        let formattedGrossProfit = (grossProfit < 0 ? '-Rs ' + fmt(Math.abs(grossProfit)) : 'Rs ' + fmt(grossProfit));
        $('#cardGrossProfit, #mobCardGrossProfit').text(formattedGrossProfit);
        if (grossProfit < 0) {
            $('#cardGrossProfitWrap').css({'background': '#fef2f2', 'border-color': '#fca5a5'});
            $('#cardGrossProfitLabel, #cardGrossProfit').removeClass('text-success').addClass('text-danger');
            $('#cardGrossProfitLabel').text('Gross Loss');
            $('#mobCardGrossProfit').removeClass('text-success').addClass('text-danger');
        } else {
            $('#cardGrossProfitWrap').css({'background': '#f0fdf4', 'border-color': '#86efac'});
            $('#cardGrossProfitLabel, #cardGrossProfit').removeClass('text-danger').addClass('text-success');
            $('#cardGrossProfitLabel').text('Gross Profit');
            $('#mobCardGrossProfit').removeClass('text-danger').addClass('text-success');
        }

        // Net Profit / Loss styling
        let formattedNetProfit = (netProfit < 0 ? '-Rs ' + fmt(Math.abs(netProfit)) : 'Rs ' + fmt(netProfit));
        $('#cardNetProfit, #mobCardNetProfit').text(formattedNetProfit);
        if (netProfit < 0) {
            $('#cardNetProfitWrap, #mobCardNetProfitWrap').css({'background': '#fff1f2', 'border-color': '#fda4af'});
            $('#cardNetProfitLabel, #cardNetProfit, #mobCardNetProfit').removeClass('text-primary').addClass('text-danger');
            $('#cardNetProfitLabel').text('Net Loss');
        } else {
            $('#cardNetProfitWrap, #mobCardNetProfitWrap').css({'background': '#f0f9ff', 'border-color': '#bae6fd'});
            $('#cardNetProfitLabel, #cardNetProfit, #mobCardNetProfit').removeClass('text-danger').addClass('text-primary');
            $('#cardNetProfitLabel').text('Net Profit');
        }

        // Chart
        updateChart(chartLabels, chartData);

        // Top 10 Customers
        renderTopCustomers(data.top_customers || []);

        // Serial Number-wise Profit
        allSerialProfits = data.serial_profits || [];
        renderSerialProfits(allSerialProfits);
    }

    var allSerialProfits = [];

    function escHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    $('#serialSearchInput').on('input', function() {
        var q = ($(this).val() || '').toLowerCase().trim();
        if (!q) {
            renderSerialProfits(allSerialProfits);
            return;
        }
        var filtered = allSerialProfits.filter(function(s) {
            return (s.serial_number || '').toLowerCase().indexOf(q) !== -1 ||
                   (s.product_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (s.product_code || '').toLowerCase().indexOf(q) !== -1 ||
                   (s.customer_name || '').toLowerCase().indexOf(q) !== -1 ||
                   (s.invoice_no || '').toLowerCase().indexOf(q) !== -1;
        });
        renderSerialProfits(filtered);
    });

    function renderSerialProfits(serials) {
        var html = '';
        var mobHtml = '';
        $('#serialCount').text(serials.length + ' serials');

        if (serials.length === 0) {
            html = '<tr><td colspan="7" class="text-center text-muted py-4 small">No serialized sales found for this period</td></tr>';
            $('#serialProfitBody').html(html);
            $('#mobSerialProfitContainer').html('<div class="text-center text-muted py-3 small">No serial data</div>');
            return;
        }

        serials.forEach(function(s, idx) {
            var profitColor = s.profit >= 0 ? '#059669' : '#dc2626';
            var profitSign = s.profit < 0 ? '-' : '';
            var profitBg = s.profit >= 0 ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)';

            html += '<tr>' +
                '<td class="text-center fw-bold text-muted" style="font-size:12px;">' + (idx + 1) + '</td>' +
                '<td><span class="badge bg-light text-dark border font-monospace" style="font-size:12px;">' + escHtml(s.serial_number) + '</span></td>' +
                '<td>' +
                    '<div class="fw-bold text-dark" style="font-size:13px;">' + escHtml(s.product_name) + '</div>' +
                    '<div class="text-muted small" style="font-size:10px;">' + escHtml(s.product_code) + '</div>' +
                '</td>' +
                '<td>' +
                    '<div class="fw-semibold text-dark" style="font-size:12.5px;">' + escHtml(s.customer_name) + '</div>' +
                    '<div class="text-muted small" style="font-size:10px;">' + escHtml(s.invoice_no) + (s.sale_date ? ' &bull; ' + escHtml(s.sale_date) : '') + '</div>' +
                '</td>' +
                '<td class="text-end fw-semibold" style="font-size:12px;">Rs ' + fmt(s.revenue) + '</td>' +
                '<td class="text-end text-muted fw-semibold" style="font-size:12px;">Rs ' + fmt(s.cogs) + '</td>' +
                '<td class="text-end">' +
                    '<span class="badge p-1.5 px-2" style="background: ' + profitBg + '; color: ' + profitColor + '; font-size:12px; font-weight:700;">' +
                        profitSign + 'Rs ' + fmt(Math.abs(s.profit)) +
                    '</span>' +
                '</td>' +
            '</tr>';

            mobHtml += '<div class="mob-card p-2 mb-2">' +
                '<div class="d-flex justify-content-between align-items-center mb-1">' +
                    '<div class="d-flex align-items-center gap-1">' +
                        '<span class="badge bg-light text-muted border" style="font-size:10px;">#' + (idx + 1) + '</span>' +
                        '<span class="badge bg-light text-dark border font-monospace" style="font-size:11px;">' + escHtml(s.serial_number) + '</span>' +
                    '</div>' +
                    '<span class="badge p-1 px-2" style="background:' + profitBg + '; color:' + profitColor + '; font-size:11px; font-weight:700;">' +
                        profitSign + 'Rs ' + fmt(Math.abs(s.profit)) +
                    '</span>' +
                '</div>' +
                '<div class="fw-bold text-dark" style="font-size:12px;">' + escHtml(s.product_name) + '</div>' +
                '<div class="text-muted" style="font-size:10.5px;">' + escHtml(s.customer_name) + ' &bull; ' + escHtml(s.invoice_no) + '</div>' +
                '<div class="d-flex justify-content-between text-muted mt-1" style="font-size:11px;">' +
                    '<span>Sale: Rs ' + fmt(s.revenue) + '</span>' +
                    '<span>Cost: Rs ' + fmt(s.cogs) + '</span>' +
                '</div>' +
            '</div>';
        });

        $('#serialProfitBody').html(html);
        $('#mobSerialProfitContainer').html(mobHtml);
    }

    function renderTopCustomers(customers) {
        var html = '';
        var mobCustHtml = '';
        $('#customerCount').text(customers.length + ' customers');

        if (customers.length === 0) {
            html = '<tr><td colspan="5" class="text-center text-muted py-4 small">No customer data for this period</td></tr>';
            $('#topCustomersBody').html(html);
            $('#mobTopCustomersContainer').html('<div class="text-center text-muted py-3 small">No customer data</div>');
            return;
        }

        customers.forEach(function(c, idx) {
            var profitColor = c.profit >= 0 ? '#059669' : '#dc2626';
            var profitSign = c.profit < 0 ? '-' : '';

            html += '<tr>' +
                '<td class="text-center fw-bold text-muted" style="font-size:12px;">' + (idx + 1) + '</td>' +
                '<td>' +
                    '<div class="fw-bold text-dark" style="font-size:13px;">' + c.name + '</div>' +
                    '<div class="text-muted small" style="font-size:10px;">ID: CUST-' + c.id.toString().padStart(4, '0') + '</div>' +
                '</td>' +
                '<td class="text-end fw-semibold" style="font-size:12px;">Rs ' + fmt(c.revenue) + '</td>' +
                '<td class="text-end text-danger fw-semibold" style="font-size:12px;">Rs ' + fmt(c.balance) + '</td>' +
                '<td class="text-end">' +
                    '<span class="badge p-1.5 px-2" style="background: ' + (c.profit >= 0 ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)') + '; color: ' + profitColor + '; font-size:12px; font-weight:700;">' + 
                        profitSign + 'Rs ' + fmt(Math.abs(c.profit)) + 
                    '</span>' +
                '</td>' +
            '</tr>';

            mobCustHtml += `
                <div class="mob-card p-2 mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <div class="d-flex align-items-center gap-1">
                            <span class="badge bg-light text-muted border" style="font-size:10px;">#${idx+1}</span>
                            <strong class="text-dark" style="font-size:12.5px;">${c.name}</strong>
                        </div>
                        <span class="badge p-1 px-2" style="background:${c.profit >= 0 ? 'rgba(16, 185, 129, 0.1)' : 'rgba(239, 68, 68, 0.1)'}; color:${profitColor}; font-size:11px; font-weight:700;">
                            ${profitSign}Rs ${fmt(Math.abs(c.profit))}
                        </span>
                    </div>
                    <div class="d-flex justify-content-between text-muted" style="font-size:11px;">
                        <span>Revenue: Rs ${fmt(c.revenue)}</span>
                        <span class="text-danger">Balance: Rs ${fmt(c.balance)}</span>
                    </div>
                </div>`;
        });

        $('#topCustomersBody').html(html);
        $('#mobTopCustomersContainer').html(mobCustHtml);
    }

    function updateChart(labels, data) {
        if (myChart) myChart.destroy();

        if (labels.length === 0) {
            $('#profitChart').hide();
            $('#noChartData').show().text('No profit data available');
            return;
        }

        $('#noChartData').hide();
        $('#profitChart').show();

        var ctx = document.getElementById('profitChart');
        myChart = new Chart(ctx, {
            type: 'doughnut',
            data: {
                labels: labels,
                datasets: [{
                    data: data,
                    backgroundColor: ['#059669', '#3b82f6', '#f59e0b', '#8b5cf6', '#ec4899'],
                    borderWidth: 2,
                    borderColor: '#fff'
                }]
            },
            options: {
                responsive: true,
                cutout: '55%',
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { boxWidth: 10, font: { size: 10 }, padding: 12 }
                    }
                }
            }
        });
    }

    // Auto load report
    fetchReport();
});
</script>
@endsection
