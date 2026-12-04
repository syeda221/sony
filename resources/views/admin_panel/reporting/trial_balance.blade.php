@extends('admin_panel.layout.app')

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
        gap: 8px;
        overflow-x: auto;
        white-space: nowrap;
    }
    .stat-pill {
        flex: 1 1 0px;
        padding: 8px 12px;
        border-radius: 10px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        text-align: center;
        box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    }
    .stat-pill .stat-label {
        font-size: .62rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 2px;
    }
    .stat-pill .stat-val {
        font-size: .95rem;
        font-weight: 800;
        line-height: 1.2;
    }
    .tb-table-wrap {
        max-height: calc(100vh - 280px);
        min-height: 360px;
        overflow-y: auto;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #ffffff;
    }
    .tb-table {
        font-size: .82rem;
        margin-bottom: 0;
    }
    .tb-table thead th {
        position: sticky;
        top: 0;
        z-index: 10;
        background-color: #1e293b !important;
        color: #ffffff !important;
        font-size: .76rem;
        font-weight: 700;
        padding: 10px 12px;
        border-bottom: 2px solid #334155;
        white-space: nowrap;
    }
    .tb-table tfoot td {
        position: sticky;
        bottom: 0;
        z-index: 9;
        background-color: #f8fafc !important;
        font-weight: 800;
        border-top: 2px solid #94a3b8;
    }
    .print-only-header {
        display: none;
    }
    @media print {
        body { background: #ffffff !important; font-size: 11px; }
        .no-print, header, .sidebar, .navbar, footer { display: none !important; }
        .sale-report-container { padding: 0 !important; background: #fff !important; min-height: auto !important; }
        .tb-table-wrap { max-height: none !important; overflow: visible !important; border: none !important; }
        .print-only-header { display: block !important; text-align: center; margin-bottom: 12px; }
        .card { border: none !important; box-shadow: none !important; }
    }
</style>

<div class="sale-report-container">

    {{-- Print Only Header --}}
    <div class="print-only-header">
        <h4 class="fw-bold mb-1">{{ \App\Models\Setting::get('company_name', config('app.name', 'Sony Business Management')) }}</h4>
        <h5 class="fw-bold text-uppercase mb-1">Trial Balance</h5>
        <div class="text-muted small" id="printPeriodText"></div>
    </div>

    {{-- DESKTOP FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-none d-md-block" style="border-radius: 10px;">
        <div class="card-body py-2 px-3">
            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                <div class="d-flex align-items-center me-2">
                    <span class="fw-bold text-dark fs-6 text-nowrap" style="letter-spacing: -0.2px;">
                        <i class="fa-solid fa-scale-balanced text-primary me-2"></i>Trial Balance Report
                    </span>
                </div>

                <div class="d-flex align-items-center flex-wrap gap-2">
                    <div class="d-flex align-items-center">
                        <label class="sale-filter-label">From Date:</label>
                        <input type="date" id="tbFromDate" class="form-control form-control-sm" value="{{ date('Y-m-01') }}" style="height: 34px; font-size: .78rem; border-radius: 6px; border: 1px solid #cbd5e1; width: 145px;">
                    </div>

                    <div class="d-flex align-items-center">
                        <label class="sale-filter-label">To Date:</label>
                        <input type="date" id="tbToDate" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" style="height: 34px; font-size: .78rem; border-radius: 6px; border: 1px solid #cbd5e1; width: 145px;">
                    </div>

                    <button type="button" class="btn btn-primary btn-sm px-3 fw-bold btnGenerateReport" style="height: 34px; border-radius: 6px; font-size: .78rem;">
                        <i class="fas fa-sync-alt me-1"></i> Generate Report
                    </button>
                </div>

                <div class="d-flex align-items-center ms-auto gap-2">
                    <button type="button" class="btn btn-outline-success btn-sm px-3 fw-bold btnExportExcel" style="height: 34px; border-radius: 6px; font-size: .78rem;">
                        <i class="fas fa-file-excel me-1"></i> Excel
                    </button>
                    <button type="button" class="btn btn-outline-danger btn-sm px-3 fw-bold btnExportPdf" style="height: 34px; border-radius: 6px; font-size: .78rem;">
                        <i class="fas fa-file-pdf me-1"></i> PDF
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3 fw-bold btnPrintReport" style="height: 34px; border-radius: 6px; font-size: .78rem;">
                        <i class="fas fa-print me-1"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- MOBILE FILTER HEADER CARD --}}
    <div class="card border-0 shadow-sm mb-2 no-print d-md-none" style="border-radius: 10px;">
        <div class="card-body p-3">
            <div class="fw-bold text-dark fs-6 mb-2">
                <i class="fa-solid fa-scale-balanced text-primary me-2"></i>Trial Balance Report
            </div>
            <div class="row g-2">
                <div class="col-6">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">From Date</label>
                    <input type="date" id="tbFromDateMob" class="form-control form-control-sm" value="{{ date('Y-m-01') }}">
                </div>
                <div class="col-6">
                    <label class="form-label mb-1 fw-bold text-secondary" style="font-size: 11px;">To Date</label>
                    <input type="date" id="tbToDateMob" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                </div>
                <div class="col-12">
                    <button type="button" class="btn btn-primary btn-sm w-100 fw-bold btnGenerateReportMob">
                        <i class="fas fa-sync-alt me-1"></i> Generate Report
                    </button>
                </div>
                <div class="col-4">
                    <button type="button" class="btn btn-outline-success btn-sm w-100 fw-bold btnExportExcel">Excel</button>
                </div>
                <div class="col-4">
                    <button type="button" class="btn btn-outline-danger btn-sm w-100 fw-bold btnExportPdf">PDF</button>
                </div>
                <div class="col-4">
                    <button type="button" class="btn btn-outline-secondary btn-sm w-100 fw-bold btnPrintReport">Print</button>
                </div>
            </div>
        </div>
    </div>

    {{-- SUMMARY PILLS --}}
    <div class="card border-0 shadow-sm mb-2" style="border-radius: 10px; background: #ffffff;">
        <div class="card-body p-2">
            <div class="summary-pill-bar">
                <div class="stat-pill" style="background: #f8fafc; border-color: #cbd5e1;">
                    <div class="stat-label text-muted">Total Accounts</div>
                    <div class="stat-val text-dark" id="pillTotalAccounts">0</div>
                </div>
                <div class="stat-pill" style="background: #f0fdf4; border-color: #86efac;">
                    <div class="stat-label text-success">Total Debit</div>
                    <div class="stat-val text-success" id="pillTotalDebit">0.00</div>
                </div>
                <div class="stat-pill" style="background: #eff6ff; border-color: #93c5fd;">
                    <div class="stat-label text-primary">Total Credit</div>
                    <div class="stat-val text-primary" id="pillTotalCredit">0.00</div>
                </div>
                <div class="stat-pill" style="background: #fffbeb; border-color: #fcd34d;">
                    <div class="stat-label text-warning" style="color: #b45309 !important;">Difference (Dr - Cr)</div>
                    <div class="stat-val" id="pillDifference">0.00</div>
                </div>
            </div>
        </div>
    </div>

    {{-- ERROR ALERT --}}
    <div id="tbErrorBox" class="alert alert-danger py-2 px-3 d-none mb-2" style="font-size: .82rem;"></div>

    {{-- TRIAL BALANCE TABLE --}}
    <div class="card border-0 shadow-sm rounded-3 bg-white">
        <div class="card-body p-0">
            <div class="tb-table-wrap">
                <table class="table table-bordered table-hover align-middle mb-0 tb-table" id="trialBalanceTable">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 70px;">S.No</th>
                            <th>Account Name</th>
                            <th class="text-end" style="width: 190px;">Debit</th>
                            <th class="text-end" style="width: 190px;">Credit</th>
                        </tr>
                    </thead>
                    <tbody id="trialBalanceBody">
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">
                                <i class="fas fa-spinner fa-spin me-1"></i> Loading Trial Balance...
                            </td>
                        </tr>
                    </tbody>
                    <tfoot id="trialBalanceFoot">
                        <tr>
                            <td colspan="2" class="text-end text-dark">Total</td>
                            <td class="text-end text-success" id="footTotalDebit">0.00</td>
                            <td class="text-end text-primary" id="footTotalCredit">0.00</td>
                        </tr>
                        <tr>
                            <td colspan="2" class="text-end text-dark">Difference (Total Debit - Total Credit)</td>
                            <td colspan="2" class="text-end" id="footDifference">0.00</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    </div>

</div>
@endsection

@section('js')
<script>
$(document).ready(function () {
    let lastReportData = null;

    function fmt(num) {
        return Number(num || 0).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function escapeHtml(text) {
        return $('<div>').text(text ?? '').html();
    }

    function loadTrialBalance(fromDate, toDate) {
        $('#tbErrorBox').addClass('d-none').text('');
        $('#trialBalanceBody').html('<tr><td colspan="4" class="text-center text-muted py-4"><i class="fas fa-spinner fa-spin me-1"></i> Loading Trial Balance...</td></tr>');

        $.get("{{ route('report.trial_balance.fetch') }}", {
            from_date: fromDate,
            to_date: toDate
        })
        .done(function (res) {
            lastReportData = res;
            $('#printPeriodText').text('Period: ' + res.from_date + ' to ' + res.to_date);

            let rows = res.rows || [];
            if (rows.length === 0) {
                $('#trialBalanceBody').html('<tr><td colspan="4" class="text-center text-muted py-4">No posted account balances found for the selected period.</td></tr>');
            } else {
                let html = '';
                rows.forEach(function (r) {
                    let drText = r.debit > 0 ? fmt(r.debit) : '-';
                    let crText = r.credit > 0 ? fmt(r.credit) : '-';
                    html += '<tr>' +
                        '<td class="text-center text-muted fw-bold">' + r.sno + '</td>' +
                        '<td class="fw-semibold text-dark">' + escapeHtml(r.account_name) + '</td>' +
                        '<td class="text-end fw-semibold ' + (r.debit > 0 ? 'text-success' : 'text-muted') + '">' + drText + '</td>' +
                        '<td class="text-end fw-semibold ' + (r.credit > 0 ? 'text-primary' : 'text-muted') + '">' + crText + '</td>' +
                        '</tr>';
                });
                $('#trialBalanceBody').html(html);
            }

            $('#pillTotalAccounts').text(rows.length);
            $('#pillTotalDebit, #footTotalDebit').text(fmt(res.total_debit));
            $('#pillTotalCredit, #footTotalCredit').text(fmt(res.total_credit));

            let diffBadge = res.is_balanced
                ? '<span class="badge bg-success text-white ms-1">Balanced</span>'
                : '<span class="badge bg-danger text-white ms-1">Out of Balance</span>';

            $('#pillDifference').html(fmt(res.difference) + ' ' + diffBadge);
            $('#footDifference').html('<span class="' + (res.is_balanced ? 'text-success' : 'text-danger') + '">' + fmt(res.difference) + '</span> ' + diffBadge);
        })
        .fail(function (xhr) {
            let msg = (xhr.responseJSON && xhr.responseJSON.error) ? xhr.responseJSON.error : 'Failed to load Trial Balance report.';
            $('#tbErrorBox').removeClass('d-none').text(msg);
            $('#trialBalanceBody').html('<tr><td colspan="4" class="text-center text-danger py-4">' + escapeHtml(msg) + '</td></tr>');
        });
    }

    $('.btnGenerateReport').on('click', function () {
        let fromDate = $('#tbFromDate').val();
        let toDate = $('#tbToDate').val();
        $('#tbFromDateMob').val(fromDate);
        $('#tbToDateMob').val(toDate);
        loadTrialBalance(fromDate, toDate);
    });

    $('.btnGenerateReportMob').on('click', function () {
        let fromDate = $('#tbFromDateMob').val();
        let toDate = $('#tbToDateMob').val();
        $('#tbFromDate').val(fromDate);
        $('#tbToDate').val(toDate);
        loadTrialBalance(fromDate, toDate);
    });

    $('.btnPrintReport').on('click', function () {
        window.print();
    });

    $('.btnExportPdf').on('click', function () {
        let fromDate = $('#tbFromDate').val();
        let toDate = $('#tbToDate').val();
        let url = "{{ route('report.trial_balance.pdf') }}" + '?from_date=' + encodeURIComponent(fromDate) + '&to_date=' + encodeURIComponent(toDate);
        window.location.href = url;
    });

    $('.btnExportExcel').on('click', function () {
        if (!lastReportData) return;

        let csv = [];
        csv.push(['"S.No"', '"Account Name"', '"Debit"', '"Credit"'].join(','));

        (lastReportData.rows || []).forEach(function (r) {
            csv.push([
                '"' + r.sno + '"',
                '"' + String(r.account_name || '').replace(/"/g, '""') + '"',
                '"' + (r.debit > 0 ? Number(r.debit).toFixed(2) : '0.00') + '"',
                '"' + (r.credit > 0 ? Number(r.credit).toFixed(2) : '0.00') + '"'
            ].join(','));
        });

        csv.push(['""', '"Total"', '"' + Number(lastReportData.total_debit).toFixed(2) + '"', '"' + Number(lastReportData.total_credit).toFixed(2) + '"'].join(','));
        csv.push(['""', '"Difference (Total Debit - Total Credit)"', '"' + Number(lastReportData.difference).toFixed(2) + '"', '""'].join(','));

        let blob = new Blob([csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
        let link = document.createElement('a');
        link.href = URL.createObjectURL(blob);
        link.download = 'Trial_Balance_' + lastReportData.from_date + '_to_' + lastReportData.to_date + '.csv';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    });

    // Initial load
    loadTrialBalance($('#tbFromDate').val(), $('#tbToDate').val());
});
</script>
@endsection
