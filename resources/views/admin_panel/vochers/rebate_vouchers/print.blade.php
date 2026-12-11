<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vendor Rebate Voucher - {{ $voucher->voucher_no }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8fafc; color: #0f172a; }
        .voucher-sheet { max-width: 960px; margin: 24px auto; background: #fff; border: 1px solid #cbd5e1; border-radius: 10px; padding: 28px 32px; box-shadow: 0 4px 16px rgba(15, 23, 42, 0.06); }
        .voucher-header { border-bottom: 2px solid #0f172a; padding-bottom: 14px; margin-bottom: 18px; }
        .table th { background: #f1f5f9 !important; font-size: 12px; text-transform: uppercase; letter-spacing: .4px; }
        @media print {
            body { background: #fff; }
            .no-print { display: none !important; }
            .voucher-sheet { border: none; box-shadow: none; margin: 0; padding: 10px; max-width: 100%; }
        }
    </style>
</head>
<body>
<div class="voucher-sheet">
    <div class="d-flex justify-content-between align-items-center mb-3 no-print">
        <a href="{{ route('vendor_rebate_vouchers.index') }}" class="btn btn-outline-secondary btn-sm">Back to Rebate History</a>
        <button type="button" onclick="event.preventDefault(); event.stopPropagation(); window.print(); return false;" class="btn btn-primary btn-sm">Print Voucher</button>
    </div>

    <div class="voucher-header d-flex justify-content-between align-items-start">
        <div>
            <h3 class="fw-bold mb-1">VENDOR REBATE VOUCHER</h3>
            <div class="text-muted small">Inventory Cost &amp; Vendor Payable Adjustment</div>
        </div>
        <div class="text-end">
            <div class="fs-5 fw-bold text-success">{{ $voucher->voucher_no }}</div>
            <div class="small text-muted">Date: {{ $voucher->voucher_date ? $voucher->voucher_date->format('d M Y') : '-' }}</div>
        </div>
    </div>

    <div class="row mb-3">
        <div class="col-md-6">
            <div class="small text-muted text-uppercase fw-semibold">Vendor</div>
            <div class="fw-bold fs-6">{{ $voucher->vendor->name ?? ('Vendor #' . $voucher->vendor_id) }}</div>
            @if(!empty($voucher->vendor->phone))
                <div class="small text-muted">Phone: {{ $voucher->vendor->phone }}</div>
            @endif
        </div>
        <div class="col-md-6 text-md-end">
            <div class="small text-muted text-uppercase fw-semibold">Created By</div>
            <div class="fw-semibold">{{ $voucher->creator->name ?? 'System' }}</div>
            @if($voucher->remarks)
                <div class="small text-muted mt-1">Remarks: {{ $voucher->remarks }}</div>
            @endif
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Product Name</th>
                    <th>Brand</th>
                    <th>Model</th>
                    <th>Serial Number</th>
                    <th class="text-end">Orig. Purchase Price</th>
                    <th class="text-end">Prev. Stock Cost</th>
                    <th class="text-end">New Stock Cost</th>
                    <th class="text-end">Remaining Stock</th>
                    <th class="text-end">Rebate Amount</th>
                </tr>
            </thead>
            <tbody>
                @foreach($voucher->items as $idx => $item)
                    <tr>
                        <td>{{ $idx + 1 }}</td>
                        <td>
                            <div class="fw-semibold">{{ $item->product->item_name ?? ('Product #' . $item->product_id) }}</div>
                            @if($item->purchase)
                                <div class="text-muted" style="font-size: 11px;">Inv: {{ $item->purchase->invoice_no }}</div>
                            @endif
                        </td>
                        <td>{{ $item->product->brand->name ?? '-' }}</td>
                        <td>{{ $item->model ?: '-' }}</td>
                        <td><code>{{ $item->serial_number ?: '-' }}</code></td>
                        <td class="text-end">Rs. {{ number_format((float)$item->original_purchase_price, 2) }}</td>
                        <td class="text-end text-muted">Rs. {{ number_format((float)$item->previous_cost_price, 2) }}</td>
                        <td class="text-end fw-semibold text-primary">Rs. {{ number_format((float)$item->new_cost_price, 2) }}</td>
                        <td class="text-end">{{ rtrim(rtrim(number_format((float)$item->remaining_stock, 2), '0'), '.') }}</td>
                        <td class="text-end fw-bold text-success">Rs. {{ number_format((float)$item->rebate_amount, 2) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr class="table-light">
                    <th colspan="9" class="text-end fs-6">TOTAL REBATE (DEDUCTED FROM VENDOR PAYABLE):</th>
                    <th class="text-end fs-6 text-success">Rs. {{ number_format((float)$voucher->total_rebate, 2) }}</th>
                </tr>
            </tfoot>
        </table>
    </div>
</div>
</body>
</html>
