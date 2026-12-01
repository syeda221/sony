<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VendorRebateVoucherItem extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected $casts = [
        'original_purchase_price' => 'decimal:2',
        'previous_cost_price'     => 'decimal:2',
        'new_cost_price'          => 'decimal:2',
        'remaining_stock'         => 'decimal:4',
        'rebate_amount'           => 'decimal:2',
    ];

    public function voucher()
    {
        return $this->belongsTo(VendorRebateVoucher::class, 'vendor_rebate_voucher_id');
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class, 'vendor_id');
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class, 'purchase_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function productSerial()
    {
        return $this->belongsTo(ProductSerial::class, 'product_serial_id');
    }
}
