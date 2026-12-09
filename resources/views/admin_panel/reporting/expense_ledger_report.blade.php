@extends('admin_panel.layout.app')

@section('title', 'Expense Ledger')

@section('content')
<style>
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

    .balance-debit {
        color: #dc2626;
        font-weight: bold;
    }
    .balance-credit {
        color: #16a34a;
        font-weight: bold;
    }

    @media print {
        body { background: #ffffff !important; font-size: 12px; color: #000; margin: 0; padding: 0; }
        .no-print, .rt_nav_header, header, .sidebar, .navbar, footer, #ledgerFormDesk, #ledgerFormMob, .summary-pill-bar, #ledgerHeader, .exp-acc-toolbar, #expenseGroupsContainer, .d-md-none.no-print { display: none !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto; }
        .card { border: none !important; box-shadow: none !important; margin: 0 !important; padding: 0 !important; }
        .print-container { display: block !important; width: 100%; }

        .print-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .print-table th { border-top: 2px solid #000; border-bottom: 2px solid #000; padding: 8px 4px; font-weight: bold; text-align: center; font-size: 11px; }
        .print-table td { border-bottom: 1px solid #eaeaea; padding: 6px 4px; text-align: center; font-size: 11px; }
        .print-table tr:last-child td { border-bottom: 2px solid #000; }
        .text-left { text-align: left !important; }
        .text-right { text-align: right !important; }
        .fw-bold { font-weight: bold !important; }
    }

    .exp-acc-toolbar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 12px;
        padding: 10px 14px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03);
    }
    .exp-acc-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-left-width: 5px;
        border-radius: 14px;
        box-shadow: 0 3px 10px rgba(15, 23, 42, 0.05);
        margin-bottom: 14px;
        overflow: hidden;
        transition: transform 0.15s ease, border-color 0.2s ease, box-shadow 0.2s ease;
    }
    .exp-acc-card:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 22px rgba(15, 23, 42, 0.08);
    }
    .exp-acc-card.is-open {
        box-shadow: 0 10px 26px rgba(15, 23, 42, 0.10);
    }
    .exp-acc-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        padding: 14px 18px;
        cursor: pointer;
        user-select: none;
        transition: filter 0.15s ease;
    }
    .exp-acc-header:hover {
        filter: brightness(0.985);
    }
    .exp-acc-left {
        display: flex;
        align-items: center;
        gap: 13px;
        min-width: 240px;
        flex: 1 1 auto;
    }
    .exp-acc-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 17px;
        flex-shrink: 0;
        box-shadow: 0 4px 10px rgba(15, 23, 42, 0.14);
    }
    .exp-acc-title-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 7px;
    }
    .exp-acc-name {
        font-size: 1rem;
        font-weight: 800;
        color: #0f172a;
        letter-spacing: -0.2px;
    }
    .exp-acc-chip {
        font-size: 0.70rem;
        font-weight: 700;
        padding: 2px 9px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.85);
        color: #334155;
        border: 1px solid #cbd5e1;
    }
    .exp-acc-chip.chip-entries {
        background: #ffffff;
        color: #0f172a;
    }
    .exp-acc-sub {
        font-size: 0.74rem;
        color: #475569;
        margin-top: 3px;
    }
    .exp-acc-right {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .exp-kpi-box {
        min-width: 110px;
        padding: 6px 11px;
        border-radius: 10px;
        border: 1px solid #e2e8f0;
        background: rgba(255, 255, 255, 0.92);
        text-align: right;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .exp-kpi-box.kpi-debit {
        background: #fef2f2;
        border-color: #fca5a5;
    }
    .exp-kpi-box.kpi-credit {
        background: #ecfdf5;
        border-color: #86efac;
    }
    .exp-kpi-box.kpi-closing {
        background: #eff6ff;
        border-color: #93c5fd;
    }
    .exp-kpi-val {
        font-size: 0.85rem;
        font-weight: 800;
        line-height: 1.2;
    }
    .exp-kpi-lbl {
        font-size: 0.60rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        color: #475569;
    }
    .exp-acc-chevron {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        display: flex;
        align-items: center;
        justify-content: center;
        transition: transform 0.2s ease, background-color 0.15s ease, color 0.15s ease;
    }
    .exp-acc-card.is-open .exp-acc-chevron {
        transform: rotate(180deg);
        color: #ffffff;
    }

    .exp-theme-0 { border-left-color: #e11d48; }
    .exp-theme-0 .exp-acc-header { background: linear-gradient(95deg, #fff1f2 0%, #fff8f9 48%, #ffffff 100%); }
    .exp-theme-0 .exp-acc-icon { background: linear-gradient(135deg, #f43f5e 0%, #be123c 100%); }
    .exp-theme-0 .chip-entries { background: #ffe4e6; color: #9f1239; border-color: #fecdd3; }
    .exp-theme-0.is-open .exp-acc-chevron { background: #e11d48; border-color: #e11d48; }

    .exp-theme-1 { border-left-color: #4f46e5; }
    .exp-theme-1 .exp-acc-header { background: linear-gradient(95deg, #eef2ff 0%, #f8faff 48%, #ffffff 100%); }
    .exp-theme-1 .exp-acc-icon { background: linear-gradient(135deg, #6366f1 0%, #4338ca 100%); }
    .exp-theme-1 .chip-entries { background: #e0e7ff; color: #3730a3; border-color: #c7d2fe; }
    .exp-theme-1.is-open .exp-acc-chevron { background: #4f46e5; border-color: #4f46e5; }

    .exp-theme-2 { border-left-color: #d97706; }
    .exp-theme-2 .exp-acc-header { background: linear-gradient(95deg, #fffbeb 0%, #fefcf3 48%, #ffffff 100%); }
    .exp-theme-2 .exp-acc-icon { background: linear-gradient(135deg, #f59e0b 0%, #b45309 100%); }
    .exp-theme-2 .chip-entries { background: #fef3c7; color: #92400e; border-color: #fde68a; }
    .exp-theme-2.is-open .exp-acc-chevron { background: #d97706; border-color: #d97706; }

    .exp-theme-3 { border-left-color: #0284c7; }
    .exp-theme-3 .exp-acc-header { background: linear-gradient(95deg, #e0f2fe 0%, #f3faff 48%, #ffffff 100%); }
    .exp-theme-3 .exp-acc-icon { background: linear-gradient(135deg, #0ea5e9 0%, #0369a1 100%); }
    .exp-theme-3 .chip-entries { background: #bae6fd; color: #075985; border-color: #7dd3fc; }
    .exp-theme-3.is-open .exp-acc-chevron { background: #0284c7; border-color: #0284c7; }

    .exp-theme-4 { border-left-color: #7c3aed; }
    .exp-theme-4 .exp-acc-header { background: linear-gradient(95deg, #f5f3ff 0%, #faf9ff 48%, #ffffff 100%); }
    .exp-theme-4 .exp-acc-icon { background: linear-gradient(135deg, #8b5cf6 0%, #6d28d9 100%); }
    .exp-theme-4 .chip-entries { background: #ede9fe; color: #5b21b6; border-color: #ddd6fe; }
    .exp-theme-4.is-open .exp-acc-chevron { background: #7c3aed; border-color: #7c3aed; }

    .exp-theme-5 { border-left-color: #059669; }
    .exp-theme-5 .exp-acc-header { background: linear-gradient(95deg, #ecfdf5 0%, #f4fbf8 48%, #ffffff 100%); }
    .exp-theme-5 .exp-acc-icon { background: linear-gradient(135deg, #10b981 0%, #047857 100%); }
    .exp-theme-5 .chip-entries { background: #d1fae5; color: #065f46; border-color: #a7f3d0; }
    .exp-theme-5.is-open .exp-acc-chevron { background: #059669; border-color: #059669; }

    .exp-acc-body {
        display: none;
        border-top: 1px solid #e2e8f0;
        background: #f8fafc;
        padding: 14px 18px 16px 18px;
    }
    .exp-acc-inner-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        margin-bottom: 10px;
    }
    .exp-acc-table-wrap {
        max-height: 480px;
        overflow-y: auto;
        border: 1px solid #cbd5e1;
        border-radius: 10px;
        background: #ffffff;
    }
    .exp-acc-table thead th {
        position: sticky;
        top: 0;
        z-index: 5;
        background: #1e293b !important;
        color: #ffffff !important;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        border-bottom: 2px solid #334155;
        padding: 10px 12px;
        white-space: nowrap;
    }
    .exp-acc-table tbody td {
        font-size: 0.79rem;
        padding: 9px 12px;
        vertical-align: middle;
    }
</style>

<div class="sale-report-container">

    {{-- DESKTOP FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <form id="ledgerFormDesk">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-2 pb-2 border-bottom">
                    <div class="d-flex align-items-center me-3">
                        <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                            <i class="fas fa-receipt text-danger me-2"></i>Expense Ledger / Account Ledger
                        </span>
                    </div>

                    <div class="d-flex align-items-center me-auto flex-wrap" style="gap: 16px !important;">
                        <div class="d-flex align-items-center gap-1">
                            <label for="start_date_desk" class="sale-filter-label mb-0 ms-1 me-1">From Date:</label>
                            <input type="date" name="start_date" id="start_date_desk" class="form-control form-control-sm fw-bold startDateInput" value="{{ date('Y-m-01') }}" style="height: 32px; width: 140px; font-size: .78rem; border-radius: 6px;">
                        </div>
                        <div class="d-flex align-items-center gap-1">
                            <label for="end_date_desk" class="sale-filter-label mb-0 ms-2 me-1">To Date:</label>
                            <input type="date" name="end_date" id="end_date_desk" class="form-control form-control-sm fw-bold endDateInput" value="{{ date('Y-m-d') }}" style="height: 32px; width: 140px; font-size: .78rem; border-radius: 6px;">
                        </div>
                    </div>

                    <div class="d-flex align-items-center ms-auto" style="gap: 10px !important;">
                        <button type="button" class="btn btn-primary btn-sm px-3 fw-bold d-inline-flex align-items-center btnSearchTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                            <i class="fas fa-filter me-1"></i> Generate
                        </button>
                        <button type="button" class="btn btn-light border btn-sm px-3 fw-bold text-secondary d-inline-flex align-items-center btnResetTrigger" style="height: 32px; border-radius: 6px; font-size: .78rem; margin-right: 8px !important;">
                            <i class="fas fa-undo me-1"></i> Reset
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold d-inline-flex align-items-center btnPrintReport" style="height: 32px; border-radius: 6px; font-size: .78rem;">
                            <i class="fas fa-print me-1"></i> Print
                        </button>
                    </div>
                </div>

                <div class="row g-2">
                    <div class="col-md-7">
                        <label for="account_id_desk" class="sale-filter-label mb-1">Expense Account (Chart of Accounts):</label>
                        <select name="account_id" id="account_id_desk" class="form-select form-select-sm select2 accountSelect">
                            <option value="all" {{ (string)($selectedAccountId ?? 'all') === 'all' ? 'selected' : '' }}>All Expense Accounts (Collapsible Containers)</option>
                            @foreach ($expenseAccounts as $acc)
                                <option value="{{ $acc->id }}" {{ (string)($selectedAccountId ?? '') === (string)$acc->id ? 'selected' : '' }}>
                                    {{ $acc->title }}{{ $acc->account_code ? ' [' . $acc->account_code . ']' : '' }}{{ $acc->head_name ? ' — ' . $acc->head_name : '' }}{{ (int)$acc->status !== 1 ? ' (Inactive)' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label for="quick_filter_desk" class="sale-filter-label mb-1 d-block">Quick Date Filter:</label>
                        <select id="quick_filter_desk" class="form-control form-control-sm quickFilterSelect" style="height: 34px !important; font-size: .78rem; border-radius: 6px !important; border: 1px solid #cbd5e1 !important; background-color: #ffffff !important;">
                            <option value="monthly" selected>Monthly (This Month)</option>
                            <option value="daily">Daily (Today)</option>
                            <option value="weekly">Weekly (This Week)</option>
                            <option value="yearly">Yearly (This Year)</option>
                            <option value="all_time">All Time</option>
                            <option value="custom">Custom Range</option>
                        </select>
                    </div>
                </div>
            </form>
        </div>
    </div>

    {{-- MOBILE FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-3 no-print d-md-none mt-2" style="border-radius: 12px;">
        <div class="card-body p-3">
            <form id="ledgerFormMob">
                <div class="row g-2">
                    <div class="col-12 mb-1">
                        <span class="fw-bold text-dark fs-6">
                            <i class="fas fa-receipt text-danger me-2"></i>Expense Ledger
                        </span>
                    </div>

                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Expense Account</label>
                        <select name="account_id" class="form-select form-select-sm select2 accountSelect">
                            <option value="all" {{ (string)($selectedAccountId ?? 'all') === 'all' ? 'selected' : '' }}>All Expense Accounts</option>
                            @foreach ($expenseAccounts as $acc)
                                <option value="{{ $acc->id }}" {{ (string)($selectedAccountId ?? '') === (string)$acc->id ? 'selected' : '' }}>
                                    {{ $acc->title }}{{ $acc->account_code ? ' [' . $acc->account_code . ']' : '' }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">Quick Date Filter</label>
                        <select class="form-control form-control-sm quickFilterSelect" style="font-size: 11px; height: 34px !important; border-radius: 6px !important; border: 1px solid #cbd5e1 !important; background-color: #ffffff !important;">
                            <option value="monthly" selected>Monthly (This Month)</option>
                            <option value="daily">Daily (Today)</option>
                            <option value="weekly">Weekly (This Week)</option>
                            <option value="yearly">Yearly (This Year)</option>
                            <option value="all_time">All Time</option>
                            <option value="custom">Custom Range</option>
                        </select>
                    </div>

                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">From Date</label>
                        <input type="date" name="start_date" id="start_date_mob" class="form-control form-control-sm startDateInput" value="{{ date('Y-m-01') }}" style="font-size: 11px;">
                    </div>
                    <div class="col-6 mb-1">
                        <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">To Date</label>
                        <input type="date" name="end_date" id="end_date_mob" class="form-control form-control-sm endDateInput" value="{{ date('Y-m-d') }}" style="font-size: 11px;">
                    </div>

                    <div class="col-12 my-2">
                        <button type="button" class="btn btn-primary w-100 py-2 fw-bold rounded-3 shadow-sm btnSearchTrigger" style="background-color: #3b82f6; border-color: #3b82f6; font-size: 13px;">
                            <i class="fas fa-filter me-1"></i> Generate Report
                        </button>
                    </div>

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

    {{-- DESKTOP SUMMARY METRIC PILL BAR --}}
    <div class="card border-0 shadow-sm mb-2 d-none d-md-block no-print" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Account Name</div>
                    <div class="stat-val text-dark text-truncate" id="pillAccountName" title="All Expense Accounts">All Expense Accounts</div>
                </div>
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Opening Balance</div>
                    <div class="stat-val text-dark" id="pillOpeningBalance">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #fef2f2; border-color: #fca5a5;">
                    <div class="stat-label text-danger">Total Debit (Dr)</div>
                    <div class="stat-val text-danger" id="pillTotalDebit">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success">Total Credit (Cr)</div>
                    <div class="stat-val text-success" id="pillTotalCredit">Rs 0.00</div>
                </div>
                <div class="stat-pill" style="background: #f0f9ff; border-color: #bae6fd;">
                    <div class="stat-label text-primary">Closing Balance</div>
                    <div class="stat-val text-primary" id="pillClosingBalance">Rs 0.00</div>
                </div>
            </div>
        </div>
    </div>

    {{-- MOBILE SUMMARY METRIC GRID --}}
    <div class="row g-2 mb-3 d-md-none no-print px-1">
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-wallet text-muted me-1"></i>Opening</span>
                <div class="mob-metric-val text-dark mt-1" id="mobPillOpeningBalance">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-arrow-up text-danger me-1"></i>Total Debit</span>
                <div class="mob-metric-val text-danger mt-1" id="mobPillTotalDebit">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-arrow-down text-success me-1"></i>Total Credit</span>
                <div class="mob-metric-val text-success mt-1" id="mobPillTotalCredit">Rs 0.00</div>
            </div>
        </div>
        <div class="col-6 mb-1">
            <div class="mob-metric-card">
                <span class="mob-metric-label"><i class="fas fa-balance-scale text-primary me-1"></i>Closing</span>
                <div class="mob-metric-val text-primary mt-1" id="mobPillClosingBalance">Rs 0.00</div>
            </div>
        </div>
    </div>

    {{-- Loader --}}
    <div id="loader" style="display:none; text-align:center; padding: 20px;">
        <div class="spinner-border text-primary" role="status"></div>
        <div class="small text-muted mt-2">Generating Expense Ledger Report…</div>
    </div>

    <div id="ledgerBox" style="display:none;">
        {{-- Sub-Header --}}
        <div class="card border-0 shadow-sm mb-2 rounded-3 bg-white no-print">
            <div class="card-body p-3 d-flex justify-content-between align-items-center flex-wrap gap-2" id="ledgerHeader"></div>
        </div>

        {{-- Accordion / Account Ledger Section --}}
        <div id="expenseAccordionSection">
            <div class="exp-acc-toolbar no-print" id="expenseAccToolbar">
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1 fw-bold" id="expenseCountBadge" style="font-size: 0.78rem;">0 Accounts</span>
                    <div class="input-group input-group-sm" style="width: 260px;">
                        <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                        <input type="text" id="expenseCardSearchInput" class="form-control border-start-0" placeholder="Filter expense accounts by name...">
                    </div>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-light border fw-bold text-primary" id="btnExpandAllExpenses">
                        <i class="fas fa-angle-double-down me-1"></i> Expand All
                    </button>
                    <button type="button" class="btn btn-sm btn-light border fw-bold text-secondary" id="btnCollapseAllExpenses">
                        <i class="fas fa-angle-double-up me-1"></i> Collapse All
                    </button>
                </div>
            </div>

            <div id="expenseGroupsContainer" class="no-print"></div>
        </div>

        {{-- PRINT ONLY CONTAINER --}}
        <div class="d-none print-container" id="printContainerMain">
            <div style="text-align: center; margin-bottom: 15px;">
                <h2 style="font-weight: 900; margin: 0; font-size: 20px; text-transform: uppercase;">{{ \App\Models\Setting::get('company_name', config('app.name', 'Sony Business Management')) }}</h2>
                <p style="margin: 0; font-size: 11px;">{{ \App\Models\Setting::get('company_address', '') }}</p>
                <p style="margin: 0; font-size: 11px;">{{ \App\Models\Setting::get('company_phone', '') }}</p>
                <h5 id="printReportTitle" style="font-weight: 800; margin-top: 12px; margin-bottom: 5px; text-transform: uppercase;">EXPENSE LEDGER</h5>
            </div>

            <div style="display: flex; justify-content: space-between; margin-bottom: 12px; font-size: 11px;">
                <div style="font-weight: bold;">
                    Account : <span id="printAccountName" style="text-transform: uppercase; font-size: 12px;">ALL EXPENSE ACCOUNTS</span>
                </div>
                <div style="text-align: right; font-weight: bold;">
                    Period : <span id="printDateRangeVal">-</span> <br>
                    Currency : PKR <br>
                    Closing Balance : PKR <span id="printClosingVal">0.00</span>
                </div>
            </div>

            <div id="printGroupsContainer"></div>
        </div>
    </div>

</div>
@endsection

@section('js')
<script>
    $(document).ready(function() {
        let isSyncingAccount = false;

        if ($('.select2').length > 0) {
            $('.select2').select2({ width: '100%' });
        }

        // Sync inputs between desktop & mobile
        $('.startDateInput').on('change', function() {
            $('.startDateInput').val($(this).val());
            $('.quickFilterSelect').val('custom');
        });
        $('.endDateInput').on('change', function() {
            $('.endDateInput').val($(this).val());
            $('.quickFilterSelect').val('custom');
        });
        $('.accountSelect').on('change', function() {
            if (isSyncingAccount) return;
            isSyncingAccount = true;
            let val = $(this).val();
            $('.accountSelect').not(this).val(val).trigger('change');
            isSyncingAccount = false;
            loadLedger();
        });

        $('.quickFilterSelect').on('change', function() {
            let val = $(this).val();
            $('.quickFilterSelect').val(val);
            if (val === 'custom') return;

            let today = new Date();
            let start = new Date();
            let end = new Date();

            if (val === 'daily') {
                // today to today
            } else if (val === 'weekly') {
                let day = today.getDay();
                let diff = today.getDate() - day + (day === 0 ? -6 : 1);
                start.setDate(diff);
            } else if (val === 'monthly') {
                start.setDate(1);
            } else if (val === 'yearly') {
                start.setMonth(0, 1);
            } else if (val === 'all_time') {
                start = new Date(2000, 0, 1);
            }

            let formatDate = (d) => {
                let m = '' + (d.getMonth() + 1), day = '' + d.getDate(), y = d.getFullYear();
                if (m.length < 2) m = '0' + m;
                if (day.length < 2) day = '0' + day;
                return [y, m, day].join('-');
            };

            $('.startDateInput').val(formatDate(start));
            $('.endDateInput').val(formatDate(end));
            loadLedger();
        });

        $(document).on('click', '.btnSearchTrigger', function() {
            loadLedger();
        });

        $('.btnResetTrigger').on('click', function() {
            $('.startDateInput').val('{{ date("Y-m-01") }}');
            $('.endDateInput').val('{{ date("Y-m-d") }}');
            $('.quickFilterSelect').val('monthly');
            isSyncingAccount = true;
            $('.accountSelect').val('all').trigger('change');
            isSyncingAccount = false;
            loadLedger();
        });

        function fmtMoney(num) {
            return Number(num || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function formatDisplayDate(dateStr) {
            if (!dateStr) return '-';
            let parts = dateStr.split('-');
            if (parts.length !== 3) return dateStr;
            let months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
            let mIdx = parseInt(parts[1], 10) - 1;
            return parts[2] + '-' + (months[mIdx] || parts[1]) + '-' + parts[0];
        }

        function getBalanceMeta(bal, isCreditNormal) {
            let val = parseFloat(bal || 0);
            if (isCreditNormal) {
                return {
                    label: val >= 0 ? 'Cr' : 'Dr',
                    cls: val >= 0 ? 'balance-credit' : 'balance-debit'
                };
            }
            return {
                label: val >= 0 ? 'Dr' : 'Cr',
                cls: val >= 0 ? 'balance-debit' : 'balance-credit'
            };
        }

        function updateReportTitle(accountTitle) {
            let cleanName = String(accountTitle || 'Expense Ledger').replace(/[\/\\:*?"<>|]/g, ' ').replace(/\s+/g, ' ').trim();
            document.title = cleanName + ' - Expense Ledger';
        }

        $('.btnPrintReport').on('click', function() {
            if (window.currentExpenseLedgerResponse) {
                let start = $('.startDateInput').val() || '{{ date("Y-m-01") }}';
                let end = $('.endDateInput').val() || '{{ date("Y-m-d") }}';
                populateAllGroupsPrintLayout(window.currentExpenseLedgerResponse, window.currentExpenseLedgerResponse.account_groups || [], formatDisplayDate(start), formatDisplayDate(end));
            }
            window.print();
        });

        function loadLedger() {
            let accountId = $('#account_id_desk').is(':visible') ? $('#account_id_desk').val() : $('.accountSelect').val();
            let start = $('.startDateInput').val() || '{{ date("Y-m-01") }}';
            let end = $('.endDateInput').val() || '{{ date("Y-m-d") }}';

            if (start > end) {
                alert('From Date cannot be greater than To Date.');
                return;
            }

            $('#loader').show();
            $('#ledgerBox').hide();

            $.get("{{ route('report.expense.ledger.fetch') }}", {
                account_id: accountId || 'all',
                start_date: start,
                end_date: end
            }, function(res) {
                $('#loader').hide();
                $('#ledgerBox').show();
                window.currentExpenseLedgerResponse = res;

                let displayStart = formatDisplayDate(start);
                let displayEnd = formatDisplayDate(end);
                let accTitle = res.account ? res.account.title : 'All Expense Accounts';
                let accCode = (res.account && res.account.account_code) ? ` <span class="badge bg-light text-dark border font-monospace ms-1">${escapeHtml(res.account.account_code)}</span>` : '';

                updateReportTitle(accTitle);

                $('#ledgerHeader').html(`
                    <div class="w-100 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div>
                            <h6 class="fw-bold text-dark mb-0">
                                <i class="fas fa-receipt text-danger me-1"></i>
                                ${escapeHtml(accTitle)}${accCode}
                            </h6>
                            <small class="text-muted">Period: <strong>${displayStart}</strong> to <strong>${displayEnd}</strong></small>
                        </div>
                        <div>
                            <span class="badge bg-danger text-white p-2 shadow-sm font-monospace">Expense Account Ledger</span>
                        </div>
                    </div>
                `);

                renderExpenseGroupsView(res, displayStart, displayEnd);
            }).fail(function(xhr) {
                $('#loader').hide();
                let msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Error loading Expense Ledger data.';
                alert(msg);
            });
        }

        function renderExpenseGroupsView(res, displayStart, displayEnd) {
            let groups = Array.isArray(res.account_groups) ? res.account_groups : [];

            let grandOpening = parseFloat(res.opening_balance || 0);
            let grandDebit = parseFloat(res.total_debit || 0);
            let grandCredit = parseFloat(res.total_credit || 0);
            let grandClosing = parseFloat(res.closing_balance || 0);
            let accNameSummary = res.account ? res.account.title : 'All Expense Accounts';

            $('#pillAccountName').text(accNameSummary).attr('title', accNameSummary);
            $('#pillOpeningBalance, #mobPillOpeningBalance').text('Rs ' + fmtMoney(Math.abs(grandOpening)) + ' ' + (grandOpening >= 0 ? 'Dr' : 'Cr'));
            $('#pillTotalDebit, #mobPillTotalDebit').text('Rs ' + fmtMoney(grandDebit));
            $('#pillTotalCredit, #mobPillTotalCredit').text('Rs ' + fmtMoney(grandCredit));
            $('#pillClosingBalance, #mobPillClosingBalance').text('Rs ' + fmtMoney(Math.abs(grandClosing)) + ' ' + (grandClosing >= 0 ? 'Dr' : 'Cr'));

            $('#expenseCountBadge').text(groups.length + (groups.length === 1 ? ' Expense Account' : ' Expense Accounts'));
            $('#expenseAccToolbar').toggle(groups.length > 1 || res.mode === 'all');

            if (groups.length === 0) {
                $('#expenseGroupsContainer').html(`
                    <div class="card border-0 shadow-sm rounded-3 bg-white p-4 text-center text-muted">
                        <i class="fas fa-inbox fa-2x mb-2 opacity-50"></i>
                        <div class="fw-bold">No expense ledger records found for this period.</div>
                    </div>
                `);
                $('#printGroupsContainer').html('');
                return;
            }

            let autoExpand = (res.mode === 'single' || groups.length === 1);
            let cardsHtml = '';

            groups.forEach((g, idx) => {
                let acc = g.account || {};
                let accTitle = acc.title || 'Expense Account';
                let accCode = acc.account_code || '-';
                let headName = acc.head_name || 'Expense';
                let openBal = parseFloat(g.opening_balance || 0);
                let totDr = parseFloat(g.total_debit || 0);
                let totCr = parseFloat(g.total_credit || 0);
                let closeBal = parseFloat(g.closing_balance || 0);
                let isCrNormal = !!g.is_credit_normal;

                let openMeta = getBalanceMeta(openBal, isCrNormal);
                let closeMeta = getBalanceMeta(closeBal, isCrNormal);
                let inactiveBadge = (acc.status !== undefined && parseInt(acc.status, 10) !== 1)
                    ? `<span class="badge bg-secondary-subtle text-secondary border">Inactive</span>`
                    : '';

                cardsHtml += `
                    <div class="exp-acc-card exp-theme-${idx % 6} ${autoExpand ? 'is-open' : ''}" data-group-idx="${idx}" data-account-search="${escapeHtml((accTitle + ' ' + accCode + ' ' + headName).toLowerCase())}">
                        <div class="exp-acc-header">
                            <div class="exp-acc-left">
                                <div class="exp-acc-icon">
                                    <i class="fas fa-receipt"></i>
                                </div>
                                <div>
                                    <div class="exp-acc-title-row">
                                        <span class="exp-acc-name">${escapeHtml(accTitle)}</span>
                                        <span class="exp-acc-chip font-monospace">${escapeHtml(accCode)}</span>
                                        <span class="exp-acc-chip chip-entries">${g.entry_count || 0} ${(g.entry_count || 0) === 1 ? 'Entry' : 'Entries'}</span>
                                        <span class="exp-acc-chip">Opening: Rs ${fmtMoney(Math.abs(openBal))} ${openMeta.label}</span>
                                        ${inactiveBadge}
                                    </div>
                                    <div class="exp-acc-sub">Head: ${escapeHtml(headName)} &nbsp;|&nbsp; Type: ${escapeHtml(acc.type || 'Debit')}</div>
                                </div>
                            </div>
                            <div class="exp-acc-right">
                                <div class="exp-kpi-box kpi-debit">
                                    <div class="exp-kpi-val text-danger">Rs ${fmtMoney(totDr)}</div>
                                    <div class="exp-kpi-lbl">TOTAL DEBIT (DR)</div>
                                </div>
                                <div class="exp-kpi-box kpi-credit">
                                    <div class="exp-kpi-val text-success">Rs ${fmtMoney(totCr)}</div>
                                    <div class="exp-kpi-lbl">TOTAL CREDIT (CR)</div>
                                </div>
                                <div class="exp-kpi-box kpi-closing">
                                    <div class="exp-kpi-val ${closeMeta.cls}">Rs ${fmtMoney(Math.abs(closeBal))} <small style="font-size:0.72em;">${closeMeta.label}</small></div>
                                    <div class="exp-kpi-lbl">CLOSING BAL</div>
                                </div>
                                <button type="button" class="exp-acc-chevron" aria-label="Toggle expense account ledger">
                                    <i class="fas fa-chevron-down"></i>
                                </button>
                            </div>
                        </div>
                        <div class="exp-acc-body" style="${autoExpand ? 'display:block;' : 'display:none;'}">
                            <div class="exp-acc-inner-bar">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <button type="button" class="btn btn-sm btn-outline-secondary fw-semibold btn-print-single-expense" data-group-idx="${idx}" style="font-size: 0.74rem;">
                                        <i class="fas fa-print me-1"></i> Print Account Ledger
                                    </button>
                                </div>
                                <div class="input-group input-group-sm" style="width: 260px;">
                                    <span class="input-group-text bg-light border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                    <input type="text" class="form-control border-start-0 exp-inner-search" data-group-idx="${idx}" placeholder="Search voucher or narration...">
                                </div>
                            </div>

                            {{-- Desktop Table --}}
                            <div class="exp-acc-table-wrap d-none d-md-block">
                                <table class="table table-hover align-middle mb-0 exp-acc-table">
                                    <thead>
                                        <tr>
                                            <th class="text-center" style="width: 5%;">S.No</th>
                                            <th style="width: 10%;">Date</th>
                                            <th style="width: 14%;">Voucher No</th>
                                            <th style="width: 12%;">Voucher Type</th>
                                            <th>Description</th>
                                            <th class="text-end" style="width: 11%;">Debit</th>
                                            <th class="text-end" style="width: 11%;">Credit</th>
                                            <th class="text-end" style="width: 14%;">Running Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody id="expGroupTableBody_${idx}"></tbody>
                                </table>
                            </div>

                            {{-- Mobile Rows --}}
                            <div class="d-md-none" id="expGroupMobileBody_${idx}"></div>
                        </div>
                    </div>
                `;
            });

            $('#expenseGroupsContainer').html(cardsHtml);
            groups.forEach((g, idx) => renderGroupRows(idx, res));
            populateAllGroupsPrintLayout(res, groups, displayStart, displayEnd);
        }

        function renderGroupRows(idx, res) {
            let groups = (res && res.account_groups) ? res.account_groups : [];
            let g = groups[idx];
            if (!g) return;

            let isCrNormal = !!g.is_credit_normal;
            let searchQ = ($('.exp-inner-search[data-group-idx="' + idx + '"]').val() || '').toLowerCase().trim();
            let allTx = Array.isArray(g.transactions) ? g.transactions : [];
            let visibleTx = allTx.filter(t => {
                if (!searchQ) return true;
                let hay = ((t.date || '') + ' ' + (t.voucher_no || '') + ' ' + (t.description || '') + ' ' + (t.voucher_type || '')).toLowerCase();
                return hay.includes(searchQ);
            });

            let openBal = parseFloat(g.opening_balance || 0);
            let openMeta = getBalanceMeta(openBal, isCrNormal);

            let deskHtml = `
                <tr class="bg-light fw-bold">
                    <td class="text-center text-muted">-</td>
                    <td class="text-nowrap text-muted">-</td>
                    <td>-</td>
                    <td>-</td>
                    <td>Opening Balance (B/F)</td>
                    <td class="text-end">-</td>
                    <td class="text-end">-</td>
                    <td class="text-end ${openMeta.cls}">Rs ${fmtMoney(Math.abs(openBal))} <small class="text-muted">${openMeta.label}</small></td>
                </tr>
            `;

            let mobHtml = `
                <div class="mob-card p-2 mb-2 bg-light">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong class="text-dark" style="font-size: 12px;">Opening Balance (B/F)</strong>
                        <strong class="${openMeta.cls}" style="font-size: 12.5px;">Rs ${fmtMoney(Math.abs(openBal))} <small>${openMeta.label}</small></strong>
                    </div>
                </div>
            `;

            if (visibleTx.length === 0) {
                deskHtml += `
                    <tr>
                        <td colspan="8" class="text-center text-muted py-3">No journal entries or vouchers found for this period.</td>
                    </tr>
                `;
                mobHtml += `<div class="text-center text-muted py-3 small">No journal entries or vouchers found for this period.</div>`;
            }

            visibleTx.forEach((t, rIdx) => {
                let debit = t.debit && t.debit > 0 ? parseFloat(t.debit) : 0;
                let credit = t.credit && t.credit > 0 ? parseFloat(t.credit) : 0;
                let bal = parseFloat(t.balance || 0);
                let meta = getBalanceMeta(bal, isCrNormal);
                let sno = t.sno || (rIdx + 1);

                let voucherBadge = t.voucher_url
                    ? `<a href="${t.voucher_url}" target="_blank" class="badge bg-primary-subtle text-primary border border-primary-subtle font-monospace text-decoration-none py-1 px-2 shadow-sm" title="View & Print Voucher"><i class="fas fa-file-invoice me-1"></i>${escapeHtml(t.voucher_no)} <i class="fas fa-external-link-alt ms-1" style="font-size: 8.5px;"></i></a>`
                    : `<span class="badge bg-light text-dark border font-monospace">${escapeHtml(t.voucher_no || '-')}</span>`;

                let typeBadge = `<span class="badge bg-secondary-subtle text-secondary border">${escapeHtml(t.voucher_type || 'Journal Entry')}</span>`;

                deskHtml += `
                    <tr>
                        <td class="text-center text-muted fw-semibold">${sno}</td>
                        <td class="text-nowrap small">${escapeHtml(t.date)}</td>
                        <td>${voucherBadge}</td>
                        <td>${typeBadge}</td>
                        <td>${escapeHtml(t.description || '-')}</td>
                        <td class="text-end text-danger fw-semibold">${debit > 0 ? 'Rs ' + fmtMoney(debit) : '-'}</td>
                        <td class="text-end text-success fw-semibold">${credit > 0 ? 'Rs ' + fmtMoney(credit) : '-'}</td>
                        <td class="text-end fw-bold ${meta.cls}">Rs ${fmtMoney(Math.abs(bal))} <small class="text-muted" style="font-size:0.75em;">${meta.label}</small></td>
                    </tr>
                `;

                mobHtml += `
                    <div class="mob-card p-2 mb-2">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <div><span class="badge bg-dark me-1">#${sno}</span>${voucherBadge} ${typeBadge}</div>
                            <small class="text-muted" style="font-size: 10.5px;">${escapeHtml(t.date)}</small>
                        </div>
                        <div class="mb-1">
                            <small class="text-dark d-block" style="font-size: 11.5px;">${escapeHtml(t.description || '-')}</small>
                        </div>
                        <div class="border-top pt-2 mt-1">
                            <div class="row g-1 text-center" style="font-size: 11px;">
                                <div class="col-4 border-end">
                                    <span class="text-muted d-block" style="font-size: 10px;">Debit</span>
                                    <strong class="text-danger">${debit > 0 ? 'Rs ' + fmtMoney(debit) : '-'}</strong>
                                </div>
                                <div class="col-4 border-end">
                                    <span class="text-muted d-block" style="font-size: 10px;">Credit</span>
                                    <strong class="text-success">${credit > 0 ? 'Rs ' + fmtMoney(credit) : '-'}</strong>
                                </div>
                                <div class="col-4">
                                    <span class="text-muted d-block" style="font-size: 10px;">Balance</span>
                                    <strong class="${meta.cls}">Rs ${fmtMoney(Math.abs(bal))} <small>${meta.label}</small></strong>
                                </div>
                            </div>
                        </div>
                    </div>
                `;
            });

            let closeBal = parseFloat(g.closing_balance || 0);
            let closeMeta = getBalanceMeta(closeBal, isCrNormal);
            deskHtml += `
                <tr class="fw-bold bg-light">
                    <td colspan="5" class="text-end text-dark">Account Totals:</td>
                    <td class="text-end text-danger">Rs ${fmtMoney(g.total_debit)}</td>
                    <td class="text-end text-success">Rs ${fmtMoney(g.total_credit)}</td>
                    <td class="text-end ${closeMeta.cls}">Rs ${fmtMoney(Math.abs(closeBal))} <small class="text-muted" style="font-size:0.75em;">${closeMeta.label}</small></td>
                </tr>
            `;

            $('#expGroupTableBody_' + idx).html(deskHtml);
            $('#expGroupMobileBody_' + idx).html(mobHtml);
        }

        function populateAllGroupsPrintLayout(res, groups, displayStart, displayEnd) {
            $('#printReportTitle').text('EXPENSE LEDGER');
            $('#printAccountName').text(groups.length === 1 ? (groups[0].account?.title || 'EXPENSE ACCOUNT') : ('ALL EXPENSE ACCOUNTS (' + groups.length + ')'));
            $('#printDateRangeVal').text(displayStart + ' to ' + displayEnd);

            let grandClosing = groups.reduce((s, g) => s + parseFloat(g.closing_balance || 0), 0);
            $('#printClosingVal').text(fmtMoney(Math.abs(grandClosing)) + ' ' + (grandClosing >= 0 ? 'Dr' : 'Cr'));

            let html = '';
            groups.forEach(g => {
                html += buildSingleGroupPrintHtml(g);
            });
            $('#printGroupsContainer').html(html);
        }

        function buildSingleGroupPrintHtml(g) {
            let acc = g.account || {};
            let accTitle = acc.title || 'Expense Account';
            let accCode = acc.account_code ? ` (${acc.account_code})` : '';
            let isCrNormal = !!g.is_credit_normal;
            let openBal = parseFloat(g.opening_balance || 0);
            let closeBal = parseFloat(g.closing_balance || 0);
            let openMeta = getBalanceMeta(openBal, isCrNormal);
            let closeMeta = getBalanceMeta(closeBal, isCrNormal);

            let rows = `
                <thead>
                    <tr>
                        <th style="width: 5%;">S.No</th>
                        <th class="text-left" style="width: 10%;">Date</th>
                        <th class="text-left" style="width: 14%;">Voucher No</th>
                        <th class="text-left" style="width: 13%;">Voucher Type</th>
                        <th class="text-left">Description</th>
                        <th class="text-right" style="width: 11%;">Debit</th>
                        <th class="text-right" style="width: 11%;">Credit</th>
                        <th class="text-right" style="width: 14%;">Running Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>-</td>
                        <td class="text-left fw-bold">-</td>
                        <td class="text-left fw-bold">-</td>
                        <td class="text-left fw-bold">-</td>
                        <td class="text-left fw-bold">Opening Balance (B/F)</td>
                        <td class="text-right fw-bold">-</td>
                        <td class="text-right fw-bold">-</td>
                        <td class="text-right fw-bold">${fmtMoney(Math.abs(openBal))} ${openMeta.label}</td>
                    </tr>
            `;

            (g.transactions || []).forEach((t, i) => {
                let debit = t.debit && t.debit > 0 ? parseFloat(t.debit) : 0;
                let credit = t.credit && t.credit > 0 ? parseFloat(t.credit) : 0;
                let bal = parseFloat(t.balance || 0);
                let meta = getBalanceMeta(bal, isCrNormal);

                rows += `
                    <tr>
                        <td>${t.sno || (i + 1)}</td>
                        <td class="text-left">${escapeHtml(t.date || '-')}</td>
                        <td class="text-left font-monospace">${escapeHtml(t.voucher_no || '-')}</td>
                        <td class="text-left">${escapeHtml(t.voucher_type || 'Journal Entry')}</td>
                        <td class="text-left">${escapeHtml(t.description || '-')}</td>
                        <td class="text-right">${debit > 0 ? fmtMoney(debit) : '-'}</td>
                        <td class="text-right">${credit > 0 ? fmtMoney(credit) : '-'}</td>
                        <td class="text-right">${fmtMoney(Math.abs(bal))} ${meta.label}</td>
                    </tr>
                `;
            });

            rows += `
                    <tr>
                        <td colspan="5" class="text-right fw-bold">Total:</td>
                        <td class="text-right fw-bold">${fmtMoney(g.total_debit)}</td>
                        <td class="text-right fw-bold">${fmtMoney(g.total_credit)}</td>
                        <td class="text-right fw-bold">${fmtMoney(Math.abs(closeBal))} ${closeMeta.label}</td>
                    </tr>
                </tbody>
            `;

            return `
                <div style="margin-bottom: 18px; page-break-inside: avoid;">
                    <div style="font-weight: 800; font-size: 13px; border-bottom: 1px solid #000; padding-bottom: 3px; margin-bottom: 4px; display: flex; justify-content: space-between;">
                        <span>${escapeHtml(accTitle + accCode)}</span>
                        <span>Closing: PKR ${fmtMoney(Math.abs(closeBal))} ${closeMeta.label}</span>
                    </div>
                    <table class="print-table">${rows}</table>
                </div>
            `;
        }

        $(document).on('click', '.exp-acc-header', function() {
            let $card = $(this).closest('.exp-acc-card');
            let $body = $card.find('> .exp-acc-body');
            $card.toggleClass('is-open');
            $body.slideToggle(180);
        });

        $(document).on('click', '#btnExpandAllExpenses', function() {
            $('#expenseGroupsContainer .exp-acc-card:visible').each(function() {
                $(this).addClass('is-open').find('> .exp-acc-body').slideDown(150);
            });
        });

        $(document).on('click', '#btnCollapseAllExpenses', function() {
            $('#expenseGroupsContainer .exp-acc-card').each(function() {
                $(this).removeClass('is-open').find('> .exp-acc-body').slideUp(150);
            });
        });

        $(document).on('input', '#expenseCardSearchInput', function() {
            let q = ($(this).val() || '').toLowerCase().trim();
            let visibleCount = 0;
            $('#expenseGroupsContainer .exp-acc-card').each(function() {
                let hay = $(this).data('account-search') || '';
                let match = !q || hay.includes(q);
                $(this).toggle(match);
                if (match) visibleCount++;
            });
            $('#expenseCountBadge').text(visibleCount + (visibleCount === 1 ? ' Expense Account' : ' Expense Accounts'));
        });

        $(document).on('input', '.exp-inner-search', function() {
            let idx = $(this).data('group-idx');
            if (window.currentExpenseLedgerResponse) {
                renderGroupRows(idx, window.currentExpenseLedgerResponse);
            }
        });

        $(document).on('click', '.btn-print-single-expense', function(e) {
            e.stopPropagation();
            let idx = $(this).data('group-idx');
            let res = window.currentExpenseLedgerResponse;
            if (!res || !res.account_groups || !res.account_groups[idx]) return;
            let g = res.account_groups[idx];
            $('#printAccountName').text(g.account?.title || 'EXPENSE ACCOUNT');
            let closeBal = parseFloat(g.closing_balance || 0);
            $('#printClosingVal').text(fmtMoney(Math.abs(closeBal)) + ' ' + (closeBal >= 0 ? 'Dr' : 'Cr'));
            $('#printGroupsContainer').html(buildSingleGroupPrintHtml(g));
            updateReportTitle(g.account?.title);
            window.print();
            setTimeout(function() {
                let start = $('.startDateInput').val() || '{{ date("Y-m-01") }}';
                let end = $('.endDateInput').val() || '{{ date("Y-m-d") }}';
                populateAllGroupsPrintLayout(res, res.account_groups, formatDisplayDate(start), formatDisplayDate(end));
            }, 500);
        });

        // Initial load
        loadLedger();
    });
</script>
@endsection
