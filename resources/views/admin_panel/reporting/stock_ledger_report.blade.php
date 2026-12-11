@extends('admin_panel.layout.app')

@section('content')
<style>
    .ledger-page { background:#f8fafc; min-height:calc(100vh - 80px); padding:18px; }
    .ledger-title { font-size:1.05rem; font-weight:800; color:#1e293b; margin-bottom:14px; display:flex; align-items:center; gap:8px; }
    .filter-card { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:14px 16px; margin-bottom:14px; box-shadow:0 1px 3px rgba(0,0,0,.05); }
    .ledger-label { font-size:.68rem; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:#64748b; margin-bottom:3px; display:block; }
    .ledger-input { width:100%; height:36px; border:1px solid #e2e8f0; border-radius:7px; font-size:.82rem; padding:0 9px; background:#fff; outline:none; }
    .ledger-input:focus { border-color:#4f46e5; }
    .pills { display:flex; gap:10px; flex-wrap:wrap; margin-bottom:14px; }
    .pill { flex:1 1 130px; background:#fff; border:1px solid #e2e8f0; border-radius:10px; padding:8px 12px; }
    .pill .k { font-size:.6rem; font-weight:700; text-transform:uppercase; letter-spacing:.4px; color:#64748b; }
    .pill .v { font-size:1rem; font-weight:800; color:#1e293b; }

    .ledger-group { background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:12px 14px; margin-bottom:14px; box-shadow:0 1px 3px rgba(0,0,0,.04); }
    .group-head { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:8px; border-bottom:2px solid #334155; padding-bottom:5px; margin-bottom:6px; }
    .group-head h5 { font-size:.95rem; font-weight:800; margin:0; color:#0f172a; }
    .group-head h5 code { font-size:.78rem; border:1px solid #cbd5e1; border-radius:4px; padding:1px 5px; background:#f8fafc; }
    .group-meta { font-size:.74rem; color:#475569; }
    .group-meta b { color:#0f172a; }

    .ledger-table { width:100%; border-collapse:collapse; font-size:.78rem; }
    .ledger-table th { background:#e9ecef; border:1px solid #cbd5e1; padding:5px 6px; text-transform:uppercase; font-size:.66rem; letter-spacing:.3px; text-align:left; white-space:nowrap; }
    .ledger-table td { border:1px solid #d1d5db; padding:4px 6px; vertical-align:middle; }
    .ledger-table tfoot td { font-weight:800; background:#f3f4f6; }
    .ledger-table .r { text-align:right; }
    .ledger-table .c { text-align:center; }
    .ledger-table .nw { white-space:nowrap; }
    .in-qty { color:#047857; font-weight:700; }
    .in-qty.zero { color:#9ca3af; font-weight:400; }
    .out-qty { color:#b91c1c; font-weight:700; }
    .out-qty.zero { color:#9ca3af; font-weight:400; }
    .type-pill { display:inline-block; padding:1px 7px; border-radius:10px; font-size:.64rem; font-weight:800; letter-spacing:.3px; }
    .type-pill.PI { background:#d1fae5; color:#065f46; }
    .type-pill.SI { background:#fee2e2; color:#991b1b; }
    .type-pill.PR { background:#fef3c7; color:#92400e; }
    .type-pill.SR { background:#e0f2fe; color:#075985; }
    .opening-row { background:#fffbeb !important; font-style:italic; }
    .empty-msg { text-align:center; padding:26px; color:#94a3b8; font-size:.85rem; }

    @media print { .no-print { display:none !important; } }
</style>

<div class="ledger-page">
    <div class="ledger-title no-print">
        <i class="fas fa-right-left text-primary"></i> Item Stock Ledger (In / Out)
    </div>

    {{-- FILTERS --}}
    <div class="filter-card no-print">
        <div class="row g-2">
            <div class="col-6 col-md-2">
                <label class="ledger-label">Start Date</label>
                <input type="date" id="ledger_start" class="ledger-input" value="{{ $defaultStartDate ?? date('Y-01-01') }}">
            </div>
            <div class="col-6 col-md-2">
                <label class="ledger-label">End Date</label>
                <input type="date" id="ledger_end" class="ledger-input" value="{{ date('Y-m-d') }}">
            </div>
            <div class="col-12 col-md-2">
                <label class="ledger-label">Model / Item</label>
                <select id="ledger_item" class="ledger-input">
                    <option value="all">All Items</option>
                    @foreach($products as $p)
                        <option value="{{ $p->id }}">{{ $p->item_code ? $p->item_code.' — ' : '' }}{{ $p->item_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="ledger-label">Vendor</label>
                <select id="ledger_vendor" class="ledger-input">
                    <option value="all">All Vendors</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}">{{ $v->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="ledger-label">Customer</label>
                <select id="ledger_customer" class="ledger-input">
                    <option value="all">All Customers</option>
                    @foreach($customers as $c)
                        <option value="{{ $c->id }}">{{ $c->customer_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="ledger-label">Movement Type</label>
                <select id="ledger_type" class="ledger-input">
                    <option value="all">All (In &amp; Out)</option>
                    <option value="in">IN Only</option>
                    <option value="out">OUT Only</option>
                </select>
            </div>

            <div class="col-12 d-flex align-items-end gap-2" style="margin-top:4px;">
                <button type="button" class="btn btn-primary btn-sm px-3 fw-bold ledger-search" style="height:34px;border-radius:7px;"><i class="fas fa-filter me-1"></i> Search</button>
                <button type="button" class="btn btn-light border btn-sm px-3 fw-bold ledger-reset" style="height:34px;border-radius:7px;"><i class="fas fa-undo me-1"></i> Reset</button>
                <button type="button" class="btn btn-outline-danger btn-sm px-3 fw-bold ledger-csv" style="height:34px;border-radius:7px;"><i class="fas fa-file-csv me-1"></i> CSV</button>
                <button type="button" class="btn btn-outline-dark btn-sm px-3 fw-bold ledger-print" style="height:34px;border-radius:7px;"><i class="fas fa-print me-1"></i> Print</button>
            </div>
        </div>
    </div>

    {{-- SUMMARY --}}
    <div class="pills no-print">
        <div class="pill"><div class="k">Total IN</div><div class="v in-qty" id="pillIn">0</div></div>
        <div class="pill"><div class="k">Total OUT</div><div class="v out-qty" id="pillOut">0</div></div>
        <div class="pill"><div class="k">Net Movement</div><div class="v" id="pillNet">0</div></div>
        <div class="pill"><div class="k">Items</div><div class="v" id="pillItems">0</div></div>
        <div class="pill"><div class="k">Lines</div><div class="v" id="pillRows">0</div></div>
    </div>

    <div id="ledgerOutput">
        <div class="ledger-group"><div class="empty-msg">Filters lagayen aur <b>Search</b> karein.</div></div>
    </div>
</div>
@endsection

@section('js')
<script>
    $(document).ready(function () {
        const FETCH_URL = @json(route('report.stock_ledger.fetch'));
        const CSRF = "{{ csrf_token() }}";

        @php
            $ledgerShopName = \App\Models\Setting::get('company_name', config('app.name', 'Innotech'));
            $ledgerShopAddress = \App\Models\Setting::get('company_address', '');
            $ledgerShopPhone = \App\Models\Setting::get('company_phone', '');
        @endphp
        let ledgerShopName = @json($ledgerShopName);
        let ledgerShopAddress = @json($ledgerShopAddress);
        let ledgerShopPhone = @json($ledgerShopPhone);

        let ledgerData = [];

        function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
        function qtyFmt(v) {
            let n = parseFloat(v) || 0;
            return n.toLocaleString(undefined, { maximumFractionDigits: 3 });
        }
        function moneyFmt(v) {
            return 'Rs ' + (parseFloat(v) || 0).toLocaleString(undefined, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        function currentFilters() {
            return {
                start_date: $('#ledger_start').val() || null,
                end_date: $('#ledger_end').val() || null,
                item_id: $('#ledger_item').val() || 'all',
                vendor_id: $('#ledger_vendor').val() || 'all',
                customer_id: $('#ledger_customer').val() || 'all',
                movement_type: $('#ledger_type').val() || 'all'
            };
        }

        function selectionTextPlain() {
            let f = currentFilters();
            let parts = [];
            if (f.start_date) parts.push('Date &gt;= ' + f.start_date);
            if (f.end_date) parts.push('Date &lt;= ' + f.end_date);
            let itemSel = document.getElementById('ledger_item');
            let vendorSel = document.getElementById('ledger_vendor');
            let customerSel = document.getElementById('ledger_customer');
            if (f.item_id !== 'all') parts.push('Item = ' + esc(itemSel.options[itemSel.selectedIndex].text.trim()));
            if (f.vendor_id !== 'all') parts.push('Vendor = ' + esc(vendorSel.options[vendorSel.selectedIndex].text.trim()));
            if (f.customer_id !== 'all') parts.push('Customer = ' + esc(customerSel.options[customerSel.selectedIndex].text.trim()));
            if (f.movement_type === 'in') parts.push('Movement = IN Only');
            if (f.movement_type === 'out') parts.push('Movement = OUT Only');
            return parts.length ? parts.join(' And ') : 'No filters';
        }

        function loadLedger() {
            $.ajax({
                url: FETCH_URL,
                type: 'POST',
                data: Object.assign({ _token: CSRF }, currentFilters()),
                success: function (res) {
                    if (!res || res.success === false) {
                        let msg = (res && res.message) ? esc(res.message) : 'Error fetching ledger.';
                        $('#ledgerOutput').html('<div class="ledger-group"><div class="empty-msg text-danger">' + msg + '</div></div>');
                        return;
                    }
                    ledgerData = res.groups || [];
                    renderGroups(ledgerData);
                    renderSummary(res.summary || {});
                },
                error: function (xhr) {
                    let msg = 'Error fetching stock ledger.';
                    try { if (xhr.responseJSON && xhr.responseJSON.message) msg = esc(xhr.responseJSON.message); } catch (e) {}
                    $('#ledgerOutput').html('<div class="ledger-group"><div class="empty-msg text-danger">' + msg + '</div></div>');
                }
            });
        }

        function renderSummary(summary) {
            let totalIn = parseFloat(summary.total_in || 0);
            let totalOut = parseFloat(summary.total_out || 0);
            $('#pillIn').text(qtyFmt(totalIn));
            $('#pillOut').text(qtyFmt(totalOut));
            $('#pillNet').text(qtyFmt(totalIn - totalOut));
            $('#pillItems').text(ledgerData.length);
            $('#pillRows').text(summary.total_records || 0);
        }

        function groupTable(g, forPrint) {
            let html = '';
            let openingLabel = 'Balance Before Date';
            let startLabel = currentFilters().start_date || 'Beginning';

            let head = '<tr>'
                + '<th style="width:90px;">Date</th>'
                + '<th style="width:95px;">Type</th>'
                + '<th>Party Name</th>'
                + '<th class="r" style="width:75px;">IN</th>'
                + '<th class="r" style="width:75px;">OUT</th>'
                + '<th class="r" style="width:85px;">Balance</th>'
                + '<th class="r" style="width:90px;">Avg Price</th>'
                + '</tr>';

            let body = '<tr class="opening-row">'
                + '<td colspan="3"><b>' + esc(openingLabel) + '</b> <span class="text-muted" style="font-size:.7rem;">(' + esc(startLabel) + ')</span></td>'
                + '<td class="r">-</td><td class="r">-</td>'
                + '<td class="r"><b>' + qtyFmt(g.opening_qty) + '</b></td>'
                + '<td class="r">' + moneyFmt(g.opening_avg) + '</td>'
                + '</tr>';

            $.each(g.rows || [], function (i, r) {
                let inQty = parseFloat(r.in_qty || 0);
                let outQty = parseFloat(r.out_qty || 0);
                let invoice = r.invoice_no ? ' <span class="text-muted" style="font-size:.7rem;">' + esc(r.invoice_no) + '</span>' : '';
                body += '<tr>'
                    + '<td class="nw">' + esc(r.date || '-') + '</td>'
                    + '<td><span class="type-pill ' + esc(r.type) + '">' + esc(r.type) + '</span></td>'
                    + '<td>' + esc(r.party || '-') + invoice + '</td>'
                    + '<td class="r in-qty ' + (inQty ? '' : 'zero') + '">' + (inQty ? qtyFmt(inQty) : '-') + '</td>'
                    + '<td class="r out-qty ' + (outQty ? '' : 'zero') + '">' + (outQty ? qtyFmt(outQty) : '-') + '</td>'
                    + '<td class="r"><b>' + qtyFmt(r.balance) + '</b></td>'
                    + '<td class="r">' + moneyFmt(r.avg_price) + '</td>'
                    + '</tr>';
            });

            if (!(g.rows || []).length) {
                body += '<tr><td colspan="7" class="empty-msg">Is filter mein koi in/out nahi mila.</td></tr>';
            }

            let lastRows = g.rows || [];
            let avgCell = '-';
            if (lastRows.length) avgCell = moneyFmt(lastRows[lastRows.length - 1].avg_price);
            else avgCell = moneyFmt(g.opening_avg);
            let foot = '<tfoot><tr>'
                + '<td colspan="3" class="r">Totals (period):</td>'
                + '<td class="r in-qty">' + qtyFmt(g.total_in) + '</td>'
                + '<td class="r out-qty">' + qtyFmt(g.total_out) + '</td>'
                + '<td class="r"><b>' + qtyFmt(g.closing_qty) + '</b></td>'
                + '<td class="r">' + avgCell + '</td>'
                + '</tr></tfoot>';

            return '<table class="ledger-table"><thead>' + head + '</thead><tbody>' + body + '</tbody>' + foot + '</table>';
        }


        function renderGroups(groups) {
            if (!groups || groups.length === 0) {
                $('#ledgerOutput').html('<div class="ledger-group"><div class="empty-msg">Koi stock movement nahi mili.</div></div>');
                return;
            }
            let html = '';
            $.each(groups, function (i, g) {
                html += '<div class="ledger-group">'
                    + '<div class="group-head">'
                    + '<h5>' + (g.item_code ? '<code>' + esc(g.item_code) + '</code> ' : '') + esc(g.item_name || 'Item') + '</h5>'
                    + '<div class="group-meta">'
                    + 'Opening: <b>' + qtyFmt(g.opening_qty) + '</b>'
                    + ' &nbsp;|&nbsp; IN: <b class="in-qty">' + qtyFmt(g.total_in) + '</b>'
                    + ' &nbsp;|&nbsp; OUT: <b class="out-qty">' + qtyFmt(g.total_out) + '</b>'
                    + ' &nbsp;|&nbsp; Balance: <b>' + qtyFmt(g.closing_qty) + '</b>'
                    + '</div></div>'
                    + groupTable(g, false)
                    + '</div>';
            });
            $('#ledgerOutput').html(html);
        }

        // ── Print ──
        function printLedgerReport() {
            if (!ledgerData || ledgerData.length === 0) {
                if (window.Swal) Swal.fire('No Data', 'Print karne ke liye pehle Search karein.', 'info'); else alert('No data to print.');
                return;
            }

            let letterhead = '<div class="letterhead">'
                + '<div class="lh-name">' + esc(ledgerShopName) + '</div>'
                + (ledgerShopAddress ? '<div class="lh-line">' + esc(ledgerShopAddress) + '</div>' : '')
                + (ledgerShopPhone ? '<div class="lh-line"><b>Contact:</b> ' + esc(ledgerShopPhone) + '</div>' : '')
                + '<div class="lh-title">Item Stock Ledger (In / Out)</div>'
                + '</div>';

            let meta = '<div class="meta">'
                + '<div><b>Selection:</b> ' + selectionTextPlain() + '</div>'
                + '<div><b>Print Date:</b> ' + esc(new Date().toLocaleDateString()) + '</div>'
                + '</div>';

            let sections = '';
            $.each(ledgerData, function (i, g) {
                sections += '<section class="group-section">'
                    + '<div class="group-head-print"><h4>' + (g.item_code ? '<code>' + esc(g.item_code) + '</code> ' : '') + esc(g.item_name || 'Item') + '</h4>'
                    + '<div class="group-meta">Opening: <b>' + qtyFmt(g.opening_qty) + '</b> &nbsp;|&nbsp; IN: <b>' + qtyFmt(g.total_in) + '</b>'
                    + ' &nbsp;|&nbsp; OUT: <b>' + qtyFmt(g.total_out) + '</b> &nbsp;|&nbsp; Balance: <b>' + qtyFmt(g.closing_qty) + '</b></div></div>'
                    + groupTable(g, true)
                    + '</section>';
            });

            // Outer repeating letterhead shell
            let html = '<table class="page-shell"><thead><tr><td>' + letterhead + '</td></tr></thead><tbody><tr><td>'
                + meta + sections
                + '</td></tr></tbody><tfoot><tr><td class="page-gap"></td></tr></tfoot></table>';

            printLedgerInIframe(html);
        }

        function printLedgerInIframe(bodyHtml) {
            let css = `
                @page { size: A4 landscape; margin: 0; }
                * { box-sizing: border-box; }
                html, body { margin: 0; padding: 0; background: #fff; color: #000; }
                body { font-family: Arial, Helvetica, sans-serif; font-size: 9.5px; padding: 0 7mm; }
                .page-shell { width: 100%; border-collapse: collapse; }
                .page-shell > thead > tr > td,
                .page-shell > tbody > tr > td,
                .page-shell > tfoot > tr > td { border: none; padding: 0; }
                .page-shell > tfoot > tr > td.page-gap { height: 5mm; }
                .letterhead { text-align: center; border-bottom: 2px solid #000; padding: 5mm 0 4px; margin-bottom: 6px; }
                .lh-name { font-size: 17px; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; }
                .lh-line { font-size: 10px; line-height: 1.4; }
                .lh-title { font-size: 12px; font-weight: 700; margin-top: 3px; }
                .meta { font-size: 9.5px; margin: 4px 0 8px; line-height: 1.5; }
                .group-section { margin-bottom: 12px; page-break-inside: auto; }
                .group-section + .group-section { page-break-before: auto; }
                .group-head-print { border-bottom: 1.5px solid #000; padding-bottom: 3px; margin: 8px 0 4px; }
                .group-head-print h4 { font-size: 11px; margin: 0 0 2px; }
                .group-head-print h4 code { font-size: 9.5px; border: 1px solid #999; border-radius: 3px; padding: 0 4px; }
                .group-meta { font-size: 9px; color: #333; }
                .ledger-table { width: 100%; border-collapse: collapse; }
                .ledger-table th, .ledger-table td { border: 1px solid #777; padding: 2.5px 4px; vertical-align: top; word-break: break-word; }
                .ledger-table th { background: #e9ecef !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; text-transform: uppercase; font-size: 8.5px; text-align: left; }
                .ledger-table tfoot td { font-weight: bold; background: #f3f4f6 !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
                .ledger-table .r { text-align: right; }
                .ledger-table .c { text-align: center; }
                .ledger-table .nw { white-space: nowrap; }
                .in-qty { color: #047857; } .out-qty { color: #b91c1c; }
                .type-pill { font-weight: 700; font-size: 8.5px; border: none; padding: 0; background: none !important; }
                .opening-row { background: #f9fafb !important; -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
                .empty-msg { text-align: center; padding: 8px; color: #666; }
                tr { page-break-inside: avoid; break-inside: avoid; }
                thead { display: table-header-group; }
                tfoot { display: table-footer-group; }
            `;

            let existing = document.getElementById('ledgerPrintFrame');
            if (existing) existing.remove();

            let frame = document.createElement('iframe');
            frame.id = 'ledgerPrintFrame';
            frame.setAttribute('aria-hidden', 'true');
            frame.style.position = 'fixed'; frame.style.right = '0'; frame.style.bottom = '0';
            frame.style.width = '0'; frame.style.height = '0'; frame.style.border = '0';
            frame.style.opacity = '0'; frame.style.pointerEvents = 'none';
            document.body.appendChild(frame);

            let doc = frame.contentWindow.document;
            doc.open();
            doc.write('<!DOCTYPE html><html><head><meta charset="utf-8"><title>Item Stock Ledger</title><style>' + css + '</style></head><body>' + bodyHtml + '</body></html>');
            doc.close();

            let printed = false;
            let doPrint = function () {
                if (printed) return;
                printed = true;
                try {
                    let win = frame.contentWindow; win.focus();
                    win.onafterprint = function () { frame.remove(); };
                    win.print();
                } catch (e) { console.error(e); window.print(); }
                window.setTimeout(function () { if (frame.parentNode) frame.remove(); }, 120000);
            };
            if (frame.contentWindow.document.readyState === 'complete') window.setTimeout(doPrint, 250);
            else { frame.onload = function () { window.setTimeout(doPrint, 250); }; window.setTimeout(doPrint, 800); }
        }

        // ── CSV ──
        function exportCsv() {
            if (!ledgerData || ledgerData.length === 0) { alert('No data to export.'); return; }
            let csv = 'Item Code,Item Name,Date,Type,Party Name,Invoice No,IN,OUT,Balance,Avg Price\n';
            let q = function (v) { return '"' + String(v == null ? '' : v).replace(/"/g, '""') + '"'; };
            ledgerData.forEach(function (g) {
                csv += q(g.item_code) + ',' + q(g.item_name) + ',' + q('(Opening)') + ',' + q('Opening') + ',,,' + '0,0,' + (g.opening_qty || 0) + ',' + (g.opening_avg || 0) + '\n';
                (g.rows || []).forEach(function (r) {
                    csv += q(g.item_code) + ',' + q(g.item_name) + ',' + q(r.date) + ',' + q(r.type_label) + ',' + q(r.party) + ',' + q(r.invoice_no) + ',' + (r.in_qty || 0) + ',' + (r.out_qty || 0) + ',' + (r.balance || 0) + ',' + (r.avg_price || 0) + '\n';
                });
            });
            let blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            let url = URL.createObjectURL(blob);
            let a = document.createElement('a'); a.href = url; a.download = 'item_stock_ledger_' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a); a.click(); document.body.removeChild(a);
        }

        $(document).on('click', '.ledger-search', loadLedger);
        $(document).on('click', '.ledger-reset', function () {
            $('#ledger_start').val(@json($defaultStartDate ?? date('Y-01-01')));
            $('#ledger_end').val(@json(date('Y-m-d')));
            $('#ledger_item').val('all');
            $('#ledger_vendor').val('all');
            $('#ledger_customer').val('all');
            $('#ledger_type').val('all');
            loadLedger();
        });
        $(document).on('click', '.ledger-print', function (e) { e.preventDefault(); e.stopPropagation(); printLedgerReport(); });
        $(document).on('click', '.ledger-csv', exportCsv);
        $(document).on('keypress', '.ledger-input', function (e) { if (e.which === 13) loadLedger(); });

        // Initial load
        loadLedger();
    });
</script>
@endsection
