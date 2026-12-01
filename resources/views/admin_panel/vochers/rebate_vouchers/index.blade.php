@extends('admin_panel.layout.app')
@section('content')

<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h4 class="fw-bold mb-0"><i class="fa-solid fa-tags text-success me-2"></i> Vendor Rebate Vouchers</h4>
            <small class="text-muted">Complete history of vendor stock rebates &amp; inventory cost adjustments</small>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('voucher.history') }}" class="btn btn-outline-secondary btn-sm">
                <i class="fa-solid fa-list-check me-1"></i> All Vouchers
            </a>
            <a href="{{ route('vouchers.create', ['type' => 'vendor_rebate']) }}" class="btn btn-success btn-sm fw-semibold">
                <i class="fa-solid fa-plus me-1"></i> New Rebate Voucher
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover align-middle" id="rebateVouchersTable">
                    <thead class="table-light">
                        <tr>
                            <th>#</th>
                            <th>Voucher No</th>
                            <th>Date</th>
                            <th>Vendor</th>
                            <th class="text-center">Items Rebated</th>
                            <th class="text-end">Total Rebate</th>
                            <th>Remarks</th>
                            <th>Created By</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($vouchers as $idx => $v)
                            <tr>
                                <td>{{ $idx + 1 }}</td>
                                <td><span class="badge bg-success-subtle text-success border border-success-subtle fw-semibold">{{ $v->voucher_no }}</span></td>
                                <td>{{ $v->voucher_date ? $v->voucher_date->format('d M Y') : '-' }}</td>
                                <td class="fw-semibold">{{ $v->vendor->name ?? ('Vendor #' . $v->vendor_id) }}</td>
                                <td class="text-center">{{ $v->items_count }}</td>
                                <td class="text-end fw-bold text-success">Rs. {{ number_format((float)$v->total_rebate, 2) }}</td>
                                <td class="text-muted small">{{ $v->remarks ?: '-' }}</td>
                                <td class="small">{{ $v->creator->name ?? '-' }}</td>
                                <td class="text-center">
                                    <div class="btn-group btn-group-sm">
                                        <a href="{{ route('vendor_rebate_vouchers.print', $v->id) }}" target="_blank" class="btn btn-outline-primary" title="View / Print">
                                            <i class="fa-solid fa-print"></i>
                                        </a>
                                        <form action="{{ route('vendor_rebate_vouchers.destroy', $v->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Delete & reverse this rebate voucher? Vendor balance and serial costs will be restored.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Delete & Reverse">
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">No vendor rebate vouchers found yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@endsection
