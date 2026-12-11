<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Models\ProductSerial;
use App\Models\ProductBatch;
use App\Models\Unit;
use App\Models\Brand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ReportingController extends Controller
{
    public function onhand(Request $request)
    {
        $warehouseId = $request->get('warehouse_id', 'all');

        $stockSub = DB::table('warehouse_stocks as ws')
            ->join('products as p', 'p.id', '=', 'ws.product_id')
            ->when($warehouseId && $warehouseId !== 'all', function ($q) use ($warehouseId) {
                $q->where('ws.warehouse_id', $warehouseId);
            })
            ->groupBy('ws.product_id')
            ->select(
                'ws.product_id',
                DB::raw('ROUND(COALESCE(SUM(CASE WHEN COALESCE(ws.total_pieces, 0) != 0 THEN ws.total_pieces ELSE COALESCE(ws.quantity, 0) * COALESCE(NULLIF(p.pieces_per_box, 0), 1) END), 0), 3) as onhand_qty')
            );

        $rows = Product::leftJoinSub($stockSub, 'soh', 'soh.product_id', '=', 'products.id')
            ->leftJoin('brands', 'brands.id', '=', 'products.brand_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->leftJoin('units', 'units.id', '=', 'products.unit_id')
            ->selectRaw('
                products.id,
                products.item_code,
                products.item_name,
                products.is_part,
                products.is_assembled,
                COALESCE(products.alert_quantity, 0) as alert_quantity,
                COALESCE(products.purchase_price_per_piece, 0) as purchase_price,
                COALESCE(products.sale_price_per_piece, 0) as sale_price,
                COALESCE(brands.name, "") as brand_name,
                COALESCE(categories.name, "") as category_name,
                COALESCE(units.name, "") as unit_name,
                COALESCE(soh.onhand_qty, 0) as onhand_qty
            ')
            ->orderBy('products.item_name')
            ->get();

        // Map warehouse names per product
        $warehouses = Warehouse::orderBy('warehouse_name')->get();
        $warehouseMap = $warehouses->pluck('warehouse_name', 'id');

        $wsRows = DB::table('warehouse_stocks as ws')
            ->join('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
            ->join('products as p', 'p.id', '=', 'ws.product_id')
            ->when($warehouseId && $warehouseId !== 'all', function ($q) use ($warehouseId) {
                $q->where('ws.warehouse_id', $warehouseId);
            })
            ->select(
                'ws.product_id',
                'w.warehouse_name',
                DB::raw('COALESCE(CASE WHEN COALESCE(ws.total_pieces, 0) != 0 THEN ws.total_pieces ELSE COALESCE(ws.quantity, 0) * COALESCE(NULLIF(p.pieces_per_box, 0), 1) END, 0) as wh_qty')
            )
            ->get()
            ->groupBy('product_id');

        // Latest approved/posted/partial purchase item per product for scheme discount valuation
        $latestPurchaseItems = DB::table('purchase_items as pi')
            ->join('purchases as pur', 'pur.id', '=', 'pi.purchase_id')
            ->whereNull('pur.deleted_at')
            ->whereIn('pur.status_purchase', ['approved', 'posted', 'Partial', 'Returned'])
            ->when($warehouseId && $warehouseId !== 'all', function ($q) use ($warehouseId) {
                $q->where('pur.warehouse_id', $warehouseId);
            })
            ->orderByDesc('pi.id')
            ->select(
                'pi.product_id',
                'pi.qty',
                'pi.boxes_qty',
                'pi.loose_qty',
                'pi.pieces_per_box',
                'pi.unit',
                'pi.scheme_percent',
                'pi.scheme_discount',
                'pi.line_total'
            )
            ->get()
            ->unique('product_id')
            ->keyBy('product_id');

        foreach ($rows as $r) {
            // Warehouse display
            if ($warehouseId && $warehouseId !== 'all') {
                $r->warehouse_name = $warehouseMap->get((int) $warehouseId, '-');
            } else {
                $pWs = $wsRows->get($r->id, collect());
                $inStockWh = $pWs->filter(fn($w) => (float) $w->wh_qty > 0)->pluck('warehouse_name')->unique()->values();
                if ($inStockWh->isNotEmpty()) {
                    $r->warehouse_name = $inStockWh->implode(', ');
                } else {
                    $anyWh = $pWs->pluck('warehouse_name')->unique()->values();
                    $r->warehouse_name = $anyWh->isNotEmpty() ? $anyWh->implode(', ') : '-';
                }
            }

            // Stock Value condition:
            // If scheme discount exists on latest purchase, use after-scheme-discount unit value;
            // otherwise keep standard product purchase_price.
            $unitCost = (float) ($r->purchase_price ?? 0);
            $r->has_scheme_discount = false;

            $pi = $latestPurchaseItems->get($r->id);
            if ($pi && ((float) ($pi->scheme_discount ?? 0) > 0 || (float) ($pi->scheme_percent ?? 0) > 0)) {
                $ppb = (float) ($pi->pieces_per_box ?? 1);
                if ($ppb <= 0) {
                    $ppb = 1;
                }
                $uLower = strtolower(trim((string) ($pi->unit ?? '')));
                $boxes = (float) ($pi->boxes_qty ?? 0);
                $loose = (float) ($pi->loose_qty ?? 0);

                if (($boxes > 0 || $loose > 0) && $ppb > 1) {
                    $purchasedPieces = ($boxes * $ppb) + $loose;
                } elseif (in_array($uLower, ['carton', 'box', 'pack', 'packs', 'boxes', 'cartons']) && $ppb > 1) {
                    $purchasedPieces = (float) ($pi->qty ?? 0) * $ppb;
                } else {
                    $purchasedPieces = (float) ($pi->qty ?? 0);
                }

                if ($purchasedPieces > 0) {
                    $unitCost = round((float) $pi->line_total / $purchasedPieces, 4);
                    $r->has_scheme_discount = true;
                }
            }

            $r->effective_unit_cost = $unitCost;
            $r->stock_value = round(max(0, (float) $r->onhand_qty) * $unitCost, 2);
        }

        return view('admin_panel.reporting.onhand', compact('rows', 'warehouses', 'warehouseId'));
    }

    public function inventory_demand_report()
    {
        $user = auth()->user();
        $categories = Category::orderBy('name')->get();
        $brands     = Brand::orderBy('name')->get();
        $units      = Unit::orderBy('name')->get();

        if ($user && ($user->email === 'admin@admin.com' || $user->hasRole('Super Admin') || $user->hasRole('Admin') || $user->can('warehouse.view') || $user->can('warehouse.stock.view'))) {
            $warehouses = Warehouse::orderBy('warehouse_name')->get();
        } else {
            $warehouses = collect();
        }

        return view('admin_panel.reporting.inventory_demand_report', compact('categories', 'brands', 'warehouses', 'units'));
    }

        private function getVariantStockBalances($product, $warehouseId = 'all')
    {
        $dateFrom = null;
        $dateTo = null;
        
        $parsedVariants = [];
        if ($product->color) {
            try {
                $decoded = is_string($product->color) ? json_decode($product->color, true) : $product->color;
                if (is_array($decoded) && count($decoded) > 0 && isset($decoded[0]['name'])) {
                    $parsedVariants = $decoded;
                }
            } catch (\Exception $e) {}
        }
        
        if (count($parsedVariants) == 0) {
            if ($warehouseId && $warehouseId !== 'all') {
                $balance = (float) $product->warehouseStocks->where('warehouse_id', $warehouseId)->sum('total_pieces');
            } else {
                $balance = (float) $product->warehouseStocks->sum('total_pieces');
            }
            return [[
                'name' => $product->item_name,
                'code' => $product->item_code,
                'stock' => $balance,
                "unit_name" => ($product->size_mode === 'by_bandal') ? 'Bundal' : ($product->unit->name ?? "Pcs"),
                "is_carton_mode" => (in_array($product->size_mode, ['by_cartons', 'by_bandal']) || strtolower($product->unit->name ?? "") === "carton"),
                "ppb" => ($product->pieces_per_box > 0 ? $product->pieces_per_box : 1),
                "size_mode" => $product->size_mode,
                'is_variant' => false,
                "purch_price" => null
            ]];
        }
        
        $unitName = ($product->size_mode === 'by_bandal') ? 'Bundal' : ($product->unit->name ?? 'Pcs');
        $results = [];
        
        if ($product->size_mode === 'by_kg') {
            if ($warehouseId && $warehouseId !== 'all') {
                $parentClosing = (float) $product->warehouseStocks->where('warehouse_id', $warehouseId)->sum('total_pieces');
            } else {
                $parentClosing = (float) $product->warehouseStocks->sum('total_pieces');
            }
            [$parentPurchased, $parentPurchaseAmount] = $this->getPurchasedQtyAndNetAmount($product->id, ['from' => null, 'to' => null], $warehouseId);
            $saleStatsQuery = \DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sale_items.product_id', $product->id)->whereIn('sales.sale_status', ['posted', 'returned']);
            if ($warehouseId && $warehouseId !== 'all') $saleStatsQuery->where('sale_items.warehouse_id', $warehouseId);
            $saleStats = $saleStatsQuery->selectRaw('COALESCE(SUM(sale_items.total_pieces),0) as total_qty')->first();
            $parentSold = (float) $saleStats->total_qty;
            $retQuery = \DB::table('stock_movements')->where('product_id', $product->id)->where('type', 'sale_return');
            if ($warehouseId && $warehouseId !== 'all') $retQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
            $parentReturnedQty = (float) $retQuery->sum('qty');
            $pRetQuery = \DB::table('purchase_return_items as pri')->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')->where('pri.product_id', $product->id);
            if ($warehouseId && $warehouseId !== 'all') $pRetQuery->where('pr.warehouse_id', $warehouseId);
            $parentPReturned = (float) $pRetQuery->sum('pri.qty');
            $adjQuery = \DB::table('stock_movements')->where('product_id', $product->id)->where('type', 'adjustment')->where(function($q) { $q->whereNull('ref_type')->orWhereNotIn('ref_type', ['INIT', 'OPENING_STOCK']); });
            if ($warehouseId && $warehouseId !== 'all') $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
            $parentAdjustments = (float) $adjQuery->sum('qty');
            $parentOpening = max(0, $parentClosing - $parentPurchased + $parentSold - $parentReturnedQty + $parentPReturned - $parentAdjustments);
        } else {
            $salesQuery = \DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sale_items.product_id', $product->id)->whereIn('sales.sale_status', ['posted', 'returned']);
            if ($warehouseId && $warehouseId !== 'all') $salesQuery->where('sale_items.warehouse_id', $warehouseId);
            $salesList = $salesQuery->select('sale_items.total_pieces', 'sale_items.total', 'sale_items.color')->get();
            $webSalesQuery = \DB::table('ecommerce_order_items as eoi')->join('ecommerce_orders as eo', 'eo.id', '=', 'eoi.ecommerce_order_id')->where('eoi.product_id', $product->id)->where('eo.is_stock_deducted', 1);
            if ($warehouseId && $warehouseId !== 'all' && $warehouseId != 1) $webSalesQuery->whereRaw('1 = 0');
            $webSalesList = $webSalesQuery->select('eoi.quantity as total_pieces', 'eoi.total', 'eoi.color', 'eoi.size')->get();
            $salesListArray = $salesList->toArray();
            foreach ($webSalesList as $wItem) {
                $salesListArray[] = (object) [
                    'total_pieces' => $wItem->total_pieces,
                    'total' => $wItem->total,
                    'color' => json_encode(['color' => $wItem->color ?: '-', 'size' => $wItem->size ?: '-'])
                ];
            }
            $salesList = collect($salesListArray);
            $returnsQuery = \DB::table('sale_return_items as sri')->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')->where('sri.product_id', $product->id);
            if ($warehouseId && $warehouseId !== 'all') $returnsQuery->where('sri.warehouse_id', $warehouseId);
            $returnsList = $returnsQuery->select('sri.qty', 'sri.color', 'sr.sale_id')->get();
            $purchasesQuery = \DB::table('purchase_items as pi')->join('purchases as pur', 'pur.id', '=', 'pi.purchase_id')->where('pi.product_id', $product->id)->whereIn('pur.status_purchase', ['approved', 'Returned', 'Partial']);
            if ($warehouseId && $warehouseId !== 'all') $purchasesQuery->where('pur.warehouse_id', $warehouseId);
            $purchasesList = $purchasesQuery->select('pi.qty', 'pi.unit', 'pi.pieces_per_box', 'pi.boxes_qty', 'pi.loose_qty', 'pi.line_total', 'pi.color')->get();
            $pReturnsQuery = \DB::table('purchase_return_items as pri')->where('pri.product_id', $product->id);
            $purchaseReturnsList = $pReturnsQuery->select('pri.qty', 'pri.line_total', 'pri.color')->get();
            $adjQuery = \DB::table('stock_movements')->where('product_id', $product->id)->where('type', 'adjustment')->where(function($q) { $q->whereNull('ref_type')->orWhereNotIn('ref_type', ['INIT', 'OPENING_STOCK']); });
            if ($warehouseId && $warehouseId !== 'all') $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
            $adjList = $adjQuery->select('qty', 'note', 'ref_type')->get();
            $saleIds = $returnsList->pluck('sale_id')->unique()->toArray();
            $saleItemsMap = [];
            if (!empty($saleIds)) {
                $siList = \DB::table('sale_items')->whereIn('sale_id', $saleIds)->where('product_id', $product->id)->select('sale_id', 'color')->get();
                foreach ($siList as $si) {
                    $saleItemsMap[$si->sale_id][] = $si->color;
                }
            }
        }
        
        foreach ($parsedVariants as $v) {
            $vName = $v['name'] ?? $product->item_name;
            $vSize = $v['size'] ?? '-';
            $vColor = $v['color'] ?? '-';
            
            $vUnitName = $v['unit'] ?? $unitName;
            if ($product->size_mode === 'by_bandal' && strtolower($vUnitName) === 'carton') {
                $vUnitName = 'Bundal';
            }
            $isCartonMode = (in_array($product->size_mode, ['by_cartons', 'by_bandal']) || strtolower($vUnitName) === 'carton');
            $ppb = (float) ($product->pieces_per_box ?? 1);
            if ($isCartonMode) {
                $vConv = (float) ($v['conv_factor'] ?? 0);
                if ($vConv > 0) $ppb = $vConv;
            }
            
            if ($product->size_mode === 'by_kg') {
                $factor = isset($v['conv_factor']) ? (float)$v['conv_factor'] : 1.0;
                $factor = $factor > 0 ? $factor : 1.0;
                $initial = $parentOpening / $factor;
                $purchased = $parentPurchased / $factor;
                $sold = $parentSold / $factor;
                $returnedQty = $parentReturnedQty / $factor;
                $pReturned = $parentPReturned / $factor;
                $adjustments = $parentAdjustments / $factor;
                $balance = $parentClosing / $factor;
            } else {
                $purchased = 0;
                foreach ($purchasesList as $pItem) {
                    if ($this->matchSaleItemToVariant($pItem, $v)) {
                        $pUnit = strtolower(trim($pItem->unit ?? ''));
                        $pPPB = (float) ($pItem->pieces_per_box > 0 ? $pItem->pieces_per_box : $ppb);
                        if ($pPPB <= 0) $pPPB = 1;
                        if (in_array($pUnit, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl'])) {
                            if (isset($pItem->boxes_qty) && ($pItem->boxes_qty > 0 || $pItem->loose_qty > 0)) {
                                $pPieces = (((int) $pItem->boxes_qty) * $pPPB) + ((int) $pItem->loose_qty);
                            } else {
                                [$b, $l] = \App\Http\Controllers\PurchaseController::parseCartonQty($pItem->qty);
                                $pPieces = ($b * $pPPB) + $l;
                            }
                        } elseif (in_array($pUnit, ['gm', 'g'])) {
                            $pPieces = ((float) $pItem->qty) / 1000.0;
                        } else {
                            $pPieces = (float) $pItem->qty;
                        }
                        $purchased += $pPieces;
                    }
                }
                
                $pReturned = 0;
                foreach ($purchaseReturnsList as $prItem) {
                    if ($this->matchSaleItemToVariant($prItem, $v)) {
                        $pReturned += (float) $prItem->qty;
                    }
                }
                
                $sold = 0;
                foreach ($salesList as $sItem) {
                    if ($this->matchSaleItemToVariant($sItem, $v)) {
                        $sold += (float) $sItem->total_pieces;
                    }
                }
                
                $returnedQty = 0;
                foreach ($returnsList as $rItem) {
                    $rColor = $rItem->color;
                    if (empty($rColor)) {
                        $saleColors = $saleItemsMap[$rItem->sale_id] ?? [];
                        $rColor = !empty($saleColors) ? $saleColors[0] : '';
                    }
                    $rItemCopy = (object)['qty' => $rItem->qty, 'color' => $rColor];
                    if ($this->matchSaleItemToVariant($rItemCopy, $v)) {
                        $returnedQty += (float) $rItem->qty;
                    }
                }
                
                $adjustments = 0;
                foreach ($adjList as $adjItem) {
                    if ($this->matchAdjustmentToVariant($adjItem, $v)) {
                        $adjustments += (float) $adjItem->qty;
                    }
                }

                // Determine warehouse-specific closing stock accurately
                $whPieces = $this->getWarehouseStockPieces($product->warehouseStocks, $product, $warehouseId);

                $vBatchStock = null;
                if ($product->tracking_type === 'batch') {
                    $bQuery = \App\Models\ProductBatch::where('product_id', $product->id);
                    if (count($parsedVariants) > 1) {
                        $cleanVKey = str_replace(' ', '', $vKey);
                        $bQuery->where(function($q) use ($vKey, $cleanVKey, $vName) {
                            $q->where('variant_key', $vKey)
                              ->orWhere('variant_key', $cleanVKey)
                              ->orWhere('variant_key', $vName);
                        });
                    }
                    if ($warehouseId && $warehouseId !== 'all') {
                        $bQuery->where('warehouse_id', $warehouseId);
                    }
                    $vBatchStock = (float) $bQuery->sum('qty');
                } elseif ($product->tracking_type === 'serial') {
                    $sQuery = \App\Models\ProductSerial::where('product_id', $product->id)->where('status', 'available');
                    if ($warehouseId && $warehouseId !== 'all') {
                        $sQuery->where('warehouse_id', $warehouseId);
                    }
                    $vBatchStock = (float) $sQuery->count();
                }

                if ($vBatchStock !== null) {
                    if (count($parsedVariants) <= 1) {
                        // Respect physical warehouse stock if it exceeds batch stock (e.g. unbatched purchases or returns)
                        $balance = max(0, max($whPieces, $vBatchStock));
                    } else {
                        $totalAllBatches = (float) \App\Models\ProductBatch::where('product_id', $product->id)
                            ->when($warehouseId && $warehouseId !== 'all', fn($q) => $q->where('warehouse_id', $warehouseId))
                            ->sum('qty');
                        if ($whPieces > $totalAllBatches && $totalAllBatches > 0) {
                            $unallocated = $whPieces - $totalAllBatches;
                            $vRatio = $totalAllBatches > 0 ? ($vBatchStock / $totalAllBatches) : (1 / count($parsedVariants));
                            $balance = max(0, round($vBatchStock + ($unallocated * $vRatio), 2));
                        } elseif ($whPieces > $totalAllBatches && $totalAllBatches == 0) {
                            $balance = max(0, round($whPieces / count($parsedVariants), 2));
                        } else {
                            $balance = max(0, $vBatchStock);
                        }
                    }
                } elseif (count($parsedVariants) === 1) {
                    $balance = max(0, $whPieces);
                } else {
                    $totalVRawStock = 0;
                    foreach ($parsedVariants as $pv) {
                        $totalVRawStock += (float) ($pv['stock'] ?? 0);
                    }
                    $vRaw = (float) ($v['stock'] ?? 0);
                    if ($totalVRawStock > 0 && $whPieces > 0) {
                        $balance = max(0, round(($vRaw / $totalVRawStock) * $whPieces, 2));
                    } else {
                        $balance = ($warehouseId && $warehouseId !== 'all') ? 0 : max(0, $whPieces);
                    }
                }
                
                $initial = max(0, $balance - $purchased + $sold - $returnedQty + $pReturned - $adjustments);
            }
            
            $results[] = [
                'name' => $vName . (!empty(array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) ? ' (' . implode(' | ', array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) . ')' : ''),
                'code' => $product->item_code,
                'stock' => $balance,
                "alert" => isset($v["alert"]) ? (float)$v["alert"] : null,
                "unit_name" => $vUnitName,
                "is_carton_mode" => $isCartonMode,
                "ppb" => $ppb,
                "size_mode" => $product->size_mode,
                'is_variant' => true,
                "purch_price" => isset($v["purch_price"]) && $v["purch_price"] !== "" ? (float)$v["purch_price"] : null
            ];
        }
        
        return $results;
    }

    public function fetchInventoryDemand(Request $request)
    {
        $brandId     = $request->brand_id ?: $request->company_id;
        $categoryId  = $request->category_id;
        $warehouseId = $request->warehouse_id;
        $demandOnly  = $request->has('demand_only') ? filter_var($request->demand_only, FILTER_VALIDATE_BOOLEAN) : false;
        $search      = $request->search;

        $query = Product::with(['warehouseStocks', 'unit', 'category_relation', 'brand']);

        if ($brandId && $brandId !== 'all') {
            $query->where('brand_id', $brandId);
        }
        if ($categoryId && $categoryId !== 'all') {
            $query->where('category_id', $categoryId);
        }
        if ($search) {
            $query->where(function($q) use ($search) {
                $q->where('item_name', 'like', "%{$search}%")
                  ->orWhere('item_code', 'like', "%{$search}%");
            });
        }

        $products = $query->orderBy('item_name')->get();

        $rows = [];
        $totalItemsCount   = 0;
        $totalDemandItems  = 0;
        $totalStockDeficit = 0;
        $totalDemandQty    = 0;
        $totalCostAmount   = 0;

        foreach ($products as $product) {
            $variants = $this->getVariantStockBalances($product, $warehouseId);
            
            // Purchase Price / Unit Cost
            $purchPrice = 0;
            if ($product->size_mode === "by_size" || $product->size_mode === "by_m2") {
                $m2PerPiece = (float) ($product->pieces_per_m2 ?? 0);
                $purchPerM2 = (float) ($product->purchase_price_per_m2 ?? 0);
                $purchPrice = $m2PerPiece * $purchPerM2;
            } else {
                $purchPrice = (float) ($product->purchase_price_per_piece ?? 0);
            }
            
            $ppb = $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;
            $minQty = (float) ($product->alert_quantity ?? (($product->alert_carton_quantity ?? 0) * $ppb));
            
            foreach ($variants as $variant) {
                $isCartonMode = $variant["is_carton_mode"];
                $vPPB = $variant["ppb"];
                $vUnitName = $variant["unit_name"];
                $vSizeMode = $variant["size_mode"];
                $stock = $variant["stock"];
                
                if (isset($variant["alert"]) && $variant["alert"] !== null && $variant["alert"] !== "") {
                    $vMinQty = (float)$variant["alert"];
                    if ($isCartonMode || ($vPPB > 1 && $vSizeMode === "by_size")) {
                        $vMinQty = $vMinQty * $vPPB;
                    }
                } else {
                    $vMinQty = $minQty;
                }
                
                $reqQty = max(0, $vMinQty - $stock);
                if ($demandOnly && $reqQty <= 0) {
                    continue;
                }
                
                $vPurchPrice = (isset($variant["purch_price"]) && $variant["purch_price"] !== null) ? $variant["purch_price"] : $purchPrice;
                $costAmount = round($reqQty * $vPurchPrice, 2);
                $formatQty = function($qty) use ($isCartonMode, $vPPB, $vUnitName, $vSizeMode) {
                    if ($isCartonMode) {
                        $ctnLbl = ($vSizeMode === 'by_bandal') ? 'Bndl' : 'Ctn';
                        $cartons = (int) floor($qty / $vPPB);
                        $loose   = (int) round($qty - ($cartons * $vPPB));
                        return ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs" : "{$cartons} {$ctnLbl}";
                    } elseif ($vPPB > 1 && $vSizeMode === "by_size") {
                        $cartons = (int) floor($qty / $vPPB);
                        $loose   = (int) round($qty - ($cartons * $vPPB));
                        return ($loose > 0) ? "{$cartons} Box . {$loose} Pcs" : "{$cartons} Boxes";
                    } else {
                        return number_format($qty, (in_array($vSizeMode, ["by_kg","by_gm","by_ton","by_meter","by_feet"]) ? 2 : 0)) . " {$vUnitName}";
                    }
                };
                
                $formatCartonOnly = function($qty) use ($isCartonMode, $vPPB, $vUnitName, $vSizeMode) {
                    if ($isCartonMode) {
                        $ctnLbl = ($vSizeMode === 'by_bandal') ? 'Bndl' : 'Ctn';
                        $cartons = round($qty / $vPPB, 2);
                        return "{$cartons} {$ctnLbl}";
                    } elseif ($vPPB > 1 && $vSizeMode === "by_size") {
                        $cartons = round($qty / $vPPB, 2);
                        return "{$cartons} Boxes";
                    } else {
                        return number_format($qty, (in_array($vSizeMode, ["by_kg","by_gm","by_ton","by_meter","by_feet"]) ? 2 : 0)) . " {$vUnitName}";
                    }
                };
                
                $formattedStock = $formatQty($stock);
                $formattedMin = $formatCartonOnly($vMinQty);
                $formattedReq = $formatCartonOnly($reqQty);
                $rows[] = [
                    "id"          => $product->id,
                    "code"        => $variant["code"] ?: "0",
                    "item_name"   => $variant["name"],
                    "category"    => $product->category_relation->name ?? "-",
                    "company"     => $product->brand->name ?? "-",
                    "unit"        => ($product->size_mode === 'by_bandal') ? 'Bundal' : ($product->unit->name ?? "Pcs"),
                    "stock"       => round($stock, 2),
                    "formatted_stock" => $formattedStock,
                    "p_price"     => round($vPurchPrice, 2),
                    "min_qty"     => round($vMinQty, 2),
                    "formatted_min_qty" => $formattedMin,
                    "req_qty"     => round($reqQty, 2),
                    "formatted_req_qty" => $formattedReq,
                    "cost_amount" => $costAmount,
                    "status"      => $stock <= 0 ? "out_of_stock" : ($stock < $vMinQty ? "low_stock" : "adequate"),
                ];
                
                $totalItemsCount++;
                if ($reqQty > 0) {
                    $totalDemandItems++;
                }
                if ($stock < 0) {
                    $totalStockDeficit += abs($stock);
                }
                $totalDemandQty  += $reqQty;
                $totalCostAmount += $costAmount;
            }
        }
        return response()->json([
            'success' => true,
            'rows'    => $rows,
            'summary' => [
                'total_items'        => $totalItemsCount,
                'demand_items_count' => $totalDemandItems,
                'total_deficit'      => round($totalStockDeficit, 2),
                'total_demand_qty'   => round($totalDemandQty, 2),
                'total_cost_amount'  => round($totalCostAmount, 2),
            ],
            'generated_on' => now()->format('d-m-Y H:i:s'),
        ]);
    }

    /**
     * Compute warehouse pieces from warehouseStocks collection, falling back to quantity * ppb when total_pieces is 0.
     */
    private function getWarehouseStockPieces($warehouseStocks, $product, $warehouseId = null): float
    {
        $ppb = ($product && ($product->pieces_per_box ?? 0) > 0) ? (float) $product->pieces_per_box : 1.0;
        $filtered = ($warehouseId && $warehouseId !== 'all')
            ? $warehouseStocks->where('warehouse_id', $warehouseId)
            : $warehouseStocks;

        $total = 0.0;
        foreach ($filtered as $ws) {
            $pcs = (float) ($ws->total_pieces ?? 0);
            if ($pcs == 0.0 && (float) ($ws->quantity ?? 0) > 0) {
                $pcs = (float) $ws->quantity * $ppb;
            }
            $total += $pcs;
        }

        return $total;
    }

    public function item_stock_report()
    {
        $user = auth()->user();
        $categories = Category::orderBy('name')->get();
        $units      = Unit::orderBy('name')->get();

        // Warehouse Permission Filter: Show warehouses only if user has warehouse permission
        if ($user && ($user->email === 'admin@admin.com' || $user->hasRole('Super Admin') || $user->hasRole('Admin') || $user->can('warehouse.view') || $user->can('warehouse.stock.view'))) {
            $warehouses = Warehouse::orderBy('warehouse_name')->get();
        } else {
            $warehouses = collect();
        }

        return view('admin_panel.reporting.item_stock_report', compact('categories', 'warehouses', 'units'));
    }

    // AJAX endpoint to fetch report rows
    public function fetchItemStock(Request $request)
    {
        // Auto-heal any warehouse stock mismatch against serials/batches
        app(\App\Services\WarehouseStockSyncService::class)->syncIfNeeded();

        $productId   = $request->product_id;
        $variantKey  = $request->variant_key;
        $categoryId  = $request->category_id;
        $warehouseId = $request->warehouse_id;
        $unitType    = $request->unit_type; // 'all', 'cartons_pcs', 'weight_kg', 'area_m2'
        $reportMode  = $request->report_mode ?: 'summary'; // 'summary' vs 'ledger'
        $dateFrom    = $request->date_from;
        $dateTo      = $request->date_to;

        $productsQuery = Product::with(['warehouseStocks.warehouse', 'unit', 'category_relation']);

        if ($productId && $productId !== 'all') {
            $productsQuery->where('id', $productId);
        }
        if ($categoryId && $categoryId !== 'all') {
            $productsQuery->where('category_id', $categoryId);
        }

        // Unit Mode Filter
        if ($unitType && $unitType !== 'all') {
            if ($unitType === 'weight_kg') {
                $productsQuery->whereIn('size_mode', ['by_kg', 'by_gm', 'by_ton']);
            } elseif ($unitType === 'area_m2') {
                $productsQuery->whereIn('size_mode', ['by_size', 'by_m2']);
            } elseif ($unitType === 'cartons_pcs') {
                $productsQuery->whereIn('size_mode', ['by_cartons', 'by_pieces', 'std']);
            }
        }

        $products = $productsQuery->orderBy('item_name')->get();

        $rows = [];
        $grandTotalValue   = 0;
        $totalCurrentStock = 0;
        $totalAdjustments  = 0;
        $totalSoldAmount   = 0;
        $totalRebateAmount = 0;

        $rebatesByProduct = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('vendor_rebate_voucher_items') && \Illuminate\Support\Facades\Schema::hasTable('vendor_rebate_vouchers')) {
            $rebQuery = DB::table('vendor_rebate_voucher_items as vrvi')
                ->join('vendor_rebate_vouchers as vrv', 'vrv.id', '=', 'vrvi.vendor_rebate_voucher_id')
                ->whereNull('vrv.deleted_at')
                ->where('vrv.status', 'posted');
            if ($dateTo) {
                $rebQuery->whereDate('vrv.voucher_date', '<=', $dateTo);
            }
            $rebatesByProduct = $rebQuery
                ->groupBy('vrvi.product_id')
                ->selectRaw('vrvi.product_id, COALESCE(SUM(vrvi.rebate_amount), 0) as total_rebate')
                ->pluck('total_rebate', 'product_id')
                ->toArray();
        }

        foreach ($products as $product) {
            $productRebate = round((float) ($rebatesByProduct[$product->id] ?? 0), 2);
            $rebateAssignedForProduct = false;

            // Warehouse display for the printable report
            $warehouseDisplay = '';
            if ($warehouseId && $warehouseId !== 'all') {
                $wsRow = $product->warehouseStocks->firstWhere('warehouse_id', (int) $warehouseId);
                if ($wsRow && $wsRow->warehouse) {
                    $warehouseDisplay = $wsRow->warehouse->warehouse_name;
                }
            }
            if ($warehouseDisplay === '') {
                $stockWs = $product->warehouseStocks->filter(fn($w) => (float) ($w->total_pieces ?? 0) > 0);
                if ($stockWs->isEmpty()) {
                    $stockWs = $product->warehouseStocks;
                }
                $warehouseDisplay = $stockWs
                    ->map(fn($w) => $w->warehouse->warehouse_name ?? null)
                    ->filter()
                    ->unique()
                    ->implode(', ');
            }
            if ($warehouseDisplay === '') {
                $warehouseDisplay = 'Main Stock';
            }
            // Determine default purchase price per piece
            $productPurchPrice = 0;
            if ($product->size_mode === 'by_size' || $product->size_mode === 'by_m2') {
                $m2PerPiece         = (float) ($product->pieces_per_m2 ?? 0);
                $purchPerM2         = (float) ($product->purchase_price_per_m2 ?? 0);
                $productPurchPrice  = $m2PerPiece * $purchPerM2;
            } else {
                $productPurchPrice = (float) ($product->purchase_price_per_piece ?? 0);
            }

            // Determine size mode & unit display label
            $unitName = ($product->size_mode === 'by_bandal') ? 'Bundal' : ($product->unit->name ?? 'Pcs');
            $sizeMode = $product->size_mode ?: 'std';

            // Check if product has variants
            $parsedVariants = [];
            if ($product->color) {
                try {
                    $decoded = json_decode($product->color, true);
                    if (is_array($decoded) && count($decoded) > 0 && isset($decoded[0]['name'])) {
                        $parsedVariants = $decoded;
                    }
                } catch (\Exception $e) {}
            }

            if (count($parsedVariants) > 0) {
                if ($product->size_mode === 'by_kg') {
                    // Fetch parent level weight stock and transactions
                    $parentClosing = $this->getWarehouseStockPieces($product->warehouseStocks, $product, $warehouseId);

                    [$parentPurchased, $parentPurchaseAmount] = $this->getPurchasedQtyAndNetAmount($product->id, ['from' => $dateFrom, 'to' => $dateTo], $warehouseId);

                    // Parent Sold qty & amount
                    $saleStatsQuery = DB::table('sale_items')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sale_items.product_id', $product->id)
                        ->whereIn('sales.sale_status', ['posted', 'returned']);
                    if ($warehouseId && $warehouseId !== 'all') $saleStatsQuery->where('sale_items.warehouse_id', $warehouseId);
                    if ($dateFrom) $saleStatsQuery->whereDate('sale_items.created_at', '>=', $dateFrom);
                    if ($dateTo)   $saleStatsQuery->whereDate('sale_items.created_at', '<=', $dateTo);
                    $saleStats = $saleStatsQuery->selectRaw('COALESCE(SUM(sale_items.total_pieces),0) as total_qty, COALESCE(SUM(sale_items.total),0) as total_amount')->first();
                    $parentSold       = (float) $saleStats->total_qty;
                    $parentSaleAmount = (float) $saleStats->total_amount;

                    // Parent Returned qty
                    $retQuery = DB::table('stock_movements')
                        ->where('product_id', $product->id)
                        ->where(function ($q) {
                            $q->where('type', 'sale_return')
                              ->orWhere(function ($sub) {
                                  $sub->where('type', 'in')->where('ref_type', 'SALE_RETURN');
                              });
                        });
                    if ($warehouseId && $warehouseId !== 'all') {
                        $retQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
                    }
                    if ($dateFrom) $retQuery->whereDate('created_at', '>=', $dateFrom);
                    if ($dateTo)   $retQuery->whereDate('created_at', '<=', $dateTo);
                    $parentReturnedQty = (float) $retQuery->sum('qty');

                    // Parent Purchase Returned qty
                    $pRetQuery = DB::table('purchase_return_items as pri')
                        ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                        ->where('pri.product_id', $product->id);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $pRetQuery->where('pr.warehouse_id', $warehouseId);
                    }
                    if ($dateFrom) $pRetQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) >= ?', [$dateFrom]);
                    if ($dateTo)   $pRetQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) <= ?', [$dateTo]);
                    $parentPReturned = (float) $pRetQuery->sum('pri.qty');

                    // Parent Adjustments
                    $adjQuery = DB::table('stock_movements')
                        ->where('product_id', $product->id)
                        ->where('type', 'adjustment')
                        ->where(function($q) {
                            $q->whereNull('ref_type')->orWhereNotIn('ref_type', ['INIT', 'OPENING_STOCK']);
                        });
                    if ($warehouseId && $warehouseId !== 'all') {
                        $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
                    }
                    if ($dateFrom) $adjQuery->whereDate('created_at', '>=', $dateFrom);
                    if ($dateTo)   $adjQuery->whereDate('created_at', '<=', $dateTo);
                    $parentAdjustments = (float) $adjQuery->sum('qty');

                    // Parent Opening stock
                    $parentOpening = max(0, $parentClosing - $parentPurchased + $parentSold - $parentReturnedQty + $parentPReturned - $parentAdjustments);
                } else {
                    // Fetch all sales and returns for this product to distribute
                    $salesQuery = DB::table('sale_items')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sale_items.product_id', $product->id)
                        ->whereIn('sales.sale_status', ['posted', 'returned']);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $salesQuery->where('sale_items.warehouse_id', $warehouseId);
                    }
                    if ($dateFrom) $salesQuery->whereDate('sale_items.created_at', '>=', $dateFrom);
                    if ($dateTo)   $salesQuery->whereDate('sale_items.created_at', '<=', $dateTo);
                    $salesList = $salesQuery->select('sale_items.total_pieces', 'sale_items.total', 'sale_items.color')->get();

                    // Fetch confirmed web sales
                    $webSalesQuery = DB::table('ecommerce_order_items as eoi')
                        ->join('ecommerce_orders as eo', 'eo.id', '=', 'eoi.ecommerce_order_id')
                        ->where('eoi.product_id', $product->id)
                        ->where('eo.is_stock_deducted', 1);

                    if ($warehouseId && $warehouseId !== 'all' && $warehouseId != 1) {
                        $webSalesQuery->whereRaw('1 = 0');
                    }
                    if ($dateFrom) $webSalesQuery->whereDate('eo.created_at', '>=', $dateFrom);
                    if ($dateTo)   $webSalesQuery->whereDate('eo.created_at', '<=', $dateTo);

                    $webSalesList = $webSalesQuery->select('eoi.quantity as total_pieces', 'eoi.total', 'eoi.color', 'eoi.size')->get();

                    $salesListArray = $salesList->toArray();
                    foreach ($webSalesList as $wItem) {
                        $salesListArray[] = (object) [
                            'total_pieces' => $wItem->total_pieces,
                            'total' => $wItem->total,
                            'color' => json_encode([
                                'color' => $wItem->color ?: '-',
                                'size' => $wItem->size ?: '-'
                            ])
                        ];
                    }
                    $salesList = collect($salesListArray);

                    $returnsQuery = DB::table('sale_return_items as sri')
                        ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                        ->where('sri.product_id', $product->id);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $returnsQuery->where('sri.warehouse_id', $warehouseId);
                    }
                    if ($dateFrom) $returnsQuery->whereDate('sr.created_at', '>=', $dateFrom);
                    if ($dateTo)   $returnsQuery->whereDate('sr.created_at', '<=', $dateTo);
                    $returnsList = $returnsQuery->select('sri.qty', 'sri.color', 'sr.sale_id')->get();

                    // Fetch all approved/returned purchases
                    $purchasesQuery = DB::table('purchase_items as pi')
                        ->join('purchases as pur', 'pur.id', '=', 'pi.purchase_id')
                        ->where('pi.product_id', $product->id)
                        ->whereNull('pur.deleted_at')
                        ->whereIn('pur.status_purchase', ['approved', 'Returned', 'Partial']);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $purchasesQuery->where('pur.warehouse_id', $warehouseId);
                    }
                    if ($dateFrom) $purchasesQuery->whereDate('pur.created_at', '>=', $dateFrom);
                    if ($dateTo)   $purchasesQuery->whereDate('pur.created_at', '<=', $dateTo);
                    $purchasesList = $purchasesQuery->select('pi.qty', 'pi.unit', 'pi.pieces_per_box', 'pi.boxes_qty', 'pi.loose_qty', 'pi.line_total', 'pi.color')->get();

                    // Fetch all purchase returns
                    $pReturnsQuery = DB::table('purchase_return_items as pri')
                        ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                        ->where('pri.product_id', $product->id);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $pReturnsQuery->where('pr.warehouse_id', $warehouseId);
                    }
                    if ($dateFrom) $pReturnsQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) >= ?', [$dateFrom]);
                    if ($dateTo)   $pReturnsQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) <= ?', [$dateTo]);
                    $purchaseReturnsList = $pReturnsQuery->select('pri.qty', 'pri.line_total', 'pri.color')->get();

                    // Fetch Stock Adjustments
                    $adjQuery = DB::table('stock_movements')
                        ->where('product_id', $product->id)
                        ->where('type', 'adjustment')
                        ->where(function($q) {
                            $q->whereNull('ref_type')->orWhereNotIn('ref_type', ['INIT', 'OPENING_STOCK']);
                        });
                    if ($warehouseId && $warehouseId !== 'all') {
                        $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
                    }
                    if ($dateFrom) $adjQuery->whereDate('created_at', '>=', $dateFrom);
                    if ($dateTo)   $adjQuery->whereDate('created_at', '<=', $dateTo);
                    $adjList = $adjQuery->select('qty', 'note', 'ref_type')->get();

                    $saleIds = $returnsList->pluck('sale_id')->unique()->toArray();
                    $saleItemsMap = [];
                    if (!empty($saleIds)) {
                        $siList = DB::table('sale_items')
                            ->whereIn('sale_id', $saleIds)
                            ->where('product_id', $product->id)
                            ->select('sale_id', 'color')
                            ->get();
                        foreach ($siList as $si) {
                            $saleItemsMap[$si->sale_id][] = $si->color;
                        }
                    }
                }
                foreach ($parsedVariants as $v) {
                    $vName = $v['name'] ?? $product->item_name;
                    $vSize = $v['size'] ?? '-';
                    $vColor = $v['color'] ?? '-';
                    $vKey = trim($vName) . '|' . trim($vSize) . '|' . trim($vColor);

                    if ($variantKey && $variantKey !== 'all' && $variantKey !== '') {
                        if ($vKey !== trim($variantKey) && trim($v['name'] ?? '') !== trim($variantKey)) {
                            continue;
                        }
                    }

                    // Variant Unit Logic
                    $vUnitName = $v['unit'] ?? $unitName;
                    if ($product->size_mode === 'by_bandal' && strtolower($vUnitName) === 'carton') {
                        $vUnitName = 'Bundal';
                    }
                    $isCartonMode = (in_array($product->size_mode, ['by_cartons', 'by_bandal']) || strtolower($vUnitName) === 'carton');

                    // Cartons / Loose / Unit Formatting
                    $ppb = (float) ($product->pieces_per_box ?? 1);
                    if ($isCartonMode) {
                        $vConv = (float) ($v['conv_factor'] ?? 0);
                        if ($vConv > 0) $ppb = $vConv;
                    }

                    if ($product->size_mode === 'by_kg') {
                        $factor = isset($v['conv_factor']) ? (float)$v['conv_factor'] : 1.0;
                        $factor = $factor > 0 ? $factor : 1.0;

                        $initial        = $parentOpening / $factor;
                        $purchased      = $parentPurchased / $factor;
                        $purchaseAmount = $parentPurchaseAmount;
                        $sold           = $parentSold / $factor;
                        $saleAmount     = $parentSaleAmount;
                        $returnedQty    = $parentReturnedQty / $factor;
                        $pReturned      = $parentPReturned / $factor;
                        $adjustments    = $parentAdjustments / $factor;
                        $balance        = $parentClosing / $factor;
                    } else {
                        // Purchased for variant
                        $purchased = 0; $purchaseAmount = 0;
                        foreach ($purchasesList as $pItem) {
                            if ($this->matchSaleItemToVariant($pItem, $v)) {
                                $pUnit = strtolower(trim($pItem->unit ?? ''));
                                $pPPB = (float) ($pItem->pieces_per_box > 0 ? $pItem->pieces_per_box : $ppb);
                                if ($pPPB <= 0) $pPPB = 1;

                                if (in_array($pUnit, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl'])) {
                                    if (isset($pItem->boxes_qty) && ($pItem->boxes_qty > 0 || $pItem->loose_qty > 0)) {
                                        $pPieces = (((int) $pItem->boxes_qty) * $pPPB) + ((int) $pItem->loose_qty);
                                    } else {
                                        [$b, $l] = \App\Http\Controllers\PurchaseController::parseCartonQty($pItem->qty);
                                        $pPieces = ($b * $pPPB) + $l;
                                    }
                                } elseif (in_array($pUnit, ['gm', 'g'])) {
                                    $pPieces = ((float) $pItem->qty) / 1000.0;
                                } else {
                                    $pPieces = (float) $pItem->qty;
                                }

                                $purchased += $pPieces;
                                $purchaseAmount += (float) $pItem->line_total;
                            }
                        }

                        // Purchase Returned for variant
                        $pReturned = 0; $pReturnAmount = 0;
                        foreach ($purchaseReturnsList as $prItem) {
                            if ($this->matchSaleItemToVariant($prItem, $v)) {
                                $pReturned += (float) $prItem->qty;
                                $pReturnAmount += (float) $prItem->line_total;
                            }
                        }

                        // Sold for variant
                        $sold = 0; $saleAmount = 0;
                        foreach ($salesList as $sItem) {
                            if ($this->matchSaleItemToVariant($sItem, $v)) {
                                $sold += (float) $sItem->total_pieces;
                                $saleAmount += (float) $sItem->total;
                            }
                        }

                        // Returned for variant
                        $returnedQty = 0;
                        foreach ($returnsList as $rItem) {
                            $rColor = $rItem->color;
                            if (empty($rColor)) {
                                $saleColors = $saleItemsMap[$rItem->sale_id] ?? [];
                                $rColor = !empty($saleColors) ? $saleColors[0] : '';
                            }
                            $rItemCopy = (object)['qty' => $rItem->qty, 'color' => $rColor];
                            if ($this->matchSaleItemToVariant($rItemCopy, $v)) {
                                $returnedQty += (float) $rItem->qty;
                            }
                        }

                        // Adjustments for variant
                        $adjustments = 0;
                        foreach ($adjList as $adjItem) {
                            if ($this->matchAdjustmentToVariant($adjItem, $v)) {
                                $adjustments += (float) $adjItem->qty;
                            }
                        }

                        // Determine warehouse-specific closing stock accurately
                        $whPieces = $this->getWarehouseStockPieces($product->warehouseStocks, $product, $warehouseId);

                        $vBatchStock = null;
                        if ($product->tracking_type === 'batch') {
                            $bQuery = \App\Models\ProductBatch::where('product_id', $product->id);
                            if (count($parsedVariants) > 1) {
                                $cleanVKey = str_replace(' ', '', $vKey);
                                $bQuery->where(function($q) use ($vKey, $cleanVKey, $vName) {
                                    $q->where('variant_key', $vKey)
                                      ->orWhere('variant_key', $cleanVKey)
                                      ->orWhere('variant_key', $vName);
                                });
                            }
                            if ($warehouseId && $warehouseId !== 'all') {
                                $bQuery->where('warehouse_id', $warehouseId);
                            }
                            $vBatchStock = (float) $bQuery->sum('qty');
                        } elseif ($product->tracking_type === 'serial') {
                            $sQuery = \App\Models\ProductSerial::where('product_id', $product->id)->where('status', 'available');
                            if ($warehouseId && $warehouseId !== 'all') {
                                $sQuery->where('warehouse_id', $warehouseId);
                            }
                            $vBatchStock = (float) $sQuery->count();
                        }

                        if ($vBatchStock !== null) {
                            $balance = max(0, $vBatchStock);
                        } elseif (count($parsedVariants) === 1) {
                            $balance = max(0, $whPieces);
                        } else {
                            $totalVRawStock = 0;
                            foreach ($parsedVariants as $pv) {
                                $totalVRawStock += (float) ($pv['stock'] ?? 0);
                            }
                            $vRaw = (float) ($v['stock'] ?? 0);
                            if ($totalVRawStock > 0 && $whPieces > 0) {
                                $balance = max(0, round(($vRaw / $totalVRawStock) * $whPieces, 2));
                            } else {
                                $balance = ($warehouseId && $warehouseId !== 'all') ? 0 : max(0, $whPieces);
                            }
                        }

                        // Initial Stock for this warehouse context:
                        // Initial = Balance - Purchased + Sold - Returned + Purchased Returned - Adjustments
                        $initial = max(0, $balance - $purchased + $sold - $returnedQty + $pReturned - $adjustments);
                    }

                    // Weighted Average Purchase Price
                    $vPurchPrice = (float) ($v['purch_price'] ?? $productPurchPrice);
                    $initialAmount = $initial * $vPurchPrice;
                    $totalQtyIn = $initial + $purchased;
                    $totalAmountIn = $initialAmount + $purchaseAmount;
                    $averagePrice = $totalQtyIn > 0 ? ($totalAmountIn / $totalQtyIn) : $vPurchPrice;

                    $stockValue = $balance * $averagePrice;
                    if ($product->tracking_type === 'serial') {
                        $sQuery = \App\Models\ProductSerial::where('product_id', $product->id)->where('status', 'available');
                        if ($warehouseId && $warehouseId !== 'all') {
                            $sQuery->where('warehouse_id', $warehouseId);
                        }
                        if (count($parsedVariants) > 1) {
                            $cleanVKey = str_replace(' ', '', $vKey);
                            $sQuery->where(function($q) use ($vKey, $cleanVKey, $vName) {
                                $q->where('variant_key', $vKey)
                                  ->orWhere('variant_key', $cleanVKey)
                                  ->orWhere('variant_key', $vName);
                            });
                        }
                        $availSerials = $sQuery->get();
                        if ($availSerials->count() > 0) {
                            $foundCost = (float) $availSerials->sum('cost_price');
                            $missingCount = max(0, (float)$balance - $availSerials->count());
                            $stockValue = $foundCost + ($missingCount * $averagePrice);
                            $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                        } elseif ($productRebate > 0 && !$rebateAssignedForProduct) {
                            $stockValue = max(0, $stockValue - $productRebate);
                            $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                        }
                    } elseif ($product->tracking_type === 'batch') {
                        $bQuery = \App\Models\ProductBatch::where('product_id', $product->id)->where('qty', '>', 0);
                        if ($warehouseId && $warehouseId !== 'all') {
                            $bQuery->where('warehouse_id', $warehouseId);
                        }
                        if (count($parsedVariants) > 1) {
                            $cleanVKey = str_replace(' ', '', $vKey);
                            $bQuery->where(function($q) use ($vKey, $cleanVKey, $vName) {
                                $q->where('variant_key', $vKey)
                                  ->orWhere('variant_key', $cleanVKey)
                                  ->orWhere('variant_key', $vName);
                            });
                        }
                        $availBatches = $bQuery->get();
                        if ($availBatches->count() > 0) {
                            $stockValue = (float) $availBatches->sum(fn($b) => (float)$b->qty * (float)$b->cost_price);
                            if ($productRebate > 0 && !$rebateAssignedForProduct) {
                                $stockValue = max(0, $stockValue - $productRebate);
                            }
                            $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                        } elseif ($productRebate > 0 && !$rebateAssignedForProduct) {
                            $stockValue = max(0, $stockValue - $productRebate);
                            $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                        }
                    } elseif ($balance > 0) {
                        $costService = app(\App\Services\InventoryCostService::class);
                        $perpetual = $costService->computePerpetualState(
                            (int) $product->id,
                            $dateTo ?: null,
                            null,
                            count($parsedVariants) > 1 ? $v : null
                        );
                        if ($perpetual['qty'] > 0 && $perpetual['unit_cost'] > 0) {
                            $averagePrice = $perpetual['unit_cost'];
                            $stockValue = (abs($balance - $perpetual['qty']) < 0.0001 && (!$warehouseId || $warehouseId === 'all'))
                                ? $perpetual['value']
                                : ($balance * $averagePrice);
                        } elseif ($productRebate > 0 && !$rebateAssignedForProduct) {
                            $stockValue = max(0, $stockValue - $productRebate);
                            $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                        }
                    }
                    $grandTotalValue += $stockValue;
                    $totalCurrentStock += $balance;
                    $totalAdjustments  += $adjustments;
                    $totalSoldAmount   += $saleAmount;

                    if ($isCartonMode) {
                        $ctnLbl = ($product->size_mode === 'by_bandal') ? 'Bndl' : 'Ctn';
                        $cartons = (int) floor($balance / $ppb);
                        $loose   = (int) round($balance - ($cartons * $ppb));
                        $formattedStock = ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs" : "{$cartons} {$ctnLbl}";
                        $cartonDisplay = ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs <span class='text-muted small'>({$ppb} pcs/" . strtolower($ctnLbl) . ")</span>" : "{$cartons} {$ctnLbl} <span class='text-muted small'>({$ppb} pcs/" . strtolower($ctnLbl) . ")</span>";
                    } elseif ($ppb > 1 && $product->size_mode === 'by_size') {
                        $cartons = (int) floor($balance / $ppb);
                        $loose   = (int) round($balance - ($cartons * $ppb));
                        $formattedStock = ($loose > 0) ? "{$cartons} Box . {$loose} Pcs" : "{$cartons} Boxes";
                        $cartonDisplay = ($loose > 0) ? "{$cartons} Box + {$loose} Pcs" : "{$cartons} Box";
                    } else {
                        $cartons = '-';
                        $loose   = $balance;
                        $formattedStock = number_format($balance, (in_array($product->size_mode, ['by_kg','by_gm','by_ton','by_meter','by_feet']) ? 2 : 0)) . " {$vUnitName}";
                        $cartonDisplay = '—';
                    }

                    // Stock Status Badge
                    $status = 'healthy';
                    $ppb = $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;
                    $minQ = $product->alert_quantity ?? (($product->alert_carton_quantity ?? 0) * $ppb);
                    if ($balance <= 0) $status = 'out_of_stock';
                    elseif ($minQ > 0 && $balance < $minQ) $status = 'low_stock';

                    $rowRebate = (!$rebateAssignedForProduct && (!($warehouseId && $warehouseId !== 'all' && $reportMode === 'summary') || $balance > 0))
                        ? $productRebate
                        : 0;
                    if ($rowRebate > 0) {
                        $rebateAssignedForProduct = true;
                    }

                    $rows[] = [
                        'id'              => $product->id,
                        'item_code'       => $product->item_code,
                        'item_name'       => $vName . (!empty(array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) ? ' (' . implode(' | ', array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) . ')' : ''),
                        'category_name'   => $product->category_relation->name ?? 'Standard',
                        'warehouse_name'  => $warehouseDisplay,
                        'unit_name'       => $vUnitName,
                        'size_mode'       => $sizeMode,
                        'initial_stock'   => $initial,
                        'purchased'       => $purchased,
                        'purchase_amount' => $purchaseAmount,
                        'sold'            => $sold,
                        'sale_amount'     => $saleAmount,
                        'returned_qty'    => $returnedQty,
                        'purch_returned_qty' => $pReturned,
                        'adjustments'     => $adjustments,
                        'balance'         => $balance,
                        'formatted_stock' => $formattedStock,
                        'carton_display'  => $cartonDisplay,
                        'cartons'         => $cartons,
                        'loose'           => $loose,
                        'average_price'   => $averagePrice,
                        'rebate_amount'   => $rowRebate,
                        'stock_value'     => $stockValue,
                        'status'          => $status,
                    ];
                }
            } else {
                // Product has no variants
                if ($variantKey && $variantKey !== 'all' && $variantKey !== '') {
                    continue;
                }

                if ($product->tracking_type === 'serial') {
                    $sQuery = \App\Models\ProductSerial::where('product_id', $product->id)->where('status', 'available');
                    if ($warehouseId && $warehouseId !== 'all') {
                        $sQuery->where('warehouse_id', $warehouseId);
                    }
                    $balance = (float) $sQuery->count();
                } elseif ($product->tracking_type === 'batch') {
                    $bQuery = \App\Models\ProductBatch::where('product_id', $product->id)->where('qty', '>', 0);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $bQuery->where('warehouse_id', $warehouseId);
                    }
                    $balance = (float) $bQuery->sum('qty');
                } else {
                    $balance = $this->getWarehouseStockPieces($product->warehouseStocks, $product, $warehouseId);
                }

                [$purchased, $purchaseAmount] = $this->getPurchasedQtyAndNetAmount($product->id, ['from' => $dateFrom, 'to' => $dateTo], $warehouseId);

                // Sold qty & amount
                $saleStatsQuery = DB::table('sale_items')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $product->id)
                    ->whereIn('sales.sale_status', ['posted', 'returned']);
                if ($warehouseId && $warehouseId !== 'all') $saleStatsQuery->where('sale_items.warehouse_id', $warehouseId);
                if ($dateFrom) $saleStatsQuery->whereDate('sale_items.created_at', '>=', $dateFrom);
                if ($dateTo)   $saleStatsQuery->whereDate('sale_items.created_at', '<=', $dateTo);
                $saleStats = $saleStatsQuery->selectRaw('COALESCE(SUM(sale_items.total_pieces),0) as total_qty, COALESCE(SUM(sale_items.total),0) as total_amount')->first();

                $sold       = (float) $saleStats->total_qty;
                $saleAmount = (float) $saleStats->total_amount;

                // Returned qty
                $retQuery = DB::table('stock_movements')
                    ->where('product_id', $product->id)
                    ->where(function ($q) {
                        $q->where('type', 'sale_return')
                          ->orWhere(function ($sub) {
                              $sub->where('type', 'in')->where('ref_type', 'SALE_RETURN');
                          });
                    });
                if ($warehouseId && $warehouseId !== 'all') {
                    $retQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
                }
                if ($dateFrom) $retQuery->whereDate('created_at', '>=', $dateFrom);
                if ($dateTo)   $retQuery->whereDate('created_at', '<=', $dateTo);
                $returnedQty = (float) $retQuery->sum('qty');

                // Purchase Returned qty
                $pRetQuery = DB::table('purchase_return_items as pri')
                    ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                    ->where('pri.product_id', $product->id);
                if ($warehouseId && $warehouseId !== 'all') {
                    $pRetQuery->where('pr.warehouse_id', $warehouseId);
                }
                if ($dateFrom) $pRetQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) >= ?', [$dateFrom]);
                if ($dateTo)   $pRetQuery->whereRaw('COALESCE(pr.return_date, DATE(pr.created_at)) <= ?', [$dateTo]);
                $pReturned = (float) $pRetQuery->sum('pri.qty');

                // Stock Adjustments
                $adjQuery = DB::table('stock_movements')
                    ->where('product_id', $product->id)
                    ->where('type', 'adjustment')
                    ->where(function($q) {
                        $q->whereNull('ref_type')->orWhereNotIn('ref_type', ['INIT', 'OPENING_STOCK']);
                    });
                if ($warehouseId && $warehouseId !== 'all') {
                    $adjQuery->where('note', 'like', "%Warehouse #{$warehouseId}%");
                }
                if ($dateFrom) $adjQuery->whereDate('created_at', '>=', $dateFrom);
                if ($dateTo)   $adjQuery->whereDate('created_at', '<=', $dateTo);
                $adjustments = (float) $adjQuery->sum('qty');

                // Opening stock
                $initial = max(0, $balance - $purchased + $sold - $returnedQty + $pReturned - $adjustments);

                // Weighted Average Purchase Price
                $initialAmount  = $initial * $productPurchPrice;
                $totalQtyIn     = $initial + $purchased;
                $totalAmountIn  = $initialAmount + $purchaseAmount;
                $averagePrice   = $totalQtyIn > 0 ? ($totalAmountIn / $totalQtyIn) : $productPurchPrice;

                $stockValue        = $balance * $averagePrice;
                if ($product->tracking_type === 'serial') {
                    $sQuery = \App\Models\ProductSerial::where('product_id', $product->id)->where('status', 'available');
                    if ($warehouseId && $warehouseId !== 'all') {
                        $sQuery->where('warehouse_id', $warehouseId);
                    }
                    $availSerials = $sQuery->get();
                    if ($availSerials->count() > 0) {
                        $foundCost = (float) $availSerials->sum('cost_price');
                        $missingCount = max(0, (float)$balance - $availSerials->count());
                        $stockValue = $foundCost + ($missingCount * $averagePrice);
                        $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                    } elseif ($productRebate > 0) {
                        $stockValue = max(0, $stockValue - $productRebate);
                        $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                    }
                } elseif ($product->tracking_type === 'batch') {
                    $bQuery = \App\Models\ProductBatch::where('product_id', $product->id)->where('qty', '>', 0);
                    if ($warehouseId && $warehouseId !== 'all') {
                        $bQuery->where('warehouse_id', $warehouseId);
                    }
                    $availBatches = $bQuery->get();
                    if ($availBatches->count() > 0) {
                        $stockValue = (float) $availBatches->sum(fn($b) => (float)$b->qty * (float)$b->cost_price);
                        if ($productRebate > 0) {
                            $stockValue = max(0, $stockValue - $productRebate);
                        }
                        $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                    } elseif ($productRebate > 0) {
                        $stockValue = max(0, $stockValue - $productRebate);
                        $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                    }
                } elseif ($balance > 0) {
                    $costService = app(\App\Services\InventoryCostService::class);
                    $perpetual = $costService->computePerpetualState((int) $product->id, $dateTo ?: null);
                    if ($perpetual['qty'] > 0 && $perpetual['unit_cost'] > 0) {
                        $averagePrice = $perpetual['unit_cost'];
                        $stockValue = (abs($balance - $perpetual['qty']) < 0.0001 && (!$warehouseId || $warehouseId === 'all'))
                            ? $perpetual['value']
                            : ($balance * $averagePrice);
                    } elseif ($productRebate > 0) {
                        $stockValue = max(0, $stockValue - $productRebate);
                        $averagePrice = $balance > 0 ? round($stockValue / $balance, 2) : $averagePrice;
                    }
                }
                $grandTotalValue  += $stockValue;
                $totalCurrentStock += $balance;
                $totalAdjustments  += $adjustments;
                $totalSoldAmount   += $saleAmount;

                // Cartons / Loose
                $isCartonMode = (in_array($product->size_mode, ['by_cartons', 'by_bandal']) || strtolower($unitName) === 'carton');
                $ppb = (float) ($product->pieces_per_box ?? 1);
                if ($ppb <= 0) $ppb = 1;
                if ($isCartonMode) {
                    $ctnLbl = ($product->size_mode === 'by_bandal') ? 'Bndl' : 'Ctn';
                    $cartons = (int) floor($balance / $ppb);
                    $loose   = (int) round($balance - ($cartons * $ppb));
                    $formattedStock = ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs" : "{$cartons} {$ctnLbl}";
                    $cartonDisplay = ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs <span class='text-muted small'>({$ppb} pcs/" . strtolower($ctnLbl) . ")</span>" : "{$cartons} {$ctnLbl} <span class='text-muted small'>({$ppb} pcs/" . strtolower($ctnLbl) . ")</span>";
                } elseif ($ppb > 1 && $product->size_mode === 'by_size') {
                    $cartons = (int) floor($balance / $ppb);
                    $loose   = (int) round($balance - ($cartons * $ppb));
                    $formattedStock = ($loose > 0) ? "{$cartons} Box . {$loose} Pcs" : "{$cartons} Boxes";
                    $cartonDisplay = ($loose > 0) ? "{$cartons} Box + {$loose} Pcs" : "{$cartons} Box";
                } else {
                    $cartons = '-';
                    $loose   = $balance;
                    $formattedStock = number_format($balance, (in_array($product->size_mode, ['by_kg','by_gm','by_ton','by_meter','by_feet']) ? 2 : 0)) . " {$unitName}";
                    $cartonDisplay = '—';
                }

                // Stock Status Badge
                $status = 'healthy';
                $ppb = $product->pieces_per_box > 0 ? $product->pieces_per_box : 1;
                $minQ = $product->alert_quantity ?? (($product->alert_carton_quantity ?? 0) * $ppb);
                if ($balance <= 0) $status = 'out_of_stock';
                elseif ($minQ > 0 && $balance < $minQ) $status = 'low_stock';

                $rows[] = [
                    'id'              => $product->id,
                    'item_code'       => $product->item_code,
                    'item_name'       => $product->item_name,
                    'category_name'   => $product->category_relation->name ?? 'Standard',
                    'warehouse_name'  => $warehouseDisplay,
                    'unit_name'       => $unitName,
                    'size_mode'       => $sizeMode,
                    'initial_stock'   => $initial,
                    'purchased'       => $purchased,
                    'purchase_amount' => $purchaseAmount,
                    'sold'            => $sold,
                    'sale_amount'     => $saleAmount,
                    'returned_qty'    => $returnedQty,
                    'purch_returned_qty' => $pReturned,
                    'adjustments'     => $adjustments,
                    'balance'         => $balance,
                    'formatted_stock' => $formattedStock,
                    'carton_display'  => $cartonDisplay,
                    'cartons'         => $cartons,
                    'loose'           => $loose,
                    'average_price'   => $averagePrice,
                    'rebate_amount'   => $productRebate,
                    'stock_value'     => $stockValue,
                    'status'          => $status,
                ];
            }
        }

        if ($warehouseId && $warehouseId !== 'all' && $reportMode === 'summary') {
            $rows = array_values(array_filter($rows, fn ($r) => (float) ($r['balance'] ?? 0) > 0));
        }

        $totalRebateAmount = round(array_sum(array_column($rows, 'rebate_amount')), 2);

        return response()->json([
            'data'                  => $rows,
            'grand_total'           => $grandTotalValue,
            'total_rebate'          => $totalRebateAmount,
            'total_current_stock'   => $totalCurrentStock,
            'total_adjustments_qty' => $totalAdjustments,
            'total_sold_amount'     => $totalSoldAmount,
        ]);
    }

    /**
     * AJAX endpoint to fetch variants for a specific product for filtering
     */
    public function getProductVariants(Request $request, $productId)
    {
        $product = Product::find($productId);
        if (!$product) {
            return response()->json(['success' => false, 'variants' => []]);
        }

        $variants = [];
        if ($product->color) {
            try {
                $decoded = is_string($product->color) ? json_decode($product->color, true) : $product->color;
                if (is_array($decoded) && count($decoded) > 0) {
                    foreach ($decoded as $v) {
                        $vName = $v['name'] ?? $product->item_name;
                        $vSize = $v['size'] ?? '-';
                        $vColor = $v['color'] ?? '-';
                        $vKey = trim($vName) . '|' . trim($vSize) . '|' . trim($vColor);
                        $vText = $vName . (!empty(array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) ? ' (' . implode(' | ', array_filter([$vSize, $vColor], fn($val) => !empty($val) && trim($val) !== '-' && trim($val) !== '')) . ')' : '');
                        if (!empty($v['barcode'])) {
                            $vText .= ' - [' . $v['barcode'] . ']';
                        }
                        $variants[] = [
                            'key'   => $vKey,
                            'name'  => $vName,
                            'size'  => $vSize,
                            'color' => $vColor,
                            'text'  => $vText,
                        ];
                    }
                }
            } catch (\Exception $e) {}
        }

        return response()->json([
            'success'      => true,
            'has_variants' => count($variants) > 0,
            'variants'     => $variants,
        ]);
    }

    /**
     * AJAX endpoint to fetch full stock history, batches, serials, warehouse breakdown & movements timeline for a product
     */
    public function fetchProductHistory(Request $request, $productId)
    {
        try {
            $product = Product::with(['unit', 'category_relation'])->findOrFail($productId);

            // Determine product default purchase price per piece
            $productPurchPrice = (float) ($product->purchase_price_per_piece ?? 0);
            if ($product->size_mode === 'by_size' || $product->size_mode === 'by_m2') {
                $m2PerPiece        = (float) ($product->pieces_per_m2 ?? 0);
                $purchPerM2        = (float) ($product->purchase_price_per_m2 ?? 0);
                $productPurchPrice = $m2PerPiece * $purchPerM2;
            }

            // Fetch all approved purchases for this product to map exact serial & batch purchase costs
            $pItemsAll = DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->leftJoin('vendors as v', 'v.id', '=', 'p.vendor_id')
                ->where('pi.product_id', $productId)
                ->whereIn('p.status_purchase', ['approved', 'Returned', 'Partial'])
                ->select('pi.*', 'p.invoice_no', 'p.purchase_date', 'v.name as vendor_name')
                ->orderBy('pi.id', 'asc')
                ->get();

            $totalPurchPieces = 0;
            $totalPurchAmount = 0;
            $serialCostMap = [];
            $serialInvoiceMap = [];
            $serialVendorMap = [];
            $batchCostMap = [];

            foreach ($pItemsAll as $pi) {
                $ppb = (float) ($pi->pieces_per_box > 0 ? $pi->pieces_per_box : ($product->pieces_per_box > 0 ? $product->pieces_per_box : 1));
                if ($ppb <= 0) $ppb = 1;
                $unit = strtolower(trim($pi->unit ?? ''));
                $isPiece = in_array($unit, ['pcs', 'pc', 'piece']);
                $isCarton = in_array($unit, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl']) || (!$isPiece && in_array($pi->size_mode, ['by_cartons', 'by_bandal']));

                if ($isCarton) {
                    if (isset($pi->boxes_qty) && ($pi->boxes_qty > 0 || $pi->loose_qty > 0)) {
                        $pPieces = (((int) $pi->boxes_qty) * $ppb) + ((int) $pi->loose_qty);
                    } else {
                        [$b, $l] = \App\Http\Controllers\PurchaseController::parseCartonQty($pi->qty);
                        $pPieces = ($b * $ppb) + $l;
                    }
                } elseif (in_array($unit, ['gm', 'g'])) {
                    $pPieces = ((float) $pi->qty) / 1000.0;
                } else {
                    $pPieces = (float) $pi->qty;
                }

                $sRaw = $pi->serials;
                $sList = is_array($sRaw) ? $sRaw : json_decode($sRaw, true);
                if (is_string($sList)) {
                    $sList = json_decode($sList, true);
                }
                if (!is_array($sList) && is_string($sRaw)) {
                    $sList = preg_split('/[\r\n,]+/', $sRaw);
                }

                if ($pPieces <= 0 && is_array($sList) && count($sList) > 0) {
                    $pPieces = count($sList);
                }

                $lineTotal = (float) ($pi->line_total ?? 0);
                $lineUnitCost = ($pPieces > 0 && $lineTotal > 0)
                    ? round($lineTotal / $pPieces, 2)
                    : (float) $pi->price;

                $totalPurchPieces += $pPieces;
                $totalPurchAmount += $lineTotal;

                if (is_array($sList)) {
                    foreach ($sList as $sn) {
                        $cleanSn = trim((string)$sn);
                        if ($cleanSn !== '') {
                            $serialCostMap[$cleanSn] = $lineUnitCost;
                            $serialInvoiceMap[$cleanSn] = $pi->invoice_no ?? null;
                            $serialVendorMap[$cleanSn] = $pi->vendor_name ?? null;
                        }
                    }
                }

                if (!empty($pi->batch_no)) {
                    $cleanBNo = trim((string)$pi->batch_no);
                    if ($cleanBNo !== '') {
                        $batchCostMap[$cleanBNo] = $lineUnitCost;
                    }
                }
            }

            $productAvgPurchCost = ($totalPurchPieces > 0 && $totalPurchAmount > 0)
                ? round($totalPurchAmount / $totalPurchPieces, 2)
                : $productPurchPrice;

            // 1. Batches
            $batches = [];
            if (\Illuminate\Support\Facades\Schema::hasTable('product_batches')) {
                try {
                    $batchesCollection = DB::table('product_batches as b')
                        ->leftJoin('warehouses as w', 'w.id', '=', 'b.warehouse_id')
                        ->where('b.product_id', $productId)
                        ->select(
                            'b.*',
                            DB::raw("COALESCE(w.warehouse_name, 'Main Stock') as warehouse_name")
                        )
                        ->orderBy('b.expiry_date', 'asc')
                        ->get();

                    $batchMap = [];
                    foreach ($batchesCollection as $b) {
                        $expDate = $b->expiry_date ?? null;
                        $mfgDate = $b->mfg_date ?? null;

                        // Fallback to sale_items if exp_date or mfg_date on batch is empty
                        if (empty($expDate) || empty($mfgDate)) {
                            $saleFallback = DB::table('sale_items')
                                ->where('product_id', $productId)
                                ->where(function($q) use ($b) {
                                    if (!empty($b->id)) $q->where('batch_id', $b->id);
                                    if (!empty($b->batch_no)) $q->orWhere('batch_no', $b->batch_no);
                                })
                                ->where(function($q) {
                                    $q->whereNotNull('exp_date')->orWhereNotNull('mfg_date');
                                })
                                ->select('exp_date', 'mfg_date')
                                ->first();

                            if ($saleFallback) {
                                if (empty($expDate) && !empty($saleFallback->exp_date)) {
                                    $expDate = $saleFallback->exp_date;
                                }
                                if (empty($mfgDate) && !empty($saleFallback->mfg_date)) {
                                    $mfgDate = $saleFallback->mfg_date;
                                }
                            }
                        }

                        $status = 'active';
                        if ($expDate) {
                            try {
                                $exp = \Carbon\Carbon::parse($expDate);
                                if ($exp->isPast()) {
                                    $status = 'expired';
                                } elseif ($exp->diffInDays(now()) <= 30) {
                                    $status = 'near_expiry';
                                }
                            } catch (\Exception $e) {}
                        }

                        $bKey = !empty($b->batch_no) ? $b->batch_no : ('BATCH-' . $b->id);
                        $batchCost = null;
                        $hasExactBatchCost = !empty($b->batch_no) && isset($batchCostMap[$b->batch_no]);
                        if ($hasExactBatchCost) {
                            $batchCost = $batchCostMap[$b->batch_no];
                        } else {
                            $storedBCost = (float) ($b->cost_price ?? 0);
                            if ($storedBCost > 0) {
                                $batchCost = $storedBCost;
                            } elseif ($productAvgPurchCost > 0) {
                                $batchCost = $productAvgPurchCost;
                            } else {
                                $batchCost = $productPurchPrice;
                            }
                        }

                        // Sync product_batches cost_price only when missing (<= 0)
                        if ($batchCost > 0 && !empty($b->id) && (float)($b->cost_price ?? 0) <= 0) {
                            try {
                                DB::table('product_batches')->where('id', $b->id)->update(['cost_price' => $batchCost]);
                            } catch (\Throwable $e) {}
                        }

                        $batchMap[$bKey] = [
                            'id'             => $b->id ?? 0,
                            'batch_no'       => $b->batch_no ?? '-',
                            'variant_key'    => $b->variant_key ?? '-',
                            'warehouse_name' => $b->warehouse_name ?? 'Main Stock',
                            'mfg_date'       => !empty($mfgDate) ? date('d M Y', strtotime($mfgDate)) : '-',
                            'expiry_date'    => !empty($expDate) ? date('d M Y', strtotime($expDate)) : '-',
                            'qty'            => (float) ($b->qty ?? 0),
                            'cost_price'     => (float) $batchCost,
                            'remarks'        => $b->remarks ?? '-',
                            'status'         => $status,
                        ];
                    }

                    // Also check if sale_items has batch / expiry entries not in product_batches table
                    $saleBatches = DB::table('sale_items as si')
                        ->leftJoin('warehouses as w', 'w.id', '=', 'si.warehouse_id')
                        ->where('si.product_id', $productId)
                        ->where(function($q) {
                            $q->whereNotNull('si.batch_no')->orWhereNotNull('si.exp_date');
                        })
                        ->select(
                            'si.batch_no',
                            'si.mfg_date',
                            'si.exp_date',
                            'si.price',
                            DB::raw("COALESCE(w.warehouse_name, 'Main Stock') as warehouse_name"),
                            DB::raw("SUM(si.total_pieces) as qty")
                        )
                        ->groupBy('si.batch_no', 'si.mfg_date', 'si.exp_date', 'si.price', 'w.warehouse_name')
                        ->get();

                    foreach ($saleBatches as $sb) {
                        $bNo = !empty($sb->batch_no) ? $sb->batch_no : 'SALE-BATCH';
                        if (!isset($batchMap[$bNo])) {
                            $expDate = $sb->exp_date ?? null;
                            $mfgDate = $sb->mfg_date ?? null;
                            $status = 'active';
                            if ($expDate) {
                                try {
                                    $exp = \Carbon\Carbon::parse($expDate);
                                    if ($exp->isPast()) {
                                        $status = 'expired';
                                    } elseif ($exp->diffInDays(now()) <= 30) {
                                        $status = 'near_expiry';
                                    }
                                } catch (\Exception $e) {}
                            }
                            $batchMap[$bNo] = [
                                'id'             => 0,
                                'batch_no'       => $bNo,
                                'variant_key'    => '-',
                                'warehouse_name' => $sb->warehouse_name ?? 'Main Stock',
                                'mfg_date'       => !empty($mfgDate) ? date('d M Y', strtotime($mfgDate)) : '-',
                                'expiry_date'    => !empty($expDate) ? date('d M Y', strtotime($expDate)) : '-',
                                'qty'            => (float) ($sb->qty ?? 0),
                                'cost_price'     => (float) ($sb->price ?? 0),
                                'remarks'        => 'Sale Invoice Batch',
                                'status'         => $status,
                            ];
                        }
                    }

                    $batches = array_values($batchMap);

                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Error fetching product batches: " . $e->getMessage());
                }
            }

            // 2. Serials
            $serials = [];
            if (\Illuminate\Support\Facades\Schema::hasTable('product_serials')) {
                try {
                    $serialRebates = [];
                    if (\Illuminate\Support\Facades\Schema::hasTable('vendor_rebate_voucher_items') && \Illuminate\Support\Facades\Schema::hasTable('vendor_rebate_vouchers')) {
                        $serialRebates = DB::table('vendor_rebate_voucher_items as vrvi')
                            ->join('vendor_rebate_vouchers as vrv', 'vrv.id', '=', 'vrvi.vendor_rebate_voucher_id')
                            ->where('vrvi.product_id', $productId)
                            ->whereNotNull('vrvi.product_serial_id')
                            ->whereNull('vrv.deleted_at')
                            ->where('vrv.status', 'posted')
                            ->groupBy('vrvi.product_serial_id')
                            ->selectRaw('vrvi.product_serial_id, COALESCE(SUM(vrvi.rebate_amount), 0) as total_rebate')
                            ->pluck('total_rebate', 'product_serial_id')
                            ->toArray();
                    }

                    // Map sold serial numbers to their latest posted/returned sale invoice
                    $serialSaleInvoiceMap = [];
                    $saleSerialRows = DB::table('sale_items as si')
                        ->join('sales as sa', 'sa.id', '=', 'si.sale_id')
                        ->where('si.product_id', $productId)
                        ->whereIn('sa.sale_status', ['posted', 'returned'])
                        ->whereNotNull('si.serials')
                        ->orderBy('sa.id', 'asc')
                        ->select('sa.id as sale_id', 'sa.invoice_no', 'si.serials')
                        ->get();
                    foreach ($saleSerialRows as $ssr) {
                        $decodedSn = json_decode($ssr->serials, true);
                        if (is_string($decodedSn)) {
                            $decodedSn = json_decode($decodedSn, true);
                        }
                        if (is_array($decodedSn)) {
                            foreach ($decodedSn as $snItem) {
                                $snKey = trim((string) $snItem);
                                if ($snKey !== '') {
                                    $serialSaleInvoiceMap[$snKey] = [
                                        'sale_id' => $ssr->sale_id,
                                        'invoice_no' => $ssr->invoice_no ?: ('#' . $ssr->sale_id),
                                    ];
                                }
                            }
                        }
                    }

                    $serials = DB::table('product_serials as s')
                        ->leftJoin('warehouses as w', 'w.id', '=', 's.warehouse_id')
                        ->leftJoin('product_batches as b', 'b.id', '=', 's.batch_id')
                        ->where('s.product_id', $productId)
                        ->select(
                            's.*',
                            'b.batch_no',
                            'b.expiry_date',
                            'b.mfg_date',
                            DB::raw("COALESCE(w.warehouse_name, 'Main Stock') as warehouse_name")
                        )
                        ->orderBy('s.created_at', 'desc')
                        ->get()
                        ->map(function ($s) use ($productId, $serialCostMap, $serialInvoiceMap, $serialVendorMap, $serialRebates, $serialSaleInvoiceMap, $productAvgPurchCost, $productPurchPrice) {
                            $expDate = $s->expiry_date ?? null;
                            if (empty($expDate) && !empty($s->batch_no)) {
                                $saleExp = DB::table('sale_items')
                                    ->where('product_id', $productId)
                                    ->where('batch_no', $s->batch_no)
                                    ->whereNotNull('exp_date')
                                    ->value('exp_date');
                                if ($saleExp) $expDate = $saleExp;
                            }

                            $cleanSn = trim((string)($s->serial_number ?? ''));
                            $cost = null;
                            $invNo = null;
                            $vendorName = $cleanSn !== '' ? ($serialVendorMap[$cleanSn] ?? null) : null;
                            $rebateAmt = round((float) ($serialRebates[$s->id] ?? 0), 2);

                            // 1. Exact match from purchase invoices (for invoice/vendor metadata & fallback if cost_price missing)
                            $hasExactSerialCost = $cleanSn !== '' && isset($serialCostMap[$cleanSn]);
                            if ($hasExactSerialCost) {
                                $invNo = $serialInvoiceMap[$cleanSn] ?? null;
                            }

                            $storedCost = (float) ($s->cost_price ?? 0);
                            if ($storedCost > 0) {
                                // Respect stored cost_price (which reflects vendor rebates)
                                $cost = $storedCost;
                            } elseif ($hasExactSerialCost) {
                                $cost = max(0, round($serialCostMap[$cleanSn] - $rebateAmt, 2));
                            } elseif ($productAvgPurchCost > 0) {
                                $cost = max(0, round($productAvgPurchCost - $rebateAmt, 2));
                            } else {
                                $cost = max(0, round($productPurchPrice - $rebateAmt, 2));
                            }

                            // Only sync product_serials cost_price when it was missing (<= 0)
                            if ($cost > 0 && !empty($s->id) && $storedCost <= 0) {
                                try {
                                    DB::table('product_serials')->where('id', $s->id)->update(['cost_price' => $cost]);
                                } catch (\Throwable $e) {}
                            }

                            $remarks = $s->remarks ?? '-';
                            if (($remarks === '-' || empty($remarks)) && $invNo) {
                                $remarks = 'Purchased on ' . $invNo;
                            }

                            $saleInvInfo = ($cleanSn !== '' && strtolower($s->status ?? '') === 'sold')
                                ? ($serialSaleInvoiceMap[$cleanSn] ?? null)
                                : null;

                            return [
                                'id'              => $s->id ?? 0,
                                'serial_number'   => $s->serial_number ?? '-',
                                'batch_no'        => $s->batch_no ?? '-',
                                'variant_key'     => $s->variant_key ?? '-',
                                'warehouse_name'  => $s->warehouse_name ?? 'Main Stock',
                                'vendor_name'     => $vendorName ?: '-',
                                'status'          => strtolower($s->status ?? 'available'),
                                'cost_price'      => (float) $cost,
                                'rebate_amount'   => $rebateAmt,
                                'expiry_date'     => !empty($expDate) ? date('d M Y', strtotime($expDate)) : '-',
                                'remarks'         => $remarks,
                                'sale_invoice_no' => $saleInvInfo['invoice_no'] ?? '-',
                                'sale_id'         => $saleInvInfo['sale_id'] ?? null,
                                'created_at'      => !empty($s->created_at) ? date('d M Y h:i A', strtotime($s->created_at)) : '-',
                            ];
                        });
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Error fetching product serials: " . $e->getMessage());
                }
            }

            // 3. Warehouse Stocks Breakdown
            $ppb = (float) ($product->pieces_per_box ?? 1);
            if ($ppb <= 0) $ppb = 1;
            $unitName = $product->unit->name ?? 'Pcs';
            $isCartonMode = (in_array($product->size_mode, ['by_cartons', 'by_bandal']) || strtolower($unitName) === 'carton');
            $ctnLbl = ($product->size_mode === 'by_bandal') ? 'Bndl' : 'Ctn';

            $warehouseStocks = [];
            $totalStock = 0;
            if (\Illuminate\Support\Facades\Schema::hasTable('warehouse_stocks')) {
                try {
                    $warehouseStocks = DB::table('warehouse_stocks as ws')
                        ->leftJoin('warehouses as w', 'w.id', '=', 'ws.warehouse_id')
                        ->where('ws.product_id', $productId)
                        ->select(
                            'ws.*',
                            DB::raw("COALESCE(w.warehouse_name, 'Main Stock') as warehouse_name")
                        )
                        ->get()
                        ->map(function ($ws) use ($isCartonMode, $ppb, $ctnLbl) {
                            $totalPieces = (float) ($ws->total_pieces ?? 0);
                            if ($totalPieces == 0.0 && (float) ($ws->quantity ?? 0) > 0) {
                                $totalPieces = (float) $ws->quantity * $ppb;
                            }
                            $boxesQty   = (float) ($ws->boxes_quantity ?? $ws->quantity ?? 0);
                            if ($isCartonMode) {
                                $cartons = (int) floor($totalPieces / $ppb);
                                $loose   = (int) round($totalPieces - ($cartons * $ppb));
                                $formatted = ($loose > 0) ? "{$cartons} {$ctnLbl} + {$loose} Pcs" : "{$cartons} {$ctnLbl}";
                            } else {
                                $formatted = number_format($totalPieces, 2);
                            }

                            return [
                                'warehouse_name'  => $ws->warehouse_name ?? 'Main Stock',
                                'boxes_quantity'  => $boxesQty,
                                'total_pieces'    => $totalPieces,
                                'formatted_stock' => $formatted,
                                'remarks'         => $ws->remarks ?? '-',
                            ];
                        });

                    $totalStock = (float) collect($warehouseStocks)->sum('total_pieces');
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error("Error fetching warehouse stocks: " . $e->getMessage());
                }
            }

            // 4. Stock Movement Timeline
            $movements = [];
            try {
                $movements = DB::table('stock_movements')
                    ->where('product_id', $productId)
                    ->orderBy('created_at', 'desc')
                    ->get()
                    ->map(function ($m) {
                        $typeBadge = 'info';
                        $typeLabel = strtoupper($m->type ?? '');
                        if (($m->type ?? '') === 'in' || ($m->type ?? '') === 'assembly_in') {
                            $typeBadge = 'success';
                            $typeLabel = 'INWARD (+)';
                        } elseif (($m->type ?? '') === 'out' || ($m->type ?? '') === 'assembly_out') {
                            $typeBadge = 'danger';
                            $typeLabel = 'OUTWARD (-)';
                        } elseif (($m->type ?? '') === 'adjustment') {
                            $typeBadge = 'warning';
                            $typeLabel = 'ADJUSTMENT (' . (($m->qty ?? 0) >= 0 ? '+' : '') . ')';
                        } elseif (($m->type ?? '') === 'sale_return') {
                            $typeBadge = 'info';
                            $typeLabel = 'SALE RETURN (+)';
                        }

                        return [
                            'id'          => $m->id ?? 0,
                            'date'        => !empty($m->created_at) ? date('d M Y h:i A', strtotime($m->created_at)) : '-',
                            'type'        => $typeLabel,
                            'type_badge'  => $typeBadge,
                            'qty'         => (float) ($m->qty ?? 0),
                            'ref_type'    => $m->ref_type ?? 'GENERAL',
                            'note'        => $m->note ?? 'N/A',
                        ];
                    });
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error("Error fetching stock movements: " . $e->getMessage());
            }

            // Calculate available serials count and non-serial stock
            $availableSerialsCount = collect($serials)->where('status', 'available')->count();
            $nonSerialStock = max(0, (float)$totalStock - $availableSerialsCount);

            return response()->json([
                'success'                 => true,
                'product_name'            => $product->item_name,
                'item_code'               => $product->item_code,
                'category_name'           => $product->category_relation->name ?? 'Standard',
                'unit_name'               => $unitName,
                'total_stock'             => (float) $totalStock,
                'available_serials_count' => $availableSerialsCount,
                'non_serial_stock'        => (float) $nonSerialStock,
                'batches'                 => $batches,
                'serials'                 => $serials,
                'warehouse_stocks'        => $warehouseStocks,
                'history'                 => $movements
            ]);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("fetchProductHistory global exception: " . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'history' => []
            ], 500);
        }
    }

    // ═══════════════════════════════════════════════════════════
    // ITEM STOCK LEDGER — In/Out report with date, item, vendor,
    // customer filters + moving-average balance
    // ═══════════════════════════════════════════════════════════
    public function stock_ledger_report()
    {
        $products = Product::orderBy('item_name')->get(['id', 'item_code', 'item_name']);
        $vendors = \App\Models\Vendor::orderBy('name')->get(['id', 'name']);
        $customers = \App\Models\Customer::orderBy('customer_name')->get(['id', 'customer_name']);

        $minPurchase = DB::table('purchases')->min('purchase_date');
        $minSale = DB::table('sales')->min('created_at');
        $candidates = [];
        if ($minPurchase) $candidates[] = substr($minPurchase, 0, 10);
        if ($minSale) $candidates[] = substr($minSale, 0, 10);
        $defaultStartDate = !empty($candidates) ? min($candidates) : date('Y-01-01');

        return view('admin_panel.reporting.stock_ledger_report', compact('products', 'vendors', 'customers', 'defaultStartDate'));
    }

    public function fetchStockLedger(Request $request)
    {
        try {
            $start = $request->start_date;          // Y-m-d or null
            $end = $request->end_date;              // Y-m-d or null
            $itemId = $request->item_id;            // product id or 'all'
            $vendorId = $request->vendor_id;        // vendor id or 'all'
            $customerId = $request->customer_id;    // customer id or 'all'
            $movementType = $request->movement_type ?: 'all'; // all | in | out

            if ($itemId === 'all' || $itemId === '') $itemId = null;
            if ($vendorId === 'all' || $vendorId === '') $vendorId = null;
            if ($customerId === 'all' || $customerId === '') $customerId = null;

            // ── Resolve which products to show ──
            $productsQuery = Product::query()->orderBy('item_name');
            if ($itemId) $productsQuery->where('id', $itemId);
            $products = $productsQuery->get(['id', 'item_code', 'item_name', 'pieces_per_box', 'purchase_price_per_piece', 'size_mode']);

            $productIds = $products->pluck('id')->map(fn($v) => (int) $v)->all();

            $emptySummary = ['total_in' => 0, 'total_out' => 0, 'total_records' => 0];
            if (empty($productIds)) {
                return response()->json(['success' => true, 'groups' => [], 'summary' => $emptySummary]);
            }

            // ── Gather movements ──
            $movements = []; // per product id

            // Purchases (IN)
            $purchases = DB::table('purchase_items as pi')
                ->join('purchases as p', 'p.id', '=', 'pi.purchase_id')
                ->leftJoin('vendors as v', 'v.id', '=', 'p.vendor_id')
                ->whereIn('p.status_purchase', ['approved', 'Returned', 'Partial'])
                ->whereIn('pi.product_id', $productIds)
                ->select(
                    'pi.id', 'pi.product_id', 'pi.qty', 'pi.unit', 'pi.size_mode', 'pi.pieces_per_box',
                    'pi.boxes_qty', 'pi.loose_qty', 'pi.price', 'pi.line_total',
                    'p.purchase_date as txn_date', 'p.created_at as created_at', 'p.invoice_no', 'p.vendor_id',
                    DB::raw("COALESCE(v.name, 'Unknown Vendor') as party")
                )->get();

            foreach ($purchases as $row) {
                $product = $products->firstWhere('id', $row->product_id) ?? $products->firstWhere('id', (string) $row->product_id);
                $qty = $this->purchasePiecesQty($row, $product);
                if ($qty <= 0) continue;
                $cost = ((float) ($row->line_total ?? 0)) > 0
                    ? (float) $row->line_total
                    : (float) ($row->price ?? 0) * $qty;
                $date = substr((string) ($row->txn_date ?? $row->created_at ?? ''), 0, 10);
                if (!$date) $date = date('Y-m-d');
                $time = '';
                if (!empty($row->created_at)) {
                    $ts = strtotime($row->created_at);
                    $time = $ts ? date('H:i:s', $ts) : '';
                }
                $movements[$row->product_id][] = [
                    'date' => $date, 'time' => $time, 'sort_rank' => 1,
                    'sort_id' => (int) $row->id,
                    'type' => 'PI', 'type_label' => 'Purchase Invoice',
                    'party' => $row->party ?: 'Unknown Vendor',
                    'in_qty' => $qty, 'out_qty' => 0.0, 'cost' => $cost,
                    'invoice_no' => $row->invoice_no ?? '',
                    'party_type' => 'vendor', 'party_id' => $row->vendor_id,
                ];
            }

            // Sales (OUT)
            $sales = DB::table('sale_items as si')
                ->join('sales as s', 's.id', '=', 'si.sale_id')
                ->leftJoin('customers as c', 'c.id', '=', 's.customer_id')
                ->whereNotIn('s.sale_status', ['draft', 'cancelled', 'quotation'])
                ->where('si.is_manual', 0)
                ->whereIn('si.product_id', $productIds)
                ->select(
                    'si.id', 'si.product_id',
                    DB::raw('COALESCE(NULLIF(si.total_pieces, 0), si.qty, 0) as qty'),
                    's.created_at as txn_date', 's.invoice_no', 's.customer_id',
                    DB::raw("COALESCE(NULLIF(c.customer_name, ''), NULLIF(s.walkin_name, ''), 'WALK-IN CUSTOMER') as party")
                )->get();

            foreach ($sales as $row) {
                $qty = (float) ($row->qty ?? 0);
                if ($qty <= 0) continue;
                $ts = strtotime((string) $row->txn_date);
                $date = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
                $time = $ts ? date('H:i:s', $ts) : '';
                $movements[$row->product_id][] = [
                    'date' => $date, 'time' => $time, 'sort_rank' => 2,
                    'sort_id' => (int) $row->id,
                    'type' => 'SI', 'type_label' => 'Sale Invoice',
                    'party' => $row->party ?: 'WALK-IN CUSTOMER',
                    'in_qty' => 0.0, 'out_qty' => $qty, 'cost' => 0.0,
                    'invoice_no' => $row->invoice_no ?? '',
                    'party_type' => 'customer', 'party_id' => $row->customer_id,
                ];
            }

            // Purchase Returns (OUT)
            if (Schema::hasTable('purchase_returns') && Schema::hasTable('purchase_return_items')) {
                $pReturns = DB::table('purchase_return_items as pri')
                    ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
                    ->leftJoin('vendors as v', 'v.id', '=', 'pr.vendor_id')
                    ->whereIn('pri.product_id', $productIds)
                    ->select(
                        'pri.id', 'pri.product_id', 'pri.qty', 'pr.return_date as txn_date',
                        DB::raw('pr.return_invoice as invoice_no'), 'pr.vendor_id',
                        DB::raw("COALESCE(v.name, 'Unknown Vendor') as party")
                    )->get();
                foreach ($pReturns as $row) {
                    $qty = (float) ($row->qty ?? 0);
                    if ($qty <= 0) continue;
                    $ts = strtotime((string) ($row->txn_date ?? ''));
                    $date = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
                    $movements[$row->product_id][] = [
                        'date' => $date, 'time' => '', 'sort_rank' => 3,
                        'sort_id' => (int) $row->id,
                        'type' => 'PR', 'type_label' => 'Purchase Return',
                        'party' => $row->party ?: 'Unknown Vendor',
                        'in_qty' => 0.0, 'out_qty' => $qty, 'cost' => 0.0,
                        'invoice_no' => $row->invoice_no ?? '',
                        'party_type' => 'vendor', 'party_id' => $row->vendor_id,
                    ];
                }
            }

            // Sale Returns (IN)
            if (Schema::hasTable('sale_returns') && Schema::hasTable('sale_return_items')) {
                $sReturns = DB::table('sale_return_items as sri')
                    ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                    ->leftJoin('customers as c', 'c.id', '=', 'sr.customer_id')
                    ->whereIn('sri.product_id', $productIds)
                    ->where('sri.is_manual', 0)
                    ->select(
                        'sri.id', 'sri.product_id', 'sri.qty', 'sr.return_date as txn_date',
                        DB::raw('sr.return_invoice as invoice_no'), 'sr.customer_id',
                        DB::raw("COALESCE(NULLIF(c.customer_name, ''), 'WALK-IN CUSTOMER') as party")
                    )->get();
                foreach ($sReturns as $row) {
                    $qty = (float) ($row->qty ?? 0);
                    if ($qty <= 0) continue;
                    $ts = strtotime((string) ($row->txn_date ?? ''));
                    $date = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
                    $movements[$row->product_id][] = [
                        'date' => $date, 'time' => '', 'sort_rank' => 4,
                        'sort_id' => (int) $row->id,
                        'type' => 'SR', 'type_label' => 'Sale Return',
                        'party' => $row->party ?: 'WALK-IN CUSTOMER',
                        'in_qty' => $qty, 'out_qty' => 0.0, 'cost' => 0.0,
                        'invoice_no' => $row->invoice_no ?? '',
                        'party_type' => 'customer', 'party_id' => $row->customer_id,
                    ];
                }
            }

            // ── Current on-hand per product ──
            $stockMap = [];
            if (Schema::hasTable('warehouse_stocks')) {
                $stockMap = DB::table('warehouse_stocks as ws')
                    ->join('products as p', 'p.id', '=', 'ws.product_id')
                    ->whereIn('ws.product_id', $productIds)
                    ->select('ws.product_id')
                    ->selectRaw("SUM(CASE WHEN COALESCE(ws.total_pieces,0) <> 0 THEN ws.total_pieces ELSE COALESCE(ws.quantity,0) * COALESCE(NULLIF(p.pieces_per_box,0),1) END) as stock")
                    ->groupBy('ws.product_id')
                    ->pluck('stock', 'ws.product_id')->all();
            }

            $groups = [];
            $grandIn = 0.0;
            $grandOut = 0.0;

            foreach ($products as $product) {
                $pid = (int) $product->id;
                $prodMovements = $movements[$pid] ?? $movements[(string) $pid] ?? [];

                usort($prodMovements, function ($a, $b) {
                    $ka = $a['date'] . ' ' . ($a['time'] ?: '00:00:00') . ' ' . sprintf('%03d', $a['sort_rank']) . sprintf('%08d', $a['sort_id']);
                    $kb = $b['date'] . ' ' . ($b['time'] ?: '00:00:00') . ' ' . sprintf('%03d', $b['sort_rank']) . sprintf('%08d', $b['sort_id']);
                    return strcmp($ka, $kb);
                });

                $currentStock = (float) ($stockMap[$pid] ?? $stockMap[(string) $pid] ?? 0);

                // ── Opening balance for the requested window ──
                $netSinceStart = 0.0;
                foreach ($prodMovements as $m) {
                    if ($start && $m['date'] < $start) continue;
                    $netSinceStart += $m['in_qty'] - $m['out_qty'];
                }
                $opening = $currentStock - $netSinceStart;

                // ── Opening average purchase cost ──
                $qtyBefore = 0.0;
                $amtBefore = 0.0;
                if ($start) {
                    foreach ($prodMovements as $m) {
                        if ($m['date'] >= $start) break; // sorted ascending
                        if ($m['type'] === 'PI' && $m['in_qty'] > 0) {
                            $qtyBefore += $m['in_qty'];
                            $amtBefore += $m['cost'];
                        }
                    }
                }
                $openingAvg = $qtyBefore > 0
                    ? ($amtBefore / $qtyBefore)
                    : (float) ($product->purchase_price_per_piece ?? 0);

                // ── Walk the movements ──
                $balance = $opening;
                $avg = $openingAvg;
                $stockValue = max(0, $opening) * $openingAvg;
                $rows = [];
                $totalIn = 0.0;
                $totalOut = 0.0;

                foreach ($prodMovements as $m) {
                    if ($start && $m['date'] < $start) continue;
                    if ($end && $m['date'] > $end) break; // sorted ascending

                    $inQty = $m['in_qty'];
                    $outQty = $m['out_qty'];

                    if ($inQty > 0) {
                        $oldBal = $balance;
                        $oldAvg = $avg;
                        // Unit cost of incoming items
                        $unitCost = ($m['type'] === 'PI') ? ($m['cost'] / $inQty) : $oldAvg;
                        // Total added value
                        $totalCostAdded = ($m['type'] === 'PI') ? $m['cost'] : ($inQty * $oldAvg);

                        if ($oldBal > 0) {
                            $avg = (($oldBal * $oldAvg) + $totalCostAdded) / ($oldBal + $inQty);
                        } else {
                            // No current stock; incoming first covers shortage, rest takes incoming price
                            $remainingAfterCoveringShortfall = max(0, $oldBal + $inQty);
                            if ($remainingAfterCoveringShortfall > 0) $avg = $unitCost;
                        }
                        $balance = $oldBal + $inQty;
                        $stockValue = max(0, $balance) * $avg;
                    }
                    if ($outQty > 0) {
                        $balance -= $outQty;
                        $stockValue -= $outQty * $avg;
                        if ($stockValue < 0) $stockValue = 0.0;
                    }

                    $hide = ($movementType === 'in' && $inQty <= 0) || ($movementType === 'out' && $outQty <= 0);

                    // Party filters restrict which rows are listed; balance still reflects full stock history
                    if ($vendorId || $customerId) {
                        $partyMatch = false;
                        if ($vendorId && ($m['party_type'] ?? '') === 'vendor' && (string) ($m['party_id'] ?? '') === (string) $vendorId) $partyMatch = true;
                        if ($customerId && ($m['party_type'] ?? '') === 'customer' && (string) ($m['party_id'] ?? '') === (string) $customerId) $partyMatch = true;
                        if (!$partyMatch) $hide = true;
                    }

                    if (!$hide) {
                        $totalIn += $inQty;
                        $totalOut += $outQty;

                        $rows[] = [
                            'date' => $m['date'] ? date('d/m/Y', strtotime($m['date'])) : '-',
                            'type' => $m['type'],
                            'type_label' => $m['type_label'],
                            'party' => $m['party'],
                            'invoice_no' => $m['invoice_no'] ?? '',
                            'in_qty' => round($inQty, 3),
                            'out_qty' => round($outQty, 3),
                            'balance' => round($balance, 3),
                            'avg_price' => round($avg, 2),
                        ];
                    }
                }

                $closing = $balance;

                if (empty($rows) && !$itemId) {
                    $restricting = $start || $end || $vendorId || $customerId || $movementType !== 'all';
                    if ($restricting || abs($opening) < 0.0001) {
                        continue; // skip untouched items
                    }
                }

                $groups[] = [
                    'product_id' => $pid,
                    'item_code' => $product->item_code ?? '',
                    'item_name' => $product->item_name ?? '',
                    'opening_qty' => round($opening, 3),
                    'opening_avg' => round($openingAvg, 2),
                    'closing_qty' => round($closing, 3),
                    'total_in' => round($totalIn, 3),
                    'total_out' => round($totalOut, 3),
                    'rows' => $rows,
                ];

                $grandIn += $totalIn;
                $grandOut += $totalOut;
            }

            return response()->json([
                'success' => true,
                'groups' => $groups,
                'summary' => [
                    'total_in' => round($grandIn, 3),
                    'total_out' => round($grandOut, 3),
                    'total_records' => collect($groups)->sum(fn($g) => count($g['rows'])),
                ],
            ]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('fetchStockLedger error: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => $e->getMessage(), 'groups' => []], 500);
        }
    }

    private function purchasePiecesQty($row, $product)
    {
        $ppb = (float) ($row->pieces_per_box ?? 0);
        if ($ppb <= 0) $ppb = (float) ($product->pieces_per_box ?? 1);
        if ($ppb <= 0) $ppb = 1.0;

        $unit = strtolower(trim((string) ($row->unit ?? '')));
        $isPiece = in_array($unit, ['pcs', 'pc', 'piece']);
        $isCarton = in_array($unit, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl'])
            || (!$isPiece && in_array($row->size_mode, ['by_cartons', 'by_bandal']));

        if ($isCarton) {
            if (((float) ($row->boxes_qty ?? 0)) > 0 || ((float) ($row->loose_qty ?? 0)) > 0) {
                return ((float) ($row->boxes_qty ?? 0) * $ppb) + (float) ($row->loose_qty ?? 0);
            }
            [$b, $l] = PurchaseController::parseCartonQty($row->qty);
            return ($b * $ppb) + $l;
        }
        if (in_array($unit, ['gm', 'g'])) {
            return (float) ($row->qty ?? 0) / 1000.0;
        }
        return (float) ($row->qty ?? 0);
    }

    public function profit_loss_report(Request $request)
    {
        $products = Product::orderBy('item_name')->get();
        $categories = Category::orderBy('name')->get();
        $custQuery = DB::table('customers')->orderBy('customer_name');
        if ($request->filled('province') && $request->province !== 'all') {
            $custQuery->where('province', $request->province);
        }
        if ($request->filled('city') && $request->city !== 'all') {
            $custQuery->where('city', $request->city);
        }
        if ($request->filled('area') && $request->area !== 'all') {
            $custQuery->where('area', $request->area);
        }
        $customers = $custQuery->get();

        return view('admin_panel.reporting.profit_loss_report', compact('products', 'categories', 'customers'));
    }

    public function fetchProfitLoss(Request $request)
    {
        $start = $request->start_date ?: now()->startOfDay()->toDateTimeString();
        $end = $request->end_date ?: now()->endOfDay()->toDateTimeString();

        $start = str_replace('T', ' ', $start);
        $end = str_replace('T', ' ', $end);

        if (strlen($start) === 10) {
            $start .= ' 00:00:00';
        } elseif (strlen($start) === 16) {
            $start .= ':00';
        }

        if (strlen($end) === 10) {
            $end .= ' 23:59:59';
        } elseif (strlen($end) === 16) {
            $end .= ':59';
        }

        try {
            $hasSerialCol = Schema::hasColumn('sale_items', 'serials');
            $hasBatchCol = Schema::hasColumn('sale_items', 'batch_id');
            $hasSalePurchPriceCol = Schema::hasColumn('sale_items', 'purchase_price');
            $hasReturnPurchPriceCol = Schema::hasColumn('sale_return_items', 'purchase_price');
            $hasProductSerialsTable = Schema::hasTable('product_serials');
            $hasProductBatchesTable = Schema::hasTable('product_batches');

            $inventoryCostService = app(\App\Services\InventoryCostService::class);
            $perpetualCostCache = [];

            $hasSaleManualCol = Schema::hasColumn('sale_items', 'is_manual');
            $hasRetManualCol = Schema::hasColumn('sale_return_items', 'is_manual');

            $calcItemCost = function($sItem, $productId, $fallbackAvgPrice, ?array $variantFilter = null) use ($hasProductSerialsTable, $hasProductBatchesTable, $inventoryCostService, &$perpetualCostCache) {
                $pieces = (float) ($sItem->total_pieces ?? 0);
                $itSerials = !empty($sItem->serials) ? (is_array($sItem->serials) ? $sItem->serials : json_decode($sItem->serials, true)) : [];
                if (!empty($itSerials) && is_array($itSerials) && $hasProductSerialsTable) {
                    try {
                        $serialCosts = DB::table('product_serials')
                            ->where('product_id', $productId)
                            ->whereIn('serial_number', $itSerials)
                            ->pluck('cost_price');
                        if ($serialCosts->count() > 0) {
                            $foundSum = (float) $serialCosts->sum();
                            $missingCount = max(0, count($itSerials) - $serialCosts->count());
                            return $foundSum + ($missingCount * $fallbackAvgPrice);
                        }
                    } catch (\Throwable $e) {}
                } elseif (!empty($sItem->batch_id) && $hasProductBatchesTable) {
                    try {
                        $batchCost = (float) (DB::table('product_batches')->where('id', $sItem->batch_id)->value('cost_price') ?? 0);
                        if ($batchCost > 0) {
                            return $pieces * $batchCost;
                        }
                    } catch (\Throwable $e) {}
                } elseif (!empty($sItem->is_manual) && !empty($sItem->purchase_price) && (float)$sItem->purchase_price > 0) {
                    return $pieces * (float)$sItem->purchase_price;
                }

                // For standard items, use chronological perpetual moving-average cost
                if (!empty($sItem->sale_item_id)) {
                    $pidKey = (int) $productId;
                    $vCacheSuffix = $variantFilter ? strtolower(trim($variantFilter['color'] ?? '-') . '_' . trim($variantFilter['size'] ?? '-')) : 'all';
                    $cacheKey = $pidKey . '|' . $vCacheSuffix;
                    if (!isset($perpetualCostCache[$cacheKey])) {
                        $perpetualCostCache[$cacheKey] = $inventoryCostService->computePerpetualState($pidKey, null, null, $variantFilter);
                    }
                    if (isset($perpetualCostCache[$cacheKey]['sold_cogs_map'][$sItem->sale_item_id])) {
                        return (float) $perpetualCostCache[$cacheKey]['sold_cogs_map'][$sItem->sale_item_id];
                    }
                    if ($variantFilter !== null) {
                        $allKey = $pidKey . '|all';
                        if (!isset($perpetualCostCache[$allKey])) {
                            $perpetualCostCache[$allKey] = $inventoryCostService->computePerpetualState($pidKey);
                        }
                        if (isset($perpetualCostCache[$allKey]['sold_cogs_map'][$sItem->sale_item_id])) {
                            return (float) $perpetualCostCache[$allKey]['sold_cogs_map'][$sItem->sale_item_id];
                        }
                    }
                }

                if (!empty($sItem->purchase_price) && (float)$sItem->purchase_price > 0) {
                    return $pieces * (float)$sItem->purchase_price;
                }

                return $pieces * $fallbackAvgPrice;
            };

            $saleItemSelectCols = [
                'sale_items.id as sale_item_id',
                'sale_items.total_pieces',
                'sale_items.qty',
                'sale_items.total',
                'sales.total_extradiscount',
                'sales.total_bill_amount'
            ];
            $saleItemSelectCols[] = 'sale_items.color';
            $saleItemSelectCols[] = $hasSerialCol ? 'sale_items.serials' : DB::raw('NULL as serials');
            $saleItemSelectCols[] = $hasBatchCol ? 'sale_items.batch_id' : DB::raw('NULL as batch_id');
            $saleItemSelectCols[] = $hasSalePurchPriceCol ? 'sale_items.purchase_price' : DB::raw('NULL as purchase_price');
            $saleItemSelectCols[] = $hasSaleManualCol ? 'sale_items.is_manual' : DB::raw('0 as is_manual');

            $returnSelectCols = [
                'sri.qty',
                'sri.line_total',
                'sri.item_discount',
                'sri.color',
                'sr.sale_id',
                'sr.bill_amount',
                'sr.extra_discount',
                $hasReturnPurchPriceCol ? 'sri.purchase_price' : DB::raw('NULL as purchase_price'),
                $hasRetManualCol ? 'sri.is_manual' : DB::raw('0 as is_manual')
            ];

            $calcReturnNetAndCost = function ($rItem, $productId, $fallbackUnitCost, ?array $variantFilter = null) use ($calcItemCost, $saleItemSelectCols) {
                $rQty = (float) ($rItem->qty ?? 0);
                $lineTotal = (float) ($rItem->line_total ?? 0);
                $rNet = $lineTotal - (float) ($rItem->item_discount ?? 0);
                $srBill = (float) ($rItem->bill_amount ?? 0);
                $srExtra = (float) ($rItem->extra_discount ?? 0);
                if ($srBill > 0 && $srExtra > 0) {
                    $rNet -= ($srExtra * ($lineTotal / $srBill));
                }

                $rCost = null;
                if (!empty($rItem->is_manual) && !empty($rItem->purchase_price) && (float) $rItem->purchase_price > 0) {
                    $rCost = $rQty * (float) $rItem->purchase_price;
                } elseif (!empty($rItem->sale_id)) {
                    $origSaleItem = DB::table('sale_items')
                        ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                        ->where('sale_items.sale_id', $rItem->sale_id)
                        ->where('sale_items.product_id', $productId)
                        ->select($saleItemSelectCols)
                        ->first();
                    if ($origSaleItem && (float) ($origSaleItem->total_pieces ?? 0) > 0) {
                        $origCost = $calcItemCost($origSaleItem, $productId, $fallbackUnitCost, $variantFilter);
                        $rCost = $rQty * ($origCost / (float) $origSaleItem->total_pieces);
                    }
                }
                if ($rCost === null && !empty($rItem->purchase_price) && (float) $rItem->purchase_price > 0) {
                    $rCost = $rQty * (float) $rItem->purchase_price;
                }
                if ($rCost === null) {
                    $rCost = $rQty * $fallbackUnitCost;
                }

                return [$rNet, $rCost];
            };

            $custSaleItemSelectCols = [
                'sale_items.id as sale_item_id',
                'sale_items.product_id',
                'sale_items.is_manual',
                'sale_items.color',
                'sale_items.total_pieces',
                'sale_items.total',
                'sales.total_extradiscount',
                'sales.total_bill_amount',
                $hasSalePurchPriceCol ? 'sale_items.purchase_price' : DB::raw('NULL as purchase_price'),
                $hasSerialCol ? 'sale_items.serials' : DB::raw('NULL as serials'),
                $hasBatchCol ? 'sale_items.batch_id' : DB::raw('NULL as batch_id')
            ];

            $productId = $request->product_id;
            $categoryId = $request->category_id;
            $customerId = $request->customer_id;

            $productsQuery = Product::query();
            if ($productId && $productId !== 'all') {
                $productsQuery->where('id', $productId);
            }
            if ($categoryId && $categoryId !== 'all') {
                $productsQuery->where('category_id', $categoryId);
            }
            
            $products = $productsQuery->get();
            $productStats = [];
            $totalGrossProfit = 0;
            $avgPriceMap = [];
            $variantPriceMap = [];

            foreach ($products as $product) {
            // Determine default purchase price per piece
            $productPurchPrice = 0;
            if ($product->size_mode === 'by_size') {
                $m2PerPiece = (float) ($product->pieces_per_m2 ?? 0);
                $purchPerM2 = (float) ($product->purchase_price_per_m2 ?? 0);
                $productPurchPrice = $m2PerPiece * $purchPerM2;
            } else {
                $productPurchPrice = (float) ($product->purchase_price_per_piece ?? 0);
            }

            // Dynamic Purchase Cost Calculation:
            // 1. Check actual purchases within the selected date range
            [$periodPurchasedQty, $periodPurchasedAmount] = $this->getPurchasedQtyAndNetAmount($product->id, [
                'from' => $start,
                'to'   => $end
            ]);

            if ($periodPurchasedQty > 0) {
                $averagePrice = $periodPurchasedAmount / $periodPurchasedQty;
            } else {
                // 2. If no purchases in selected range, look at prior purchases up to $end
                [$priorPurchasedQty, $priorPurchasedAmount] = $this->getPurchasedQtyAndNetAmount($product->id, [
                    'before' => $end
                ]);

                if ($priorPurchasedQty > 0) {
                    $averagePrice = $priorPurchasedAmount / $priorPurchasedQty;
                } else {
                    // 3. Check all-time purchases
                    [$allPurchasedQty, $allPurchasedAmount] = $this->getPurchasedQtyAndNetAmount($product->id);
                    if ($allPurchasedQty > 0) {
                        $averagePrice = $allPurchasedAmount / $allPurchasedQty;
                    } else {
                        // 4. Fallback to product default purchase price
                        $averagePrice = $productPurchPrice;
                    }
                }
            }
            $avgPriceMap[$product->id] = $averagePrice;

            // Check if product has variants
            $parsedVariants = [];
            if ($product->color) {
                try {
                    $decoded = json_decode($product->color, true);
                    if (is_array($decoded) && count($decoded) > 0 && isset($decoded[0]['name'])) {
                        $parsedVariants = $decoded;
                    }
                } catch (\Exception $e) {}
            }

            if (count($parsedVariants) > 0) {
                // Pre-fetch purchases for this product to match variants in period
                $periodPurchQuery = DB::table('purchase_items')
                    ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
                    ->where('purchase_items.product_id', $product->id)
                    ->whereIn('purchases.status_purchase', ['approved', 'posted', 'Returned', 'Partial']);

                if ($start && $end) {
                    $fromStr = substr($start, 0, 10);
                    $toStr = substr($end, 0, 10);
                    $periodPurchQuery->whereRaw("COALESCE(purchases.purchase_date, DATE(purchases.created_at)) >= ?", [$fromStr])
                                     ->whereRaw("COALESCE(purchases.purchase_date, DATE(purchases.created_at)) <= ?", [$toStr]);
                }
                $periodPurchItems = $periodPurchQuery->select(
                    'purchase_items.qty',
                    'purchase_items.unit',
                    'purchase_items.pieces_per_box',
                    'purchase_items.line_total',
                    'purchase_items.color',
                    'purchases.subtotal as p_subtotal',
                    'purchases.net_amount as p_net_amount'
                )->get();

                // Fetch all sales and returns for this product to distribute
                $saleQuery = DB::table('sale_items')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $product->id)
                    ->whereIn('sales.sale_status', ['posted', 'returned']);
                
                if ($start && $end) {
                    $saleQuery->whereBetween('sales.created_at', [$start, $end]);
                }
                if ($customerId && $customerId !== 'all') {
                    $saleQuery->where('sales.customer_id', $customerId);
                }

                $salesList = $saleQuery->select($saleItemSelectCols)->get();

                // Fetch confirmed web sales
                $webSalesQuery = DB::table('ecommerce_order_items as eoi')
                    ->join('ecommerce_orders as eo', 'eo.id', '=', 'eoi.ecommerce_order_id')
                    ->where('eoi.product_id', $product->id)
                    ->where('eo.is_stock_deducted', 1);

                if ($start && $end) {
                    $webSalesQuery->whereBetween('eo.created_at', [$start, $end]);
                }
                if ($customerId && $customerId !== 'all') {
                    $webSalesQuery->whereRaw('1 = 0');
                }

                $webSalesList = $webSalesQuery->select(
                    'eoi.quantity as total_pieces',
                    'eoi.quantity as qty',
                    'eoi.total',
                    'eoi.color',
                    'eoi.size',
                    'eo.discount as total_extradiscount',
                    'eo.subtotal as total_bill_amount'
                )->get();

                $salesListArray = $salesList->toArray();
                foreach ($webSalesList as $wItem) {
                    $salesListArray[] = (object) [
                        'total_pieces' => $wItem->total_pieces,
                        'qty' => $wItem->qty,
                        'total' => $wItem->total,
                        'total_extradiscount' => $wItem->total_extradiscount,
                        'total_bill_amount' => $wItem->total_bill_amount,
                        'serials' => null,
                        'batch_id' => null,
                        'purchase_price' => null,
                        'color' => json_encode([
                            'color' => $wItem->color ?: '-',
                            'size' => $wItem->size ?: '-'
                        ])
                    ];
                }
                $salesList = collect($salesListArray);

                $returnQuery = DB::table('sale_return_items as sri')
                    ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                    ->where('sri.product_id', $product->id);
                
                if ($start && $end) {
                    $returnQuery->whereBetween('sr.created_at', [$start, $end]);
                }
                if ($customerId && $customerId !== 'all') {
                    $returnQuery->where('sr.customer_id', $customerId);
                }
                $returnsList = $returnQuery->select($returnSelectCols)->get();

                $saleIds = $returnsList->pluck('sale_id')->unique()->toArray();
                $saleItemsMap = [];
                if (!empty($saleIds)) {
                    $siList = DB::table('sale_items')
                        ->whereIn('sale_id', $saleIds)
                        ->where('product_id', $product->id)
                        ->select('sale_id', 'color')
                        ->get();
                    foreach ($siList as $si) {
                        $saleItemsMap[$si->sale_id][] = $si->color;
                    }
                }

                foreach ($parsedVariants as $v) {
                    $vName = $v['name'] ?? $product->item_name;
                    $vSize = $v['size'] ?? '-';
                    $vColor = $v['color'] ?? '-';
                    $vUnit = $v['unit'] ?? ($product->unit->name ?? 'Pcs');
                    $vConv = (float)($v['conv_factor'] ?? 1);
                    $isBase = (int)($v['is_base_variant'] ?? 0);
                    $ppb = (float)($product->pieces_per_box ?? 1);
                    if ($ppb <= 0) $ppb = 1;

                    // Determine Unit Badge
                    $unitBadge = '';
                    if (in_array($product->size_mode, ['by_cartons', 'by_bandal'])) {
                        $cartonPpb = $vConv > 1 ? $vConv : $ppb;
                        $cartonLbl = ($product->size_mode === 'by_bandal') ? 'Bundal' : 'Carton';
                        $unitBadge = "{$cartonLbl} ({$cartonPpb} pcs/" . strtolower($cartonLbl) . ")";
                    } elseif ($product->size_mode === 'by_kg') {
                        if ($isBase == 1 || $vConv == 1) {
                            $unitBadge = "Kg (Base)";
                        } else {
                            $gm = (int) round($vConv * 1000);
                            $unitBadge = "Kg / Pcs ({$gm}g)";
                        }
                    } elseif ($product->size_mode === 'by_gm') {
                        $unitBadge = "Gm";
                    } elseif ($product->size_mode === 'by_meter') {
                        $unitBadge = "Meter";
                    } elseif ($product->size_mode === 'by_feet') {
                        $unitBadge = "Ft";
                    } elseif ($product->size_mode === 'by_size') {
                        $unitBadge = "M²";
                    } else {
                        $unitBadge = "Pcs";
                    }

                    // 1. Calculate variant purchase average price first so $vAveragePrice is ALWAYS defined
                    $vPurchQty = 0;
                    $vPurchAmount = 0;
                    foreach ($periodPurchItems as $pItem) {
                        if ($this->matchSaleItemToVariant($pItem, $v)) {
                            $u = strtolower(trim($pItem->unit ?? ''));
                            $ppbP = (float) ($pItem->pieces_per_box ?? 1);
                            if ($ppbP <= 0) $ppbP = 1;
                            $pPieces = in_array($u, ['carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl'])
                                ? ((float) $pItem->qty * $ppbP)
                                : (in_array($u, ['gm', 'g']) ? ((float) $pItem->qty / 1000.0) : (float) $pItem->qty);

                            // Item purchase cost preserves line_total (order discount is vendor-level income, not deducted from product cost)
                            $pNet = (float) $pItem->line_total;
                            $vPurchQty += $pPieces;
                            $vPurchAmount += $pNet;
                        }
                    }

                    if ($vPurchQty > 0) {
                        $vAveragePrice = $vPurchAmount / $vPurchQty;
                    } elseif ($averagePrice > 0 && ($periodPurchasedQty > 0 || $averagePrice != $productPurchPrice)) {
                        $vAveragePrice = $averagePrice;
                    } else {
                        $variantMasterPrice = (float) ($v['purch_price'] ?? 0);
                        if ($variantMasterPrice > 0) {
                            $vAveragePrice = $variantMasterPrice;
                        } else {
                            $vAveragePrice = $averagePrice;
                        }
                    }

                    // Store for customer profit calculation
                    $vColorKey = strtolower(trim($v['color'] ?? '-'));
                    $vSizeKey = strtolower(trim($v['size'] ?? '-'));
                    if ($vColorKey === '') $vColorKey = '-';
                    if ($vSizeKey === '') $vSizeKey = '-';
                    $variantPriceMap[$product->id][$vColorKey . '_' . $vSizeKey] = $vAveragePrice;

                    // 2. Sales and cost calculation
                    $soldQty = 0;
                    $soldQtyPieces = 0;
                    $soldAmount = 0;
                    $soldCost = 0;
                    foreach ($salesList as $sItem) {
                        if ($this->matchSaleItemToVariant($sItem, $v)) {
                            $soldQty += (float) $sItem->qty;
                            $soldQtyPieces += (float) $sItem->total_pieces;
                            
                            $itemNet = (float) $sItem->total;
                            if ($sItem->total_bill_amount > 0 && $sItem->total_extradiscount > 0) {
                                $proportion = $itemNet / (float) $sItem->total_bill_amount;
                                $itemNet -= ($sItem->total_extradiscount * $proportion);
                            }
                            $soldAmount += $itemNet;

                            // Calculate specific item cost (Serial / Batch / Perpetual) using $vAveragePrice
                            $vFilter = count($parsedVariants) > 1 ? $v : null;
                            $soldCost += $calcItemCost($sItem, $product->id, $vAveragePrice, $vFilter);
                        }
                    }

                    // 3. Returns
                    $returnedQtyPieces = 0;
                    $returnedAmount = 0;
                    $retCost = 0;
                    $unitCostForRet = ($soldQtyPieces > 0) ? ($soldCost / $soldQtyPieces) : $vAveragePrice;
                    $vFilter = count($parsedVariants) > 1 ? $v : null;
                    foreach ($returnsList as $rItem) {
                        $rColor = $rItem->color;
                        if (empty($rColor)) {
                            $saleColors = $saleItemsMap[$rItem->sale_id] ?? [];
                            $rColor = !empty($saleColors) ? $saleColors[0] : '';
                        }
                        $rItemCopy = (object)[
                            'qty' => $rItem->qty,
                            'color' => $rColor
                        ];
                        if ($this->matchSaleItemToVariant($rItemCopy, $v)) {
                            $returnedQtyPieces += (float) $rItem->qty;
                            [$rNet, $rItemCost] = $calcReturnNetAndCost($rItem, $product->id, $unitCostForRet, $vFilter);
                            $returnedAmount += $rNet;
                            $retCost += $rItemCost;
                        }
                    }

                    $netSoldAmount = $soldAmount - $returnedAmount;
                    $netQtyPieces = $soldQtyPieces - $returnedQtyPieces;
                    $costOfGoodsSold = $soldCost - $retCost;
                    $grossProfit = $netSoldAmount - $costOfGoodsSold;
                    $vDisplayCost = ($netQtyPieces > 0) ? ($costOfGoodsSold / $netQtyPieces) : $vAveragePrice;

                    if ($soldQtyPieces > 0 || $returnedQtyPieces > 0) {
                        // Format Sold Qty Display
                        if (in_array($product->size_mode, ['by_cartons', 'by_bandal'])) {
                            $cartonPpb = $vConv > 1 ? $vConv : $ppb;
                            $ctnLbl = ($product->size_mode === 'by_bandal') ? 'Bndl' : 'Ctn';
                            $cartonFull = ($product->size_mode === 'by_bandal') ? 'Bundal' : 'Carton';
                            $cartonFulls = ($product->size_mode === 'by_bandal') ? 'Bundals' : 'Cartons';
                            $soldBoxes = (int) floor($soldQtyPieces / $cartonPpb);
                            $soldLoose = (int) round($soldQtyPieces - ($soldBoxes * $cartonPpb));
                            if ($soldBoxes > 0 && $soldLoose > 0) {
                                $soldQtyDisplay = "{$soldBoxes} {$ctnLbl} . {$soldLoose} Pcs";
                            } elseif ($soldBoxes > 0) {
                                $soldQtyDisplay = ($soldBoxes == 1) ? "1 {$cartonFull}" : "{$soldBoxes} {$cartonFulls}";
                            } else {
                                $soldQtyDisplay = "{$soldQtyPieces} Pcs";
                            }

                            $retBoxes = (int) floor($returnedQtyPieces / $cartonPpb);
                            $retLoose = (int) round($returnedQtyPieces - ($retBoxes * $cartonPpb));
                            if ($retBoxes > 0 && $retLoose > 0) {
                                $retQtyDisplay = "{$retBoxes} {$ctnLbl} . {$retLoose} Pcs";
                            } elseif ($retBoxes > 0) {
                                $retQtyDisplay = ($retBoxes == 1) ? "1 {$cartonFull}" : "{$retBoxes} {$cartonFulls}";
                            } else {
                                $retQtyDisplay = ($returnedQtyPieces > 0) ? "{$returnedQtyPieces} Pcs" : "0";
                            }
                        } elseif ($product->size_mode === 'by_kg') {
                            if ($isBase == 1 || $vConv == 1) {
                                $soldQtyDisplay = number_format($soldQty, 2) . " Kg";
                                $retQtyDisplay = ($returnedQtyPieces > 0) ? (number_format($returnedQtyPieces, 2) . " Kg") : "0";
                            } else {
                                $soldQtyDisplay = ((int)$soldQtyPieces) . " Pcs";
                                $retQtyDisplay = ($returnedQtyPieces > 0) ? (((int)$returnedQtyPieces) . " Pcs") : "0";
                            }
                        } elseif (in_array($product->size_mode, ['by_meter', 'by_feet', 'by_gm'])) {
                            $uom = match($product->size_mode) {
                                'by_meter' => 'Mtr',
                                'by_feet' => 'Ft',
                                'by_gm' => 'Gm',
                                default => 'Pcs'
                            };
                            $soldQtyDisplay = number_format($soldQty, 2) . " {$uom}";
                            $retQtyDisplay = ($returnedQtyPieces > 0) ? (number_format($returnedQtyPieces, 2) . " {$uom}") : "0";
                        } else {
                            $soldQtyDisplay = ((int)$soldQtyPieces) . " Pcs";
                            $retQtyDisplay = ($returnedQtyPieces > 0) ? (((int)$returnedQtyPieces) . " Pcs") : "0";
                        }

                        // Format Item Display Name
                        $displayName = $vName;
                        $extras = [];
                        if ($vSize !== '-' && !empty($vSize)) $extras[] = $vSize;
                        if ($vColor !== '-' && !empty($vColor)) $extras[] = $vColor;
                        if ($product->size_mode === 'by_kg' && $isBase != 1 && $vConv > 0 && $vConv != 1) {
                            $gm = (int) round($vConv * 1000);
                            $extras[] = "{$gm}g";
                        }
                        if (!empty($extras)) {
                            $displayName .= ' (' . implode(' | ', $extras) . ')';
                        }

                        $productStats[] = [
                            'item_code' => $product->item_code,
                            'item_name' => $displayName,
                            'unit_badge' => $unitBadge,
                            'sold_qty' => $soldQtyDisplay,
                            'returned_qty' => $retQtyDisplay,
                            'revenue' => $netSoldAmount,
                            'avg_cost' => $vDisplayCost,
                            'cogs' => $costOfGoodsSold,
                            'profit' => $grossProfit
                        ];
                        $totalGrossProfit += $grossProfit;
                    }
                }
            } else {
                // Product has no variants: specific identification + average cost
                $saleQuery = DB::table('sale_items')
                    ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                    ->where('sale_items.product_id', $product->id)
                    ->whereIn('sales.sale_status', ['posted', 'returned']);
                
                if ($start && $end) {
                    $saleQuery->whereBetween('sales.created_at', [$start, $end]);
                }

                if ($customerId && $customerId !== 'all') {
                    $saleQuery->where('sales.customer_id', $customerId);
                }

                $salesList = $saleQuery->select($saleItemSelectCols)->get();

                $soldQty = 0;
                $soldQtyPieces = 0;
                $soldAmount = 0;
                $soldCost = 0;
                foreach ($salesList as $sItem) {
                    $soldQty += (float) $sItem->qty;
                    $soldQtyPieces += (float) $sItem->total_pieces;
                    
                    $itemNet = (float) $sItem->total;
                    if ($sItem->total_bill_amount > 0 && $sItem->total_extradiscount > 0) {
                        $proportion = $itemNet / (float) $sItem->total_bill_amount;
                        $itemNet -= ($sItem->total_extradiscount * $proportion);
                    }
                    $soldAmount += $itemNet;

                    // Calculate specific item cost (Serial / Batch / Fallback)
                    $soldCost += $calcItemCost($sItem, $product->id, $averagePrice);
                }
                
                $returnQuery = DB::table('sale_return_items as sri')
                    ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                    ->where('sri.product_id', $product->id);
                
                if ($start && $end) {
                    $returnQuery->whereBetween('sr.created_at', [$start, $end]);
                }
                if ($customerId && $customerId !== 'all') {
                    $returnQuery->where('sr.customer_id', $customerId);
                }
                $returnsList = $returnQuery->select($returnSelectCols)->get();

                $returnedQtyPieces = 0;
                $returnedAmount = 0;
                $returnedCost = 0;
                $unitCostForRet = ($soldQtyPieces > 0) ? ($soldCost / $soldQtyPieces) : $averagePrice;
                foreach ($returnsList as $rItem) {
                    $rQty = (float) $rItem->qty;
                    $returnedQtyPieces += $rQty;
                    [$rNet, $rItemCost] = $calcReturnNetAndCost($rItem, $product->id, $unitCostForRet);
                    $returnedAmount += $rNet;
                    $returnedCost += $rItemCost;
                }

                $netSoldAmount = $soldAmount - $returnedAmount;
                $netQtyPieces = $soldQtyPieces - $returnedQtyPieces;
                $costOfGoodsSold = $soldCost - $returnedCost;
                $grossProfit = $netSoldAmount - $costOfGoodsSold;
                $displayAvgCost = ($netQtyPieces > 0) ? ($costOfGoodsSold / $netQtyPieces) : $averagePrice;

                if ($soldQtyPieces > 0 || $returnedQtyPieces > 0) {
                    $ppb = (float)($product->pieces_per_box ?? 1);
                    if ($ppb <= 0) $ppb = 1;

                    // Determine Unit Badge
                    $unitBadge = '';
                    if (in_array($product->size_mode, ['by_cartons', 'by_bandal'])) {
                        $cartonLbl = ($product->size_mode === 'by_bandal') ? 'Bundal' : 'Carton';
                        $unitBadge = "{$cartonLbl} ({$ppb} pcs/" . strtolower($cartonLbl) . ")";
                    } elseif ($product->size_mode === 'by_kg') {
                        $unitBadge = "Kg";
                    } elseif ($product->size_mode === 'by_gm') {
                        $unitBadge = "Gm";
                    } elseif ($product->size_mode === 'by_meter') {
                        $unitBadge = "Meter";
                    } elseif ($product->size_mode === 'by_feet') {
                        $unitBadge = "Ft";
                    } elseif ($product->size_mode === 'by_size') {
                        $unitBadge = "M²";
                    } else {
                        $unitBadge = "Pcs";
                    }

                    // Format Sold / Returned Qty
                    if (in_array($product->size_mode, ['by_cartons', 'by_bandal'])) {
                        $ctnLbl = ($product->size_mode === 'by_bandal') ? 'Bndl' : 'Ctn';
                        $cartonFull = ($product->size_mode === 'by_bandal') ? 'Bundal' : 'Carton';
                        $cartonFulls = ($product->size_mode === 'by_bandal') ? 'Bundals' : 'Cartons';
                        $soldBoxes = (int) floor($soldQtyPieces / $ppb);
                        $soldLoose = (int) round($soldQtyPieces - ($soldBoxes * $ppb));
                        if ($soldBoxes > 0 && $soldLoose > 0) {
                            $soldQtyDisplay = "{$soldBoxes} {$ctnLbl} . {$soldLoose} Pcs";
                        } elseif ($soldBoxes > 0) {
                            $soldQtyDisplay = ($soldBoxes == 1) ? "1 {$cartonFull}" : "{$soldBoxes} {$cartonFulls}";
                        } else {
                            $soldQtyDisplay = "{$soldQtyPieces} Pcs";
                        }

                        $retBoxes = (int) floor($returnedQtyPieces / $ppb);
                        $retLoose = (int) round($returnedQtyPieces - ($retBoxes * $ppb));
                        if ($retBoxes > 0 && $retLoose > 0) {
                            $retQtyDisplay = "{$retBoxes} {$ctnLbl} . {$retLoose} Pcs";
                        } elseif ($retBoxes > 0) {
                            $retQtyDisplay = ($retBoxes == 1) ? "1 {$cartonFull}" : "{$retBoxes} {$cartonFulls}";
                        } else {
                            $retQtyDisplay = ($returnedQtyPieces > 0) ? "{$returnedQtyPieces} Pcs" : "0";
                        }
                    } elseif ($product->size_mode === 'by_kg') {
                        $soldQtyDisplay = number_format($soldQty, 2) . " Kg";
                        $retQtyDisplay = ($returnedQtyPieces > 0) ? (number_format($returnedQtyPieces, 2) . " Kg") : "0";
                    } elseif (in_array($product->size_mode, ['by_meter', 'by_feet', 'by_gm'])) {
                        $uom = match($product->size_mode) {
                            'by_meter' => 'Mtr',
                            'by_feet' => 'Ft',
                            'by_gm' => 'Gm',
                            default => 'Pcs'
                        };
                        $soldQtyDisplay = number_format($soldQty, 2) . " {$uom}";
                        $retQtyDisplay = ($returnedQtyPieces > 0) ? (number_format($returnedQtyPieces, 2) . " {$uom}") : "0";
                    } else {
                        $soldQtyDisplay = ((int)$soldQtyPieces) . " Pcs";
                        $retQtyDisplay = ($returnedQtyPieces > 0) ? (((int)$returnedQtyPieces) . " Pcs") : "0";
                    }

                    $productStats[] = [
                        'item_code' => $product->item_code,
                        'item_name' => $product->item_name,
                        'unit_badge' => $unitBadge,
                        'sold_qty' => $soldQtyDisplay,
                        'returned_qty' => $retQtyDisplay,
                        'revenue' => $netSoldAmount,
                        'avg_cost' => $displayAvgCost,
                        'cogs' => $costOfGoodsSold,
                        'profit' => $grossProfit
                    ];
                    $totalGrossProfit += $grossProfit;
                }
            }
        }

        // 2b. Manual Products P&L
        $manualSaleQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sale_items.is_manual', 1)
            ->whereIn('sales.sale_status', ['posted', 'returned']);

        if ($start && $end) {
            $manualSaleQuery->whereBetween('sales.created_at', [$start, $end]);
        }
        if ($customerId && $customerId !== 'all') {
            $manualSaleQuery->where('sales.customer_id', $customerId);
        }

        $manualSalesList = $manualSaleQuery->select(
            'sale_items.product_name',
            'sale_items.total_pieces',
            'sale_items.qty',
            'sale_items.total',
            'sale_items.purchase_price',
            'sales.total_extradiscount',
            'sales.total_bill_amount'
        )->get();

        if ($manualSalesList->isNotEmpty()) {
            $manualGrouped = $manualSalesList->groupBy('product_name');

            foreach ($manualGrouped as $mName => $mItems) {
                $soldQty = 0;
                $soldQtyPieces = 0;
                $soldAmount = 0;
                $cogs = 0;

                foreach ($mItems as $sItem) {
                    $soldQty += (float) $sItem->qty;
                    $soldQtyPieces += (float) $sItem->total_pieces;
                    $cogs += ((float) $sItem->total_pieces) * ((float) $sItem->purchase_price);

                    $itemNet = (float) $sItem->total;
                    if ($sItem->total_bill_amount > 0 && $sItem->total_extradiscount > 0) {
                        $proportion = $itemNet / (float) $sItem->total_bill_amount;
                        $itemNet -= ($sItem->total_extradiscount * $proportion);
                    }
                    $soldAmount += $itemNet;
                }

                $manualRetQuery = DB::table('sale_return_items')
                    ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->where('sale_return_items.is_manual', 1)
                    ->where('sale_return_items.product_name', $mName);

                if ($start && $end) {
                    $manualRetQuery->whereBetween('sale_returns.created_at', [$start, $end]);
                }
                if ($customerId && $customerId !== 'all') {
                    $manualRetQuery->where('sale_returns.customer_id', $customerId);
                }

                $manualReturns = $manualRetQuery->select(
                    'sale_return_items.qty',
                    'sale_return_items.line_total',
                    'sale_return_items.purchase_price'
                )->get();

                $returnedQtyPieces = 0;
                foreach ($manualReturns as $mr) {
                    $returnedQtyPieces += (float) $mr->qty;
                    $soldAmount -= (float) $mr->line_total;
                    $cogs -= ((float) $mr->qty) * ((float) $mr->purchase_price);
                }

                $grossProfit = $soldAmount - $cogs;
                $averageCost = $soldQtyPieces > 0 ? ($cogs / $soldQtyPieces) : 0;

                if ($soldQty > 0 || $returnedQtyPieces > 0) {
                     $productStats[] = [
                        'item_code' => 'MANUAL',
                        'item_name' => $mName ? $mName . ' (Manual)' : 'Manual Product',
                        'sold_qty' => $soldQty,
                        'returned_qty' => $returnedQtyPieces,
                        'revenue' => $soldAmount,
                        'avg_cost' => $averageCost,
                        'cogs' => $cogs,
                        'profit' => $grossProfit
                    ];
                    $totalGrossProfit += $grossProfit;
                }
            }
        }

        // 3. Calculate Expenses (including Sales Officer commission payouts)
        $expenseQueryV1 = DB::table('expense_vouchers');
        $expenseQueryV2 = DB::table('voucher_masters')->where('voucher_type', 'expense');
        $salesOfficerPayoutQuery = DB::table('sales_officer_payouts');

        if ($start && $end) {
            $expenseQueryV1->whereBetween('entry_date', [$start, $end]);
            $expenseQueryV2->whereBetween('date', [$start, $end]);
            $salesOfficerPayoutQuery->whereBetween('date', [substr($start, 0, 10), substr($end, 0, 10)]);
        }

        $totalExpenses = $expenseQueryV1->sum('total_amount')
            + $expenseQueryV2->sum('total_amount')
            + $salesOfficerPayoutQuery->sum('amount');

        // 4. Top 10 Customers by Profit
        $allCustomers = DB::table('customers')->get();
        $customerProfits = [];

        $balanceService = app(\App\Services\BalanceService::class);
        foreach ($allCustomers as $customer) {
            $custSaleQuery = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.customer_id', $customer->id)
                ->whereIn('sales.sale_status', ['posted', 'returned']);

            if ($start && $end) {
                $custSaleQuery->whereBetween('sales.created_at', [$start, $end]);
            }

            $custSaleItems = $custSaleQuery->select($custSaleItemSelectCols)->get();

            $custRevenue = 0;
            $custCogs = 0;

            foreach ($custSaleItems as $item) {
                $avgPrice = 0;
                
                if ($item->is_manual) {
                    $avgPrice = (float) $item->purchase_price;
                } else {
                    $product = $products->firstWhere('id', $item->product_id);
                    if ($product) {
                        $itemColor = $item->color;
                        $itemVariant = null;
                        if (!empty($itemColor)) {
                            $b64Decoded = base64_decode($itemColor, true);
                            if ($b64Decoded !== false) {
                                $itemVariant = json_decode($b64Decoded, true);
                            }
                            if (empty($itemVariant)) {
                                $itemVariant = json_decode($itemColor, true);
                            }
                        }

                        if (is_array($itemVariant) && isset($itemVariant['color'])) {
                            $vColor = strtolower(trim($itemVariant['color'] ?? '-'));
                            $vSize = strtolower(trim($itemVariant['size'] ?? '-'));
                            if ($vColor === '') $vColor = '-';
                            if ($vSize === '') $vSize = '-';

                            $vKey = $vColor . '_' . $vSize;
                            if (isset($variantPriceMap[$item->product_id][$vKey])) {
                                $avgPrice = (float) $variantPriceMap[$item->product_id][$vKey];
                            } else {
                                $decoded = json_decode($product->color, true);
                                if (is_array($decoded)) {
                                    foreach ($decoded as $v) {
                                        $vC = strtolower(trim($v['color'] ?? '-'));
                                        $vS = strtolower(trim($v['size'] ?? '-'));
                                        if ($vC === '') $vC = '-';
                                        if ($vS === '') $vS = '-';

                                        if ($vC === $vColor && $vS === $vSize) {
                                            $avgPrice = (float) ($v['purch_price'] ?? 0);
                                            break;
                                        }
                                    }
                                }
                            }
                        }

                        if ($avgPrice <= 0) {
                            $avgPrice = $avgPriceMap[$item->product_id] ?? 0;
                        }
                    }
                }

                $itemNet = (float) $item->total;
                if ($item->total_bill_amount > 0 && $item->total_extradiscount > 0) {
                    $proportion = $itemNet / (float) $item->total_bill_amount;
                    $itemNet -= ($item->total_extradiscount * $proportion);
                }

                $custRevenue += $itemNet;

                // Specific serial / batch / fallback cost calculation for customer profit
                $custCogs += $calcItemCost($item, $item->product_id, $avgPrice);
            }

            // Deduct sale returns for this customer in the period
            $custRetQuery = DB::table('sale_return_items as sri')
                ->join('sale_returns as sr', 'sr.id', '=', 'sri.sale_return_id')
                ->where('sr.customer_id', $customer->id);
            if ($start && $end) {
                $custRetQuery->whereBetween('sr.created_at', [$start, $end]);
            }
            $custRetItems = $custRetQuery->select(
                'sri.product_id',
                'sri.is_manual',
                'sri.qty',
                'sri.line_total',
                'sri.item_discount',
                'sri.color',
                'sr.sale_id',
                'sr.bill_amount',
                'sr.extra_discount',
                $hasReturnPurchPriceCol ? 'sri.purchase_price' : DB::raw('NULL as purchase_price')
            )->get();

            foreach ($custRetItems as $rItem) {
                if ($rItem->is_manual) {
                    $rNet = (float) $rItem->line_total - (float) ($rItem->item_discount ?? 0);
                    if ((float) ($rItem->bill_amount ?? 0) > 0 && (float) ($rItem->extra_discount ?? 0) > 0) {
                        $rNet -= ((float) $rItem->extra_discount * ((float) $rItem->line_total / (float) $rItem->bill_amount));
                    }
                    $custRevenue -= $rNet;
                    $custCogs -= ((float) $rItem->qty * (float) ($rItem->purchase_price ?? 0));
                } else {
                    $fallbackUnit = $avgPriceMap[$rItem->product_id] ?? 0;
                    [$rNet, $rCost] = $calcReturnNetAndCost($rItem, $rItem->product_id, $fallbackUnit);
                    $custRevenue -= $rNet;
                    $custCogs -= $rCost;
                }
            }

            $custProfit = $custRevenue - $custCogs;

            if ($custRevenue > 0) {
                $customerProfits[] = [
                    'id' => $customer->id,
                    'name' => $customer->customer_name,
                    'balance' => $balanceService->getCustomerBalance($customer->id),
                    'revenue' => round($custRevenue, 2),
                    'cogs' => round($custCogs, 2),
                    'profit' => round($custProfit, 2),
                ];
            }
        }

        // Sort by profit descending and take top 10
        usort($customerProfits, function($a, $b) {
            return $b['profit'] <=> $a['profit'];
        });
        $topCustomers = array_slice($customerProfits, 0, 10);

        // 4B. Serial Number-wise Profit
        $serialProfits = [];
        if ($hasSerialCol) {
            $serialSaleQuery = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
                ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
                ->whereIn('sales.sale_status', ['posted'])
                ->whereNotNull('sale_items.serials')
                ->where('sale_items.serials', '!=', '')
                ->where('sale_items.serials', '!=', '[]');

            if ($start && $end) {
                $serialSaleQuery->whereBetween('sales.created_at', [$start, $end]);
            }
            if ($productId && $productId !== 'all') {
                $serialSaleQuery->where('sale_items.product_id', $productId);
            }
            if ($categoryId && $categoryId !== 'all') {
                $serialSaleQuery->where('sale_items.category_id', $categoryId);
            }
            if ($customerId && $customerId !== 'all') {
                $serialSaleQuery->where('sales.customer_id', $customerId);
            }

            $serialSaleItems = $serialSaleQuery->select([
                'sale_items.id as sale_item_id',
                'sale_items.product_id',
                'sale_items.is_manual',
                'sale_items.total_pieces',
                'sale_items.total',
                'sale_items.serials',
                $hasSalePurchPriceCol ? 'sale_items.purchase_price' : DB::raw('NULL as purchase_price'),
                $hasBatchCol ? 'sale_items.batch_id' : DB::raw('NULL as batch_id'),
                'sales.id as sale_id',
                'sales.invoice_no',
                'sales.created_at as sale_date',
                'sales.total_extradiscount',
                'sales.total_bill_amount',
                DB::raw('COALESCE(products.item_name, sale_items.product_name, "Unknown Product") as product_name'),
                'products.item_code as product_code',
                'customers.customer_name',
            ])->orderByDesc('sales.created_at')->get();

            $allSerialNumbers = [];
            foreach ($serialSaleItems as $sItem) {
                $decoded = is_array($sItem->serials) ? $sItem->serials : json_decode($sItem->serials, true);
                if (is_array($decoded)) {
                    foreach ($decoded as $sn) {
                        $sn = trim((string) $sn);
                        if ($sn !== '') {
                            $allSerialNumbers[] = $sn;
                        }
                    }
                }
            }
            $allSerialNumbers = array_values(array_unique($allSerialNumbers));

            $serialCostMap = [];
            if ($hasProductSerialsTable && count($allSerialNumbers) > 0) {
                $psRows = DB::table('product_serials')
                    ->whereIn('serial_number', $allSerialNumbers)
                    ->select('product_id', 'serial_number', 'cost_price')
                    ->get();
                foreach ($psRows as $ps) {
                    $serialCostMap[$ps->product_id . '||' . $ps->serial_number] = $ps->cost_price !== null ? (float) $ps->cost_price : null;
                }
            }

            foreach ($serialSaleItems as $sItem) {
                $itSerials = is_array($sItem->serials) ? $sItem->serials : json_decode($sItem->serials, true);
                if (!is_array($itSerials) || count($itSerials) === 0) {
                    continue;
                }
                $cleanSerials = array_values(array_filter(array_map(function ($s) {
                    return trim((string) $s);
                }, $itSerials)));
                if (count($cleanSerials) === 0) {
                    continue;
                }

                $itemNet = (float) $sItem->total;
                if ((float) $sItem->total_bill_amount > 0 && (float) $sItem->total_extradiscount > 0) {
                    $proportion = $itemNet / (float) $sItem->total_bill_amount;
                    $itemNet -= ((float) $sItem->total_extradiscount * $proportion);
                }

                $revenuePerSerial = $itemNet / count($cleanSerials);

                $fallbackUnitCost = 0;
                if ($sItem->is_manual) {
                    $fallbackUnitCost = (float) ($sItem->purchase_price ?? 0);
                } else {
                    $fallbackUnitCost = (float) ($sItem->purchase_price ?? 0);
                    if ($fallbackUnitCost <= 0 && !empty($sItem->batch_id) && $hasProductBatchesTable) {
                        $fallbackUnitCost = (float) (DB::table('product_batches')->where('id', $sItem->batch_id)->value('cost_price') ?? 0);
                    }
                    if ($fallbackUnitCost <= 0) {
                        $fallbackUnitCost = (float) ($avgPriceMap[$sItem->product_id] ?? 0);
                    }
                }

                foreach ($cleanSerials as $sn) {
                    $key = $sItem->product_id . '||' . $sn;
                    $serialCost = $serialCostMap[$key] ?? null;
                    $unitCost = ($serialCost !== null && $serialCost > 0) ? $serialCost : $fallbackUnitCost;
                    $profit = $revenuePerSerial - $unitCost;

                    $serialProfits[] = [
                        'serial_number' => $sn,
                        'product_id'    => $sItem->product_id,
                        'product_name'  => $sItem->product_name ?: 'Unknown Product',
                        'product_code'  => $sItem->product_code ?: ($sItem->is_manual ? 'MANUAL' : '-'),
                        'customer_name' => $sItem->customer_name ?: 'Walk-in Customer',
                        'invoice_no'    => $sItem->invoice_no ?: ('#' . $sItem->sale_id),
                        'sale_date'     => $sItem->sale_date ? substr($sItem->sale_date, 0, 10) : '',
                        'revenue'       => round($revenuePerSerial, 2),
                        'cogs'          => round($unitCost, 2),
                        'profit'        => round($profit, 2),
                    ];
                }
            }
        }

        // 5. Total Discounts and Gross Sales Calculation (Overall discount + Line items + Web)
        $salesDiscountQuery = DB::table('sales')
            ->whereIn('sale_status', ['posted', 'returned']);
        if ($start && $end) {
            $salesDiscountQuery->whereBetween('created_at', [$start, $end]);
        }
        if ($customerId && $customerId !== 'all') {
            $salesDiscountQuery->where('customer_id', $customerId);
        }
        $totalOrderDiscount = (float) $salesDiscountQuery->sum('total_extradiscount');

        $itemDiscountQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->whereIn('sales.sale_status', ['posted', 'returned']);
        if ($start && $end) {
            $itemDiscountQuery->whereBetween('sales.created_at', [$start, $end]);
        }
        if ($customerId && $customerId !== 'all') {
            $itemDiscountQuery->where('sales.customer_id', $customerId);
        }
        if ($productId && $productId !== 'all') {
            $itemDiscountQuery->where('sale_items.product_id', $productId);
        }
        if ($categoryId && $categoryId !== 'all') {
            $itemDiscountQuery->where('sale_items.category_id', $categoryId);
        }
        $totalItemDiscount = (float) $itemDiscountQuery->sum('sale_items.discount_amount');

        $totalWebDiscount = 0;
        if ((!$customerId || $customerId === 'all') && (!$productId || $productId === 'all') && (!$categoryId || $categoryId === 'all')) {
            $webQuery = DB::table('ecommerce_orders')->where('is_stock_deducted', 1);
            if ($start && $end) {
                $webQuery->whereBetween('created_at', [$start, $end]);
            }
            $totalWebDiscount = (float) $webQuery->sum('discount');
        }

        $totalDiscountsAllowed = $totalOrderDiscount + $totalItemDiscount + $totalWebDiscount;
        $totalNetRevenue = array_sum(array_column($productStats, 'revenue'));
        $totalGrossSales = $totalNetRevenue + $totalDiscountsAllowed;
        $totalCogs = array_sum(array_column($productStats, 'cogs'));

        // 6. Vendor Incentives & Rebates Income (Backup & Annual Claims received or adjusted against vendor bills)
        // Note: Scheme discount is excluded as it is already tracked as an asset (Scheme Discount Receivable)
        $backupIncome = 0;
        $annualIncome = 0;
        $totalIncentiveIncome = 0;

        if ((!$customerId || $customerId === 'all') && (!$productId || $productId === 'all') && (!$categoryId || $categoryId === 'all')) {
            $startDateOnly = substr($start, 0, 10);
            $endDateOnly = substr($end, 0, 10);

            $incBase = DB::table('vendor_incentive_ledgers')
                ->whereNull('deleted_at')
                ->whereIn('entry_type', ['received', 'adjusted'])
                ->whereBetween('date', [$startDateOnly, $endDateOnly]);

            $backupIncome = (float) (clone $incBase)->where('type', 'backup')->sum('credit');
            $annualIncome = (float) (clone $incBase)->where('type', 'annual')->sum('credit');
            $totalIncentiveIncome = $backupIncome + $annualIncome;
        }

        // 6B. Purchase Discount Received (Vendor Order Discount as Income in P&L - exclude fully Returned purchases)
        $totalPurchaseDiscount = 0;
        $totalPurchaseReturnDeduction = 0;
        if ((!$customerId || $customerId === 'all') && (!$productId || $productId === 'all') && (!$categoryId || $categoryId === 'all')) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('purchases', 'order_discount')) {
                $totalPurchaseDiscount = (float) DB::table('purchases')
                    ->whereIn('status_purchase', ['approved', 'posted', 'Partial'])
                    ->whereNull('deleted_at')
                    ->whereBetween('purchase_date', [$startDateOnly, $endDateOnly])
                    ->sum('order_discount');
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('purchase_returns', 'extra_discount')) {
                $totalPurchaseReturnDeduction = (float) DB::table('purchase_returns')
                    ->whereRaw('COALESCE(return_date, DATE(created_at)) >= ?', [$startDateOnly])
                    ->whereRaw('COALESCE(return_date, DATE(created_at)) <= ?', [$endDateOnly])
                    ->sum('extra_discount');
            }
        }

        // 7. Sales Officer Commission Expense (Tracked for report, NOT subtracted from Net Profit)
        $totalSalesOfficerCommission = 0;
        if ((!$customerId || $customerId === 'all') && (!$productId || $productId === 'all') && (!$categoryId || $categoryId === 'all')) {
            $totalSalesOfficerCommission = (float) $balanceService->getTotalSalesOfficerCommissionEarnedBetween($start, $end);
        }

        $netProfit = $totalGrossProfit + $totalIncentiveIncome + $totalPurchaseDiscount - $totalExpenses - $totalPurchaseReturnDeduction;

        return response()->json([
            'products'                   => $productStats,
            'total_gross_sales'          => round($totalGrossSales, 2),
            'total_discounts_allowed'    => round($totalDiscountsAllowed, 2),
            'net_sales'                  => round($totalNetRevenue, 2),
            'total_cogs'                 => round($totalCogs, 2),
            'total_extradiscount'        => round($totalOrderDiscount, 2),
            'total_item_discount'        => round($totalItemDiscount, 2),
            'total_gross_profit'         => round($totalGrossProfit, 2),
            'vendor_incentive_income'    => round($totalIncentiveIncome, 2),
            'backup_income'              => round($backupIncome, 2),
            'annual_income'              => round($annualIncome, 2),
            'purchase_discount_received' => round($totalPurchaseDiscount, 2),
            'total_expenses'             => round($totalExpenses, 2),
            'sales_officer_commission'   => round($totalSalesOfficerCommission, 2),
            'net_profit'                 => round($netProfit, 2),
            'top_customers'              => $topCustomers,
            'serial_profits'             => $serialProfits
        ]);
        } catch (\Throwable $e) {
            \Log::error('fetchProfitLoss error: ' . $e->getMessage() . ' on line ' . $e->getLine() . ' in ' . $e->getFile(), [
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'error' => true,
                'message' => $e->getMessage(),
                'products' => [],
                'total_gross_sales' => 0,
                'total_discounts_allowed' => 0,
                'net_sales' => 0,
                'total_cogs' => 0,
                'total_extradiscount' => 0,
                'total_item_discount' => 0,
                'total_gross_profit' => 0,
                'vendor_incentive_income' => 0,
                'backup_income' => 0,
                'annual_income' => 0,
                'total_expenses' => 0,
                'sales_officer_commission' => 0,
                'net_profit' => 0,
                'top_customers' => [],
                'serial_profits' => []
            ], 500);
        }
    }

    public function purchase_report()
    {
        $products = \App\Models\Product::orderBy('item_name')->get();
        $vendors = \App\Models\Vendor::orderBy('name')->get();
        $minDate = \App\Models\Purchase::min('purchase_date');
        $defaultStartDate = $minDate ? date('Y-m-d', strtotime($minDate)) : date('Y-01-01');
        return view('admin_panel.reporting.purchase_report', compact('products', 'vendors', 'defaultStartDate'));
    }

    public function fetchPurchaseReport(Request $request)
    {
        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $productId = $request->product_id;
        $vendorId = $request->vendor_id;

        $query = DB::table('purchases')
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->leftJoin('products', 'purchase_items.product_id', '=', 'products.id')
            ->leftJoin('vendors', 'purchases.vendor_id', '=', 'vendors.id')
            ->leftJoin('units', 'products.unit_id', '=', 'units.id')
            ->select(
                'purchases.purchase_date',
                'purchases.invoice_no',
                DB::raw('COALESCE(vendors.name, "Unknown Vendor") as vendor_name'),
                'products.item_code',
                'products.item_name',
                'purchase_items.qty',
                DB::raw('COALESCE(units.name, purchase_items.unit, "-") as unit'),
                'purchase_items.price',
                'purchase_items.item_discount',
                'purchase_items.line_total',
                'purchases.subtotal',
                'purchases.discount',
                'purchases.extra_cost',
                'purchases.net_amount',
                'purchases.paid_amount',
                'purchases.due_amount'
            );

        if ($startDate && $endDate) {
            $query->whereDate('purchases.purchase_date', '>=', $startDate)
                  ->whereDate('purchases.purchase_date', '<=', $endDate);
        } elseif ($startDate) {
            $query->whereDate('purchases.purchase_date', '>=', $startDate);
        } elseif ($endDate) {
            $query->whereDate('purchases.purchase_date', '<=', $endDate);
        }
        if ($productId && $productId !== 'all') {
            $query->where('purchase_items.product_id', $productId);
        }
        if ($vendorId && $vendorId !== 'all') {
            $query->where('purchases.vendor_id', $vendorId);
        }

        $results = $query->orderBy('purchases.purchase_date', 'asc')->get();

        // Attach returns to each row
        $rows = $results->map(function ($row) {
            $returns = DB::table('purchase_return_items')
                ->join('purchase_returns', 'purchase_returns.id', '=', 'purchase_return_items.purchase_return_id')
                ->join('products', 'products.id', '=', 'purchase_return_items.product_id')
                ->where('purchase_returns.purchase_id', DB::table('purchases')->where('invoice_no', $row->invoice_no)->value('id'))
                ->where('purchase_return_items.product_id', DB::table('products')->where('item_code', $row->item_code)->value('id'))
                ->select('products.item_name', 'purchase_return_items.qty', 'purchase_return_items.line_total')
                ->get();

            $row->returns = $returns;
            return $row;
        });

        // Add manual/outsourced purchases
        $manualQuery = DB::table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('vendors', 'sale_items.vendor_id', '=', 'vendors.id')
            ->where('sale_items.is_manual', 1)
            ->select(
                'sales.created_at as purchase_date',
                'sales.invoice_no',
                DB::raw('COALESCE(vendors.name, "Unknown Vendor") as vendor_name'),
                DB::raw('"MANUAL" as item_code'),
                DB::raw('CONCAT(sale_items.product_name, " (Outsourced)") as item_name'),
                'sale_items.qty',
                DB::raw('"pc" as unit'),
                'sale_items.purchase_price as price',
                DB::raw('0 as item_discount'),
                DB::raw('(sale_items.qty * sale_items.purchase_price) as line_total'),
                DB::raw('(sale_items.qty * sale_items.purchase_price) as subtotal'),
                DB::raw('0 as discount'),
                DB::raw('0 as extra_cost'),
                DB::raw('(sale_items.qty * sale_items.purchase_price) as net_amount'),
                DB::raw('(sale_items.qty * sale_items.purchase_price) as paid_amount'), // Assumed fully paid or handled in ledger
                DB::raw('0 as due_amount')
            );

        if ($startDate && $endDate) {
            $manualQuery->whereDate('sales.created_at', '>=', $startDate)
                        ->whereDate('sales.created_at', '<=', $endDate);
        } elseif ($startDate) {
            $manualQuery->whereDate('sales.created_at', '>=', $startDate);
        } elseif ($endDate) {
            $manualQuery->whereDate('sales.created_at', '<=', $endDate);
        }
        if ($vendorId && $vendorId !== 'all') {
            $manualQuery->where('sale_items.vendor_id', $vendorId);
        }

        if (!$productId || $productId === 'all') {
            $manualPurchases = $manualQuery->get();
            $manualPurchases = $manualPurchases->map(function ($row) {
                // Check if any returns exist for this manual product in this sale
                $returns = DB::table('sale_return_items')
                    ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
                    ->where('sale_returns.sale_id', DB::table('sales')->where('invoice_no', $row->invoice_no)->value('id'))
                    ->where('sale_return_items.is_manual', 1)
                    ->where('sale_return_items.product_name', str_replace(' (Outsourced)', '', $row->item_name))
                    ->select(
                        DB::raw('CONCAT(sale_return_items.product_name, " (Outsourced)") as item_name'),
                        'sale_return_items.qty',
                        DB::raw('(sale_return_items.qty * sale_return_items.purchase_price) as line_total')
                    )
                    ->get();
                $row->returns = $returns;
                return $row;
            });
            
            $rows = $rows->concat($manualPurchases);
        }

        // Sort by date after merging
        $rows = $rows->sortBy('purchase_date')->values();

        return response()->json([
            'data' => $rows
        ]);
    }

    public function sale_report()
    {
        $customers = \App\Models\Customer::orderBy('customer_name')->get();
        $salesOfficers = \App\Models\SalesOfficer::orderBy('name')->get();
        $minDate = \App\Models\Sale::min('created_at');
        $defaultStartDate = $minDate ? date('Y-m-d', strtotime($minDate)) : date('Y-01-01');
        return view('admin_panel.reporting.sale_report', compact('customers', 'salesOfficers', 'defaultStartDate'));
    }

    public function fetchsaleReport(Request $request)
    {
        if ($request->ajax()) {
            $start = $request->start_date;
            $end = $request->end_date;
            $customerId = $request->customer_id;
            $salesOfficerId = $request->sales_officer_id;

            // Use Eloquent to handle relations and new table structure
            $query = \App\Models\Sale::with(['customer_relation.salesOfficer', 'salesOfficer', 'items.product', 'returns']);

            if ($start && $end) {
                $query->whereDate('created_at', '>=', $start)
                      ->whereDate('created_at', '<=', $end);
            } elseif ($start) {
                $query->whereDate('created_at', '>=', $start);
            } elseif ($end) {
                $query->whereDate('created_at', '<=', $end);
            }

            if ($customerId && $customerId !== 'all') {
                $query->where('customer_id', $customerId);
            }

            $province = $request->province;
            $city = $request->city;
            $area = $request->area;

            if ($province && $province !== 'all') {
                $query->whereHas('customer_relation', function($q) use ($province) {
                    $q->where('province', $province);
                });
            }

            if ($city && $city !== 'all') {
                $query->whereHas('customer_relation', function($q) use ($city) {
                    $q->where('city', $city);
                });
            }

            if ($area && $area !== 'all') {
                $query->whereHas('customer_relation', function($q) use ($area) {
                    $q->where('area', $area);
                });
            }

            if ($salesOfficerId && $salesOfficerId !== 'all') {
                $query->where(function($q) use ($salesOfficerId) {
                    $q->where('sales_officer_id', $salesOfficerId)
                      ->orWhere(function($sub) use ($salesOfficerId) {
                          $sub->whereNull('sales_officer_id')
                              ->whereHas('customer_relation', function($custQ) use ($salesOfficerId) {
                                  $custQ->where('sales_officer_id', $salesOfficerId);
                              });
                      });
                });
            }

            $sales = $query->orderBy('created_at', 'desc')->get();

            // Transform to match the structure expected by the frontend (CSV strings)
            $transformed = $sales->map(function ($sale) {
                // Construct comma-separated strings for legacy frontend support
                $productNames = $sale->items->map(function ($item) {
                    if (!$item->product) {
                        return $item->is_manual ? ($item->product_name ?? 'Manual Product') . ' (Manual)' : 'Unknown';
                    }
                    
                    $vStr = '';
                    if (!empty($item->color)) {
                        $itemVariant = [];
                        $b64Decoded = base64_decode($item->color, true);
                        if ($b64Decoded !== false) {
                            $json = json_decode($b64Decoded, true);
                            if (is_array($json)) {
                                $itemVariant = $json;
                            }
                        }
                        if (empty($itemVariant)) {
                            $json = json_decode($item->color, true);
                            if (is_array($json)) {
                                $itemVariant = $json;
                            }
                        }

                        if (!empty($itemVariant)) {
                            $sizeVal = $itemVariant['size'] ?? ($itemVariant['size_val'] ?? '');
                            $colorVal = $itemVariant['color'] ?? ($itemVariant['color_val'] ?? '');
                            $vParts = array_filter([$sizeVal, $colorVal], fn($v) => !empty($v) && trim($v) !== '-');
                            if (count($vParts) > 0) {
                                $vStr = ' (' . implode(' | ', $vParts) . ')';
                            }
                        } else {
                            $vStr = (!empty($item->color) && trim($item->color) !== '-') ? ' (' . $item->color . ')' : '';
                        }
                    }
                    return $item->product->item_name . $vStr;
                })->implode(',');

                // Use SKU or Name as per preference, usually Name for reports
                $productCodes = $sale->items->map(function ($item) {
                    return $item->product ? $item->product->item_code : ($item->is_manual ? 'MANUAL' : '-');
                })->implode(',');

                // Use formatted string for display, and decimal for calculation
                $qtys = $sale->items->map(function ($item) {
                    $ppb = $item->product && $item->product->pieces_per_box > 0 ? (int) $item->product->pieces_per_box : 1;
                    $tp = (int) $item->total_pieces;
                    $mode = $item->product ? $item->product->size_mode : 'by_pieces';
                    
                    if ($mode == 'by_pieces') {
                        return $tp . ' Pcs';
                    } else {
                        $b = floor($tp / $ppb);
                        $l = $tp % $ppb;
                        $uom = $mode == 'by_bandal' ? 'Bndl' : (in_array($mode, ['by_cartons', 'by_bandal']) ? 'Ctn' : 'Box');
                        if ($b > 0 && $l > 0) {
                            return $b . ' ' . $uom . ' + ' . $l . ' Pcs';
                        } elseif ($b > 0) {
                            return $b . ' ' . $uom;
                        } else {
                            return $l . ' Pcs';
                        }
                    }
                })->implode(',');
                
                $qty_decimals = $sale->items->pluck('qty')->implode(',');
                $total_pieces_arr = $sale->items->pluck('total_pieces')->implode(',');
                $prices = $sale->items->pluck('price')->implode(','); // Unit Price
                $totals = $sale->items->pluck('total')->implode(','); // Line Total
                $isExchange = \Illuminate\Support\Str::startsWith($sale->reference ?? '', 'Exchange for');
                $netAmount = (float)$sale->total_net;

                if ($isExchange) {
                    $collected = (float)$sale->cash - (float)$sale->change;
                    if ($collected > 0) {
                        $netAmount = $collected;
                    } elseif ($collected <= 0) {
                        $refundPayment = \App\Models\CustomerPayment::where('note', 'Refund Paid for POS Exchange #'.$sale->invoice_no)->first();
                        if ($refundPayment) {
                            $netAmount = -(float)$refundPayment->amount;
                        } else {
                            $netAmount = 0;
                        }
                    }
                }

                return [
                    'id' => $sale->id,
                    'invoice_no' => $sale->invoice_no ?? ('INVSLE-' . $sale->id),
                    'reference' => $sale->reference ?? '-',
                    'product' => $productNames,      // Names
                    'product_code' => $productCodes, // Codes
                    'brand' => '-',                  // Could extract from items if needed
                    'unit' => '-',                   // Could extract
                    'per_price' => $prices,
                    'per_discount' => 0,             
                    'qty' => $qtys,
                    'qty_decimal' => $qty_decimals,
                    'total_pieces' => $total_pieces_arr,
                    'per_total' => $totals,
                    'total_net' => $netAmount,
                    'created_at' => $sale->created_at ? $sale->created_at->format('Y-m-d h:i A') : '-',
                    'customer_name' => $sale->customer_relation ? $sale->customer_relation->customer_name : ($sale->walkin_name ?: 'Walk-in'),
                    'sale_status' => $sale->sale_status ?? '',
                    'customer_province' => $sale->customer_relation->province ?? '',
                    'customer_city' => $sale->customer_relation->city ?? '',
                    'customer_area' => $sale->customer_relation->area ?? '',
                    'sales_officer_name' => $sale->salesOfficer->name ?? ($sale->customer_relation->salesOfficer->name ?? '-'),
                    'po_no' => $sale->po_no ?? '',
                    'po_date' => $sale->po_date ? \Carbon\Carbon::parse($sale->po_date)->format('d/m/Y') : '',
                    'returns' => $sale->returns->map(function($ret) {
                         // Robust return display handling both legacy strings and new relation items
                         $retItems = $ret->items;
                         if ($retItems && $retItems->count() > 0) {
                             $pNames = $retItems->map(function($i) {
                                 if ($i->is_manual) {
                                     return $i->product_name . ' (Manual)';
                                 }
                                 if (!$i->product) return 'Unknown';
                                 
                                 $vStr = '';
                                 if (!empty($i->color)) {
                                     $itemVariant = [];
                                     $b64Decoded = base64_decode($i->color, true);
                                     if ($b64Decoded !== false) {
                                         $json = json_decode($b64Decoded, true);
                                         if (is_array($json)) {
                                             $itemVariant = $json;
                                         }
                                     }
                                     if (empty($itemVariant)) {
                                         $json = json_decode($i->color, true);
                                         if (is_array($json)) {
                                             $itemVariant = $json;
                                         }
                                     }

                                     if (!empty($itemVariant)) {
                                         $sizeVal = $itemVariant['size'] ?? ($itemVariant['size_val'] ?? '');
                                         $colorVal = $itemVariant['color'] ?? ($itemVariant['color_val'] ?? '');
                                         $vParts = array_filter([$sizeVal, $colorVal], fn($v) => !empty($v) && trim($v) !== '-');
                                         if (count($vParts) > 0) {
                                             $vStr = ' (' . implode(' | ', $vParts) . ')';
                                         }
                                     }
                                 }
                                 return $i->product->item_name . $vStr;
                             })->implode(', ');
                             
                             $pQtys = $retItems->pluck('qty')->implode(', ');
                             $pTotal = $retItems->sum('line_total');
                         } else {
                             $pNames = $ret->product ?? '-';
                             $pQtys = $ret->qty ?? 0;
                             $pTotal = $ret->net_amount ?? 0;
                         }

                         return [
                            'product' => $pNames,
                            'qty' => $pQtys,
                            'per_total' => $pTotal
                         ];
                    })
                ];
            });

            // Calculate Expenses for date range (including Sales Officer commission payouts)
            $expenseQueryV1 = DB::table('expense_vouchers');
            $expenseQueryV2 = DB::table('voucher_masters')->where('voucher_type', 'expense');
            $salesOfficerPayoutQuery = DB::table('sales_officer_payouts');

            if ($start && $end) {
                $expenseQueryV1->whereDate('entry_date', '>=', $start)->whereDate('entry_date', '<=', $end);
                $expenseQueryV2->whereDate('date', '>=', $start)->whereDate('date', '<=', $end);
                $salesOfficerPayoutQuery->whereDate('date', '>=', $start)->whereDate('date', '<=', $end);
            } elseif ($start) {
                $expenseQueryV1->whereDate('entry_date', '>=', $start);
                $expenseQueryV2->whereDate('date', '>=', $start);
                $salesOfficerPayoutQuery->whereDate('date', '>=', $start);
            } elseif ($end) {
                $expenseQueryV1->whereDate('entry_date', '<=', $end);
                $expenseQueryV2->whereDate('date', '<=', $end);
                $salesOfficerPayoutQuery->whereDate('date', '<=', $end);
            }

            $totalExpenses = (float) $expenseQueryV1->sum('total_amount')
                + (float) $expenseQueryV2->sum('total_amount')
                + (float) $salesOfficerPayoutQuery->sum('amount');

            // Calculate Total COGS for fetched sales
            $totalCogs = 0;
            foreach ($sales as $sale) {
                foreach ($sale->items as $item) {
                    $purchPrice = 0;
                    if (isset($item->purchase_price) && (float)$item->purchase_price > 0) {
                        $purchPrice = (float) $item->purchase_price;
                    } elseif ($item->product) {
                        $purchPrice = (float) ($item->product->purchase_price_per_piece ?? 0);
                    }
                    $totalCogs += ((float) $item->total_pieces) * $purchPrice;
                }
            }

            return response()->json([
                'sales' => $transformed,
                'summary' => [
                    'expenses' => $totalExpenses,
                    'cogs'     => $totalCogs,
                ]
            ]);
        }

        return view('admin_panel.reporting.sale_report');
    }

    public function customer_ledger_report()
    {
        $customers = DB::table('customers')->select('id', 'customer_name', 'mobile', 'mobile_2', 'zone', 'province', 'city', 'area')->get();
        $zones = \App\Models\Zone::orderBy('zone')->get();

        return view('admin_panel.reporting.customer_ledger_report', compact('customers', 'zones'));
    }

    public function fetch_customer_ledger(Request $request)
    {
        $customerId = $request->customer_id;
        $zoneId = $request->zone_id;
        $start = $request->start_date ?: '2000-01-01';
        $end = $request->end_date ?: date('Y-m-d');

        $balanceService = app(\App\Services\BalanceService::class);

        // All Customers Mode: return strictly isolated per-customer containers
        if (!$customerId || $customerId === 'all') {
            $custQuery = DB::table('customers')
                ->select('id', 'customer_name', 'mobile', 'address', 'zone', 'province', 'city', 'area')
                ->orderBy('customer_name');

            if ($zoneId) {
                $custQuery->where('zone', $zoneId);
            }
            $provLedger = $request->province;
            $cityLedger = $request->city;
            $areaLedger = $request->area;
            if ($provLedger && $provLedger !== 'all') {
                $custQuery->where('province', $provLedger);
            }
            if ($cityLedger && $cityLedger !== 'all') {
                $custQuery->where('city', $cityLedger);
            }
            if ($areaLedger && $areaLedger !== 'all') {
                $custQuery->where('area', $areaLedger);
            }

            $customers = $custQuery->get();

            $groups = [];
            $grandOpening = 0.0;
            $grandDebit = 0.0;
            $grandCredit = 0.0;
            $grandClosing = 0.0;

            foreach ($customers as $c) {
                $group = $this->buildCustomerLedgerGroup($c, $start, $end, $balanceService);

                // Skip completely inactive zero-balance customers in All Customers mode
                if (
                    abs($group['opening_balance']) < 0.005
                    && abs($group['closing_balance']) < 0.005
                    && $group['entry_count'] === 0
                ) {
                    continue;
                }

                $grandOpening += $group['opening_balance'];
                $grandDebit += $group['total_debit'];
                $grandCredit += $group['total_credit'];
                $grandClosing += $group['closing_balance'];
                $groups[] = $group;
            }

            return response()->json([
                'mode' => 'all',
                'customer' => (object)['customer_name' => 'All Customers'],
                'is_both' => false,
                'linked_vendor' => null,
                'opening_balance' => round($grandOpening, 2),
                'total_debit' => round($grandDebit, 2),
                'total_credit' => round($grandCredit, 2),
                'closing_balance' => round($grandClosing, 2),
                'customer_groups' => $groups,
                'transactions' => [],
                'combined_ledger' => null,
                'report_period' => "$start to $end",
            ]);
        }

        // Single customer
        $customer = DB::table('customers')->where('id', $customerId)->first();
        if (!$customer) {
            return response()->json(['error' => 'Customer not found'], 400);
        }

        $group = $this->buildCustomerLedgerGroup($customer, $start, $end, $balanceService);

        // Check if customer is both (Customer & Vendor)
        $linkedVendor = $customer->linked_vendor_id
            ? \App\Models\Vendor::find($customer->linked_vendor_id)
            : \App\Models\Vendor::where('linked_customer_id', $customer->id)->first();
        $isBoth = ($customer->party_type ?? '') === 'both' || !empty($linkedVendor);
        $combinedLedger = null;
        if ($isBoth) {
            $combinedLedger = $balanceService->getCombinedPartyLedger(
                $customer->id,
                $linkedVendor ? $linkedVendor->id : $customer->linked_vendor_id,
                $start,
                $end
            );
        }

        return response()->json([
            'mode' => 'single',
            'customer' => $customer,
            'is_both' => $isBoth,
            'linked_vendor' => $linkedVendor,
            'opening_balance' => $group['opening_balance'],
            'total_debit' => $group['total_debit'],
            'total_credit' => $group['total_credit'],
            'closing_balance' => $group['closing_balance'],
            'customer_groups' => [$group],
            'transactions' => $group['transactions'],
            'combined_ledger' => $combinedLedger,
            'report_period' => "$start to $end",
        ]);
    }

    private function buildCustomerLedgerGroup(object $customer, string $start, string $end, \App\Services\BalanceService $balanceService): array
    {
        $ledgerData = $balanceService->getCustomerLedger($customer->id, $start, $end);
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        $transactions = collect($ledgerData['transactions'])->map(function ($row) use ($customer, &$totalDebit, &$totalCredit) {
            $desc = $row['description'] ?? '';

            // Try to find payment account name for receipt entries
            $accountName = '';
            if (($row['credit'] ?? 0) > 0 && ($row['source_type'] ?? null)) {
                $accountName = $this->getPaymentAccountName($row['source_type'], $row['source_id']);
            }
            if ($accountName) {
                $desc .= ' [A/C: ' . $accountName . ']';
            }

            $ref = '-';
            if (preg_match('/Invoice #(\S+)/', $desc, $matches)) {
                $ref = $matches[1];
            } elseif (preg_match('/Receipt #(\S+)/', $desc, $matches)) {
                $ref = $matches[1];
            }

            $invoiceUrl = null;
            try {
                if (($row['source_type'] ?? '') === \App\Models\Sale::class || ($row['source_type'] ?? '') === 'Sale' || ($row['source_type'] ?? '') === 'SaleInvoice') {
                    if (!empty($row['source_id'])) {
                        $invoiceUrl = route('sales.invoice', $row['source_id']);
                    }
                }
                if (!$invoiceUrl && $ref !== '-') {
                    $saleId = \App\Models\Sale::where('invoice_no', $ref)->orWhere('id', $ref)->value('id');
                    if ($saleId) {
                        $invoiceUrl = route('sales.invoice', $saleId);
                    }
                }
            } catch (\Throwable $e) {
                $invoiceUrl = null;
            }

            $entryDate = $row['date'] ?? null;
            if ($entryDate instanceof \Carbon\Carbon) {
                $formattedDate = $entryDate->format('d-M-Y');
                $sortDate = $entryDate->format('Y-m-d');
            } elseif ($entryDate) {
                $parsed = \Carbon\Carbon::parse($entryDate);
                $formattedDate = $parsed->format('d-M-Y');
                $sortDate = $parsed->format('Y-m-d');
            } else {
                $formattedDate = '-';
                $sortDate = '1970-01-01';
            }

            $debit = (float) ($row['debit'] ?? 0);
            $credit = (float) ($row['credit'] ?? 0);
            $totalDebit += $debit;
            $totalCredit += $credit;

            return [
                'sort_date'     => $sortDate,
                'date'          => $formattedDate,
                'invoice'       => $ref,
                'invoice_url'   => $invoiceUrl,
                'description'   => $desc,
                'customer_name' => $customer->customer_name,
                'debit'         => $debit,
                'credit'        => $credit,
                'balance'       => (float) ($row['balance'] ?? 0),
            ];
        })->values()->all();

        $opening = (float) ($ledgerData['opening_balance'] ?? 0);
        $closing = (float) ($ledgerData['closing_balance'] ?? $opening);

        return [
            'customer' => [
                'id'            => $customer->id,
                'customer_name' => $customer->customer_name,
                'mobile'        => $customer->mobile ?? '',
                'address'       => $customer->address ?? '',
                'city'          => $customer->city ?? '',
            ],
            'opening_balance' => round($opening, 2),
            'total_debit'     => round($totalDebit, 2),
            'total_credit'    => round($totalCredit, 2),
            'closing_balance' => round($closing, 2),
            'entry_count'     => count($transactions),
            'transactions'    => $transactions,
        ];
    }

    /**
     * Get the payment account name from voucher source
     */
    private function getPaymentAccountName($sourceType, $sourceId)
    {
        try {
            if ($sourceType === \App\Models\VoucherMaster::class && $sourceId) {
                // Look at VoucherDetail for the debit side (cash/bank account)
                $voucherDetail = \App\Models\VoucherDetail::where('voucher_master_id', $sourceId)
                    ->where('debit', '>', 0)
                    ->first();
                if ($voucherDetail && $voucherDetail->account_id) {
                    $account = \App\Models\Account::find($voucherDetail->account_id);
                    return $account ? $account->title : '';
                }
            } elseif ($sourceType === \App\Models\PaymentVoucher::class && $sourceId) {
                $pv = \App\Models\PaymentVoucher::find($sourceId);
                if ($pv && $pv->row_account_id) {
                    $account = \App\Models\Account::find($pv->row_account_id);
                    return $account ? $account->title : '';
                }
            }
        } catch (\Exception $e) {
            // Silently fail
        }
        return '';
    }

    public function vendor_ledger_report()
    {
        $vendors = DB::table('vendors')->select('id', 'name')->orderBy('name')->get();

        return view('admin_panel.reporting.vendor_ledger_report', compact('vendors'));
    }

    public function fetch_vendor_ledger(Request $request)
    {
        $vendorId = $request->vendor_id;
        $start = $request->start_date ?: '2000-01-01';
        $end = $request->end_date ?: date('Y-m-d');
        $ledgerType = $request->ledger_type ?: 'main'; // 'main', 'backup', 'annual', 'scheme'

        // Handle Incentive Ledgers: Backup, Annual or Scheme
        if ($ledgerType === 'backup' || $ledgerType === 'annual' || $ledgerType === 'scheme') {
            return $this->fetch_vendor_incentive_ledger($vendorId, $ledgerType, $start, $end);
        }

        $balanceService = app(\App\Services\BalanceService::class);

        // All Vendors Mode: return strictly isolated per-vendor containers (never mix balances across vendors)
        if (!$vendorId || $vendorId === 'all') {
            $vendors = DB::table('vendors')
                ->select('id', 'name', 'phone', 'address')
                ->orderBy('name')
                ->get();

            $groups = [];
            $grandOpening = 0.0;
            $grandDebit = 0.0;
            $grandCredit = 0.0;
            $grandClosing = 0.0;

            foreach ($vendors as $v) {
                $group = $this->buildVendorMainGroup($v, $start, $end, $balanceService);

                // Skip completely inactive zero-balance vendors in All Vendors mode
                if (
                    abs($group['opening_balance']) < 0.005
                    && abs($group['closing_balance']) < 0.005
                    && $group['entry_count'] === 0
                ) {
                    continue;
                }

                $grandOpening += $group['opening_balance'];
                $grandDebit += $group['total_debit'];
                $grandCredit += $group['total_credit'];
                $grandClosing += $group['closing_balance'];
                $groups[] = $group;
            }

            return response()->json([
                'mode' => 'all',
                'ledger_type' => 'main',
                'vendor' => (object)['name' => 'All Vendors'],
                'is_both' => false,
                'linked_customer' => null,
                'opening_balance' => round($grandOpening, 2),
                'total_debit' => round($grandDebit, 2),
                'total_credit' => round($grandCredit, 2),
                'closing_balance' => round($grandClosing, 2),
                'vendor_groups' => $groups,
                'transactions' => [],
                'combined_ledger' => null,
                'report_period' => "$start to $end",
            ]);
        }

        // Single vendor (Strictly isolated)
        $vendor = DB::table('vendors')->where('id', $vendorId)->first();
        if (!$vendor) {
            return response()->json(['error' => 'Vendor not found'], 400);
        }

        $group = $this->buildVendorMainGroup($vendor, $start, $end, $balanceService);

        // Check if vendor is both (Customer & Vendor)
        $linkedCustomer = $vendor->linked_customer_id
            ? \App\Models\Customer::find($vendor->linked_customer_id)
            : \App\Models\Customer::where('linked_vendor_id', $vendor->id)->first();
        $isBoth = ($vendor->party_type ?? '') === 'both' || !empty($linkedCustomer);
        $combinedLedger = null;
        if ($isBoth) {
            $combinedLedger = $balanceService->getCombinedPartyLedger(
                $linkedCustomer ? $linkedCustomer->id : $vendor->linked_customer_id,
                $vendor->id,
                $start,
                $end
            );
        }

        return response()->json([
            'mode' => 'single',
            'ledger_type' => 'main',
            'vendor' => $vendor,
            'is_both' => $isBoth,
            'linked_customer' => $linkedCustomer,
            'opening_balance' => $group['opening_balance'],
            'total_debit' => $group['total_debit'],
            'total_credit' => $group['total_credit'],
            'closing_balance' => $group['closing_balance'],
            'vendor_groups' => [$group],
            'transactions' => $group['transactions'],
            'combined_ledger' => $combinedLedger,
            'report_period' => "$start to $end",
        ]);
    }

    private function buildVendorMainGroup(object $vendor, string $start, string $end, \App\Services\BalanceService $balanceService): array
    {
        $ledgerData = $balanceService->getVendorLedger($vendor->id, $start, $end);
        $totalDebit = 0.0;
        $totalCredit = 0.0;

        $transactions = collect($ledgerData['transactions'])->map(function ($row) use ($vendor, &$totalDebit, &$totalCredit) {
            $desc = $row['description'] ?? '';

            $accountName = '';
            if (($row['debit'] ?? 0) > 0 && ($row['source_type'] ?? null)) {
                $accountName = $this->getPaymentAccountName($row['source_type'], $row['source_id']);
            }
            if ($accountName) {
                $desc .= ' [A/C: ' . $accountName . ']';
            }

            $ref = $row['invoice_no'] ?? '-';
            if ($ref === '-' || empty($ref)) {
                if (preg_match('/PUR-(\S+)/', $desc, $matches)) {
                    $ref = 'PUR-' . $matches[1];
                } elseif (preg_match('/Payment #(\S+)/', $desc, $matches)) {
                    $ref = $matches[1];
                } elseif (preg_match('/Purchase #(\S+)/', $desc, $matches)) {
                    $ref = $matches[1];
                } elseif (preg_match('/PVID-(\S+)/', $desc, $matches)) {
                    $ref = 'PVID-' . $matches[1];
                } elseif (preg_match('/PA-\d+-\d+/', $desc, $matches)) {
                    $ref = $matches[0];
                }
            }

            $invoiceUrl = null;
            try {
                if (($row['source_type'] ?? '') === \App\Models\Purchase::class || ($row['source_type'] ?? '') === 'Purchase') {
                    if (!empty($row['source_id'])) {
                        $invoiceUrl = route('purchase.invoice', $row['source_id']);
                    }
                } elseif (($row['source_type'] ?? '') === \App\Models\VoucherMaster::class) {
                    if (!empty($row['source_id'])) {
                        $vm = \App\Models\VoucherMaster::find($row['source_id']);
                        if ($vm && $vm->voucher_type === 'payment') {
                            $invoiceUrl = route('Paymentprint', $vm->id);
                        }
                    }
                } elseif (($row['source_type'] ?? '') === \App\Models\PaymentVoucher::class || ($row['source_type'] ?? '') === 'PaymentVoucher' || str_starts_with((string)$ref, 'PVID-') || str_starts_with((string)$ref, 'PA-')) {
                    $pvId = $row['source_id'] ?? null;
                    if (!$pvId && (str_starts_with((string)$ref, 'PVID-') || str_starts_with((string)$ref, 'PA-'))) {
                        $pvId = \App\Models\PaymentVoucher::where('pvid', $ref)->value('id') ?? \App\Models\VoucherMaster::where('voucher_no', $ref)->value('id') ?? $ref;
                    }
                    if ($pvId) {
                        $invoiceUrl = route('Paymentprint', $pvId);
                    }
                }

                if (!$invoiceUrl && $ref !== '-') {
                    $purchaseId = \App\Models\Purchase::where('invoice_no', $ref)->orWhere('id', $ref)->value('id');
                    if ($purchaseId) {
                        $invoiceUrl = route('purchase.invoice', $purchaseId);
                    } elseif (str_starts_with((string)$ref, 'PVID-') || str_starts_with((string)$ref, 'PA-')) {
                        $invoiceUrl = route('Paymentprint', $ref);
                    }
                }
            } catch (\Throwable $e) {
                $invoiceUrl = null;
            }

            $entryDate = $row['date'] ?? null;
            if ($entryDate instanceof \Carbon\Carbon) {
                $formattedDate = $entryDate->format('d-M-Y');
                $sortDate = $entryDate->format('Y-m-d');
            } elseif ($entryDate) {
                $parsed = \Carbon\Carbon::parse($entryDate);
                $formattedDate = $parsed->format('d-M-Y');
                $sortDate = $parsed->format('Y-m-d');
            } else {
                $formattedDate = '-';
                $sortDate = '1970-01-01';
            }

            $debit = (float) ($row['debit'] ?? 0);
            $credit = (float) ($row['credit'] ?? 0);
            $totalDebit += $debit;
            $totalCredit += $credit;

            return [
                'sort_date'         => $sortDate,
                'date'              => $formattedDate,
                'invoice'           => $ref,
                'invoice_no'        => $row['invoice_no'] ?? ($ref !== '-' ? $ref : null),
                'invoice_url'       => $invoiceUrl,
                'vendor_invoice_no' => $row['vendor_invoice_no'] ?? null,
                'source_type'       => $row['source_type'] ?? null,
                'description'       => $desc,
                'vendor_name'       => $vendor->name,
                'debit'             => $debit,
                'credit'            => $credit,
                'balance'           => (float) ($row['balance'] ?? 0),
            ];
        })->values()->all();

        $opening = (float) ($ledgerData['opening_balance'] ?? 0);
        $closing = (float) ($ledgerData['closing_balance'] ?? $opening);

        return [
            'vendor' => [
                'id'      => $vendor->id,
                'name'    => $vendor->name,
                'phone'   => $vendor->phone ?? '',
                'address' => $vendor->address ?? '',
            ],
            'opening_balance' => round($opening, 2),
            'total_debit'     => round($totalDebit, 2),
            'total_credit'    => round($totalCredit, 2),
            'closing_balance' => round($closing, 2),
            'entry_count'     => count($transactions),
            'transactions'    => $transactions,
        ];
    }

    protected function fetch_vendor_incentive_ledger($vendorId, string $type, string $start, string $end)
    {
        $balanceService = app(\App\Services\BalanceService::class);

        if (!$vendorId || $vendorId === 'all') {
            $vendors = \App\Models\Vendor::orderBy('name')->get();
            $groups = [];
            $grandOpening = 0.0;
            $grandDebit = 0.0;
            $grandCredit = 0.0;
            $grandClosing = 0.0;

            foreach ($vendors as $v) {
                $group = $this->buildVendorIncentiveGroup($v, $type, $start, $end, $balanceService);
                if (
                    abs($group['opening_balance']) < 0.005
                    && abs($group['closing_balance']) < 0.005
                    && $group['entry_count'] === 0
                ) {
                    continue;
                }
                $grandOpening += $group['opening_balance'];
                $grandDebit += $group['total_debit'];
                $grandCredit += $group['total_credit'];
                $grandClosing += $group['closing_balance'];
                $groups[] = $group;
            }

            return response()->json([
                'mode' => 'all',
                'vendor' => (object)['name' => 'All Vendors'],
                'ledger_type' => $type,
                'is_both' => false,
                'linked_customer' => null,
                'opening_balance' => round($grandOpening, 2),
                'closing_balance' => round($grandClosing, 2),
                'total_debit' => round($grandDebit, 2),
                'total_credit' => round($grandCredit, 2),
                'vendor_groups' => $groups,
                'transactions' => [],
                'combined_ledger' => null,
                'report_period' => "$start to $end",
            ]);
        }

        // Single Vendor
        $vendor = \App\Models\Vendor::find($vendorId);
        if (!$vendor) {
            return response()->json(['error' => 'Vendor not found'], 400);
        }

        $group = $this->buildVendorIncentiveGroup($vendor, $type, $start, $end, $balanceService);

        return response()->json([
            'mode' => 'single',
            'vendor' => $vendor,
            'ledger_type' => $type,
            'is_both' => false,
            'linked_customer' => null,
            'opening_balance' => $group['opening_balance'],
            'closing_balance' => $group['closing_balance'],
            'total_debit' => $group['total_debit'],
            'total_credit' => $group['total_credit'],
            'vendor_groups' => [$group],
            'transactions' => $group['transactions'],
            'combined_ledger' => null,
            'report_period' => "$start to $end",
        ]);
    }

    private function buildVendorIncentiveGroup(\App\Models\Vendor $vendor, string $type, string $start, string $end, \App\Services\BalanceService $balanceService): array
    {
        $ledgerData = $balanceService->getVendorIncentiveLedger($vendor->id, $type, $start, $end);

        $transactions = collect($ledgerData['transactions'])->map(function ($row) use ($vendor) {
            $formattedDate = $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('d-M-Y') : '-';
            $sortDate = $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('Y-m-d') : '-';
            $ref = $row['reference_no'] ?: ($row['purchase_id'] ? 'PUR-' . $row['purchase_id'] : '-');
            $invoiceUrl = null;
            try {
                $invoiceUrl = !empty($row['purchase_id']) ? route('purchase.invoice', $row['purchase_id']) : null;
                if (!$invoiceUrl && !empty($ref) && $ref !== '-') {
                    if (str_starts_with((string)$ref, 'PVID-') || str_starts_with((string)$ref, 'PA-')) {
                        $invoiceUrl = route('Paymentprint', $ref);
                    } elseif (str_starts_with((string)$ref, 'PUR-')) {
                        $pId = \App\Models\Purchase::where('invoice_no', $ref)->value('id');
                        if ($pId) $invoiceUrl = route('purchase.invoice', $pId);
                    }
                }
            } catch (\Throwable $e) {
                $invoiceUrl = null;
            }

            return [
                'sort_date'         => $sortDate,
                'date'              => $formattedDate,
                'invoice'           => $ref,
                'invoice_no'        => $ref,
                'invoice_url'       => $invoiceUrl,
                'vendor_invoice_no' => null,
                'source_type'       => $row['entry_type'],
                'description'       => $row['description'],
                'vendor_name'       => $vendor->name,
                'debit'             => (float) $row['debit'],
                'credit'            => (float) $row['credit'],
                'balance'           => (float) $row['balance'],
                'entry_type'        => $row['entry_type'],
            ];
        })->values()->all();

        return [
            'vendor' => [
                'id'      => $vendor->id,
                'name'    => $vendor->name,
                'phone'   => $vendor->phone ?? '',
                'address' => $vendor->address ?? '',
            ],
            'opening_balance' => round((float) $ledgerData['opening_balance'], 2),
            'total_debit'     => round((float) $ledgerData['total_claims'], 2),
            'total_credit'    => round((float) $ledgerData['total_settled'], 2),
            'closing_balance' => round((float) $ledgerData['closing_balance'], 2),
            'entry_count'     => count($transactions),
            'transactions'    => $transactions,
        ];
    }

    public function expense_ledger_report(Request $request)
    {
        $balanceService = app(\App\Services\BalanceService::class);
        $expenseAccounts = $balanceService->getExpenseAccounts();
        $selectedAccountId = $request->get('account_id', 'all');

        return view('admin_panel.reporting.expense_ledger_report', compact('expenseAccounts', 'selectedAccountId'));
    }

    public function fetch_expense_ledger(Request $request)
    {
        $accountId = $request->account_id;
        $start = substr($request->start_date ?: date('Y-m-01'), 0, 10);
        $end = substr($request->end_date ?: date('Y-m-d'), 0, 10);

        if ($start > $end) {
            return response()->json(['error' => 'From Date cannot be greater than To Date.'], 422);
        }

        $balanceService = app(\App\Services\BalanceService::class);
        $expenseAccounts = $balanceService->getExpenseAccounts();

        if (! $accountId || $accountId === 'all') {
            $groups = [];
            $grandOpening = 0.0;
            $grandDebit = 0.0;
            $grandCredit = 0.0;
            $grandClosing = 0.0;

            foreach ($expenseAccounts as $acc) {
                $group = $this->buildExpenseAccountGroup($acc, $start, $end, $balanceService);

                // Skip completely inactive zero-balance accounts with no entries in All Accounts mode
                if (
                    abs($group['opening_balance']) < 0.005
                    && abs($group['closing_balance']) < 0.005
                    && $group['entry_count'] === 0
                ) {
                    continue;
                }

                $grandOpening += $group['opening_balance'];
                $grandDebit += $group['total_debit'];
                $grandCredit += $group['total_credit'];
                $grandClosing += $group['closing_balance'];
                $groups[] = $group;
            }

            return response()->json([
                'mode'            => 'all',
                'account'         => ['id' => 'all', 'title' => 'All Expense Accounts', 'account_code' => '', 'head_name' => 'Expense'],
                'opening_balance' => round($grandOpening, 2),
                'total_debit'     => round($grandDebit, 2),
                'total_credit'    => round($grandCredit, 2),
                'closing_balance' => round($grandClosing, 2),
                'account_groups'  => $groups,
                'transactions'    => [],
                'report_period'   => "$start to $end",
            ]);
        }

        $account = $expenseAccounts->firstWhere('id', (int) $accountId);
        if (! $account) {
            return response()->json(['error' => 'Expense account not found.'], 404);
        }

        $group = $this->buildExpenseAccountGroup($account, $start, $end, $balanceService);

        return response()->json([
            'mode'            => 'single',
            'account'         => $group['account'],
            'opening_balance' => $group['opening_balance'],
            'total_debit'     => $group['total_debit'],
            'total_credit'    => $group['total_credit'],
            'closing_balance' => $group['closing_balance'],
            'account_groups'  => [$group],
            'transactions'    => $group['transactions'],
            'report_period'   => "$start to $end",
        ]);
    }

    private function buildExpenseAccountGroup(object $account, string $start, string $end, \App\Services\BalanceService $balanceService): array
    {
        $ledgerData = $balanceService->getExpenseAccountLedger((int) $account->id, $start, $end);

        return [
            'account' => [
                'id'           => $account->id,
                'title'        => $account->title,
                'account_code' => $account->account_code ?? '-',
                'head_name'    => $account->head_name ?? ($account->head->name ?? 'General'),
                'type'         => $account->type ?? 'Debit',
                'status'       => (int) ($account->status ?? 1),
            ],
            'opening_balance'  => $ledgerData['opening_balance'],
            'total_debit'      => $ledgerData['total_debit'],
            'total_credit'     => $ledgerData['total_credit'],
            'closing_balance'  => $ledgerData['closing_balance'],
            'is_credit_normal' => $ledgerData['is_credit_normal'],
            'entry_count'      => count($ledgerData['transactions']),
            'transactions'     => $ledgerData['transactions'],
        ];
    }

    public function account_ledger_report(Request $request)
    {
        $balanceService = app(\App\Services\BalanceService::class);
        $accountHeads = \App\Models\AccountHead::orderBy('name')->get();
        $accounts = $balanceService->getChartAccounts();
        $selectedAccountId = $request->get('account_id', 'all');

        return view('admin_panel.reporting.account_ledger_report', compact('accountHeads', 'accounts', 'selectedAccountId'));
    }

    public function fetch_account_ledger(Request $request)
    {
        $accountId = $request->account_id;
        $headId = $request->head_id && $request->head_id !== 'all' ? (int) $request->head_id : null;
        $start = substr($request->start_date ?: date('Y-m-01'), 0, 10);
        $end = substr($request->end_date ?: date('Y-m-d'), 0, 10);

        if ($start > $end) {
            return response()->json(['error' => 'From Date cannot be greater than To Date.'], 422);
        }

        $balanceService = app(\App\Services\BalanceService::class);
        $accounts = $balanceService->getChartAccounts($headId);

        if (! $accountId || $accountId === 'all') {
            $groups = [];
            $grandOpening = 0.0;
            $grandDebit = 0.0;
            $grandCredit = 0.0;
            $grandClosing = 0.0;

            foreach ($accounts as $acc) {
                $group = $this->buildExpenseAccountGroup($acc, $start, $end, $balanceService);

                if (
                    abs($group['opening_balance']) < 0.005
                    && abs($group['closing_balance']) < 0.005
                    && $group['entry_count'] === 0
                ) {
                    continue;
                }

                $grandOpening += $group['opening_balance'];
                $grandDebit += $group['total_debit'];
                $grandCredit += $group['total_credit'];
                $grandClosing += $group['closing_balance'];
                $groups[] = $group;
            }

            return response()->json([
                'mode'            => 'all',
                'account'         => ['id' => 'all', 'title' => 'All Accounts', 'account_code' => '', 'head_name' => 'All Heads'],
                'opening_balance' => round($grandOpening, 2),
                'total_debit'     => round($grandDebit, 2),
                'total_credit'    => round($grandCredit, 2),
                'closing_balance' => round($grandClosing, 2),
                'account_groups'  => $groups,
                'transactions'    => [],
                'report_period'   => "$start to $end",
            ]);
        }

        $account = $balanceService->getChartAccounts()->firstWhere('id', (int) $accountId);
        if (! $account) {
            return response()->json(['error' => 'Account not found.'], 404);
        }

        $group = $this->buildExpenseAccountGroup($account, $start, $end, $balanceService);

        return response()->json([
            'mode'            => 'single',
            'account'         => $group['account'],
            'opening_balance' => $group['opening_balance'],
            'total_debit'     => $group['total_debit'],
            'total_credit'    => $group['total_credit'],
            'closing_balance' => $group['closing_balance'],
            'account_groups'  => [$group],
            'transactions'    => $group['transactions'],
            'report_period'   => "$start to $end",
        ]);
    }

    public function balance_sheet_report()
    {
        return view('admin_panel.reporting.balance_sheet');
    }

    public function trial_balance_report()
    {
        return view('admin_panel.reporting.trial_balance');
    }

    public function fetch_trial_balance(Request $request)
    {
        $fromDateOnly = substr($request->from_date ?: date('Y-m-01'), 0, 10);
        $toDateOnly   = substr($request->to_date ?: date('Y-m-d'), 0, 10);

        if ($fromDateOnly > $toDateOnly) {
            return response()->json([
                'error' => 'From Date cannot be greater than To Date.',
            ], 422);
        }

        return response()->json($this->buildTrialBalanceData($fromDateOnly, $toDateOnly));
    }

    public function export_trial_balance_pdf(Request $request)
    {
        $fromDateOnly = substr($request->from_date ?: date('Y-m-01'), 0, 10);
        $toDateOnly   = substr($request->to_date ?: date('Y-m-d'), 0, 10);

        if ($fromDateOnly > $toDateOnly) {
            abort(422, 'From Date cannot be greater than To Date.');
        }

        $data = $this->buildTrialBalanceData($fromDateOnly, $toDateOnly);
        $data['companyName'] = \App\Models\Setting::get('company_name', config('app.name', 'Sony Business Management'));

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('admin_panel.reporting.trial_balance_pdf', $data)
            ->setPaper('a4', 'portrait');

        return $pdf->download("Trial_Balance_{$fromDateOnly}_to_{$toDateOnly}.pdf");
    }

    private function buildTrialBalanceData(string $fromDateOnly, string $toDateOnly): array
    {
        $balanceService = app(\App\Services\BalanceService::class);
        $arId = $balanceService->getAccountsReceivableId();
        $apId = $balanceService->getAccountsPayableId();

        // Fetch all accounts from Chart of Accounts with their head info (do not drop inactive accounts that still carry JEs)
        $accounts = \App\Models\Account::with('head')
            ->orderBy('head_id', 'asc')
            ->orderBy('title', 'asc')
            ->get();

        // Build base query on journal_entries excluding draft/cancelled/deleted source records
        $postedJournalQuery = function () {
            return DB::table('journal_entries as je')
                ->leftJoin('voucher_masters as vm', function ($join) {
                    $join->on('vm.id', '=', 'je.source_id')
                         ->where('je.source_type', '=', \App\Models\VoucherMaster::class);
                })
                ->leftJoin('sales as s', function ($join) {
                    $join->on('s.id', '=', 'je.source_id')
                         ->where('je.source_type', '=', \App\Models\Sale::class);
                })
                ->leftJoin('purchases as p', function ($join) {
                    $join->on('p.id', '=', 'je.source_id')
                         ->where('je.source_type', '=', \App\Models\Purchase::class);
                })
                ->where(function ($q) {
                    // VoucherMaster: only posted
                    $q->where('je.source_type', '!=', \App\Models\VoucherMaster::class)
                      ->orWhereNull('je.source_type')
                      ->orWhere('vm.status', '=', \App\Models\VoucherMaster::STATUS_POSTED);
                })
                ->where(function ($q) {
                    // Sale: exclude draft, cancelled, quotation (and missing/deleted sale records)
                    $q->where('je.source_type', '!=', \App\Models\Sale::class)
                      ->orWhereNull('je.source_type')
                      ->orWhere(function ($sq) {
                          $sq->whereNotNull('s.id')
                             ->whereNotIn('s.sale_status', ['draft', 'cancelled', 'quotation']);
                      });
                })
                ->where(function ($q) {
                    // Purchase: exclude soft-deleted or missing purchase records
                    $q->where('je.source_type', '!=', \App\Models\Purchase::class)
                      ->orWhereNull('je.source_type')
                      ->orWhere(function ($pq) {
                          $pq->whereNotNull('p.id')
                             ->whereNull('p.deleted_at');
                      });
                });
        };

        // 1. Previous transactions strictly before From Date
        $priorSums = $postedJournalQuery()
            ->whereDate('je.entry_date', '<', $fromDateOnly)
            ->groupBy('je.account_id')
            ->select(
                'je.account_id',
                DB::raw('COALESCE(SUM(je.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(je.credit), 0) as total_credit')
            )
            ->get()
            ->keyBy('account_id');

        // 2. Period transactions within [From Date, To Date]
        $periodSums = $postedJournalQuery()
            ->whereDate('je.entry_date', '>=', $fromDateOnly)
            ->whereDate('je.entry_date', '<=', $toDateOnly)
            ->groupBy('je.account_id')
            ->select(
                'je.account_id',
                DB::raw('COALESCE(SUM(je.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(je.credit), 0) as total_credit')
            )
            ->get()
            ->keyBy('account_id');

        $rows = [];
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $postedJeNetByAccount = [];
        $postedJeTotalDr = 0.0;
        $postedJeTotalCr = 0.0;
        $accountOpeningDetails = [];
        $sumAccountOpeningSigned = 0.0;
        $sno = 1;

        foreach ($accounts as $acc) {
            $opening = (float) ($acc->opening_balance ?? 0);
            $openingSigned = $acc->isCreditNormal() ? -$opening : $opening;
            if (abs($opening) > 0.005) {
                $sumAccountOpeningSigned += $openingSigned;
                $accountOpeningDetails[] = $acc->title . ' (' . number_format($opening, 2) . ')';
            }

            $prior = $priorSums->get($acc->id);
            $priorDr = $prior ? (float) $prior->total_debit : 0.0;
            $priorCr = $prior ? (float) $prior->total_credit : 0.0;
            $priorNet = $priorDr - $priorCr;

            $period = $periodSums->get($acc->id);
            $periodDr = $period ? (float) $period->total_debit : 0.0;
            $periodCr = $period ? (float) $period->total_credit : 0.0;
            $periodNet = $periodDr - $periodCr;

            $postedJeTotalDr += ($priorDr + $periodDr);
            $postedJeTotalCr += ($priorCr + $periodCr);
            $postedJeNetByAccount[$acc->id] = $priorNet + $periodNet;

            // Keep active status behavior unless non-zero closing balance exists
            if ((int) $acc->status !== 1 && abs($openingSigned + $priorNet + $periodNet) < 0.005) {
                continue;
            }

            $closingNet = round($openingSigned + $priorNet + $periodNet, 2);

            if (abs($closingNet) < 0.005) {
                continue;
            }

            $debit = $closingNet > 0 ? $closingNet : 0.0;
            $credit = $closingNet < 0 ? abs($closingNet) : 0.0;

            $totalDebit += $debit;
            $totalCredit += $credit;

            $rows[] = [
                'sno'          => $sno++,
                'account_id'   => $acc->id,
                'account_name' => $acc->title,
                'debit'        => round($debit, 2),
                'credit'       => round($credit, 2),
            ];
        }

        $totalDebit = round($totalDebit, 2);
        $totalCredit = round($totalCredit, 2);
        $difference = round($totalDebit - $totalCredit, 2);

        // Party Sub-ledger & "Both" Party Reconciliation as of toDateOnly
        $custBalances = $postedJournalQuery()
            ->where('je.party_type', \App\Models\Customer::class)
            ->whereDate('je.entry_date', '<=', $toDateOnly)
            ->groupBy('je.party_id')
            ->selectRaw('je.party_id, COALESCE(SUM(je.debit) - SUM(je.credit), 0) as balance')
            ->pluck('balance', 'party_id');

        $vendBalances = $postedJournalQuery()
            ->where('je.party_type', \App\Models\Vendor::class)
            ->where('je.account_id', $apId)
            ->whereDate('je.entry_date', '<=', $toDateOnly)
            ->groupBy('je.party_id')
            ->selectRaw('je.party_id, COALESCE(SUM(je.credit) - SUM(je.debit), 0) as balance')
            ->pluck('balance', 'party_id');

        $allCustomers = DB::table('customers')->select('id', 'customer_name', 'party_type', 'linked_vendor_id', 'opening_balance')->get();
        $allVendors = DB::table('vendors')->select('id', 'name', 'party_type', 'linked_customer_id', 'opening_balance')->get();
        $vendorsById = $allVendors->keyBy('id');
        $revVendByCust = [];
        foreach ($allVendors as $v) {
            if (!empty($v->linked_customer_id)) {
                $revVendByCust[(int) $v->linked_customer_id] = $v;
            }
        }

        $grossReceivables = 0.0;
        $grossPayables = 0.0;
        $netReceivables = 0.0;
        $netPayables = 0.0;
        $bothParties = [];
        $handledVendorIds = [];

        foreach ($allCustomers as $c) {
            $cBal = (float) ($custBalances[$c->id] ?? 0);
            $grossReceivables += $cBal;

            $lv = null;
            if (!empty($c->linked_vendor_id) && isset($vendorsById[$c->linked_vendor_id])) {
                $lv = $vendorsById[$c->linked_vendor_id];
            } elseif (isset($revVendByCust[(int) $c->id])) {
                $lv = $revVendByCust[(int) $c->id];
            }

            if ($lv) {
                $handledVendorIds[(int) $lv->id] = true;
                $vBal = (float) ($vendBalances[$lv->id] ?? 0);
                $grossPayables += $vBal;
                $net = $cBal - $vBal;
                if ($net > 0.005) {
                    $netReceivables += $net;
                } elseif ($net < -0.005) {
                    $netPayables += abs($net);
                }

                $bothParties[] = [
                    'code' => sprintf('C%04d / V%04d', $c->id, $lv->id),
                    'name' => $c->customer_name,
                    'customer_balance' => round($cBal, 2),
                    'vendor_balance' => round($vBal, 2),
                    'net_balance' => round(abs($net), 2),
                    'net_side' => abs($net) < 0.005 ? 'Settled' : ($net > 0 ? 'Receivable (Dr)' : 'Payable (Cr)'),
                    'ledger_url' => route('report.customer.ledger', ['customer_id' => $c->id]),
                ];
            } else {
                if ($cBal > 0.005) {
                    $netReceivables += $cBal;
                } elseif ($cBal < -0.005) {
                    $netPayables += abs($cBal);
                }
            }
        }

        foreach ($allVendors as $v) {
            if (isset($handledVendorIds[(int) $v->id])) {
                continue;
            }
            $vBal = (float) ($vendBalances[$v->id] ?? 0);
            $grossPayables += $vBal;
            if ($vBal > 0.005) {
                $netPayables += $vBal;
            } elseif ($vBal < -0.005) {
                $netReceivables += abs($vBal);
            }
        }

        $glArNet = (float) ($postedJeNetByAccount[$arId] ?? 0);
        $glApNet = -(float) ($postedJeNetByAccount[$apId] ?? 0);

        $unpostedCustomerObs = [];
        foreach ($allCustomers as $c) {
            if (abs((float) ($c->opening_balance ?? 0)) > 0.005) {
                $hasJe = DB::table('journal_entries')
                    ->where('party_type', \App\Models\Customer::class)
                    ->where('party_id', $c->id)
                    ->where('description', 'LIKE', 'Opening Balance%')
                    ->exists();
                if (!$hasJe) {
                    $unpostedCustomerObs[] = $c->customer_name . ' (' . number_format((float) $c->opening_balance, 2) . ')';
                }
            }
        }
        $unpostedVendorObs = [];
        foreach ($allVendors as $v) {
            if (abs((float) ($v->opening_balance ?? 0)) > 0.005) {
                $hasJe = DB::table('journal_entries')
                    ->where('party_type', \App\Models\Vendor::class)
                    ->where('party_id', $v->id)
                    ->where('description', 'LIKE', 'Opening Balance%')
                    ->exists();
                if (!$hasJe) {
                    $unpostedVendorObs[] = $v->name . ' (' . number_format((float) $v->opening_balance, 2) . ')';
                }
            }
        }

        return [
            'from_date'    => $fromDateOnly,
            'to_date'      => $toDateOnly,
            'rows'         => $rows,
            'total_debit'  => $totalDebit,
            'total_credit' => $totalCredit,
            'difference'   => $difference,
            'is_balanced'  => abs($difference) < 0.01,
            'party_reconciliation' => [
                'posted_je_debit' => round($postedJeTotalDr, 2),
                'posted_je_credit' => round($postedJeTotalCr, 2),
                'posted_je_diff' => round($postedJeTotalDr - $postedJeTotalCr, 2),
                'unbalanced_account_opening_sum' => round($sumAccountOpeningSigned, 2),
                'account_opening_details' => $accountOpeningDetails,
                'gl_ar_net' => round($glArNet, 2),
                'subledger_ar_gross' => round($grossReceivables, 2),
                'ar_variance' => round($glArNet - $grossReceivables, 2),
                'gl_ap_net' => round($glApNet, 2),
                'subledger_ap_gross' => round($grossPayables, 2),
                'ap_variance' => round($glApNet - $grossPayables, 2),
                'net_receivables_bs' => round($netReceivables, 2),
                'net_payables_bs' => round($netPayables, 2),
                'both_parties' => $bothParties,
                'unposted_customer_obs' => $unpostedCustomerObs,
                'unposted_vendor_obs' => $unpostedVendorObs,
            ],
        ];
    }

    private function postedJournalEntriesQuery()
    {
        return DB::table('journal_entries as je')
            ->leftJoin('voucher_masters as vm', function ($join) {
                $join->on('vm.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', \App\Models\VoucherMaster::class);
            })
            ->leftJoin('sales as s', function ($join) {
                $join->on('s.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', \App\Models\Sale::class);
            })
            ->leftJoin('purchases as p', function ($join) {
                $join->on('p.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', \App\Models\Purchase::class);
            })
            ->where(function ($q) {
                $q->where('je.source_type', '!=', \App\Models\VoucherMaster::class)
                  ->orWhereNull('je.source_type')
                  ->orWhere('vm.status', '=', \App\Models\VoucherMaster::STATUS_POSTED);
            })
            ->where(function ($q) {
                $q->where('je.source_type', '!=', \App\Models\Sale::class)
                  ->orWhereNull('je.source_type')
                  ->orWhere(function ($sq) {
                      $sq->whereNotNull('s.id')
                         ->whereNotIn('s.sale_status', ['draft', 'cancelled', 'quotation']);
                  });
            })
            ->where(function ($q) {
                $q->where('je.source_type', '!=', \App\Models\Purchase::class)
                  ->orWhereNull('je.source_type')
                  ->orWhere(function ($pq) {
                      $pq->whereNotNull('p.id')
                         ->whereNull('p.deleted_at');
                  });
            });
    }

    public function fetch_balance_sheet(Request $request)
    {
        $date = $request->date ?: date('Y-m-d');
        $dateOnly = substr($date, 0, 10);

        $balanceService = app(\App\Services\BalanceService::class);

        // Pre-aggregate posted journal entries up to selected date per account
        $postedSums = $this->postedJournalEntriesQuery()
            ->whereDate('je.entry_date', '<=', $dateOnly)
            ->groupBy('je.account_id')
            ->select(
                'je.account_id',
                DB::raw('COALESCE(SUM(je.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(je.credit), 0) as total_credit')
            )
            ->get()
            ->keyBy('account_id');

        // 1. Current Assets: Cash & Bank / Liquid Accounts & Fixed Assets
        // Strictly exclude Expense, Revenue, Equity/Capital/Investment, Liabilities, and System Control accounts.
        $assetAccounts = DB::table('accounts')
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id')
            ->where('accounts.status', 1)
            ->whereNotIn('accounts.account_code', ['AP', 'AR', 'PURCHASE', 'SALES', 'CAP-0001', 'DISC_REC', 'FREIGHT'])
            ->whereNotIn('accounts.title', ['Accounts Receivable', 'Accounts Payable', 'Sales Revenue', 'Purchase Expense', "Owner's Capital", 'Purchase Discount Received', 'Freight In Expense'])
            ->where(function ($q) {
                $q->whereNull('accounts.type')
                  ->orWhere('accounts.type', '!=', 'Credit');
            })
            ->where(function ($q) {
                $q->whereNull('accounts.account_code')
                  ->orWhere(function ($sub) {
                      $sub->whereRaw("LOWER(accounts.account_code) NOT LIKE 'exp%'")
                          ->whereRaw("LOWER(accounts.account_code) NOT LIKE '%cap%'")
                          ->whereRaw("LOWER(accounts.account_code) NOT LIKE 'rev%'")
                          ->whereRaw("LOWER(accounts.account_code) NOT LIKE 'inc%'")
                          ->whereRaw("LOWER(accounts.account_code) NOT LIKE '%disc%'")
                          ->whereRaw("LOWER(accounts.account_code) NOT LIKE 'freight%'");
                  });
            })
            ->where(function ($q) {
                $q->whereNull('account_heads.name')
                  ->orWhere(function ($sub) {
                      $sub->whereRaw("LOWER(account_heads.name) NOT LIKE '%expense%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%revenue%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%income%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%capital%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%equity%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%liability%'")
                          ->whereRaw("LOWER(account_heads.name) NOT LIKE '%payable%'");
                  });
            })
            ->where(function ($q) {
                $q->whereNull('account_heads.type')
                  ->orWhereNotIn('account_heads.type', ['Expense', 'Revenue', 'Income', 'Equity', 'Capital', 'Liability']);
            })
            ->where(function ($q) {
                $q->whereRaw("LOWER(accounts.title) NOT LIKE '%expense%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%capital%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%owner%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%invest%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%revenue%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%payable%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%discount%'")
                  ->whereRaw("LOWER(accounts.title) NOT LIKE '%freight%'");
            })
            ->select('accounts.*', 'account_heads.name as head_name', 'account_heads.type as head_type')
            ->orderBy('accounts.id', 'asc')
            ->get();

        $cashAccounts = [];
        $totalCashBank = 0;
        $fixedAssetAccounts = [];
        $fixedAssetsTotal = 0;

        foreach ($assetAccounts as $acc) {
            $jeRow = $postedSums->get($acc->id);
            $jeDr = $jeRow ? (float) $jeRow->total_debit : 0.0;
            $jeCr = $jeRow ? (float) $jeRow->total_credit : 0.0;
            $computed_balance = (float) ($acc->opening_balance ?? 0) + ($jeDr - $jeCr);

            $accountRow = [
                'id'           => $acc->id,
                'name'         => $acc->title,
                'code'         => $acc->account_code ?? '',
                'balance'      => round($computed_balance, 2),
                'ledger_url'   => route('accounts.ledger', ['id' => $acc->id]),
            ];

            $headNameLower = strtolower(trim($acc->head_name ?? ''));
            $headTypeLower = strtolower(trim($acc->head_type ?? ''));
            $isFixedAsset = (
                in_array($headNameLower, ['assets', 'asset', 'fixed assets', 'fixed asset', 'property, plant & equipment', 'property & equipment', 'ppe'])
                || $headTypeLower === 'fixed asset'
                || (
                    (str_contains($headNameLower, 'fixed') || str_contains($headNameLower, 'property') || str_contains($headNameLower, 'equipment') || str_contains($headNameLower, 'machinery') || str_contains($headNameLower, 'furniture') || str_contains($headNameLower, 'vehicle') || str_contains($headNameLower, 'building') || str_contains($headNameLower, 'land'))
                    && !str_contains($headNameLower, 'current')
                    && !str_contains($headNameLower, 'cash')
                    && !str_contains($headNameLower, 'bank')
                    && !str_contains($headNameLower, 'cheque')
                )
            );

            if ($isFixedAsset) {
                $fixedAssetAccounts[] = $accountRow;
                $fixedAssetsTotal += $computed_balance;
            } else {
                $cashAccounts[] = $accountRow;
                $totalCashBank += $computed_balance;
            }
        }

        // Fetch all customers & vendors to calculate net receivables & payables
        // For linked parties (Customer linked to Vendor / Both), we net-off:
        // Net Payable (>0) goes to Liabilities, Net Receivable (>0) goes to Assets.
        $custQuery = DB::table('customers');
        if ($request->province && $request->province !== 'all') $custQuery->where('province', $request->province);
        if ($request->city && $request->city !== 'all') $custQuery->where('city', $request->city);
        if ($request->area && $request->area !== 'all') $custQuery->where('area', $request->area);
        $customers = $custQuery->get();

        $vendQuery = DB::table('vendors');
        if ($request->province && $request->province !== 'all') $vendQuery->where('province', $request->province);
        if ($request->city && $request->city !== 'all') $vendQuery->where('city', $request->city);
        if ($request->area && $request->area !== 'all') $vendQuery->where('area', $request->area);
        $vendors = $vendQuery->get();

        // Track linked processed vendor IDs so they are not double-counted
        $processedLinkedVendorIds = [];
        $totalReceivables = 0;
        $totalPayables = 0;

        foreach ($customers as $c) {
            $custBal = (float) $balanceService->getCustomerBalanceAsOfDate($c->id, $dateOnly);

            // Check if this customer is linked to a vendor (Party Type = Both)
            $linkedVendorId = $c->linked_vendor_id;
            if (!$linkedVendorId) {
                // Also check reverse link from vendors table
                $revVend = $vendors->firstWhere('linked_customer_id', $c->id)
                    ?: \App\Models\Vendor::where('linked_customer_id', $c->id)->first();
                if ($revVend) {
                    $linkedVendorId = $revVend->id;
                }
            }

            if ($linkedVendorId) {
                $processedLinkedVendorIds[] = (int) $linkedVendorId;
                $vendBal = (float) $balanceService->getVendorBalanceAsOfDate($linkedVendorId, $dateOnly);

                // Net balance: (Receivable - Payable)
                // If Net > 0 => We still have net receivable from this party (goes to Assets)
                // If Net < 0 => We owe them net payable (goes to Liabilities)
                $net = $custBal - $vendBal;
                if ($net > 0.005) {
                    $totalReceivables += $net;
                } elseif ($net < -0.005) {
                    $totalPayables += abs($net);
                }
            } else {
                // Standalone customer: positive => AR Asset, negative (advance/overpayment) => Liability
                if ($custBal > 0.005) {
                    $totalReceivables += $custBal;
                } elseif ($custBal < -0.005) {
                    $totalPayables += abs($custBal);
                }
            }
        }

        // Now process remaining standalone vendors (not linked to any customer)
        foreach ($vendors as $v) {
            if (in_array((int) $v->id, $processedLinkedVendorIds, true)) {
                continue;
            }
            $vendBal = (float) $balanceService->getVendorBalanceAsOfDate($v->id, $dateOnly);
            // Standalone vendor: positive => AP Liability, negative (advance to vendor) => Asset
            if ($vendBal > 0.005) {
                $totalPayables += $vendBal;
            } elseif ($vendBal < -0.005) {
                $totalReceivables += abs($vendBal);
            }
        }

        // Sales Officer Commission Payable (Excluded from Current Liabilities as requested)
        $totalSalesOfficerCommissionPayable = 0;

        // Other Liability accounts from Chart of Accounts (excluding AP control account already in $totalPayables)
        $otherLiabilityAccounts = DB::table('accounts')
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id')
            ->where('accounts.status', 1)
            ->where(function ($q) {
                $q->whereNull('accounts.account_code')
                  ->orWhere('accounts.account_code', '!=', 'AP');
            })
            ->where('accounts.title', '!=', 'Accounts Payable')
            ->where(function ($q) {
                $q->whereIn('account_heads.type', ['Liability'])
                  ->orWhereRaw("LOWER(account_heads.name) LIKE '%liability%'")
                  ->orWhereRaw("LOWER(account_heads.name) LIKE '%payable%'")
                  ->orWhereRaw("LOWER(accounts.title) LIKE '%payable%'");
            })
            ->select('accounts.*')
            ->get();

        $otherLiabilitiesTotal = 0.0;
        foreach ($otherLiabilityAccounts as $liabAcc) {
            $jeRow = $postedSums->get($liabAcc->id);
            $jeDr = $jeRow ? (float) $jeRow->total_debit : 0.0;
            $jeCr = $jeRow ? (float) $jeRow->total_credit : 0.0;
            $otherLiabilitiesTotal += (float) ($liabAcc->opening_balance ?? 0) + ($jeCr - $jeDr);
        }

        $currentLiabilitiesTotal = round($totalPayables + $otherLiabilitiesTotal, 2);

        // Stock in Trade / Inventory on Hand (Exact valuation synchronized with Item Stock Report)
        $stockReq = new Request([
            'product_id'   => 'all',
            'category_id'  => 'all',
            'warehouse_id' => 'all',
            'unit_type'    => 'all',
            'report_mode'  => 'summary',
            'date_to'      => $dateOnly,
        ]);
        $stockRes = $this->fetchItemStock($stockReq);
        $stockData = $stockRes->getData(true);
        $totalInventory = (float) ($stockData['grand_total'] ?? 0);

        // Scheme Discount Receivable (Claims from vendor for scheme discount not yet collected/adjusted)
        $schemeDiscountReceivable = (float) DB::table('vendor_incentive_ledgers')
            ->whereNull('deleted_at')
            ->where('type', 'scheme')
            ->whereDate('date', '<=', $dateOnly)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;
        $schemeDiscountReceivable = round(max(0, $schemeDiscountReceivable), 2);

        $currentAssetsTotal = round($totalCashBank + $totalReceivables + $schemeDiscountReceivable + $totalInventory, 2);
        $fixedAssetsTotal = round($fixedAssetsTotal, 2);
        $totalAssets = round($currentAssetsTotal + $fixedAssetsTotal, 2);

        // 3. Owner's Equity — General Ledger accurate:
        //    Capital = Credit-normal Capital / Equity / Investment accounts
        //    Retained Earnings = GL Net Profit (Revenue - Expenses/Purchases + Closing Inventory)

        // Capital / Equity / Investment Account balance (Credit-normal: opening + credits - debits)
        $capitalAccountBalance = 0.0;
        $capitalAccounts = DB::table('accounts')
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id')
            ->where('accounts.status', 1)
            ->where(function ($q) {
                $q->whereIn('account_heads.type', ['Equity', 'Capital'])
                  ->orWhereRaw("LOWER(account_heads.name) LIKE '%capital%'")
                  ->orWhereRaw("LOWER(account_heads.name) LIKE '%equity%'")
                  ->orWhereRaw("LOWER(accounts.title) LIKE '%capital%'")
                  ->orWhereRaw("LOWER(accounts.title) LIKE '%owner%'")
                  ->orWhereRaw("LOWER(accounts.title) LIKE '%invest%'")
                  ->orWhereRaw("LOWER(accounts.account_code) LIKE '%cap%'");
            })
            ->select('accounts.*')
            ->orderBy('accounts.id', 'asc')
            ->get();

        $capitalBreakdown = [];
        foreach ($capitalAccounts as $capAcc) {
            $jeRow = $postedSums->get($capAcc->id);
            $jeDr = $jeRow ? (float) $jeRow->total_debit : 0.0;
            $jeCr = $jeRow ? (float) $jeRow->total_credit : 0.0;
            $capComputed = (float) ($capAcc->opening_balance ?? 0) + ($jeCr - $jeDr);
            $capitalAccountBalance += $capComputed;
            $capitalBreakdown[] = [
                'name'    => $capAcc->title,
                'balance' => round($capComputed, 2),
            ];
        }
        $capitalAccountBalance = round($capitalAccountBalance, 2);

        // Retained Earnings from General Ledger (Revenue/Income - Expense/Purchase + Closing Inventory)
        $allGlAccounts = \App\Models\Account::with('head')->get();
        $totalGlRevenue = 0.0;
        $totalGlExpense = 0.0;

        foreach ($allGlAccounts as $glAcc) {
            $headName = strtolower(trim((string) ($glAcc->head->name ?? '')));
            $headType = strtolower(trim((string) ($glAcc->head->type ?? '')));
            $accCode  = strtoupper((string) ($glAcc->account_code ?? ''));
            $accTitle = strtolower(trim((string) ($glAcc->title ?? '')));

            $isRevenue = (
                in_array($accCode, ['SALES', 'DISC_REC'])
                || str_starts_with(strtolower($accCode), 'rev')
                || str_starts_with(strtolower($accCode), 'inc')
                || in_array($headType, ['revenue', 'income'])
                || str_contains($headName, 'revenue')
                || str_contains($headName, 'income')
                || str_contains($accTitle, 'revenue')
                || str_contains($accTitle, 'discount received')
            );

            $isExpense = (
                in_array($accCode, ['PURCHASE', 'FREIGHT'])
                || str_starts_with(strtolower($accCode), 'exp')
                || str_starts_with(strtolower($accCode), 'freight')
                || $headType === 'expense'
                || str_contains($headName, 'expense')
                || str_contains($accTitle, 'expense')
                || str_contains($accTitle, 'freight')
            );

            if (!$isRevenue && !$isExpense) {
                continue;
            }

            $jeRow = $postedSums->get($glAcc->id);
            $jeDr = $jeRow ? (float) $jeRow->total_debit : 0.0;
            $jeCr = $jeRow ? (float) $jeRow->total_credit : 0.0;
            $ob = (float) ($glAcc->opening_balance ?? 0);

            if ($isRevenue) {
                $totalGlRevenue += $ob + ($jeCr - $jeDr);
            } else {
                $totalGlExpense += $ob + ($jeDr - $jeCr);
            }
        }

        $retainedEarnings = round($totalGlRevenue - $totalGlExpense + $totalInventory + $schemeDiscountReceivable, 2);

        $equityTotal         = round($capitalAccountBalance + $retainedEarnings, 2);
        $totalLiabilitiesAndEquity = round($currentLiabilitiesTotal + $equityTotal, 2);

        // Pending uncollected vendor claims (Backup, Annual, Scheme) as of date
        $pendingVendorClaims = (float) DB::table('vendor_incentive_ledgers')
            ->whereNull('deleted_at')
            ->whereDate('date', '<=', $dateOnly)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        // Balance Check: Assets should = Liabilities + Equity
        $balanceDifference = round($totalAssets - $totalLiabilitiesAndEquity, 2);

        return response()->json([
            'date'     => date('d-M-Y', strtotime($dateOnly)),
            'raw_date' => $dateOnly,
            'pending_vendor_claims' => round($pendingVendorClaims, 2),
            'assets'   => [
                'cash_bank'                  => $cashAccounts,
                'total_cash_bank'            => $totalCashBank,
                'receivables'                => $totalReceivables,
                'scheme_discount_receivable' => $schemeDiscountReceivable,
                'inventory'                  => $totalInventory,
                'current_total'              => $currentAssetsTotal,
                'fixed_assets'               => $fixedAssetAccounts,
                'fixed_total'                => $fixedAssetsTotal,
                'total'                      => $totalAssets,
            ],
            'liabilities' => [
                'payables'                          => $totalPayables,
                'sales_officer_commission_payable'  => $totalSalesOfficerCommissionPayable,
                'current_total'                     => $currentLiabilitiesTotal,
                'total'                             => $currentLiabilitiesTotal,
            ],
            'equity' => [
                'capital'            => $capitalAccountBalance,
                'capital_breakdown'  => $capitalBreakdown,
                'retained_earnings'  => $retainedEarnings,
                'total'              => $equityTotal,
            ],
            'totals' => [
                'liabilities_and_equity' => $totalLiabilitiesAndEquity,
                'balance_difference'     => $balanceDifference,
                'is_balanced'            => $balanceDifference == 0,
            ],
            'urls' => [
                'receivables'       => route('report.parties_balance') . '?report_type=RECEIVABLE',
                'customer_ledger'   => route('report.customer.ledger'),
                'inventory'         => route('report.item_stock') . '?date_to=' . $dateOnly,
                'scheme_discount'   => route('report.vendor.ledger') . '?ledger_type=scheme',
                'payables'                 => route('report.parties_balance') . '?report_type=PAYABLE',
                'sales_officer_commission' => route('report.sales_officer_sale'),
                'vendor_ledger'            => route('report.vendor.ledger'),
                'retained_earnings' => route('report.profit_loss') . '?start_date=2000-01-01T00:00&end_date=' . $dateOnly . 'T23:59',
                'chart_of_accounts' => route('view_all'),
            ],
        ]);
    }

    public function recovery_report()
    {
        return view('admin_panel.reporting.recovery_report');
    }

    public function fetch_recovery(Request $request)
    {
        $startDate = $request->start_date ?: '2000-01-01';
        $endDate = $request->end_date ?: date('Y-m-d');
        $dateEndParams = $endDate . ' 23:59:59';
        
        $balanceService = app(\App\Services\BalanceService::class);
        $custQuery = DB::table('customers')->orderBy('customer_name');
        if ($request->province && $request->province !== 'all') {
            $custQuery->where('province', $request->province);
        }
        if ($request->city && $request->city !== 'all') {
            $custQuery->where('city', $request->city);
        }
        if ($request->area && $request->area !== 'all') {
            $custQuery->where('area', $request->area);
        }
        $customers = $custQuery->get();
        
        $rows = [];
        $totalOpening = 0;
        $totalSales = 0;
        $totalReceived = 0;
        $totalFinal = 0;

        foreach ($customers as $index => $c) {
            $initialOpening = (float) ($c->opening_balance ?? 0);

            $priorStats = DB::table('journal_entries')
                ->where('party_type', \App\Models\Customer::class)
                ->where('party_id', $c->id)
                ->where('entry_date', '<', $startDate)
                ->where('description', 'NOT LIKE', 'Opening Balance%')
                ->selectRaw('COALESCE(SUM(debit), 0) as debits, COALESCE(SUM(credit), 0) as credits')
                ->first();

            $priorDebits = (float) ($priorStats->debits ?? 0);
            $priorCredits = (float) ($priorStats->credits ?? 0);

            $opening = $initialOpening + $priorDebits - $priorCredits;

            $periodStats = DB::table('journal_entries')
                ->where('party_type', \App\Models\Customer::class)
                ->where('party_id', $c->id)
                ->whereBetween('entry_date', [$startDate, $dateEndParams])
                ->where('description', 'NOT LIKE', 'Opening Balance%')
                ->selectRaw('COALESCE(SUM(debit), 0) as debits, COALESCE(SUM(credit), 0) as credits')
                ->first();

            $sales = (float) ($periodStats->debits ?? 0);
            $received = (float) ($periodStats->credits ?? 0);

            $final = $opening + $sales - $received;

            if (abs($opening) > 0 || abs($sales) > 0 || abs($received) > 0 || abs($final) > 0) {
                $rows[] = [
                    'sr' => count($rows) + 1,
                    'party' => $c->customer_name,
                    'city' => $c->city ?? '',
                    'area' => $c->area ?? '',
                    'opening' => $opening,
                    'sales' => $sales,
                    'received' => $received,
                    'final' => $final
                ];

                $totalOpening += $opening;
                $totalSales += $sales;
                $totalReceived += $received;
                $totalFinal += $final;
            }
        }

        return response()->json([
            'date_range' => date('d-m-Y', strtotime($startDate)) . ' to ' . date('d-m-Y', strtotime($endDate)),
            'rows' => $rows,
            'totals' => [
                'opening' => $totalOpening,
                'sales' => $totalSales,
                'received' => $totalReceived,
                'final' => $totalFinal
            ]
        ]);
    }

    public function payable_report()
    {
        return view('admin_panel.reporting.payable_report');
    }

    public function fetch_payable(Request $request)
    {
        $startDate = $request->start_date ?: '2000-01-01';
        $endDate = $request->end_date ?: date('Y-m-d');
        $dateEndParams = $endDate . ' 23:59:59';
        
        $balanceService = app(\App\Services\BalanceService::class);
        $vendors = DB::table('vendors')->orderBy('name')->get();
        $apId = $balanceService->getAccountsPayableId();
        
        $rows = [];
        $totalOpening = 0;
        $totalPurchases = 0;
        $totalPaid = 0;
        $totalFinal = 0;

        foreach ($vendors as $v) {
            $initialOpening = (float) ($v->opening_balance ?? 0);

            $priorStats = DB::table('journal_entries')
                ->where('party_type', \App\Models\Vendor::class)
                ->where('party_id', $v->id)
                ->where('account_id', $apId)
                ->where('entry_date', '<', $startDate)
                ->where('description', 'NOT LIKE', 'Opening Balance%')
                ->selectRaw('COALESCE(SUM(credit), 0) as credits, COALESCE(SUM(debit), 0) as debits')
                ->first();

            $priorCredits = (float) ($priorStats->credits ?? 0);
            $priorDebits = (float) ($priorStats->debits ?? 0);

            $opening = $initialOpening + $priorCredits - $priorDebits;

            $purchasesRaw = DB::table('purchases')
                ->where('vendor_id', $v->id)
                ->whereNull('deleted_at')
                ->where('status_purchase', 'approved')
                ->whereBetween('purchase_date', [$startDate, $endDate])
                ->selectRaw('COALESCE(SUM(net_amount), 0) + COALESCE(SUM(total_scheme_amount), 0) as total')
                ->value('total');

            $returnsRaw = DB::table('purchase_returns')
                ->where('vendor_id', $v->id)
                ->whereBetween('return_date', [$startDate, $endDate])
                ->sum('net_amount');

            $purchases = (float) $purchasesRaw - (float) $returnsRaw;

            $paid = (float) \App\Models\JournalEntry::where('party_type', \App\Models\Vendor::class)
                ->where('party_id', $v->id)
                ->where('account_id', $apId)
                ->whereBetween('entry_date', [$startDate, $dateEndParams])
                ->where('description', 'NOT LIKE', 'Opening Balance%')
                ->where('description', 'NOT LIKE', 'Debit Note for Return%')
                ->where('description', 'NOT LIKE', 'Purchase Return%')
                ->sum('debit');

            $final = $opening + $purchases - $paid;

            if (abs($opening) > 0.01 || abs($purchases) > 0.01 || abs($paid) > 0.01 || abs($final) > 0.01) {
                $isBothVendor = ($v->party_type ?? '') === 'both'
                    || !empty($v->linked_customer_id)
                    || \App\Models\Customer::where('linked_vendor_id', $v->id)->exists();
                $rows[] = [
                    'sr' => count($rows) + 1,
                    'party' => $v->name,
                    'is_both' => $isBothVendor,
                    'opening' => $opening,
                    'purchases' => $purchases,
                    'paid' => $paid,
                    'final' => $final
                ];

                $totalOpening += $opening;
                $totalPurchases += $purchases;
                $totalPaid += $paid;
                $totalFinal += $final;
            }
        }

        return response()->json([
            'date_range' => date('d-m-Y', strtotime($startDate)) . ' to ' . date('d-m-Y', strtotime($endDate)),
            'rows' => $rows,
            'totals' => [
                'opening' => $totalOpening,
                'purchases' => $totalPurchases,
                'paid' => $totalPaid,
                'final' => $totalFinal
            ]
        ]);
    }

    public function parties_balance_report()
    {
        $zones = \App\Models\Zone::orderBy('zone', 'asc')->get();
        return view('admin_panel.reporting.parties_balance_report', compact('zones'));
    }

    public function fetch_parties_balance(Request $request)
    {
        $reportType = $request->report_type ?: 'BOTH'; // RECEIVABLE, PAYABLE, BOTH
        $showZero = $request->show_zero == 'true';
        $searchParty = $request->party_name;
        $searchMobile = $request->mobile;
        $searchZone = $request->zone;
        $searchAddress = $request->address;
        
        $balanceService = app(\App\Services\BalanceService::class);
        $apId = $balanceService->getAccountsPayableId();
        
        $parties = [];
        $custBalances = DB::table('journal_entries')
            ->where('party_type', \App\Models\Customer::class)
            ->selectRaw('party_id, COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $vendorBalances = DB::table('journal_entries')
            ->where('party_type', \App\Models\Vendor::class)
            ->where('account_id', $apId)
            ->selectRaw('party_id, COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $customers = DB::table('customers')
            ->leftJoin('zones', 'customers.zone', '=', 'zones.id')
            ->select('customers.*', 'zones.zone as zone_name')
            ->get();

        $vendors = DB::table('vendors')->get();
        $vendorsById = $vendors->keyBy('id');
        $revVendorByCustId = [];
        foreach ($vendors as $v) {
            if (!empty($v->linked_customer_id)) {
                $revVendorByCustId[(int) $v->linked_customer_id] = $v;
            }
        }

        $handledVendorIds = [];

        foreach ($customers as $c) {
            $linkedVendor = null;
            if (!empty($c->linked_vendor_id) && isset($vendorsById[$c->linked_vendor_id])) {
                $linkedVendor = $vendorsById[$c->linked_vendor_id];
            } elseif (isset($revVendorByCustId[(int) $c->id])) {
                $linkedVendor = $revVendorByCustId[(int) $c->id];
            }

            if ($linkedVendor) {
                $handledVendorIds[(int) $linkedVendor->id] = true;
            }

            $custBal = (float) ($custBalances[$c->id] ?? 0);

            if ($linkedVendor) {
                // Match party search across either side of the linked account
                if ($searchParty && stripos($c->customer_name, $searchParty) === false && stripos($linkedVendor->name, $searchParty) === false) continue;
                if ($searchMobile && stripos((string) $c->mobile, $searchMobile) === false && stripos((string) $linkedVendor->phone, $searchMobile) === false) continue;
                if ($searchZone && (string) $c->zone !== (string) $searchZone) continue;
                if ($searchAddress && stripos((string) $c->address, $searchAddress) === false && stripos((string) $linkedVendor->address, $searchAddress) === false) continue;
                if ($request->province && $request->province !== 'all' && (string) $c->province !== (string) $request->province && (string) ($linkedVendor->province ?? '') !== (string) $request->province) continue;
                if ($request->city && $request->city !== 'all' && (string) $c->city !== (string) $request->city && (string) ($linkedVendor->city ?? '') !== (string) $request->city) continue;
                if ($request->area && $request->area !== 'all' && (string) $c->area !== (string) $request->area && (string) ($linkedVendor->area ?? '') !== (string) $request->area) continue;

                $vendBal = (float) ($vendorBalances[$linkedVendor->id] ?? 0);
                $netBal = $custBal - $vendBal; // > 0 Receivable, < 0 Payable

                $parties[] = [
                    'code' => sprintf("C%04d / V%04d", $c->id, $linkedVendor->id),
                    'title' => $c->customer_name,
                    'mobile' => $c->mobile ?: $linkedVendor->phone,
                    'zone' => $c->zone_name ?: '-',
                    'address' => $c->address ?: $linkedVendor->address,
                    'city' => $c->city ?? ($linkedVendor->city ?? ''),
                    'area' => $c->area ?? ($linkedVendor->area ?? ''),
                    'balance' => $netBal,
                    'type' => 'both',
                ];
                continue;
            }

            // Standalone Customer (show in PAYABLE only if negative credit balance exists)
            if ($reportType === 'PAYABLE' && $custBal >= -0.005) {
                continue;
            }
            if ($searchParty && stripos($c->customer_name, $searchParty) === false) continue;
            if ($searchMobile && stripos((string) $c->mobile, $searchMobile) === false) continue;
            if ($searchZone && (string) $c->zone !== (string) $searchZone) continue;
            if ($searchAddress && stripos((string) $c->address, $searchAddress) === false) continue;
            if ($request->province && $request->province !== 'all' && (string) $c->province !== (string) $request->province) continue;
            if ($request->city && $request->city !== 'all' && (string) $c->city !== (string) $request->city) continue;
            if ($request->area && $request->area !== 'all' && (string) $c->area !== (string) $request->area) continue;

            $parties[] = [
                'code' => sprintf("C%04d", $c->id),
                'title' => $c->customer_name,
                'mobile' => $c->mobile,
                'zone' => $c->zone_name,
                'address' => $c->address,
                'city' => $c->city ?? '',
                'area' => $c->area ?? '',
                'balance' => $custBal,
                'type' => 'customer',
            ];
        }

        // Remaining Standalone Vendors (not linked to any customer)
        if (empty($searchZone)) {
            foreach ($vendors as $v) {
                if (isset($handledVendorIds[(int) $v->id])) {
                    continue;
                }
                $vendBal = (float) ($vendorBalances[$v->id] ?? 0);

                // Show in RECEIVABLE only if vendor has a negative balance (advance paid to vendor)
                if ($reportType === 'RECEIVABLE' && $vendBal >= -0.005) {
                    continue;
                }
                if ($searchParty && stripos($v->name, $searchParty) === false) continue;
                if ($searchMobile && stripos((string) $v->phone, $searchMobile) === false) continue;
                if ($searchAddress && stripos((string) $v->address, $searchAddress) === false) continue;
                if ($request->province && $request->province !== 'all' && (string) $v->province !== (string) $request->province) continue;
                if ($request->city && $request->city !== 'all' && (string) $v->city !== (string) $request->city) continue;
                if ($request->area && $request->area !== 'all' && (string) $v->area !== (string) $request->area) continue;

                $parties[] = [
                    'code' => sprintf("V%04d", $v->id),
                    'title' => $v->name,
                    'mobile' => $v->phone,
                    'zone' => '-',
                    'address' => $v->address,
                    'city' => $v->city ?? '',
                    'area' => $v->area ?? '',
                    'balance' => -$vendBal,
                    'type' => 'vendor',
                ];
            }
        }

        $rows = [];
        $totalReceivable = 0;
        $totalPayable = 0;
        $sr = 1;

        foreach ($parties as $p) {
            $bal = $p['balance'];
            
            $receivable = 0;
            $payable = 0;

            if ($bal > 0) {
                $receivable = $bal;
            } elseif ($bal < 0) {
                $payable = abs($bal);
            }

            // Apply strict type filters if there's any overflow
            if ($reportType == 'RECEIVABLE' && $receivable == 0 && !$showZero) continue;
            if ($reportType == 'PAYABLE' && $payable == 0 && !$showZero) continue;
            
            if (!$showZero && $receivable == 0 && $payable == 0) continue;

            $rows[] = [
                'sr' => $sr++,
                'code' => $p['code'],
                'type' => $p['type'],
                'title' => $p['title'],
                'mobile' => $p['mobile'] ?? '-',
                'zone' => $p['zone'] ?? '-',
                'address' => $p['address'] ?? '-',
                'city' => $p['city'] ?? '',
                'area' => $p['area'] ?? '',
                'receivable' => $receivable,
                'payable' => $payable,
                'notes' => $p['type'] === 'both' ? 'Combined (Cust & Vend Net)' : ''
            ];

            $totalReceivable += $receivable;
            $totalPayable += $payable;
        }

        return response()->json([
            'rows' => $rows,
            'totals' => [
                'receivable' => $totalReceivable,
                'payable' => $totalPayable
            ]
        ]);
    }
    public function aging_report()
    {
        return view('admin_panel.reporting.aging_report');
    }

    public function fetch_aging(Request $request)
    {
        $type     = $request->type ?: 'receivable'; // receivable | payable
        $asOfDate = $request->as_of_date ?: date('Y-m-d');
        $today    = \Carbon\Carbon::parse($asOfDate);

        $balanceService = app(\App\Services\BalanceService::class);

        $rows = [];
        $grandTotal     = 0;
        $grandCurrent   = 0;
        $grand15        = 0;
        $grand30        = 0;
        $grand45        = 0;
        $grand60        = 0;
        $grand75        = 0;
        $grand90plus    = 0;

        if ($type === 'receivable') {
            // Customer Aging: Each Sale invoice outstanding
            $custQuery = DB::table('customers');
            if ($request->province && $request->province !== 'all') $custQuery->where('province', $request->province);
            if ($request->city && $request->city !== 'all') $custQuery->where('city', $request->city);
            if ($request->area && $request->area !== 'all') $custQuery->where('area', $request->area);
            $customers = $custQuery->get();

            foreach ($customers as $c) {
                $totalBalance = $balanceService->getCustomerBalance($c->id);
                if ($totalBalance <= 0) continue; // skip if no balance

                // Get all sale invoices for this customer
                $invoices = DB::table('sales')
                    ->where('customer_id', $c->id)
                    ->where('created_at', '<=', $asOfDate . ' 23:59:59')
                    ->select('id', 'invoice_no', 'total_net', 'created_at')
                    ->orderBy('created_at')
                    ->get();

                // Distribute total balance across invoices by age (FIFO)
                $remaining = $totalBalance;

                $bucket_current = 0;
                $bucket_15 = 0;
                $bucket_30 = 0;
                $bucket_45 = 0;
                $bucket_60 = 0;
                $bucket_75 = 0;
                $bucket_90plus = 0;

                foreach ($invoices as $inv) {
                    if ($remaining <= 0) break;
                    $invAmt  = min((float) $inv->total_net, $remaining);
                    $days    = (int) \Carbon\Carbon::parse($inv->created_at)->diffInDays($today);
                    $remaining -= $invAmt;

                    if ($days == 0)      $bucket_current += $invAmt;
                    elseif ($days <= 15) $bucket_15      += $invAmt;
                    elseif ($days <= 30) $bucket_30      += $invAmt;
                    elseif ($days <= 45) $bucket_45      += $invAmt;
                    elseif ($days <= 60) $bucket_60      += $invAmt;
                    elseif ($days <= 75) $bucket_75      += $invAmt;
                    else                 $bucket_90plus  += $invAmt;
                }

                // Any remaining (from opening balance) goes to 90+
                if ($remaining > 0) $bucket_90plus += $remaining;

                $rows[] = [
                    'name'      => $c->customer_name,
                    'mobile'    => $c->mobile ?? '',
                    'total'     => $totalBalance,
                    'current'   => $bucket_current,
                    '15d'       => $bucket_15,
                    '30d'       => $bucket_30,
                    '45d'       => $bucket_45,
                    '60d'       => $bucket_60,
                    '75d'       => $bucket_75,
                    '90plus'    => $bucket_90plus,
                ];

                $grandTotal   += $totalBalance;
                $grandCurrent += $bucket_current;
                $grand15      += $bucket_15;
                $grand30      += $bucket_30;
                $grand45      += $bucket_45;
                $grand60      += $bucket_60;
                $grand75      += $bucket_75;
                $grand90plus  += $bucket_90plus;
            }
        } else {
            // Vendor Aging (Payable)
            $vendQuery = DB::table('vendors');
            if ($request->province && $request->province !== 'all') $vendQuery->where('province', $request->province);
            if ($request->city && $request->city !== 'all') $vendQuery->where('city', $request->city);
            if ($request->area && $request->area !== 'all') $vendQuery->where('area', $request->area);
            $vendors = $vendQuery->get();

            foreach ($vendors as $v) {
                $totalBalance = $balanceService->getVendorBalance($v->id);
                if ($totalBalance <= 0) continue; // we owe them

                $invoices = DB::table('purchases')
                    ->where('vendor_id', $v->id)
                    ->where('purchase_date', '<=', $asOfDate)
                    ->where('status_purchase', 'approved')
                    ->select('id', 'invoice_no', 'net_amount', 'purchase_date')
                    ->orderBy('purchase_date')
                    ->get();

                $remaining = $totalBalance;

                $bucket_current = 0;
                $bucket_15 = 0;
                $bucket_30 = 0;
                $bucket_45 = 0;
                $bucket_60 = 0;
                $bucket_75 = 0;
                $bucket_90plus = 0;

                foreach ($invoices as $inv) {
                    if ($remaining <= 0) break;
                    $invAmt  = min((float) $inv->net_amount, $remaining);
                    $days    = (int) \Carbon\Carbon::parse($inv->purchase_date)->diffInDays($today);
                    $remaining -= $invAmt;

                    if ($days == 0)      $bucket_current += $invAmt;
                    elseif ($days <= 15) $bucket_15      += $invAmt;
                    elseif ($days <= 30) $bucket_30      += $invAmt;
                    elseif ($days <= 45) $bucket_45      += $invAmt;
                    elseif ($days <= 60) $bucket_60      += $invAmt;
                    elseif ($days <= 75) $bucket_75      += $invAmt;
                    else                 $bucket_90plus  += $invAmt;
                }

                if ($remaining > 0) $bucket_90plus += $remaining;

                $rows[] = [
                    'name'      => $v->name,
                    'mobile'    => $v->phone ?? '',
                    'total'     => $totalBalance,
                    'current'   => $bucket_current,
                    '15d'       => $bucket_15,
                    '30d'       => $bucket_30,
                    '45d'       => $bucket_45,
                    '60d'       => $bucket_60,
                    '75d'       => $bucket_75,
                    '90plus'    => $bucket_90plus,
                ];

                $grandTotal   += $totalBalance;
                $grandCurrent += $bucket_current;
                $grand15      += $bucket_15;
                $grand30      += $bucket_30;
                $grand45      += $bucket_45;
                $grand60      += $bucket_60;
                $grand75      += $bucket_75;
                $grand90plus  += $bucket_90plus;
            }
        }

        return response()->json([
            'as_of_date' => $today->format('d-M-Y'),
            'rows'       => $rows,
            'totals'     => [
                'total'     => $grandTotal,
                'current'   => $grandCurrent,
                '15d'       => $grand15,
                '30d'       => $grand30,
                '45d'       => $grand45,
                '60d'       => $grand60,
                '75d'       => $grand75,
                '90plus'    => $grand90plus,
            ]
        ]);
    }
    public function executive_report()
    {
        return view('admin_panel.reporting.executive_report');
    }

    public function fetch_executive_report(Request $request)
    {
        $today = date('Y-m-d');
        $startOfMonth = date('Y-m-01');
        $endOfMonth = date('Y-m-t');

        // Sales
        $salesToday = DB::table('sales')->whereDate('created_at', $today)->sum('total_net');
        $salesMonth = DB::table('sales')->whereBetween('created_at', [$startOfMonth . ' 00:00:00', $endOfMonth . ' 23:59:59'])->sum('total_net');

        // Purchases
        $purchasesToday = DB::table('purchases')->whereDate('purchase_date', $today)->sum('net_amount');
        $purchasesMonth = DB::table('purchases')->whereBetween('purchase_date', [$startOfMonth, $endOfMonth])->sum('net_amount');

        // Expenses (including Sales Officer commission payouts)
        $expensesTodayV1 = DB::table('expense_vouchers')->where('entry_date', $today)->sum('total_amount');
        $expensesTodayV2 = DB::table('voucher_masters')->where('voucher_type', 'expense')->where('date', $today)->sum('total_amount');
        $expensesTodaySO = DB::table('sales_officer_payouts')->whereDate('date', $today)->sum('amount');
        $expensesToday = $expensesTodayV1 + $expensesTodayV2 + $expensesTodaySO;

        $expensesMonthV1 = DB::table('expense_vouchers')->whereBetween('entry_date', [$startOfMonth, $endOfMonth])->sum('total_amount');
        $expensesMonthV2 = DB::table('voucher_masters')->where('voucher_type', 'expense')->whereBetween('date', [$startOfMonth, $endOfMonth])->sum('total_amount');
        $expensesMonthSO = DB::table('sales_officer_payouts')->whereBetween('date', [$startOfMonth, $endOfMonth])->sum('amount');
        $expensesMonth = $expensesMonthV1 + $expensesMonthV2 + $expensesMonthSO;

        // Cash & Bank Balances
        $cashAccounts = DB::table('accounts')
            ->join('account_heads', 'accounts.head_id', '=', 'account_heads.id')
            ->where('account_heads.name', 'like', '%Cash%')
            ->select('accounts.title', 'accounts.current_balance')
            ->get();

        $bankAccounts = DB::table('accounts')
            ->join('account_heads', 'accounts.head_id', '=', 'account_heads.id')
            ->where('account_heads.name', 'like', '%Bank%')
            ->select('accounts.title', 'accounts.current_balance')
            ->get();

        $balanceService = app(\App\Services\BalanceService::class);
        
        // Receivables (Customers) in Single Query
        $apId = $balanceService->getAccountsPayableId();
        $custBalances = DB::table('journal_entries')
            ->where('party_type', \App\Models\Customer::class)
            ->selectRaw('party_id, COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $vendBalances = DB::table('journal_entries')
            ->where('party_type', \App\Models\Vendor::class)
            ->where('account_id', $apId)
            ->selectRaw('party_id, COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->groupBy('party_id')
            ->pluck('balance', 'party_id');

        $execCustomers = DB::table('customers')->select('id', 'linked_vendor_id')->get();
        $execVendors = DB::table('vendors')->select('id', 'linked_customer_id')->get();
        $linkedVendByCust = [];
        foreach ($execVendors as $ev) {
            if (!empty($ev->linked_customer_id)) {
                $linkedVendByCust[(int) $ev->linked_customer_id] = (int) $ev->id;
            }
        }

        $totalReceivables = 0;
        $totalPayables = 0;
        $handledVendorIds = [];

        foreach ($execCustomers as $ec) {
            $custBal = (float) ($custBalances[$ec->id] ?? 0);
            $linkedVId = $ec->linked_vendor_id ? (int) $ec->linked_vendor_id : ($linkedVendByCust[(int) $ec->id] ?? null);
            if ($linkedVId) {
                $handledVendorIds[$linkedVId] = true;
                $vendBal = (float) ($vendBalances[$linkedVId] ?? 0);
                $net = $custBal - $vendBal;
                if ($net > 0.005) {
                    $totalReceivables += $net;
                } elseif ($net < -0.005) {
                    $totalPayables += abs($net);
                }
            } else {
                if ($custBal > 0.005) {
                    $totalReceivables += $custBal;
                } elseif ($custBal < -0.005) {
                    $totalPayables += abs($custBal);
                }
            }
        }

        foreach ($execVendors as $ev) {
            if (isset($handledVendorIds[(int) $ev->id])) {
                continue;
            }
            $vendBal = (float) ($vendBalances[$ev->id] ?? 0);
            if ($vendBal > 0.005) {
                $totalPayables += $vendBal;
            } elseif ($vendBal < -0.005) {
                $totalReceivables += abs($vendBal);
            }
        }

        // Top 10 Customers by Profit
        $custQuery = DB::table('customers');
            if ($request->province && $request->province !== 'all') $custQuery->where('province', $request->province);
            if ($request->city && $request->city !== 'all') $custQuery->where('city', $request->city);
            if ($request->area && $request->area !== 'all') $custQuery->where('area', $request->area);
            $customers = $custQuery->get();
        $customerProfits = [];
        foreach ($customers as $c) {
            $saleStats = DB::table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->where('sales.customer_id', $c->id)
                ->selectRaw('
                    SUM(sale_items.total) as revenue, 
                    SUM(sale_items.total_pieces * products.purchase_price_per_piece) as cogs
                ')
                ->first();

            $revenue = (float) ($saleStats->revenue ?? 0);
            $cogs = (float) ($saleStats->cogs ?? 0);
            $profit = $revenue - $cogs;

            if ($revenue > 0) {
                $customerProfits[] = [
                    'id' => $c->id,
                    'name' => $c->customer_name,
                    'profit' => $profit,
                    'revenue' => $revenue,
                    'balance' => $balanceService->getCustomerBalance($c->id)
                ];
            }
        }

        // Sort by profit descending
        usort($customerProfits, fn($a, $b) => $b['profit'] <=> $a['profit']);
        $topCustomers = array_slice($customerProfits, 0, 10);

        return response()->json([
            'sales' => [
                'today' => $salesToday,
                'month' => $salesMonth,
            ],
            'purchases' => [
                'today' => $purchasesToday,
                'month' => $purchasesMonth,
            ],
            'expenses' => [
                'today' => $expensesToday,
                'month' => $expensesMonth,
            ],
            'accounts' => [
                'cash' => $cashAccounts,
                'bank' => $bankAccounts,
            ],
            'receivables' => $totalReceivables,
            'payables' => $totalPayables,
            'top_customers' => $topCustomers,
        ]);
    }

    private function getPurchasedQtyAndNetAmount(int $productId, $dateFilter = [], $warehouseId = null): array
    {
        $query = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->where('purchase_items.product_id', $productId)
            ->whereNull('purchases.deleted_at')
            ->whereIn('purchases.status_purchase', ['approved', 'posted', 'Returned', 'Partial']);

        if ($warehouseId && $warehouseId !== 'all') {
            $query->where('purchases.warehouse_id', $warehouseId);
        }

        if (is_array($dateFilter) && !empty($dateFilter)) {
            if (isset($dateFilter['before']) && !empty($dateFilter['before'])) {
                $before = substr($dateFilter['before'], 0, 10);
                $query->whereRaw("COALESCE(purchases.purchase_date, DATE(purchases.created_at)) <= ?", [$before]);
            }
            if (isset($dateFilter['from']) && !empty($dateFilter['from'])) {
                $from = substr($dateFilter['from'], 0, 10);
                $query->whereRaw("COALESCE(purchases.purchase_date, DATE(purchases.created_at)) >= ?", [$from]);
            }
            if (isset($dateFilter['to']) && !empty($dateFilter['to'])) {
                $to = substr($dateFilter['to'], 0, 10);
                $query->whereRaw("COALESCE(purchases.purchase_date, DATE(purchases.created_at)) <= ?", [$to]);
            }
        }

        $result = $query->select(DB::raw("
            COALESCE(SUM(
                CASE
                    WHEN LOWER(purchase_items.unit) IN ('carton', 'ctn', 'box', 'bandal', 'bundal', 'bndl')
                    THEN purchase_items.qty * COALESCE(NULLIF(purchase_items.pieces_per_box, 0), 1)
                    WHEN LOWER(purchase_items.unit) IN ('gm', 'g')
                    THEN purchase_items.qty / 1000.0
                    ELSE purchase_items.qty
                END
            ), 0) as total_qty,
            COALESCE(SUM(purchase_items.line_total), 0) as total_net_amount
        "))->first();

        // Subtract Purchase Returns in the same filter scope
        $retQuery = DB::table('purchase_return_items as pri')
            ->join('purchase_returns as pr', 'pr.id', '=', 'pri.purchase_return_id')
            ->where('pri.product_id', $productId);

        if ($warehouseId && $warehouseId !== 'all') {
            $retQuery->where('pr.warehouse_id', $warehouseId);
        }

        if (is_array($dateFilter) && !empty($dateFilter)) {
            if (isset($dateFilter['before']) && !empty($dateFilter['before'])) {
                $before = substr($dateFilter['before'], 0, 10);
                $retQuery->whereRaw("COALESCE(pr.return_date, DATE(pr.created_at)) <= ?", [$before]);
            }
            if (isset($dateFilter['from']) && !empty($dateFilter['from'])) {
                $from = substr($dateFilter['from'], 0, 10);
                $retQuery->whereRaw("COALESCE(pr.return_date, DATE(pr.created_at)) >= ?", [$from]);
            }
            if (isset($dateFilter['to']) && !empty($dateFilter['to'])) {
                $to = substr($dateFilter['to'], 0, 10);
                $retQuery->whereRaw("COALESCE(pr.return_date, DATE(pr.created_at)) <= ?", [$to]);
            }
        }

        $retResult = $retQuery->select(DB::raw("
            COALESCE(SUM(pri.qty), 0) as ret_qty,
            COALESCE(SUM(pri.line_total), 0) as ret_amount
        "))->first();

        $netQty = max(0.0, (float) $result->total_qty - (float) ($retResult->ret_qty ?? 0));
        $netAmount = max(0.0, (float) $result->total_net_amount - (float) ($retResult->ret_amount ?? 0));

        return [$netQty, $netAmount];
    }

    /**
     * Match a sale item to a specific variant based on size and color stored in color field.
     */
    private function matchSaleItemToVariant($saleItem, $variant)
    {
        $itemColor = $saleItem->color;
        if (empty($itemColor)) {
            return false;
        }

        $itemVariant = [];
        $b64Decoded = base64_decode($itemColor, true);
        if ($b64Decoded !== false) {
            $json = json_decode($b64Decoded, true);
            if (is_array($json)) {
                $itemVariant = $json;
            }
        }
        if (empty($itemVariant)) {
            $json = json_decode($itemColor, true);
            if (is_array($json)) {
                $itemVariant = $json;
            }
        }

        if (empty($itemVariant)) {
            // Simple string comparison
            return strtolower(trim($itemColor)) === strtolower(trim($variant['color'] ?? ''));
        }

        // 1. Compare barcodes if present on both sides
        $vBarcode = trim($variant['barcode'] ?? '');
        $itemBarcode = trim($itemVariant['barcode'] ?? '');
        if (!empty($vBarcode) && !empty($itemBarcode)) {
            return $vBarcode === $itemBarcode;
        }

        // 2. Compare base variant status if present
        if (isset($variant['is_base_variant']) && isset($itemVariant['is_base_variant'])) {
            $vIsBase = (int) $variant['is_base_variant'];
            $itemIsBase = (int) $itemVariant['is_base_variant'];
            if ($vIsBase !== $itemIsBase) {
                return false;
            }
        }

        // 3. Compare conversion factors if present
        if (isset($variant['conv_factor']) && isset($itemVariant['conv_factor'])) {
            $vConv = (float) $variant['conv_factor'];
            $itemConv = (float) $itemVariant['conv_factor'];
            if ($vConv > 0 && $itemConv > 0 && abs($vConv - $itemConv) > 0.0001) {
                return false;
            }
        }

        // 4. Compare unit names if present
        $vUnit = strtolower(trim($variant['unit'] ?? ''));
        $itemUnit = strtolower(trim($itemVariant['unit'] ?? ''));
        if (!empty($vUnit) && !empty($itemUnit) && $vUnit !== $itemUnit) {
            return false;
        }

        // 5. Compare name, color and size
        $vColor = strtolower(trim($variant['color'] ?? '-'));
        $vSize = strtolower(trim($variant['size'] ?? '-'));
        $vName = strtolower(trim($variant['name'] ?? ''));

        $itemVColor = strtolower(trim($itemVariant['color'] ?? ($itemVariant['color_val'] ?? '-')));
        $itemVSize = strtolower(trim($itemVariant['size'] ?? ($itemVariant['size_val'] ?? '-')));
        $itemVName = strtolower(trim($itemVariant['name'] ?? ''));

        if ($vColor === '') $vColor = '-';
        if ($vSize === '') $vSize = '-';
        if ($itemVColor === '') $itemVColor = '-';
        if ($itemVSize === '') $itemVSize = '-';

        $colorSizeMatch = ($vColor === $itemVColor && $vSize === $itemVSize);

        if ($vName !== '' && $itemVName !== '') {
            return $colorSizeMatch && ($vName === $itemVName);
        }

        return $colorSizeMatch;
    }

    /**
     * Match a stock adjustment note to a specific variant based on size and color.
     */
    private function matchAdjustmentToVariant($adjItem, $variant)
    {
        if (isset($adjItem->ref_type) && in_array($adjItem->ref_type, ['INIT', 'OPENING_STOCK'])) {
            return false;
        }

        $note = strtolower($adjItem->note ?? '');
        if (empty($note) || $note === 'initial stock' || str_contains($note, 'opening stock')) {
            return false;
        }

        $vSize  = strtolower(trim($variant['size'] ?? '-'));
        $vColor = strtolower(trim($variant['color'] ?? '-'));
        $vName  = strtolower(trim($variant['name'] ?? ''));

        $sizeMatch = true;
        if ($vSize !== '-' && !empty($vSize)) {
            $pattern = '/\b' . preg_quote($vSize, '/') . '\b/i';
            $sizeMatch = preg_match($pattern, $note) === 1;
        }

        $colorMatch = true;
        if ($vColor !== '-' && !empty($vColor)) {
            $pattern = '/\b' . preg_quote($vColor, '/') . '\b/i';
            $colorMatch = preg_match($pattern, $note) === 1;
        }

        return $sizeMatch && $colorMatch;
    }

    /**
     * Product Sale Customer Wise Report View
     */
    public function product_sale_customer_wise_report(Request $request)
    {
        $customers  = \App\Models\Customer::orderBy('customer_name')->get();
        $products   = \App\Models\Product::orderBy('item_name')->get();
        $categories = \App\Models\Category::orderBy('name')->get();
        $brands     = \App\Models\Brand::orderBy('name')->get();

        return view('admin_panel.reporting.product_sale_customer_wise_report', compact('customers', 'products', 'categories', 'brands'));
    }

    /**
     * Fetch Product Sale Customer Wise Report Data (AJAX with Multi-Select)
     */
    public function fetchProductSaleCustomerWise(Request $request)
    {
        $fromDate = $request->from_date;
        $toDate   = $request->to_date;

        // Normalize filters into arrays for Multi-Select support
        $customerIds = is_array($request->customer_id) ? $request->customer_id : ($request->customer_id && $request->customer_id !== 'all' ? [$request->customer_id] : []);
        $productIds  = is_array($request->product_id) ? $request->product_id : ($request->product_id && $request->product_id !== 'all' ? [$request->product_id] : []);
        $categoryIds = is_array($request->category_id) ? $request->category_id : ($request->category_id && $request->category_id !== 'all' ? [$request->category_id] : []);
        $brandIds    = is_array($request->brand_id) ? $request->brand_id : ($request->brand_id && $request->brand_id !== 'all' ? [$request->brand_id] : []);

        // Filter out 'all' values
        $customerIds = array_filter($customerIds, fn($v) => $v !== 'all' && !empty($v));
        $productIds  = array_filter($productIds, fn($v) => $v !== 'all' && !empty($v));
        $categoryIds = array_filter($categoryIds, fn($v) => $v !== 'all' && !empty($v));
        $brandIds    = array_filter($brandIds, fn($v) => $v !== 'all' && !empty($v));

        // 1. Query Sales Items
        $salesQuery = DB::table('sale_items')
            ->join('sales', 'sale_items.sale_id', '=', 'sales.id')
            ->leftJoin('customers', 'sales.customer_id', '=', 'customers.id')
            ->leftJoin('products', 'sale_items.product_id', '=', 'products.id')
            ->leftJoin('brands', 'products.brand_id', '=', 'brands.id')
            ->leftJoin('categories', 'products.category_id', '=', 'categories.id')
            ->select(
                'sales.customer_id',
                DB::raw("COALESCE(customers.customer_name, 'Walking Customer') as customer_name"),
                DB::raw("COALESCE(customers.customer_id, 'N/A') as customer_code"),
                'customers.mobile as customer_mobile',
                'customers.province as customer_province',
                'customers.city as customer_city',
                'customers.area as customer_area',
                'sale_items.product_id',
                DB::raw("COALESCE(products.item_code, 'MANUAL') as product_code"),
                DB::raw("COALESCE(sale_items.product_name, products.item_name) as product_name"),
                DB::raw("COALESCE(brands.name, '-') as brand_name"),
                DB::raw("COALESCE(categories.name, '-') as category_name"),
                DB::raw("SUM(sale_items.total_pieces) as sold_qty"),
                DB::raw("SUM(sale_items.total) as gross_amount"),
                DB::raw("COUNT(DISTINCT sales.id) as invoice_count")
            )
            ->whereIn('sales.sale_status', ['posted', 'completed', 'booked', 'draft']);

        if ($fromDate) {
            $salesQuery->whereDate('sales.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $salesQuery->whereDate('sales.created_at', '<=', $toDate);
        }
        if (!empty($customerIds)) {
            $salesQuery->whereIn('sales.customer_id', $customerIds);
        }
        if (!empty($productIds)) {
            $salesQuery->whereIn('sale_items.product_id', $productIds);
        }
        if (!empty($categoryIds)) {
            $salesQuery->whereIn('products.category_id', $categoryIds);
        }
        if (!empty($brandIds)) {
            $salesQuery->whereIn('products.brand_id', $brandIds);
        }

        $pLoc = $request->province;
        $cLoc = $request->city;
        $aLoc = $request->area;

        if ($pLoc && $pLoc !== 'all') {
            $salesQuery->where('customers.province', $pLoc);
        }
        if ($cLoc && $cLoc !== 'all') {
            $salesQuery->where('customers.city', $cLoc);
        }
        if ($aLoc && $aLoc !== 'all') {
            $salesQuery->where('customers.area', $aLoc);
        }

        $salesData = $salesQuery->groupBy(
            'sales.customer_id',
            'customers.customer_name',
            'customers.customer_id',
            'customers.mobile',
            'customers.province',
            'customers.city',
            'customers.area',
            'sale_items.product_id',
            'products.item_code',
            'sale_items.product_name',
            'products.item_name',
            'brands.name',
            'categories.name'
        )->get();

        // 2. Query Returns Data
        $returnQuery = DB::table('sale_return_items')
            ->join('sale_returns', 'sale_return_items.sale_return_id', '=', 'sale_returns.id')
            ->select(
                'sale_returns.customer_id',
                'sale_return_items.product_id',
                DB::raw("SUM(sale_return_items.qty) as return_qty"),
                DB::raw("SUM(sale_return_items.line_total) as return_amount")
            )
            ->whereIn('sale_returns.status', ['approved', 'posted', 'completed']);

        if ($fromDate) {
            $returnQuery->whereDate('sale_returns.created_at', '>=', $fromDate);
        }
        if ($toDate) {
            $returnQuery->whereDate('sale_returns.created_at', '<=', $toDate);
        }
        if (!empty($customerIds)) {
            $returnQuery->whereIn('sale_returns.customer_id', $customerIds);
        }
        if (!empty($productIds)) {
            $returnQuery->whereIn('sale_return_items.product_id', $productIds);
        }

        if (($pLoc && $pLoc !== 'all') || ($cLoc && $cLoc !== 'all') || ($aLoc && $aLoc !== 'all')) {
            $returnQuery->join('customers', 'sale_returns.customer_id', '=', 'customers.id');
            if ($pLoc && $pLoc !== 'all') $returnQuery->where('customers.province', $pLoc);
            if ($cLoc && $cLoc !== 'all') $returnQuery->where('customers.city', $cLoc);
            if ($aLoc && $aLoc !== 'all') $returnQuery->where('customers.area', $aLoc);
        }

        $returnsData = $returnQuery->groupBy('sale_returns.customer_id', 'sale_return_items.product_id')->get();

        // Build Lookup key for returns: "cust_id_prod_id"
        $returnsLookup = [];
        foreach ($returnsData as $r) {
            $key = ($r->customer_id ?? 0) . '_' . ($r->product_id ?? 0);
            $returnsLookup[$key] = [
                'return_qty' => (float) $r->return_qty,
                'return_amount' => (float) $r->return_amount,
            ];
        }

        // 3. Group by Customer
        $grouped = [];
        $totalInvoicesCount = 0;
        $totalSoldQty = 0;
        $totalReturnQty = 0;
        $totalNetQty = 0;
        $totalGrossAmount = 0;
        $totalReturnAmount = 0;
        $totalNetSaleAmount = 0;

        foreach ($salesData as $row) {
            $custId = $row->customer_id ?? 0;
            $custName = $row->customer_name ?: 'Walking Customer';

            if (!isset($grouped[$custId])) {
                $grouped[$custId] = [
                    'customer_id' => $custId,
                    'customer_name' => $custName,
                    'customer_code' => $row->customer_code,
                    'customer_mobile' => $row->customer_mobile ?: '-',
                    'customer_province' => $row->customer_province ?: '-',
                    'customer_city' => $row->customer_city ?: '-',
                    'customer_area' => $row->customer_area ?: '-',
                    'gross_amount' => 0,
                    'return_amount' => 0,
                    'net_amount' => 0,
                    'sold_qty' => 0,
                    'return_qty' => 0,
                    'net_qty' => 0,
                    'products' => [],
                ];
            }

            $prodId = $row->product_id ?? 0;
            $lookupKey = $custId . '_' . $prodId;
            $retQty = isset($returnsLookup[$lookupKey]) ? $returnsLookup[$lookupKey]['return_qty'] : 0;
            $retAmt = isset($returnsLookup[$lookupKey]) ? $returnsLookup[$lookupKey]['return_amount'] : 0;

            $soldQty = (float) $row->sold_qty;
            $grossAmt = (float) $row->gross_amount;
            $netQty = $soldQty - $retQty;
            $netAmt = $grossAmt - $retAmt;
            $avgPrice = $soldQty > 0 ? ($grossAmt / $soldQty) : 0;

            $grouped[$custId]['products'][] = [
                'product_id' => $prodId,
                'product_code' => $row->product_code,
                'product_name' => $row->product_name,
                'brand_name' => $row->brand_name,
                'category_name' => $row->category_name,
                'sold_qty' => $soldQty,
                'avg_price' => $avgPrice,
                'gross_amount' => $grossAmt,
                'return_qty' => $retQty,
                'return_amount' => $retAmt,
                'net_qty' => $netQty,
                'net_amount' => $netAmt,
            ];

            $grouped[$custId]['gross_amount'] += $grossAmt;
            $grouped[$custId]['return_amount'] += $retAmt;
            $grouped[$custId]['net_amount'] += $netAmt;
            $grouped[$custId]['sold_qty'] += $soldQty;
            $grouped[$custId]['return_qty'] += $retQty;
            $grouped[$custId]['net_qty'] += $netQty;

            $totalSoldQty += $soldQty;
            $totalReturnQty += $retQty;
            $totalNetQty += $netQty;
            $totalGrossAmount += $grossAmt;
            $totalReturnAmount += $retAmt;
            $totalNetSaleAmount += $netAmt;
            $totalInvoicesCount += (int) $row->invoice_count;
        }

        $totalCustomersCount = count($grouped);

        $summary = [
            'total_customers' => $totalCustomersCount,
            'total_invoices' => $totalInvoicesCount,
            'total_qty' => number_format($totalSoldQty, 2),
            'total_return_qty' => number_format($totalReturnQty, 2),
            'net_qty' => number_format($totalNetQty, 2),
            'gross_amount' => 'Rs ' . number_format($totalGrossAmount, 2),
            'return_amount' => 'Rs ' . number_format($totalReturnAmount, 2),
            'net_sale_amount' => 'Rs ' . number_format($totalNetSaleAmount, 2),
        ];

        return response()->json([
            'summary' => $summary,
            'customers' => array_values($grouped)
        ]);
    }

    /**
     * Sales Officer Wise Sale Report
     */
    public function sales_officer_sale_report(Request $request)
    {
        $salesOfficers = \App\Models\SalesOfficer::orderBy('name')->get();
        $customers = \App\Models\Customer::orderBy('customer_name')->get();
        return view('admin_panel.reporting.sales_officer_sale_report', compact('salesOfficers', 'customers'));
    }

    /**
     * Fetch Sales Officer Wise Sale Report (Detailed & Summary)
     */
    public function fetchSalesOfficerSaleReport(Request $request)
    {
        $start = $request->start_date;
        $end = $request->end_date;
        $salesOfficerId = $request->sales_officer_id;
        $customerId = $request->customer_id;

        $query = \App\Models\Sale::with(['customer_relation.salesOfficer', 'salesOfficer', 'items.product', 'returns.items'])
            ->whereNotIn('sale_status', ['cancelled']);

        $pSO = $request->province;
        $cSO = $request->city;
        $aSO = $request->area;
        if ($pSO && $pSO !== 'all') {
            $query->whereHas('customer_relation', fn($q) => $q->where('province', $pSO));
        }
        if ($cSO && $cSO !== 'all') {
            $query->whereHas('customer_relation', fn($q) => $q->where('city', $cSO));
        }
        if ($aSO && $aSO !== 'all') {
            $query->whereHas('customer_relation', fn($q) => $q->where('area', $aSO));
        }

        if (!empty($start)) {
            $query->whereDate('created_at', '>=', $start);
        }
        if (!empty($end)) {
            $query->whereDate('created_at', '<=', $end);
        }

        if (!empty($customerId) && $customerId !== 'all') {
            $query->where('customer_id', $customerId);
        }

        if (!empty($salesOfficerId) && $salesOfficerId !== 'all') {
            $query->where(function($q) use ($salesOfficerId) {
                $q->where('sales_officer_id', $salesOfficerId)
                  ->orWhere(function($sub) use ($salesOfficerId) {
                      $sub->where(function($nullQ) {
                          $nullQ->whereNull('sales_officer_id')
                                ->orWhere('sales_officer_id', 0)
                                ->orWhere('sales_officer_id', '');
                      })->whereHas('customer_relation', function($custQ) use ($salesOfficerId) {
                          $custQ->where('sales_officer_id', $salesOfficerId);
                      });
                  });
            });
        }

        $sales = $query->orderBy('created_at', 'desc')->get();

        // Group summary by Sales Officer
        $officerSummary = [];
        $transformed = [];

        foreach ($sales as $sale) {
            $officerObj = null;
            if (!empty($sale->sales_officer_id) && $sale->salesOfficer) {
                $officerObj = $sale->salesOfficer;
            } elseif ($sale->customer_relation && $sale->customer_relation->salesOfficer) {
                $officerObj = $sale->customer_relation->salesOfficer;
            }

            $officerId = $officerObj ? (int)$officerObj->id : 0;
            $officerName = $officerObj ? $officerObj->name : 'Direct / Unassigned';
            $commissionRate = $officerObj ? (float)($officerObj->commission_rate ?? 0) : 0.00;

            $gross = (float)($sale->total_gross > 0 ? $sale->total_gross : $sale->total_bill_amount);
            $inlineDisc = 0;
            $totalQty = 0;
            $itemsList = [];
            $totalSaleCogs = 0;

            foreach ($sale->items as $it) {
                $inlineDisc += (float) ($it->discount_amount ?? 0);
                $itQty = (float) ($it->qty_box ?? $it->qty ?? $it->total_pieces ?? 0);
                $totalQty += $itQty;
                $pName = $it->product ? $it->product->item_name : ($it->is_manual ? $it->product_name : 'Item');
                $itemsList[] = $pName . ' (' . $itQty . ')';

                // Cost calculation for line item (Specific Serial / Batch / Fallback)
                $itemCost = (float)($it->purchase_price ?? 0);
                if ($itemCost <= 0) {
                    try {
                        $itSerials = !empty($it->serials) ? (is_array($it->serials) ? $it->serials : json_decode($it->serials, true)) : [];
                        if (!empty($itSerials) && is_array($itSerials) && Schema::hasTable('product_serials')) {
                            $sCosts = DB::table('product_serials')->where('product_id', $it->product_id)->whereIn('serial_number', $itSerials)->pluck('cost_price');
                            if ($sCosts->count() > 0) {
                                $itemCost = $sCosts->avg();
                            }
                        } elseif (!empty($it->batch_id) && Schema::hasTable('product_batches')) {
                            $bCost = (float)(DB::table('product_batches')->where('id', $it->batch_id)->value('cost_price') ?? 0);
                            if ($bCost > 0) $itemCost = $bCost;
                        }
                    } catch (\Throwable $e) {}
                }
                if ($itemCost <= 0 && $it->product) {
                    $itemCost = (float)($it->product->purchase_price_per_piece ?? $it->product->purchase_price ?? 0);
                }
                $pieces = (float)($it->total_pieces > 0 ? $it->total_pieces : $itQty);
                $totalSaleCogs += ($pieces * $itemCost);
            }

            $addDisc = (float) ($sale->total_extradiscount ?? 0);
            $totalDiscount = $inlineDisc + $addDisc;

            if ($gross <= 0) {
                $gross = (float) $sale->total_net + $totalDiscount;
            }

            $billNet = (float) ($sale->total_net ?? ($gross - $totalDiscount));

            // Return calculation
            $retAmount = 0;
            if ($sale->returns && $sale->returns->count() > 0) {
                $retAmount = (float) $sale->returns->sum('net_amount');
            }
            if ($retAmount <= 0) {
                $linkedReturn = \App\Models\SaleReturn::where('remarks', 'LIKE', '%Invoice #'.$sale->invoice_no.'%')->first();
                if ($linkedReturn) {
                    $retAmount = (float) ($linkedReturn->net_amount ?? $linkedReturn->items->sum('line_total'));
                }
            }

            // Net Realized Sale = Bill Net - Return Amount
            $netRealized = max(0, $billNet - $retAmount);

            // Realized Gross Profit = Net Realized Sale - COGS
            $saleGrossProfit = max(0, $netRealized - $totalSaleCogs);

            // Dual-Tier Commission Rates
            $saleCommRate = (float)($sale->sales_officer_sale_comm_rate ?? $officerObj->sale_commission_rate ?? $officerObj->commission_rate ?? 0);
            $profitCommRate = (float)($sale->sales_officer_profit_comm_rate ?? $officerObj->profit_commission_rate ?? 0);

            // 1. Volume Commission on realized net sales
            $volumeCommAmount = ($netRealized * $saleCommRate) / 100;
            // 2. Profit Commission on gross profit
            $profitCommAmount = ($saleGrossProfit * $profitCommRate) / 100;
            // Total Combined Commission
            $totalCommAmount = $volumeCommAmount + $profitCommAmount;

            if (!isset($officerSummary[$officerId])) {
                $officerSummary[$officerId] = [
                    'officer_id'               => $officerId,
                    'officer_name'             => $officerName,
                    'sale_commission_rate'     => $saleCommRate,
                    'profit_commission_rate'   => $profitCommRate,
                    'commission_rate'          => $saleCommRate,
                    'total_invoices'           => 0,
                    'total_qty'                => 0,
                    'total_gross'              => 0,
                    'total_discount'           => 0,
                    'total_returns'            => 0,
                    'total_net'                => 0,
                    'total_profit'             => 0,
                    'volume_commission_amount' => 0,
                    'profit_commission_amount' => 0,
                    'commission_amount'        => 0,
                ];
            }

            $officerSummary[$officerId]['total_invoices']           += 1;
            $officerSummary[$officerId]['total_qty']                += $totalQty;
            $officerSummary[$officerId]['total_gross']              += $gross;
            $officerSummary[$officerId]['total_discount']           += $totalDiscount;
            $officerSummary[$officerId]['total_returns']            += $retAmount;
            $officerSummary[$officerId]['total_net']                += $netRealized;
            $officerSummary[$officerId]['total_profit']             += $saleGrossProfit;
            $officerSummary[$officerId]['volume_commission_amount'] += $volumeCommAmount;
            $officerSummary[$officerId]['profit_commission_amount'] += $profitCommAmount;
            $officerSummary[$officerId]['commission_amount']        += $totalCommAmount;

            $transformed[] = [
                'id'                     => $sale->id,
                'invoice_no'             => $sale->invoice_no,
                'created_at_formatted'   => $sale->created_at ? $sale->created_at->format('d/m/Y h:i A') : '',
                'customer_name'          => $sale->customer_relation ? $sale->customer_relation->customer_name : ($sale->walkin_name ?: 'Walk-in'),
                'customer_province'      => $sale->customer_relation->province ?? '',
                'customer_city'          => $sale->customer_relation->city ?? '',
                'customer_area'          => $sale->customer_relation->area ?? '',
                'customer_code'          => $sale->customer_relation->customer_id ?? '',
                'sales_officer_id'       => $officerId,
                'sales_officer_name'     => $officerName,
                'po_no'                  => $sale->po_no ?? '',
                'po_date'                => $sale->po_date ? \Carbon\Carbon::parse($sale->po_date)->format('d/m/Y') : '',
                'reference'              => $sale->reference ?? '',
                'status'                 => $sale->sale_status,
                'products'               => implode(', ', $itemsList),
                'total_qty'              => $totalQty,
                'gross_amount'           => $gross,
                'discount'               => $totalDiscount,
                'returns'                => $retAmount,
                'net_amount'             => $netRealized,
                'gross_profit'           => $saleGrossProfit,
                'sale_commission_rate'   => $saleCommRate,
                'volume_commission'      => $volumeCommAmount,
                'profit_commission_rate' => $profitCommRate,
                'profit_commission'      => $profitCommAmount,
                'total_commission'       => $totalCommAmount,
            ];
        }

        $balanceService = app(\App\Services\BalanceService::class);
        foreach ($officerSummary as $oId => &$oData) {
            $paidQuery = \App\Models\SalesOfficerPayout::where('sales_officer_id', $oId);
            if (!empty($start)) $paidQuery->whereDate('date', '>=', $start);
            if (!empty($end)) $paidQuery->whereDate('date', '<=', $end);
            $oPaid = (float) $paidQuery->sum('amount');

            // Outstanding balance (Earned minus Paid)
            $allTimeEarned = $balanceService->getSalesOfficerCommissionEarned($oId);
            $allTimePaid = $balanceService->getSalesOfficerCommissionPaid($oId);
            $oBal = max(0, $allTimeEarned - $allTimePaid);

            $oData['commission_paid'] = round($oPaid, 2);
            $oData['remaining_due']   = round($oBal, 2);
        }
        unset($oData);

        // Fetch Commission Payouts
        $payoutsQuery = \App\Models\SalesOfficerPayout::with(['salesOfficer', 'account'])
            ->orderBy('date', 'desc');
        if (!empty($salesOfficerId) && $salesOfficerId !== 'all') {
            $payoutsQuery->where('sales_officer_id', $salesOfficerId);
        }
        if (!empty($start)) $payoutsQuery->whereDate('date', '>=', $start);
        if (!empty($end)) $payoutsQuery->whereDate('date', '<=', $end);

        $payouts = $payoutsQuery->get()->map(function($p) {
            return [
                'id'            => $p->id,
                'date'          => $p->date ? $p->date->format('d/m/Y') : '',
                'voucher_no'    => $p->voucher_no ?: ('PV-' . $p->id),
                'officer_name'  => $p->salesOfficer ? $p->salesOfficer->name : 'Sales Officer',
                'account_name'  => $p->account ? $p->account->title : 'Cash / Bank',
                'amount'        => (float) $p->amount,
                'narration'     => $p->narration ?: 'Commission Payout',
            ];
        });

        return response()->json([
            'sales'   => $transformed,
            'summary' => array_values($officerSummary),
            'payouts' => $payouts,
            'totals'  => [
                'total_sales'             => count($transformed),
                'total_qty'               => array_sum(array_column($officerSummary, 'total_qty')),
                'total_gross'             => array_sum(array_column($officerSummary, 'total_gross')),
                'total_discount'          => array_sum(array_column($officerSummary, 'total_discount')),
                'total_returns'           => array_sum(array_column($officerSummary, 'total_returns')),
                'total_net'               => array_sum(array_column($officerSummary, 'total_net')),
                'total_profit'            => array_sum(array_column($officerSummary, 'total_profit')),
                'total_volume_commission' => array_sum(array_column($officerSummary, 'volume_commission_amount')),
                'total_profit_commission' => array_sum(array_column($officerSummary, 'profit_commission_amount')),
                'total_commission'        => array_sum(array_column($officerSummary, 'commission_amount')),
                'total_paid'              => array_sum(array_column($officerSummary, 'commission_paid')),
                'total_remaining_due'     => array_sum(array_column($officerSummary, 'remaining_due')),
            ]
        ]);
    }

}
