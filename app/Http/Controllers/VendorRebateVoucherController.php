<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Models\Vendor;
use App\Models\VendorLedger;
use App\Models\VendorRebateVoucher;
use App\Models\VendorRebateVoucherItem;
use App\Services\BalanceService;
use App\Services\InventoryCostService;
use App\Services\JournalEntryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VendorRebateVoucherController extends Controller
{
    public function index()
    {
        $vouchers = VendorRebateVoucher::with(['vendor', 'creator'])
            ->orderByDesc('id')
            ->get();

        return view('admin_panel.vochers.rebate_vouchers.index', compact('vouchers'));
    }

    public function create()
    {
        return redirect()->route('vouchers.create', ['type' => 'vendor_rebate']);
    }

    /**
     * Automatically load all eligible remaining stock (serial & non-serial)
     * purchased from the selected vendor. Excludes sold items and already-rebated serials.
     */
    public function eligibleStock($vendorId)
    {
        $vendor = Vendor::find($vendorId);
        if (! $vendor) {
            return response()->json([
                'success' => false,
                'message' => 'Vendor not found.',
            ], 404);
        }

        $balanceService = app(BalanceService::class);
        $costService = app(InventoryCostService::class);
        $vendorBalance = $balanceService->getVendorBalance((int) $vendorId);

        // Fetch all approved/posted purchases for this vendor
        $purchaseItems = DB::table('purchase_items as pi')
            ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
            ->join('products as pr', 'pr.id', '=', 'pi.product_id')
            ->leftJoin('brands as b', 'b.id', '=', 'pr.brand_id')
            ->where('p.vendor_id', $vendorId)
            ->whereNull('p.deleted_at')
            ->whereNull('pr.deleted_at')
            ->whereIn('p.status_purchase', ['approved', 'posted', 'Partial', 'Returned'])
            ->select(
                'p.id as purchase_id',
                'p.invoice_no',
                'p.purchase_date',
                'pi.id as purchase_item_id',
                'pi.product_id',
                'pi.serials',
                'pi.qty',
                'pi.unit',
                'pi.pieces_per_box',
                'pi.price',
                'pi.line_total',
                'pr.item_name',
                'pr.item_code',
                'pr.model',
                'pr.tracking_type',
                'b.name as brand_name'
            )
            ->orderBy('p.purchase_date', 'asc')
            ->orderBy('pi.id', 'asc')
            ->get();

        // Already rebated serial IDs (prevent duplicate rebates on the same serial number)
        $rebatedSerialIds = DB::table('vendor_rebate_voucher_items as vrvi')
            ->join('vendor_rebate_vouchers as vrv', 'vrv.id', '=', 'vrvi.vendor_rebate_voucher_id')
            ->whereNull('vrv.deleted_at')
            ->where('vrv.status', 'posted')
            ->whereNotNull('vrvi.product_serial_id')
            ->pluck('vrvi.product_serial_id')
            ->flip()
            ->toArray();

        $serialLookup = [];     // [product_id][serial_number] => meta
        $nonSerialLookup = [];  // [product_id] => meta

        foreach ($purchaseItems as $pi) {
            $pieces = $this->purchaseItemToPieces($pi);
            $origPrice = ($pieces > 0 && (float) $pi->line_total > 0)
                ? round((float) $pi->line_total / $pieces, 2)
                : (float) $pi->price;

            $decodedSerials = ! empty($pi->serials) ? json_decode($pi->serials, true) : [];
            if (is_array($decodedSerials) && count($decodedSerials) > 0) {
                foreach ($decodedSerials as $sn) {
                    $cleanSn = trim((string) $sn);
                    if ($cleanSn === '') {
                        continue;
                    }
                    $serialLookup[(int) $pi->product_id][$cleanSn] = [
                        'purchase_id'             => (int) $pi->purchase_id,
                        'purchase_item_id'        => (int) $pi->purchase_item_id,
                        'invoice_no'              => $pi->invoice_no,
                        'purchase_date'           => $pi->purchase_date,
                        'product_name'            => $pi->item_name,
                        'item_code'               => $pi->item_code,
                        'brand_name'              => $pi->brand_name ?: '-',
                        'model'                   => $pi->model ?: '-',
                        'original_purchase_price' => $origPrice,
                    ];
                }
            } elseif ($pi->tracking_type !== 'serial') {
                $pid = (int) $pi->product_id;
                if (! isset($nonSerialLookup[$pid])) {
                    $nonSerialLookup[$pid] = [
                        'purchase_id'             => (int) $pi->purchase_id,
                        'purchase_item_id'        => (int) $pi->purchase_item_id,
                        'invoice_no'              => $pi->invoice_no,
                        'purchase_date'           => $pi->purchase_date,
                        'product_name'            => $pi->item_name,
                        'item_code'               => $pi->item_code,
                        'brand_name'              => $pi->brand_name ?: '-',
                        'model'                   => $pi->model ?: '-',
                        'original_purchase_price' => $origPrice,
                        'purchased_qty'           => 0.0,
                    ];
                }
                // Keep latest purchase invoice info & accumulate purchased qty
                $nonSerialLookup[$pid]['purchase_id'] = (int) $pi->purchase_id;
                $nonSerialLookup[$pid]['purchase_item_id'] = (int) $pi->purchase_item_id;
                $nonSerialLookup[$pid]['invoice_no'] = $pi->invoice_no;
                $nonSerialLookup[$pid]['purchase_date'] = $pi->purchase_date;
                $nonSerialLookup[$pid]['original_purchase_price'] = $origPrice;
                $nonSerialLookup[$pid]['purchased_qty'] += $pieces;
            }
        }

        $eligibleItems = [];

        // 1. Eligible available serial numbers (exclude sold & already rebated)
        if (! empty($serialLookup)) {
            $productIds = array_keys($serialLookup);
            $availableSerials = ProductSerial::whereIn('product_id', $productIds)
                ->where('status', 'available')
                ->orderBy('product_id')
                ->orderBy('serial_number')
                ->get();

            foreach ($availableSerials as $ps) {
                $pid = (int) $ps->product_id;
                $sn = trim((string) $ps->serial_number);
                if (! isset($serialLookup[$pid][$sn])) {
                    continue;
                }
                if (isset($rebatedSerialIds[$ps->id])) {
                    continue; // Already rebated — prevent duplicate rebate
                }

                $meta = $serialLookup[$pid][$sn];
                $currentCost = (float) ($ps->cost_price ?? 0);
                if ($currentCost <= 0) {
                    $currentCost = $meta['original_purchase_price'];
                }

                $eligibleItems[] = [
                    'row_type'                => 'serial',
                    'product_id'              => $pid,
                    'product_serial_id'       => (int) $ps->id,
                    'purchase_id'             => $meta['purchase_id'],
                    'purchase_item_id'        => $meta['purchase_item_id'],
                    'invoice_no'              => $meta['invoice_no'],
                    'purchase_date'           => $meta['purchase_date'],
                    'product_name'            => $meta['product_name'],
                    'item_code'               => $meta['item_code'],
                    'brand_name'              => $meta['brand_name'],
                    'model'                   => $meta['model'],
                    'serial_number'           => $sn,
                    'original_purchase_price' => $meta['original_purchase_price'],
                    'current_cost_price'      => round($currentCost, 2),
                    'remaining_stock'         => 1,
                ];
            }
        }

        // 2. Eligible non-serial products still in stock
        if (! empty($nonSerialLookup)) {
            $nsProductIds = array_keys($nonSerialLookup);
            $stockByProduct = DB::table('warehouse_stocks')
                ->whereIn('product_id', $nsProductIds)
                ->groupBy('product_id')
                ->selectRaw('product_id, COALESCE(SUM(total_pieces), 0) as total_qty')
                ->pluck('total_qty', 'product_id');

            foreach ($nonSerialLookup as $pid => $meta) {
                $warehouseQty = (float) ($stockByProduct[$pid] ?? 0);
                if ($warehouseQty <= 0) {
                    continue; // Sold out — do not show
                }

                $eligibleQty = min($warehouseQty, $meta['purchased_qty']);
                if ($eligibleQty <= 0) {
                    continue;
                }

                $unitCost = $costService->getCurrentUnitCostForSale($pid);
                if ($unitCost <= 0) {
                    $unitCost = $meta['original_purchase_price'];
                }

                $eligibleItems[] = [
                    'row_type'                => 'product',
                    'product_id'              => $pid,
                    'product_serial_id'       => null,
                    'purchase_id'             => $meta['purchase_id'],
                    'purchase_item_id'        => $meta['purchase_item_id'],
                    'invoice_no'              => $meta['invoice_no'],
                    'purchase_date'           => $meta['purchase_date'],
                    'product_name'            => $meta['product_name'],
                    'item_code'               => $meta['item_code'],
                    'brand_name'              => $meta['brand_name'],
                    'model'                   => $meta['model'],
                    'serial_number'           => '-',
                    'original_purchase_price' => $meta['original_purchase_price'],
                    'current_cost_price'      => round($unitCost, 2),
                    'remaining_stock'         => round($eligibleQty, 2),
                ];
            }
        }

        return response()->json([
            'success'        => true,
            'vendor'         => [
                'id'    => $vendor->id,
                'name'  => $vendor->name,
                'phone' => $vendor->phone,
            ],
            'vendor_balance' => round($vendorBalance, 2),
            'items'          => $eligibleItems,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'vendor_id'                => 'required|exists:vendors,id',
            'voucher_date'             => 'required|date',
            'remarks'                  => 'nullable|string|max:1000',
            'items'                    => 'required|array|min:1',
            'items.*.product_id'       => 'required|integer|exists:products,id',
            'items.*.product_serial_id'=> 'nullable|integer',
            'items.*.purchase_id'      => 'nullable|integer',
            'items.*.purchase_item_id' => 'nullable|integer',
            'items.*.rebate_amount'    => 'nullable|numeric|min:0',
        ]);

        $rebateRows = collect($request->items)
            ->filter(fn ($row) => isset($row['rebate_amount']) && (float) $row['rebate_amount'] > 0)
            ->values();

        if ($rebateRows->isEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Please enter a rebate amount greater than 0 for at least one eligible item.',
            ], 422);
        }

        try {
            $voucher = DB::transaction(function () use ($request, $rebateRows) {
                $vendor = Vendor::findOrFail($request->vendor_id);
                $voucherDate = $request->voucher_date;
                $remarks = trim((string) ($request->remarks ?? ''));

                $year = date('Y', strtotime($voucherDate));
                $last = VendorRebateVoucher::withTrashed()
                    ->where('voucher_no', 'like', "RBV-{$year}-%")
                    ->orderByDesc('id')
                    ->first();
                $nextNum = 1;
                if ($last && preg_match('/(\d+)$/', $last->voucher_no, $m)) {
                    $nextNum = ((int) $m[1]) + 1;
                }
                $voucherNo = sprintf('RBV-%s-%04d', $year, $nextNum);

                $totalRebate = 0.0;
                $preparedItems = [];

                foreach ($rebateRows as $row) {
                    $productId = (int) $row['product_id'];
                    $serialId = ! empty($row['product_serial_id']) ? (int) $row['product_serial_id'] : null;
                    $rebateAmount = round((float) $row['rebate_amount'], 2);
                    $product = Product::findOrFail($productId);

                    if ($serialId) {
                        $serial = ProductSerial::where('id', $serialId)
                            ->where('product_id', $productId)
                            ->lockForUpdate()
                            ->first();

                        if (! $serial) {
                            throw new \InvalidArgumentException("Serial number record not found for {$product->item_name}.");
                        }
                        if ($serial->status !== 'available') {
                            throw new \InvalidArgumentException("Serial number {$serial->serial_number} is no longer available in stock.");
                        }

                        // Prevent duplicate rebate on the same serial number
                        $alreadyRebated = VendorRebateVoucherItem::where('product_serial_id', $serialId)
                            ->whereHas('voucher', fn ($q) => $q->whereNull('deleted_at')->where('status', 'posted'))
                            ->exists();

                        if ($alreadyRebated) {
                            throw new \InvalidArgumentException("Duplicate rebate prevented: Serial number {$serial->serial_number} has already received a rebate.");
                        }

                        $prevCost = (float) ($serial->cost_price ?? 0);
                        $origPrice = isset($row['original_purchase_price']) ? (float) $row['original_purchase_price'] : $prevCost;
                        if ($prevCost <= 0) {
                            $prevCost = $origPrice;
                        }
                        if ($rebateAmount > $prevCost) {
                            throw new \InvalidArgumentException("Rebate amount (Rs. {$rebateAmount}) cannot exceed current cost (Rs. {$prevCost}) for serial {$serial->serial_number}.");
                        }

                        $newCost = round(max(0, $prevCost - $rebateAmount), 2);
                        $serial->cost_price = $newCost;
                        $serial->save();

                        $preparedItems[] = [
                            'vendor_id'               => $vendor->id,
                            'purchase_id'             => ! empty($row['purchase_id']) ? (int) $row['purchase_id'] : null,
                            'purchase_item_id'        => ! empty($row['purchase_item_id']) ? (int) $row['purchase_item_id'] : null,
                            'product_id'              => $productId,
                            'product_serial_id'       => $serial->id,
                            'serial_number'           => $serial->serial_number,
                            'model'                   => $product->model,
                            'original_purchase_price' => $origPrice,
                            'previous_cost_price'     => $prevCost,
                            'new_cost_price'          => $newCost,
                            'remaining_stock'         => 1,
                            'rebate_amount'           => $rebateAmount,
                        ];
                    } else {
                        $remainingQty = (float) DB::table('warehouse_stocks')
                            ->where('product_id', $productId)
                            ->sum('total_pieces');

                        if ($remainingQty <= 0) {
                            throw new \InvalidArgumentException("{$product->item_name} has no remaining stock available.");
                        }

                        $costService = app(InventoryCostService::class);
                        $prevUnitCost = $costService->getCurrentUnitCostForSale($productId);
                        $origPrice = isset($row['original_purchase_price']) ? (float) $row['original_purchase_price'] : $prevUnitCost;
                        if ($prevUnitCost <= 0) {
                            $prevUnitCost = $origPrice;
                        }
                        $maxTotalValue = round($prevUnitCost * $remainingQty, 2);
                        if ($rebateAmount > $maxTotalValue) {
                            throw new \InvalidArgumentException("Rebate amount (Rs. {$rebateAmount}) cannot exceed remaining stock value (Rs. {$maxTotalValue}) for {$product->item_name}.");
                        }

                        $newUnitCost = round(max(0, $prevUnitCost - ($rebateAmount / $remainingQty)), 2);

                        $preparedItems[] = [
                            'vendor_id'               => $vendor->id,
                            'purchase_id'             => ! empty($row['purchase_id']) ? (int) $row['purchase_id'] : null,
                            'purchase_item_id'        => ! empty($row['purchase_item_id']) ? (int) $row['purchase_item_id'] : null,
                            'product_id'              => $productId,
                            'product_serial_id'       => null,
                            'serial_number'           => null,
                            'model'                   => $product->model,
                            'original_purchase_price' => $origPrice,
                            'previous_cost_price'     => $prevUnitCost,
                            'new_cost_price'          => $newUnitCost,
                            'remaining_stock'         => $remainingQty,
                            'rebate_amount'           => $rebateAmount,
                        ];
                    }

                    $totalRebate += $rebateAmount;
                }

                $totalRebate = round($totalRebate, 2);

                $voucher = VendorRebateVoucher::create([
                    'voucher_no'   => $voucherNo,
                    'vendor_id'    => $vendor->id,
                    'voucher_date' => $voucherDate,
                    'total_rebate' => $totalRebate,
                    'items_count'  => count($preparedItems),
                    'remarks'      => $remarks ?: null,
                    'status'       => 'posted',
                    'created_by'   => auth()->id(),
                ]);

                foreach ($preparedItems as $itemData) {
                    $itemData['vendor_rebate_voucher_id'] = $voucher->id;
                    VendorRebateVoucherItem::create($itemData);
                }

                // Deduct total rebate from vendor's payable balance in JournalEntry & VendorLedger
                $balanceService = app(BalanceService::class);
                $journalService = app(JournalEntryService::class);

                $apId = $balanceService->getAccountsPayableId();
                $purchaseExpenseId = $balanceService->getPurchaseExpenseId();

                $desc = "Vendor Rebate Voucher {$voucherNo}" . ($remarks ? " - {$remarks}" : '');
                $journalService->recordEntry($voucher, $apId, $totalRebate, 0, $desc, $voucherDate, $vendor);
                $journalService->recordEntry($voucher, $purchaseExpenseId, 0, $totalRebate, "Inventory Cost Reduction via {$voucherNo}", $voucherDate);

                $latestLedger = VendorLedger::where('vendor_id', $vendor->id)->latest()->first();
                $prevBalance = $latestLedger ? (float) $latestLedger->closing_balance : 0.0;
                VendorLedger::create([
                    'vendor_id'        => $vendor->id,
                    'admin_or_user_id' => auth()->id() ?? 1,
                    'opening_balance'  => 0,
                    'previous_balance' => $prevBalance,
                    'closing_balance'  => $prevBalance - $totalRebate,
                ]);

                return $voucher;
            });

            return response()->json([
                'success'    => true,
                'message'    => "Vendor Rebate Voucher {$voucher->voucher_no} saved successfully!",
                'voucher_id' => $voucher->id,
                'voucher_no' => $voucher->voucher_no,
                'print_url'  => route('vendor_rebate_vouchers.print', $voucher->id),
            ]);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            \Log::error('VendorRebateVoucher store error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to save rebate voucher: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function print($id)
    {
        $voucher = VendorRebateVoucher::with(['vendor', 'items.product.brand', 'items.purchase', 'creator'])
            ->findOrFail($id);

        return view('admin_panel.vochers.rebate_vouchers.print', compact('voucher'));
    }

    public function destroy($id)
    {
        try {
            DB::transaction(function () use ($id) {
                $voucher = VendorRebateVoucher::with('items')->findOrFail($id);

                // Restore serial cost_price
                foreach ($voucher->items as $item) {
                    if ($item->product_serial_id) {
                        $serial = ProductSerial::where('id', $item->product_serial_id)->lockForUpdate()->first();
                        if ($serial) {
                            $serial->cost_price = round((float) $serial->cost_price + (float) $item->rebate_amount, 2);
                            $serial->save();
                        }
                    }
                }

                // Reverse Journal Entries
                app(JournalEntryService::class)->reverseEntriesForSource($voucher);

                // Restore VendorLedger
                $latestLedger = VendorLedger::where('vendor_id', $voucher->vendor_id)->latest()->first();
                $prevBalance = $latestLedger ? (float) $latestLedger->closing_balance : 0.0;
                VendorLedger::create([
                    'vendor_id'        => $voucher->vendor_id,
                    'admin_or_user_id' => auth()->id() ?? 1,
                    'opening_balance'  => 0,
                    'previous_balance' => $prevBalance,
                    'closing_balance'  => $prevBalance + (float) $voucher->total_rebate,
                ]);

                $voucher->status = 'cancelled';
                $voucher->save();
                $voucher->delete();
            });

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Rebate Voucher deleted and reversed successfully.']);
            }

            return back()->with('success', 'Rebate Voucher deleted and reversed successfully.');
        } catch (\Throwable $e) {
            \Log::error('VendorRebateVoucher destroy error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    private function purchaseItemToPieces(object $pItem): float
    {
        $u = strtolower(trim((string) ($pItem->unit ?? '')));
        $ppb = (float) ($pItem->pieces_per_box ?? 1);
        if ($ppb <= 0) {
            $ppb = 1;
        }
        if (in_array($u, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl'])) {
            return (float) $pItem->qty * $ppb;
        }
        if (in_array($u, ['gm', 'g'])) {
            return (float) $pItem->qty / 1000.0;
        }

        return (float) $pItem->qty;
    }
}
