<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\ExpenseCategory;
use App\Models\Customer;
use App\Models\CustomerLedger;
use App\Models\ExpenseVoucher;
use App\Models\Narration;
use App\Models\PaymentVoucher;
use App\Models\ReceiptsVoucher;
use App\Models\VendorLedger;
use App\Models\Voucher;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class VoucherController extends Controller
{
    public function index($type)
    {

        // Sirf selected type ka data laa lo
        $vouchers = Voucher::where('voucher_type', $type)->latest()->get();
        $narration = Narration::where('expense_head', $type)->get();

        return view('admin_panel.accounts.expenses', [
            'vouchers' => $vouchers,
            'type' => $type,
            'narration' => $narration,
        ]);
    }

    public function store(Request $request)
    {
        // Validate that arrays are present and match in length
        $request->validate([
            'date' => 'required',
            'type' => 'required',
            'person' => 'required',
            'narration' => 'required',
            'amount' => 'required',
        ]);

        // Loop through each row and create a voucher
        foreach ($request->date as $index => $date) {
            Voucher::create([
                'voucher_type' => $request->sub_head,
                'sales_officer' => auth()->user()->name,
                'date' => $date,
                'type' => $request->type[$index],
                'person' => $request->person[$index],
                'sub_head' => $request->sub_head[$index] ?? null,
                'narration' => $request->narration[$index],
                'amount' => $request->amount[$index],
                'status' => 'draft',
            ]);
        }

        return back()->with('success', 'Vouchers saved successfully!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Voucher $voucher)
    {
        //
    }

    public function receipt($id)
    {
        $voucher = Voucher::findOrFail($id);

        $customerName = $voucher->person; // Default
        $customerAddress = '-';
        $closingBalance = 0;

        // yahan accounts bhi show karwayn all heads
        // bank cash
        if ($voucher->type === 'Main Customer' && $voucher->mainCustomer) {
            $customerName = $voucher->mainCustomer->customer_name;
            $customerAddress = $voucher->mainCustomer->address;
            $closingBalance = $voucher->mainCustomer->closing_balance;
        } elseif ($voucher->type === 'Sub Customer' && $voucher->subCustomer) {
            $customerName = $voucher->subCustomer->customer_name;
            $customerAddress = $voucher->subCustomer->address;
            $closingBalance = $voucher->subCustomer->closing_balance;
        }

        return view('admin_panel.accounts.receipt', compact('voucher', 'customerName', 'customerAddress', 'closingBalance'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Voucher $voucher)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Voucher $voucher)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Voucher $voucher)
    {
        //
    }

    public function all_recepit_vochers()
    {
        // V2: Fetch Receipt Vouchers only
        $receipts = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->with('party') // Eager load the polymorphic party
            ->orderBy('id', 'DESC')
            ->get();

        foreach ($receipts as $voucher) {
            $typeLabel = '-';
            $partyName = '-';

            if ($voucher->party) {
                // Determine Label from Class Name
                $class = get_class($voucher->party);
                if (str_contains($class, 'Customer')) {
                    $typeLabel = 'Customer';
                    $partyName = $voucher->party->customer_name ?? $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Vendor')) {
                    $typeLabel = 'Vendor';
                    $partyName = $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Account')) {
                    $typeLabel = 'Account';
                    $partyName = $voucher->party->title ?? '-';
                } else {
                    $typeLabel = class_basename($class);
                    $partyName = $voucher->party->name ?? '-';
                }
            }

            // Attach for View
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;

            // Map old fields to new fields for View compatibility (or update View)
            // View uses: rvid, receipt_date, entry_date
            $voucher->rvid = $voucher->voucher_no;
            $voucher->receipt_date = $voucher->date->format('Y-m-d');
            $voucher->entry_date = $voucher->created_at->format('Y-m-d');

            // Fix: Map total_amount to amount for View compatibility
            if (! isset($voucher->amount)) {
                $voucher->amount = $voucher->total_amount;
            }
        }

        return view('admin_panel.vochers.all_recepit_vochers', compact('receipts'));
    }

    public function print($id)
    {
        \Log::info('Print Voucher Requested. ID: '.$id);

        // 0. Party Transfer / Internal Transfer (Journal & Contra type)
        $partyTransfer = \App\Models\VoucherMaster::where('id', $id)
            ->whereIn('voucher_type', [\App\Models\VoucherMaster::TYPE_JOURNAL, \App\Models\VoucherMaster::TYPE_CONTRA, 'transfer'])
            ->first();

        if ($partyTransfer) {
            $partyTransfer->load(['details.account']);

            $sourceName = '';
            $destName = '';
            if ($partyTransfer->remarks && (str_contains($partyTransfer->remarks, 'Party Transfer:') || str_contains($partyTransfer->remarks, 'Internal Transfer:'))) {
                $parts = explode('->', $partyTransfer->remarks);
                $srcPart = trim(preg_replace('/^(Party|Internal)\s*Transfer:\s*/i', '', $parts[0]));
                $sourceName = $srcPart;
                if (isset($parts[1])) {
                    $destPart = trim(explode('|', $parts[1])[0]);
                    $destName = $destPart;
                }
            } else {
                $sourceName = $partyTransfer->remarks ?: 'Transfer';
            }

            $rows = [];
            foreach ($partyTransfer->details as $detail) {
                $rows[] = [
                    'account_name' => $detail->account->title ?? '-',
                    'narration'    => $detail->narration,
                    'debit'        => (float) $detail->debit,
                    'credit'       => (float) $detail->credit,
                ];
            }

            return view('admin_panel.vochers.party_transfer_print', compact('partyTransfer', 'sourceName', 'destName', 'rows'));
        }

        // 1. Try V2 VoucherMaster of type receipt by ID
        $voucherV2 = \App\Models\VoucherMaster::where('id', $id)
            ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
            ->first();

        // 2. If not found by VoucherMaster ID, check if $id is from legacy ReceiptsVoucher or by RVID reference
        if (! $voucherV2) {
            $legacyRec = ReceiptsVoucher::find($id);
            if ($legacyRec) {
                $voucherV2 = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                    ->where(function($q) use ($legacyRec) {
                        $q->where('remarks', 'like', "%(Ref: {$legacyRec->rvid})%")
                          ->orWhere('remarks', 'like', "%#{$legacyRec->rvid}%")
                          ->orWhere('voucher_no', $legacyRec->rvid);
                    })
                    ->first();
            }
        }

        if ($voucherV2) {
            \Log::info('Found V2 Voucher: '.$voucherV2->voucher_no);

            // Lazy load relationships to avoid eager loading weirdness
            $voucherV2->load(['details.account', 'party']);

            $debitSum = (float) $voucherV2->details->where('debit', '>', 0)->sum('debit');
            $voucherAmount = $debitSum > 0 ? $debitSum : (float) ($voucherV2->total_amount ?: $voucherV2->amount);

            // -- Adapter for V2 to V1 View --
            $voucher = (object) [
                'rvid' => $voucherV2->voucher_no,
                'receipt_date' => $voucherV2->date ? $voucherV2->date->format('Y-m-d') : now()->format('Y-m-d'),
                'total_amount' => $voucherAmount,
                'remarks' => $voucherV2->remarks,
                'type' => 'unknown', // Default
            ];

            $rows = [];
            foreach ($voucherV2->details as $detail) {
                // Receipt Voucher: Only show DEBIT rows (Cash/Bank received into)
                // Skip Credit rows (Accounts Receivable / AR) — they are the accounting offset, not useful for print
                if ($voucherV2->voucher_type === 'receipt' && $detail->credit > 0) {
                    continue; // Skip Cr side (AR)
                }

                $accTitle  = $detail->account->title ?? '-';
                $accCode   = $detail->account->account_code ?? '-';
                $headName  = $detail->account->accountHead->name ?? '-';

                $rows[] = [
                    'narration'    => $detail->narration,
                    'reference'    => '-',
                    'account_head' => $headName,
                    'account_name' => $accTitle,
                    'account_code' => $accCode,
                    'amount'       => $detail->debit > 0 ? $detail->debit : $detail->credit,
                ];
            }

            // Party Logic
            $party = $voucherV2->party;
            $previousBalance = 0;

            if ($party) {
                if ($party instanceof \App\Models\Customer) {
                    $voucher->type = ($party->customer_type == 'Walking Customer') ? 'walkin' : 'customer';

                    $party->name = $party->customer_name;
                    $party->address = $party->address ?? '-';
                    $party->mobile = $party->mobile ?? '-';

                    // 1. Try finding by JournalEntry for precise historical balance
                    $firstJe = \App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
                        ->where('party_id', $party->id)
                        ->where(function($q) use ($voucherV2) {
                            $q->where('description', 'like', "%{$voucherV2->voucher_no}%");
                            if (!empty($voucherV2->remarks) && preg_match('/Ref:\s*([^)]+)/', $voucherV2->remarks, $matches)) {
                                $q->orWhere('description', 'like', "%" . trim($matches[1]) . "%");
                            }
                        })
                        ->orderBy('id', 'asc')
                        ->first();

                    if ($firstJe) {
                        $previousBalance = (float) \App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
                            ->where('party_id', $party->id)
                            ->where('id', '<', $firstJe->id)
                            ->sum(\Illuminate\Support\Facades\DB::raw('debit - credit'));
                    } else {
                        // 2. Try CustomerLedger entry associated with this voucher
                        $refPattern = null;
                        if (!empty($voucherV2->remarks) && preg_match('/Ref:\s*([^)]+)/', $voucherV2->remarks, $matches)) {
                            $refPattern = trim($matches[1]);
                        }
                        $ledgerEntry = \App\Models\CustomerLedger::where('customer_id', $party->id)
                            ->where(function($q) use ($voucherV2, $refPattern) {
                                $q->where('description', 'like', "%{$voucherV2->voucher_no}%");
                                if ($refPattern) {
                                    $q->orWhere('description', 'like', "%{$refPattern}%");
                                }
                            })
                            ->orderBy('id', 'desc')
                            ->first();

                        if ($ledgerEntry && (float)$ledgerEntry->previous_balance != 0) {
                            $previousBalance = (float) $ledgerEntry->previous_balance;
                        } else {
                            // 3. Fallback to authoritative BalanceService
                            $rawBalance = (float) app(\App\Services\BalanceService::class)->getCustomerBalance($party->id);
                            if ($voucherV2->status === 'posted') {
                                $previousBalance = $rawBalance + (float)$voucherAmount;
                            } else {
                                $previousBalance = $rawBalance;
                            }
                        }
                    }

                } elseif ($party instanceof \App\Models\Vendor) {
                    $voucher->type = 'vendor';
                    $party->address = $party->address ?? '-';
                    $party->phone = $party->phone ?? '-';

                    $ledgerEntry = \App\Models\VendorLedger::where('vendor_id', $party->id)
                        ->where(function($q) use ($voucherV2) {
                            $q->where('description', 'like', "%{$voucherV2->voucher_no}%");
                            if (preg_match('/Ref:\s*([^)]+)/', $voucherV2->remarks, $matches)) {
                                $q->orWhere('description', 'like', "%{$matches[1]}%");
                            }
                        })
                        ->orderBy('id', 'desc')
                        ->first();

                    if ($ledgerEntry) {
                        $previousBalance = (float) $ledgerEntry->previous_balance;
                    } else {
                        $previousBalance = (float) (\App\Models\VendorLedger::where('vendor_id', $party->id)
                            ->where('created_at', '<', $voucherV2->created_at)
                            ->orderBy('id', 'desc')
                            ->value('closing_balance') ?? ($party->opening_balance ?? 0));
                    }

                } elseif ($party instanceof \App\Models\SalesOfficer) {
                    $voucher->type = 'sales_officer';
                    $party->name = $party->name;
                    $party->address = 'Sales Officer';
                    $party->phone = $party->mobile ?? '-';
                    $party->mobile = $party->mobile ?? '-';

                    $previousBalance = app(\App\Services\BalanceService::class)->getSalesOfficerBalance($party->id, $voucherV2->date->format('Y-m-d'));
                } elseif ($party instanceof \App\Models\Account) {
                    $voucher->type = '1';
                    $party->name = $party->title;
                    $party->phone = $party->account_code;
                    $party->head_name = $party->accountHead->name ?? 'Account';

                    $previousBalance = (float) ($party->opening_balance ?? 0);
                }
            } else {
                $previousBalance = 0;
            }

            return view('admin_panel.vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
        }

        // 2. Fallback to V1 Legacy (Original Code)
        $voucher = ReceiptsVoucher::findOrFail($id);

        // Decode JSON arrays
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // Rows build
        $rows = [];
        foreach ($narrations as $index => $narrId) {
            $narration = DB::table('narrations')->where('id', $narrId)->value('narration');
            $ref = $references[$index] ?? null;
            $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
            $account = DB::table('accounts')->where('id', $accounts[$index] ?? null)->first();
            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $account->title ?? null,
                'account_code' => $account->account_code ?? null,
                'amount' => $amount,
            ];
        }

        // 🧩 Party setup — dynamic based on type
        $party = null;
        $previousBalance = 0;

        // ✅ If type is numeric → means from Account Head
        if (is_numeric($voucher->type)) {
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            // ✅ If vendor
        } elseif ($voucher->type === 'vendor') {
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ If customer or walkin
        } elseif ($voucher->type === 'customer' || $voucher->type === 'walkin') {
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            if ($party) {
                $ledgerEntry = DB::table('customer_ledgers')
                    ->where('customer_id', $party->id)
                    ->where('description', 'like', "%{$voucher->rvid}%")
                    ->orderBy('id', 'desc')
                    ->first();

                if ($ledgerEntry && (float)$ledgerEntry->previous_balance != 0) {
                    $previousBalance = (float) $ledgerEntry->previous_balance;
                } else {
                    $rawBalance = (float) app(\App\Services\BalanceService::class)->getCustomerBalance($party->id);
                    $previousBalance = $rawBalance + (float)($voucher->total_amount ?? 0);
                }
            }
        }

        return view('admin_panel.vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
    }

    public function getAccountsByHead($headId)
    {
        $accounts = Account::where('head_id', $headId)->where('status', 1)->get();

        // echo "<pre>";
        // print_r($accounts);
        // echo "</pre>";
        // dd();
        return response()->json($accounts);
    }

    public function getOpeningBalance($type, $id)
    {
        if ($type === 'customer' || $type === 'walkin') {
            $customer = Customer::find($id);

            // echo "<pre>";
            // print_r($customer);
            // echo "<pre>";
            // dd();
            return response()->json([
                'opening_balance' => $customer->opening_balance ?? 0,
            ]);
        }

        // Account case
        $account = AccountHead::find($id);

        return response()->json([
            'opening_balance' => $account->opening_balance ?? 0,
        ]);
    }

    public function recepit_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Receipts Voucher')
            ->pluck('narration', 'id');
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank', 'Cheque', 'cheque'])->get();

        // echo "<pre>";
        // print_r($AccountHeads) ;
        // echo "<pre>";
        // dd();

        // Last RVID nikalna
        $lastVoucher = \App\Models\ReceiptsVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextRvid = 'RVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.reciepts_vouchers', compact('narrations', 'AccountHeads', 'nextRvid'));
    }

    public function store_rec_vochers(Request $request)
    {
        DB::beginTransaction();
        try {
            $rvid = $request->rvid ?: \App\Models\ReceiptsVoucher::generateRVID(auth()->id());
            $narrationIds = [];

            if ($request->narration_id && is_array($request->narration_id)) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;
                    $manualType = $request->narration_type_text[$index] ?? 'Manual';

                    if (empty($narrId) && ! empty($manualText)) {
                        // Auto expense_head set based on voucher type
                        $expenseHead = 'Receipts Voucher';
                        if (stripos($manualType, 'Receipt') !== false || $request->voucher_type == 'receipt') {
                            $expenseHead = 'Receipts Voucher';
                        }

                        $new = \App\Models\Narration::create([
                            'expense_head' => $expenseHead,
                            'narration' => $manualText,
                        ]);

                        $narrationIds[] = (string) $new->id; // store as string → ["7"]
                    } else {
                        $narrationIds[] = (string) $narrId; // force string format
                    }
                }
            }

            $receiptDate = !empty($request->receipt_date) ? \Carbon\Carbon::parse($request->receipt_date)->format('Y-m-d') : date('Y-m-d');
            $entryDate = !empty($request->entry_date) ? \Carbon\Carbon::parse($request->entry_date)->format('Y-m-d') : $receiptDate;

            $targetPartyId = (int) ($request->vendor_id ?: $request->vendor_id_vendor);

            $voucherData = [
                'rvid' => $rvid,
                'receipt_date' => $receiptDate,
                'entry_date' => $entryDate,
                'type' => $request->vendor_type,
                'party_id' => $targetPartyId ?: $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,

                'narration_id' => json_encode($narrationIds),
                'reference_no' => json_encode($request->reference_no),
                'row_account_head' => json_encode($request->row_account_head),
                'row_account_id' => json_encode($request->row_account_id),
                'discount_value' => json_encode($request->discount_value),
                // 'kg'               => json_encode($request->kg),
                'rate' => json_encode($request->rate),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
                'processed' => true,
            ];

            $rec = ReceiptsVoucher::create($voucherData);

            // ✅ Off-Invoice Vendor Incentive Claim Payout Receipt
            $vType = strtolower($request->vendor_type);
            $totalAmt = (float) $request->total_amount;
            if ($vType == 'vendor' && in_array($request->incentive_type, ['backup', 'annual', 'scheme']) && $totalAmt > 0 && $targetPartyId > 0) {
                $incType = $request->incentive_type;
                $incLabel = $incType === 'backup' ? 'Backup Incentive Claim' : ($incType === 'annual' ? 'Annual Rebate Claim' : 'Scheme Discount Claim');
                $sourceAccId = !empty($request->row_account_id[0]) ? $request->row_account_id[0] : null;

                \App\Models\VendorIncentiveLedger::create([
                    'vendor_id'         => $targetPartyId,
                    'purchase_id'       => null,
                    'type'              => $incType,
                    'entry_type'        => 'received',
                    'date'              => $receiptDate,
                    'reference_no'      => $rvid,
                    'debit'             => 0,
                    'credit'            => $totalAmt,
                    'account_id'        => $sourceAccId,
                    'notes'             => "{$incLabel} Payout Received via Receipt Voucher {$rvid}" . ($request->remarks ? " - {$request->remarks}" : ""),
                    'admin_or_user_id'  => auth()->id(),
                ]);
            }
            // ✅ V2 VOUCHER INTEGRATION (Primary Logic Now)
            try {
                \Log::info('V2 Integration Start. Type: '.$request->vendor_type.', ID: '.$request->vendor_id);

                $vType = strtolower($request->vendor_type);
                $partyType = null;
                $creditAccountId = null;
                $balanceService = app(\App\Services\BalanceService::class);

                if ($vType == 'customer' || $vType == 'walkin') {
                    $partyType = \App\Models\Customer::class;
                    $creditAccountId = $balanceService->getAccountsReceivableId();
                } elseif ($vType == 'vendor') {
                    if (in_array($request->incentive_type, ['backup', 'annual', 'scheme'])) {
                        // Off-invoice claim payout: Do NOT increase vendor payable; credit Purchase/Rebate Expense account
                        $partyType = null;
                        $purchaseAcc = \App\Models\Account::where('account_code', 'PURCHASE')->orWhere('title', 'like', '%Purchase%')->first();
                        $creditAccountId = $purchaseAcc ? $purchaseAcc->id : $balanceService->getAccountsPayableId();
                    } else {
                        $partyType = \App\Models\Vendor::class;
                        $creditAccountId = $balanceService->getAccountsPayableId();
                    }
                } else {
                    $partyType = \App\Models\Account::class;
                    $creditAccountId = $request->vendor_id;
                }

                if ($creditAccountId) {
                    $v2Lines = [];
                    // DEBIT SIDE (Cash/Bank) - From Row Inputs
                    if ($request->row_account_id && $request->amount) {
                        foreach ($request->row_account_id as $idx => $accId) {
                            $amt = (float) ($request->amount[$idx] ?? 0);
                            if ($amt > 0) {
                                $v2Lines[] = [
                                    'account_id' => $accId,
                                    'debit' => $amt,
                                    'credit' => 0,
                                    'narration' => $request->narration_text[$idx] ?? 'Receipt',
                                ];

                                // Cheque Integration for Receipt Voucher
                                $chequeNo = $request->row_cheque_no[$idx] ?? null;
                                $chequeBank = $request->row_cheque_bank[$idx] ?? null;
                                $chequeDate = $request->row_cheque_date[$idx] ?? null;
                                $account = \App\Models\Account::find($accId);
                                $isCheque = !empty($chequeNo) || ($account && stripos($account->title, 'cheque') !== false);

                                if ($isCheque && !empty($chequeNo)) {
                                    \App\Models\Cheque::create([
                                        'cheque_no'    => $chequeNo,
                                        'bank_name'    => $chequeBank ?: 'Customer Cheque',
                                        'cheque_date'  => $chequeDate ?: ($request->receipt_date ?: now()->toDateString()),
                                        'amount'       => $amt,
                                        'customer_id'  => in_array($vType, ['customer', 'walkin']) ? $request->vendor_id : null,
                                        'status'       => 'in_hand',
                                        'note'         => "Receipt Voucher {$rvid}" . ($request->remarks ? " - {$request->remarks}" : ''),
                                        'created_by'   => auth()->id(),
                                    ]);
                                }
                            }
                        }
                    }

                    // CREDIT SIDE (Customer/AR) - Total Amount
                    $totalAmt = (float) $request->total_amount;
                    if ($totalAmt > 0) {
                        $v2Lines[] = [
                            'account_id' => $creditAccountId,
                            'debit' => 0,
                            'credit' => $totalAmt,
                            'narration' => 'Receipt from '.$request->vendor_type,
                        ];
                    }

                    $v2Master = null;
                    if (! empty($v2Lines)) {
                        $v2Master = app(\App\Services\VoucherService::class)->createVoucher([
                            'voucher_type' => 'receipt',
                            'date' => $receiptDate,
                            'status' => 'posted',
                            'party_type' => $partyType,
                            'party_id' => $partyType ? $targetPartyId : null,
                            'remarks' => $request->remarks." (Ref: $rvid)",
                        ], $v2Lines, auth()->id());

                        \Log::info('V2 Voucher Created Successfully.');

                        // ✅ Also update CustomerLedger for correct balance display on form
                        if (($vType == 'customer' || $vType == 'walkin') && $totalAmt > 0 && $targetPartyId > 0) {
                            $latestLedger = CustomerLedger::where('customer_id', $targetPartyId)->latest()->first();
                            $prevBal = $latestLedger ? $latestLedger->closing_balance : (
                                \App\Models\Customer::find($targetPartyId)->opening_balance ?? 0
                            );
                            CustomerLedger::create([
                                'customer_id'      => $targetPartyId,
                                'admin_or_user_id' => auth()->id(),
                                'previous_balance' => $prevBal,
                                'opening_balance'  => 0,
                                'closing_balance'  => $prevBal - $totalAmt, // Payment received → balance reduces
                                'description'      => 'Receipt Voucher '.$rvid,
                            ]);
                        }
                    } else {
                        \Log::warning('V2 Lines Empty. Total Amt: '.$totalAmt);
                    }
                } else {
                    \Log::warning("Credit Account ID missing for type: $vType");
                }
            } catch (\Exception $e) {
                \Log::error('V2 Sync Error: '.$e->getMessage());
                // Silently fail or return error message if preferred, but usually we log.
            }

            DB::commit();

            $targetPrintId = isset($v2Master) && $v2Master ? $v2Master->id : $rec->id;

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Receipt Voucher saved successfully!',
                    'voucher_id' => $targetPrintId,
                    'print_url' => route('print', $targetPrintId),
                    'all_vouchers_url' => route('all_recepit_vochers'),
                ]);
            }

            return redirect()->route('print', $targetPrintId)->with('success', 'Receipt Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function Payment_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Payment voucher')
            ->pluck('narration', 'id');
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank', 'Cheque', 'cheque'])->get();
        // echo"<pre>";
        // print_r($AccountHeads);
        // echo"</pre>";
        // dd();

        // Last RVID nikalna
        $lastVoucher = \App\Models\PaymentVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextPVID = 'PVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.payment_vochers.payment_vouchers', compact('narrations', 'AccountHeads', 'nextPVID'));
    }

    public function store_Pay_vochers(Request $request)
    {
        DB::beginTransaction();
        try {
            $pvid = PaymentVoucher::generateInvoiceNo();
            $narrationIds = [];

            // Narration handling (assuming multiple narrations from table)
            if ($request->narration_id) {
                foreach ($request->narration_id as $index => $narrId) {
                    $manualText = $request->narration_text[$index] ?? null;
                    if (empty($narrId) && ! empty($manualText)) {
                        $new = \App\Models\Narration::create([
                            'expense_head' => 'Payment voucher',
                            'narration' => $manualText,
                        ]);
                        $narrationIds[] = (string) $new->id;
                    } else {
                        $narrationIds[] = (string) $narrId;
                    }
                }
            }

            // In this new design:
            // Header = Source (Account) -> row_account_id (Single)
            // Table = Destination (Party) -> vendor_type[], vendor_id[] (Multiple)

            $receiptDate = !empty($request->receipt_date) ? \Carbon\Carbon::parse($request->receipt_date)->format('Y-m-d') : date('Y-m-d');
            $entryDate = !empty($request->entry_date) ? \Carbon\Carbon::parse($request->entry_date)->format('Y-m-d') : $receiptDate;

            $voucherData = [
                'pvid' => $pvid,
                'receipt_date' => $receiptDate,
                'entry_date' => $entryDate,

                // Store Header Source as single values
                'row_account_head' => $request->header_account_head,
                'row_account_id' => $request->header_account_id,
                'remarks' => $request->remarks,

                // Store Table Destinations as JSON
                'type' => json_encode($request->vendor_type),
                'party_id' => json_encode($request->vendor_id),
                'narration_id' => json_encode($narrationIds),
                'reference_no' => json_encode($request->reference_no),
                'discount_value' => json_encode($request->discount_value),
                'rate' => json_encode($request->rate),
                'amount' => json_encode($request->amount),
                'total_amount' => $request->total_amount,
            ];

            $payment = PaymentVoucher::create($voucherData);

            $totalAmount = (float) $request->total_amount;

            // ✅ V2 VOUCHER INTEGRATION (Primary Logic for printing and GL)
            try {
                \Log::info('V2 Payment Integration Start. Header Account: '.$request->header_account_id);

                $balanceService = app(\App\Services\BalanceService::class);
                $firstRow = null;
                if ($request->vendor_id && count($request->vendor_id) > 0) {
                    $firstRow = [
                        'type' => $request->vendor_type[0] ?? null,
                        'id'   => $request->vendor_id[0] ?? null,
                    ];
                }

                $partyType = null;
                if ($firstRow) {
                    $fType = strtolower($firstRow['type']);
                    if ($fType == 'customer' || $fType == 'walkin') {
                        $partyType = \App\Models\Customer::class;
                    } elseif ($fType == 'vendor') {
                        $partyType = \App\Models\Vendor::class;
                    } elseif ($fType == 'sales_officer') {
                        $partyType = \App\Models\SalesOfficer::class;
                    } else {
                        $partyType = \App\Models\Account::class;
                    }
                }

                $v2Lines = [];
                $adjustBackup = (float) ($request->adjust_backup_amount ?? 0);
                $adjustAnnual = (float) ($request->adjust_annual_amount ?? 0);
                $adjustScheme = (float) ($request->adjust_scheme_amount ?? 0);
                $totalClaimsAdjusted = $adjustBackup + $adjustAnnual + $adjustScheme;

                $netCashPaid = (float) $totalAmount;

                // 1. DEBIT SIDE (AP / AR / Accounts) - Table Destinations
                if ($request->vendor_id) {
                    $claimsApplied = false;
                    foreach ($request->vendor_id as $idx => $partyId) {
                        $type = $request->vendor_type[$idx] ?? null;
                        $amt = isset($request->amount[$idx]) ? (float) $request->amount[$idx] : 0;

                        $claimOffsetForThisRow = 0;
                        if ($type == 'vendor' && !$claimsApplied && $totalClaimsAdjusted > 0) {
                            $claimOffsetForThisRow = $totalClaimsAdjusted;
                            $claimsApplied = true;
                        }

                        // Determine gross amount to debit (Gross Bill cleared):
                        // If unified_create sent explicit gross_bill_amount, use it directly
                        if ($claimOffsetForThisRow > 0 && $request->filled('gross_bill_amount')) {
                            $grossSettled = (float) $request->gross_bill_amount;
                        } elseif ($amt >= $claimOffsetForThisRow && $amt > 0) {
                            // If user entered gross in row ($amt >= $claimOffsetForThisRow and $amt > 0)
                            $grossSettled = $amt;
                        } elseif ($amt > 0 && $netCashPaid > 0) {
                            // User entered net cash in row
                            $grossSettled = $amt + $claimOffsetForThisRow;
                        } elseif ($claimOffsetForThisRow > 0) {
                            // Pure claims adjustment against vendor bill
                            $grossSettled = $claimOffsetForThisRow;
                        } else {
                            $grossSettled = $amt;
                        }

                        if ($grossSettled <= 0) {
                            continue;
                        }

                        $controlAccountId = null;
                        $rowPartyType = null;
                        $rowTypeLower = strtolower((string) $type);
                        if ($rowTypeLower == 'vendor') {
                            $controlAccountId = $balanceService->getAccountsPayableId();
                            $rowPartyType = \App\Models\Vendor::class;
                        } elseif ($rowTypeLower == 'sales_officer') {
                            $expenseHead = AccountHead::firstOrCreate(
                                ['name' => 'Expense'],
                                ['opening_balance' => 0]
                            );
                            $commAccount = Account::firstOrCreate(
                                ['title' => 'Sales Officer Commission', 'head_id' => $expenseHead->id],
                                [
                                    'account_code'    => 'EXP-COMM',
                                    'head_id'         => $expenseHead->id,
                                    'title'           => 'Sales Officer Commission',
                                    'opening_balance' => 0,
                                    'current_balance' => 0,
                                    'type'            => 'Debit',
                                    'status'          => 1,
                                ]
                            );
                            $controlAccountId = $commAccount->id;
                            $rowPartyType = \App\Models\SalesOfficer::class;
                        } elseif ($rowTypeLower == 'customer' || $rowTypeLower == 'walkin') {
                            $controlAccountId = $balanceService->getAccountsReceivableId();
                            $rowPartyType = \App\Models\Customer::class;
                        } else {
                            $controlAccountId = $partyId;
                            $rowPartyType = \App\Models\Account::class;
                        }

                        if ($controlAccountId) {
                            $v2Lines[] = [
                                'account_id' => $controlAccountId,
                                'debit' => $grossSettled,
                                'credit' => 0,
                                'party_type' => $rowPartyType,
                                'party_id' => (int) $partyId,
                                'narration' => ($request->narration_text[$idx] ?? ("Payment to " . $type)) . ($claimOffsetForThisRow > 0 ? " (Includes Rs. {$claimOffsetForThisRow} Claim Offset)" : ""),
                            ];
                        }
                    }
                }

                // 2. CREDIT SIDE (Cash/Bank) - Header Source
                if ($netCashPaid > 0 && $request->header_account_id) {
                    $v2Lines[] = [
                        'account_id' => $request->header_account_id,
                        'debit' => 0,
                        'credit' => $netCashPaid,
                        'narration' => $request->remarks ?: "Payment from Cash/Bank",
                    ];
                }

                // 2b. CREDIT SIDE (Claim Offset) - Balancing Entry if Claims Deducted
                // Claims offset reduces purchase expense / cost of purchases
                if ($totalClaimsAdjusted > 0) {
                    $purchaseExpenseId = $balanceService->getPurchaseExpenseId();
                    $v2Lines[] = [
                        'account_id' => $purchaseExpenseId,
                        'debit' => 0,
                        'credit' => $totalClaimsAdjusted,
                        'narration' => "Vendor Claims Offset (Backup: Rs. {$adjustBackup}, Annual: Rs. {$adjustAnnual}, Scheme: Rs. {$adjustScheme})",
                    ];
                }

                if (! empty($v2Lines)) {
                    app(\App\Services\VoucherService::class)->createVoucher([
                        'voucher_type' => 'payment',
                        'date' => $receiptDate,
                        'status' => 'posted',
                        'party_type' => $partyType,
                        'party_id' => $firstRow ? $firstRow['id'] : null,
                        'remarks' => $request->remarks." (Ref: $pvid)",
                    ], $v2Lines, auth()->id());

                    \Log::info('V2 Payment Voucher Created Successfully.');
                }
            } catch (\Exception $e) {
                DB::rollBack();
                \Log::error('V2 Payment Sync Error: '.$e->getMessage());
                if ($request->ajax() || $request->wantsJson()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Payment Voucher Error: ' . $e->getMessage(),
                    ], 422);
                }
                return back()->with('error', 'Payment Voucher Error: ' . $e->getMessage());
            }

            /**
             * STEP 2: Legacy Table Destinations (Parties) - Update polymorphic ledger balances (Closing balances)
             */
            if ($request->vendor_id) {
                $claimsAppliedLegacy = false;
                foreach ($request->vendor_id as $index => $partyId) {
                    $type = $request->vendor_type[$index] ?? null;
                    $rowAmount = isset($request->amount[$index]) ? (float) $request->amount[$index] : 0;

                    // Check if claim offsets apply to this vendor
                    $claimOffset = 0;
                    if ($type === 'vendor' && !$claimsAppliedLegacy && $totalClaimsAdjusted > 0) {
                        $claimOffset = $totalClaimsAdjusted;
                        $claimsAppliedLegacy = true;

                        if ($adjustBackup > 0) {
                            \App\Models\VendorIncentiveLedger::create([
                                'vendor_id'         => (int) $partyId,
                                'purchase_id'       => null,
                                'type'              => 'backup',
                                'entry_type'        => 'adjusted',
                                'date'              => $receiptDate,
                                'reference_no'      => $pvid,
                                'debit'             => 0,
                                'credit'            => $adjustBackup,
                                'account_id'        => $request->header_account_id,
                                'notes'             => "Backup Claim Offset against Bill via Payment Voucher {$pvid}" . ($request->remarks ? " - {$request->remarks}" : ""),
                                'admin_or_user_id'  => auth()->id() ?? 1,
                            ]);
                        }

                        if ($adjustAnnual > 0) {
                            \App\Models\VendorIncentiveLedger::create([
                                'vendor_id'         => (int) $partyId,
                                'purchase_id'       => null,
                                'type'              => 'annual',
                                'entry_type'        => 'adjusted',
                                'date'              => $receiptDate,
                                'reference_no'      => $pvid,
                                'debit'             => 0,
                                'credit'            => $adjustAnnual,
                                'account_id'        => $request->header_account_id,
                                'notes'             => "Annual Rebate Offset against Bill via Payment Voucher {$pvid}" . ($request->remarks ? " - {$request->remarks}" : ""),
                                'admin_or_user_id'  => auth()->id() ?? 1,
                            ]);
                        }

                        if ($adjustScheme > 0) {
                            \App\Models\VendorIncentiveLedger::create([
                                'vendor_id'         => (int) $partyId,
                                'purchase_id'       => null,
                                'type'              => 'scheme',
                                'entry_type'        => 'adjusted',
                                'date'              => $receiptDate,
                                'reference_no'      => $pvid,
                                'debit'             => 0,
                                'credit'            => $adjustScheme,
                                'account_id'        => $request->header_account_id,
                                'notes'             => "Scheme Discount Offset against Bill via Payment Voucher {$pvid}" . ($request->remarks ? " - {$request->remarks}" : ""),
                                'admin_or_user_id'  => auth()->id() ?? 1,
                            ]);
                        }
                    }

                    if ($rowAmount <= 0 && $claimOffset <= 0) {
                        continue;
                    }

                    if ($type === 'vendor') {
                        $ledger = VendorLedger::where('vendor_id', $partyId)->latest()->first();
                        $bal = $ledger ? $ledger->closing_balance : 0;

                        if ($claimOffset > 0 && $request->filled('gross_bill_amount')) {
                            $totalBillCleared = (float) $request->gross_bill_amount;
                        } elseif ($rowAmount >= $claimOffset && $rowAmount > 0) {
                            $totalBillCleared = $rowAmount;
                        } elseif ($rowAmount > 0 && $totalAmount > 0) {
                            $totalBillCleared = $rowAmount + $claimOffset;
                        } elseif ($claimOffset > 0) {
                            $totalBillCleared = $claimOffset;
                        } else {
                            $totalBillCleared = $rowAmount;
                        }

                        VendorLedger::create([
                            'vendor_id'         => $partyId,
                            'admin_or_user_id'  => auth()->id() ?? 1,
                            'opening_balance'   => 0,
                            'previous_balance'  => $bal,
                            'closing_balance'   => $bal - $totalBillCleared, // ✅ MINUS: payment + claims offset reduces vendor payable
                        ]);

                    } elseif ($type === 'customer' || $type === 'walkin') {
                        $ledger = CustomerLedger::where('customer_id', $partyId)->latest()->first();
                        $bal = $ledger ? $ledger->closing_balance : 0;
                        CustomerLedger::create([
                            'customer_id'      => $partyId,
                            'admin_or_user_id' => auth()->id() ?? 1,
                            'previous_balance' => $bal,
                            'opening_balance'  => 0,
                            'closing_balance'  => $bal + $rowAmount, // ✅ PLUS: paying customer increases customer balance
                        ]);
                    } elseif ($type === 'sales_officer') {
                        \App\Models\SalesOfficerPayout::create([
                            'sales_officer_id'   => (int) $partyId,
                            'payment_voucher_id' => $payment->id,
                            'voucher_no'         => $pvid,
                            'date'               => $receiptDate,
                            'amount'             => $rowAmount,
                            'account_id'         => $request->header_account_id,
                            'narration'          => $request->narration_text[$index] ?? ("Commission payment via Payment Voucher {$pvid}" . ($request->remarks ? " - {$request->remarks}" : "")),
                            'admin_or_user_id'   => auth()->id() ?? 1,
                        ]);
                    } elseif ($type) {
                        // Account ID in table
                        $acc = Account::find($partyId);
                        if ($acc) {
                            $acc->current_balance = $acc->current_balance + $rowAmount;
                            $acc->save();
                        }
                    }
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Payment Voucher saved successfully!',
                    'voucher_id' => $payment->id,
                    'print_url' => route('Paymentprint', $payment->id),
                    'all_vouchers_url' => route('all_Payment_vochers'),
                ]);
            }

            return redirect()->route('all_Payment_vochers')->with('success', 'Payment Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function all_Payment_vochers()
    {
        // V2: Fetch Payment Vouchers only
        $receipts = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
            ->with('party') // Eager load the polymorphic party
            ->orderBy('id', 'DESC')
            ->get();

        foreach ($receipts as $voucher) {
            $typeLabel = '-';
            $partyName = '-';

            if ($voucher->party) {
                // Determine Label from Class Name
                $class = get_class($voucher->party);
                if (str_contains($class, 'Customer')) {
                    $typeLabel = 'Customer';
                    $partyName = $voucher->party->customer_name ?? $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Vendor')) {
                    $typeLabel = 'Vendor';
                    $partyName = $voucher->party->name ?? '-';
                } elseif (str_contains($class, 'Account')) {
                    $typeLabel = 'Account';
                    $partyName = $voucher->party->title ?? '-';
                } else {
                    $typeLabel = class_basename($class);
                    $partyName = $voucher->party->name ?? '-';
                }
            }

            // Attach for View
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;

            // Map fields for View compatibility
            $voucher->pvid = $voucher->voucher_no;
            $voucher->receipt_date = $voucher->date->format('Y-m-d');
            $voucher->entry_date = $voucher->created_at->format('Y-m-d');

            // Fix for view expecting 'amount' field
            if (! isset($voucher->amount)) {
                $voucher->amount = $voucher->total_amount;
            }
        }

        return view('admin_panel.vochers.payment_vochers.all_payment_vochers', compact('receipts'));
    }

    public function Paymentprint($id)
    {
        // 1. Try V2 VoucherMaster First
        $voucherV2 = is_numeric($id) ? \App\Models\VoucherMaster::find($id) : null;
        if (! $voucherV2) {
            $voucherV2 = \App\Models\VoucherMaster::where('voucher_no', $id)
                ->orWhere('remarks', 'like', "%{$id}%")
                ->first();
        }

        if ($voucherV2) {
            // Lazy load relationships
            $voucherV2->load(['details.account', 'party']);

            // -- Adapter for V2 to V1 View --
            $voucher = (object) [
                'pvid' => $voucherV2->voucher_no,
                'receipt_date' => $voucherV2->date->format('Y-m-d'),
                'total_amount' => $voucherV2->amount,
                'remarks' => $voucherV2->remarks,
                'type' => 'unknown', // Default
            ];

            if (! isset($voucher->total_amount)) {
                $voucher->total_amount = $voucherV2->total_amount;
            }

            $rows = [];
            foreach ($voucherV2->details as $detail) {
                // Payment Voucher: Only show CREDIT rows (which account money left from - Cash/Bank)
                // Skip Debit rows (AP/Payable offset) — not useful for print
                if ($voucherV2->voucher_type === 'payment' && $detail->debit > 0) {
                    continue; // Skip Dr side (AP)
                }

                $headName = $detail->account->accountHead->name ?? '-';
                $accName  = $detail->account->title ?? '-';
                $accCode  = $detail->account->account_code ?? '-';

                $rows[] = [
                    'narration'    => $detail->narration,
                    'reference'    => '-',
                    'account_head' => $headName,
                    'account_name' => $accName,
                    'account_code' => $accCode,
                    'amount'       => $detail->credit > 0 ? $detail->credit : $detail->debit,
                ];
            }

            // Party Logic
            $party = $voucherV2->party;
            $previousBalance = 0;

            $vDateStr = $voucherV2->date->format('Y-m-d');
            $firstJeId = \App\Models\JournalEntry::where('source_type', \App\Models\VoucherMaster::class)
                ->where('source_id', $voucherV2->id)
                ->min('id') ?? PHP_INT_MAX;

            if ($party) {
                if ($party instanceof \App\Models\Customer) {
                    $voucher->type = ($party->customer_type == 'Walking Customer') ? 'walkin' : 'customer';

                    $party->name = $party->customer_name;
                    $party->address = $party->address ?? '-';
                    $party->mobile = $party->mobile ?? '-'; // View uses mobile/phone? View uses mobile for customer

                    $jeNet = (float) (\App\Models\JournalEntry::where('party_type', \App\Models\Customer::class)
                        ->where('party_id', $party->id)
                        ->where(function ($q) use ($vDateStr, $firstJeId) {
                            $q->where('entry_date', '<', $vDateStr)
                              ->orWhere(function ($sub) use ($vDateStr, $firstJeId) {
                                  $sub->where('entry_date', '=', $vDateStr)
                                      ->where('id', '<', $firstJeId);
                              });
                        })
                        ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as bal')
                        ->value('bal') ?? 0);
                    $previousBalance = (float) ($party->opening_balance ?? 0) + $jeNet;

                } elseif ($party instanceof \App\Models\Vendor) {
                    $voucher->type = 'vendor';
                    $party->address = $party->address ?? '-';
                    $party->phone = $party->phone ?? '-'; // View uses phone

                    $jeNet = (float) (\App\Models\JournalEntry::where('party_type', \App\Models\Vendor::class)
                        ->where('party_id', $party->id)
                        ->where(function ($q) use ($vDateStr, $firstJeId) {
                            $q->where('entry_date', '<', $vDateStr)
                              ->orWhere(function ($sub) use ($vDateStr, $firstJeId) {
                                  $sub->where('entry_date', '=', $vDateStr)
                                      ->where('id', '<', $firstJeId);
                              });
                        })
                        ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as bal')
                        ->value('bal') ?? 0);
                    $previousBalance = (float) ($party->opening_balance ?? 0) + $jeNet;

                    // If this payment voucher paid multiple vendors/parties, reflect all parties and their combined prior balance
                    $partyEntries = \App\Models\JournalEntry::where('source_type', \App\Models\VoucherMaster::class)
                        ->where('source_id', $voucherV2->id)
                        ->whereNotNull('party_id')
                        ->where('debit', '>', 0)
                        ->get();
                    $uniquePartyIds = $partyEntries->pluck('party_id')->unique();
                    if ($uniquePartyIds->count() > 1) {
                        $partyLabels = [];
                        $combinedPrev = 0.0;
                        foreach ($partyEntries as $pe) {
                            $pModel = class_exists($pe->party_type) ? ($pe->party_type)::find($pe->party_id) : null;
                            $pLabel = $pModel ? ($pModel->name ?? $pModel->customer_name ?? 'Party #' . $pe->party_id) : ('Party #' . $pe->party_id);
                            $partyLabels[] = $pLabel . ' (' . number_format((float)$pe->debit, 2) . ')';
                        }
                        foreach ($uniquePartyIds as $uPid) {
                            $uModel = \App\Models\Vendor::find($uPid);
                            $uJe = (float) (\App\Models\JournalEntry::where('party_type', \App\Models\Vendor::class)
                                ->where('party_id', $uPid)
                                ->where(function ($q) use ($vDateStr, $firstJeId) {
                                    $q->where('entry_date', '<', $vDateStr)
                                      ->orWhere(function ($sub) use ($vDateStr, $firstJeId) {
                                          $sub->where('entry_date', '=', $vDateStr)
                                              ->where('id', '<', $firstJeId);
                                      });
                                })
                                ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as bal')
                                ->value('bal') ?? 0);
                            $combinedPrev += (float) ($uModel->opening_balance ?? 0) + $uJe;
                        }
                        $party->name = implode(', ', $partyLabels);
                        $previousBalance = $combinedPrev;
                    }

                } elseif ($party instanceof \App\Models\SalesOfficer) {
                    $voucher->type = 'sales_officer';
                    $party->name = $party->name;
                    $party->address = 'Sales Officer';
                    $party->phone = $party->mobile ?? '-';
                    $party->mobile = $party->mobile ?? '-';

                    $previousBalance = app(\App\Services\BalanceService::class)->getSalesOfficerBalance($party->id, $voucherV2->date->format('Y-m-d'));
                } elseif ($party instanceof \App\Models\Account) {
                    $voucher->type = '1'; // Numeric triggers Account Block
                    $party->name = $party->title;
                    $party->phone = $party->account_code; // View uses phone
                    $party->head_name = $party->accountHead->name ?? 'Account';

                    $previousBalance = $party->opening_balance;
                }
            }

            return view('admin_panel.vochers.payment_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
        }

        $voucher = is_numeric($id) ? \App\Models\PaymentVoucher::find($id) : null;
        if (! $voucher) {
            $voucher = \App\Models\PaymentVoucher::where('pvid', $id)->first();
        }
        if (! $voucher) {
            abort(404, 'Payment Voucher not found');
        }

        // Decode JSON arrays
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // 🧾 Build detailed rows
        $rows = [];
        foreach ($narrations as $index => $narrId) {
            $narration = DB::table('narrations')->where('id', $narrId)->value('narration');
            $ref = $references[$index] ?? null;
            $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
            $account = DB::table('accounts')->where('id', $accounts[$index] ?? null)->first();
            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $account->title ?? null,
                'account_code' => $account->account_code ?? null,
                'amount' => $amount,
            ];
        }

        // 🧩 Party setup — dynamic based on type
        $party = null;
        $previousBalance = 0;

        // ✅ Account Head type (numeric)
        if (is_numeric($voucher->type)) {
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            $previousBalance = $account->opening_balance ?? 0;

            // ✅ Vendor
        } elseif ($voucher->type === 'vendor') {
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ Customer
        } elseif ($voucher->type === 'customer') {
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('customer_ledgers')
                ->where('customer_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;

            // ✅ Walking customer
        } elseif ($voucher->type === 'walkin') {
            $party = DB::table('customers')
                ->where('id', $voucher->party_id)
                ->where('customer_type', 'Walking Customer')
                ->first();
        }

        return view('admin_panel.vochers.payment_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
    }

    /**
     * Reusable live balance lookup for voucher forms.
     * type: customer | walkin | vendor | account
     * Returns net ledger balance with DR/CR label computed from the actual ledger.
     */
    public function voucherBalance($type, $id)
    {
        $type = strtolower((string) $type);
        $balanceService = app(\App\Services\BalanceService::class);
        $balance = 0.0;
        $label = 'Dr';

        $backupBalance = 0.0;
        $annualBalance = 0.0;
        $schemeBalance = 0.0;

        $isBoth = false;
        $linkedBalance = null;
        $linkedLabel = null;
        $netBalance = null;
        $netLabel = null;
        $netDisplay = null;

        if (in_array($type, ['customer', 'walkin'])) {
            $balance = $balanceService->getCustomerBalance((int) $id);
            $label = $balance >= 0 ? 'Dr' : 'Cr';

            $customer = \App\Models\Customer::find((int) $id);
            $linkedVendorId = $customer ? $customer->linked_vendor_id : null;
            if (! $linkedVendorId && $customer) {
                $linkedVendor = \App\Models\Vendor::where('linked_customer_id', $customer->id)->first();
                $linkedVendorId = $linkedVendor ? $linkedVendor->id : null;
            }
            if ($customer && (($customer->party_type ?? '') === 'both' || $linkedVendorId)) {
                $isBoth = true;
                if ($linkedVendorId) {
                    $linkedBalance = (float) $balanceService->getVendorBalance((int) $linkedVendorId);
                    $linkedLabel = $linkedBalance >= 0 ? 'Cr' : 'Dr';
                    $net = $balance - $linkedBalance;
                    $netBalance = round($net, 2);
                    $netZero = abs($net) < 0.005;
                    $netLabel = $netZero ? '' : ($net >= 0 ? 'Dr' : 'Cr');
                    $netDisplay = $netZero ? 'Rs. 0' : 'Rs. '.number_format(abs($net), 2).' '.$netLabel;
                }
            }
        } elseif ($type === 'vendor') {
            $balance = $balanceService->getVendorBalance((int) $id);
            $label = $balance >= 0 ? 'Cr' : 'Dr';
            $backupBalance = (float) $balanceService->getVendorIncentiveBalance((int) $id, 'backup');
            $annualBalance = (float) $balanceService->getVendorIncentiveBalance((int) $id, 'annual');
            $schemeBalance = (float) $balanceService->getVendorIncentiveBalance((int) $id, 'scheme');

            $vendor = \App\Models\Vendor::find((int) $id);
            $linkedCustomerId = $vendor ? $vendor->linked_customer_id : null;
            if (! $linkedCustomerId && $vendor) {
                $linkedCustomer = \App\Models\Customer::where('linked_vendor_id', $vendor->id)->first();
                $linkedCustomerId = $linkedCustomer ? $linkedCustomer->id : null;
            }
            if ($vendor && (($vendor->party_type ?? '') === 'both' || $linkedCustomerId)) {
                $isBoth = true;
                if ($linkedCustomerId) {
                    $linkedBalance = (float) $balanceService->getCustomerBalance((int) $linkedCustomerId);
                    $linkedLabel = $linkedBalance >= 0 ? 'Dr' : 'Cr';
                    $net = $linkedBalance - $balance;
                    $netBalance = round($net, 2);
                    $netZero = abs($net) < 0.005;
                    $netLabel = $netZero ? '' : ($net >= 0 ? 'Dr' : 'Cr');
                    $netDisplay = $netZero ? 'Rs. 0' : 'Rs. '.number_format(abs($net), 2).' '.$netLabel;
                }
            }
        } else {
            // Cash / Bank / any control account
            $balance = $balanceService->getAccountBalance((int) $id);
            $label = $balance >= 0 ? 'Dr' : 'Cr';
        }

        $zero = abs($balance) < 0.005;
        $display = $zero
            ? 'Rs. 0'
            : 'Rs. '.number_format(abs($balance), 2).' '.$label;

        return response()->json([
            'balance'        => round($balance, 2),
            'label'          => $zero ? '' : $label,
            'display'        => $display,
            'type'           => $type,
            'id'             => (int) $id,
            'is_both'        => $isBoth,
            'linked_balance' => $linkedBalance !== null ? round($linkedBalance, 2) : null,
            'linked_label'   => $linkedLabel,
            'net_balance'    => $netBalance,
            'net_label'      => $netLabel,
            'net_display'    => $netDisplay,
            'backup_balance' => round($backupBalance, 2),
            'annual_balance' => round($annualBalance, 2),
            'scheme_balance' => round($schemeBalance, 2),
        ]);
    }

    public function partyList(Request $request)
    {
        $type = $request->type ?? 'customer';
        $search = $request->search ?? $request->q ?? '';
        $data = [];

        try {
            $balanceService = app(\App\Services\BalanceService::class);

            if ($type == 'vendor') {
                $query = \Illuminate\Support\Facades\DB::table('vendors')
                    ->select('id', 'name', 'phone as mobile', 'address', 'opening_balance');

                if ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('name', 'like', "%{$search}%")
                          ->orWhere('phone', 'like', "%{$search}%");
                    });
                }

                $vendors = $query->orderBy('name')->get();
                foreach ($vendors as $vendor) {
                    $vendor->closing_balance = $balanceService->getVendorBalance($vendor->id);
                    $bal = number_format(abs($vendor->closing_balance), 0);
                    $lbl = $vendor->closing_balance >= 0 ? 'Cr' : 'Dr';
                    $vendor->customer_name = $vendor->name;
                    $vendor->text = $vendor->name . " (Bal: {$bal} {$lbl})";
                    $data[] = $vendor;
                }
            } elseif ($type == 'customer' || $type == 'walkin') {
                $query = \App\Models\Customer::query();

                if ($type == 'walkin') {
                    $query->where('customer_type', 'Walking Customer');
                }

                if ($search) {
                    $query->where(function ($q) use ($search) {
                        $q->where('customer_name', 'like', "%{$search}%")
                          ->orWhere('customer_id',   'like', "%{$search}%")
                          ->orWhere('mobile',        'like', "%{$search}%");
                    });
                }

                $customers = $query->orderBy('customer_name')
                    ->get(['id', 'customer_id', 'customer_name', 'mobile', 'address', 'status', 'opening_balance']);

                foreach ($customers as $customer) {
                    $customer->closing_balance = $balanceService->getCustomerBalance($customer->id);
                    $bal = number_format(abs($customer->closing_balance), 0);
                    $lbl = $customer->closing_balance >= 0 ? 'Dr' : 'Cr';
                    
                    $customer->text = ($customer->customer_id ? $customer->customer_id . ' — ' : '') . $customer->customer_name . " (Bal: {$bal} {$lbl})";
                    $customer->name = $customer->customer_name;
                    $customer->remarks = $customer->status;
                    $data[] = $customer;
                }
            } elseif ($type == 'sales_officer') {
                $query = \App\Models\SalesOfficer::query();
                if ($search) {
                    $query->where('name', 'like', "%{$search}%")
                          ->orWhere('mobile', 'like', "%{$search}%");
                }
                $officers = $query->orderBy('name')->get();
                foreach ($officers as $so) {
                    $earned = $balanceService->getSalesOfficerCommissionEarned($so->id);
                    $paid = $balanceService->getSalesOfficerCommissionPaid($so->id);
                    $bal = round($earned - $paid, 2);
                    $balFmt = number_format(abs($bal), 2);
                    $lbl = $bal >= 0 ? 'Cr' : 'Dr';

                    $so->closing_balance = $bal;
                    $so->customer_name = $so->name;
                    $so->mobile = $so->mobile ?? '-';
                    $so->address = 'Sales Officer';
                    $so->text = "{$so->name} (Comm Payable: Rs. {$balFmt} {$lbl})";
                    $data[] = $so;
                }
            } elseif (is_numeric($type)) {
                $query = \App\Models\Account::where('account_head_id', $type);
                if ($search) {
                    $query->where(function($q) use ($search) {
                        $q->where('title', 'like', "%{$search}%")
                          ->orWhere('account_code', 'like', "%{$search}%");
                    });
                }
                $accounts = $query->orderBy('title')->get();
                foreach ($accounts as $acc) {
                    $acc->closing_balance = $acc->current_balance ?? 0;
                    $acc->mobile = $acc->account_code;
                    $acc->name = $acc->title;
                    $acc->customer_name = $acc->title;
                    $acc->text = $acc->title . " [{$acc->account_code}]";
                    $data[] = $acc;
                }
            }
        } catch (\Exception $e) {
            \Log::error('Party List Error: '.$e->getMessage());

            return response()->json([]);
        }

        return response()->json($data);
    }

    public function expense_vochers()
    {
        $narrations = \App\Models\Narration::where('expense_head', 'Expense voucher')
            ->pluck('narration', 'id');
        $expenseCategories = \App\Models\ExpenseCategory::orderBy('name')->get();
        $AccountHeads = AccountHead::whereIn('name', ['Cash', 'bank', 'cash', 'Bank', 'Cheque', 'cheque'])->get();

        // Last RVID nikalna
        $lastVoucher = \App\Models\ExpenseVoucher::latest('id')->first();

        // Next ID generate karna
        $nextId = $lastVoucher ? $lastVoucher->id + 1 : 1;
        $nextRvid = 'EVID-'.str_pad($nextId, 3, '0', STR_PAD_LEFT);

        return view('admin_panel.vochers.expense_vochers.expense_vouchers', compact('narrations', 'expenseCategories', 'AccountHeads', 'nextRvid'));
    }

    public function store_expense_vochers(Request $request)
    {
        DB::beginTransaction();
        try {
            $evid = ExpenseVoucher::generateInvoiceNo();
            $entryDate = !empty($request->entry_date) 
                ? \Carbon\Carbon::parse($request->entry_date)->format('Y-m-d') 
                : date('Y-m-d');

            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            $rawCategories = $request->row_account_id ?? [];
            $rawAmounts = $request->amount ?? [];
            $rawNarrations = $request->narration_text ?? [];

            $validCategories = [];
            $validAmounts = [];
            $validNarrationIds = [];

            foreach ($rawCategories as $index => $catId) {
                $rowAmount = isset($rawAmounts[$index]) ? (float) $rawAmounts[$index] : 0;
                if (!empty($catId) && $rowAmount > 0) {
                    $validCategories[] = (string) $catId;
                    $validAmounts[] = $rowAmount;

                    $manualText = $rawNarrations[$index] ?? null;
                    if (!empty($manualText)) {
                        $newNarr = \App\Models\Narration::create([
                            'expense_head' => 'Expense voucher',
                            'narration' => $manualText,
                        ]);
                        $validNarrationIds[] = (string) $newNarr->id;
                    } else {
                        $validNarrationIds[] = "";
                    }
                }
            }

            if (empty($validCategories)) {
                throw new \Exception('Please enter at least one valid expense category with an amount greater than 0.');
            }

            $totalAmount = array_sum($validAmounts);

            $voucherData = [
                'evid' => $evid,
                'entry_date' => $entryDate,
                'type' => $request->vendor_type,
                'party_id' => $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,
                'reference_no' => $request->ref_no_header,
                'narration_id' => json_encode($validNarrationIds),
                'row_account_head' => json_encode(array_fill(0, count($validCategories), "0")),
                'row_account_id' => json_encode($validCategories),
                'amount' => json_encode($validAmounts),
                'total_amount' => $totalAmount,
            ];

            $expense = ExpenseVoucher::create($voucherData);

            // STEP 1: DEBIT SIDE (Expense Categories)
            $expenseHead = AccountHead::firstOrCreate(
                ['name' => 'Expense'],
                ['opening_balance' => 0]
            );

            foreach ($validCategories as $index => $accId) {
                $rowAmount = $validAmounts[$index];
                $cat = DB::table('expense_categories')->find($accId);
                $catName = $cat ? $cat->name : 'General Expense';

                $categoryAccount = Account::firstOrCreate(
                    ['title' => $catName, 'head_id' => $expenseHead->id],
                    [
                        'account_code' => $cat && !empty($cat->code) ? $cat->code : 'EXP-' . str_pad($accId, 3, '0', STR_PAD_LEFT),
                        'head_id' => $expenseHead->id,
                        'title' => $catName,
                        'opening_balance' => 0,
                        'current_balance' => 0,
                        'type' => 'Debit',
                        'status' => 1
                    ]
                );

                $journalService->recordEntry(
                    $expense,
                    $categoryAccount->id,
                    $rowAmount, // Debit Expense
                    0, // Credit
                    "Expense Voucher #$evid ($catName)",
                    $entryDate
                );
            }

            // STEP 2: CREDIT SIDE (Single Entry for Cash/Bank/Party)
            if ($request->vendor_type === 'vendor') {
                $vendor = \App\Models\Vendor::find($request->vendor_id);
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsPayableId(),
                    0, // Debit
                    $totalAmount, // Credit
                    "Expense Voucher #$evid",
                    $entryDate,
                    $vendor
                );
            } elseif ($request->vendor_type === 'customer') {
                $customer = \App\Models\Customer::find($request->vendor_id);
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsReceivableId(),
                    0, // Debit
                    $totalAmount, // Credit
                    "Expense Voucher #$evid",
                    $entryDate,
                    $customer
                );

                $latestLedger = CustomerLedger::where('customer_id', $request->vendor_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : ($customer->opening_balance ?? 0);
                CustomerLedger::create([
                    'customer_id' => $request->vendor_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance' => 0,
                    'closing_balance' => $prevBal - $totalAmount,
                    'description' => "Expense Voucher #$evid",
                ]);
            } else {
                $account = Account::find($request->vendor_id);
                if ($account) {
                    $journalService->recordEntry(
                        $expense,
                        $account->id,
                        0, // Debit
                        $totalAmount, // Credit
                        "Expense Voucher #$evid",
                        $entryDate
                    );
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Expense Voucher saved successfully!',
                    'voucher_id' => $expense->id,
                    'print_url' => route('expenseprint', $expense->id),
                    'all_vouchers_url' => route('all_expense_vochers'),
                ]);
            }

            return redirect()->route('all_expense_vochers')->with('success', 'Expense Voucher saved successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function editExpenseVoucher($id)
    {
        $voucher = ExpenseVoucher::findOrFail($id);
        $expenseCategories = DB::table('expense_categories')->get();
        $narrations = \App\Models\Narration::all();
        $AccountHeads = AccountHead::all();

        // Decode stored fields
        $accountIds = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];
        $narrationIds = json_decode($voucher->narration_id, true) ?? [];

        $rows = [];
        foreach ($accountIds as $index => $accId) {
            $narrId = $narrationIds[$index] ?? null;
            $narrText = '';
            if ($narrId) {
                $narrText = DB::table('narrations')->where('id', $narrId)->value('narration') ?? '';
            }
            $rows[] = [
                'category_id' => $accId,
                'amount' => $amounts[$index] ?? 0,
                'narration_id' => $narrId,
                'narration_text' => $narrText,
            ];
        }

        return view('admin_panel.vochers.expense_vochers.edit_expense_voucher', compact('voucher', 'expenseCategories', 'narrations', 'AccountHeads', 'rows'));
    }

    public function updateExpenseVoucher(Request $request, $id)
    {
        DB::beginTransaction();
        try {
            $expense = ExpenseVoucher::findOrFail($id);
            $evid = $expense->evid;

            $journalService = app(\App\Services\JournalEntryService::class);
            $balanceService = app(\App\Services\BalanceService::class);

            // 1. REVERSE PREVIOUS JOURNAL ENTRIES (restores account balances)
            $journalService->reverseEntriesForSource($expense);

            // Revert customer ledger if affected
            if ($expense->type === 'customer' && $expense->party_id) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $expense->party_id)
                        ->where('description', 'like', "%{$evid}%")
                        ->delete();
                }
            }

            // 2. PARSE AND SANITIZE NEW DATA
            $entryDate = !empty($request->entry_date) 
                ? \Carbon\Carbon::parse($request->entry_date)->format('Y-m-d') 
                : date('Y-m-d');

            $rawCategories = $request->row_account_id ?? [];
            $rawAmounts = $request->amount ?? [];
            $rawNarrations = $request->narration_text ?? [];

            $validCategories = [];
            $validAmounts = [];
            $validNarrationIds = [];

            foreach ($rawCategories as $index => $catId) {
                $rowAmount = isset($rawAmounts[$index]) ? (float) $rawAmounts[$index] : 0;
                if (!empty($catId) && $rowAmount > 0) {
                    $validCategories[] = (string) $catId;
                    $validAmounts[] = $rowAmount;

                    $manualText = $rawNarrations[$index] ?? null;
                    if (!empty($manualText)) {
                        $newNarr = \App\Models\Narration::create([
                            'expense_head' => 'Expense voucher',
                            'narration' => $manualText,
                        ]);
                        $validNarrationIds[] = (string) $newNarr->id;
                    } else {
                        $validNarrationIds[] = "";
                    }
                }
            }

            if (empty($validCategories)) {
                throw new \Exception('Please enter at least one valid expense category with an amount greater than 0.');
            }

            $totalAmount = array_sum($validAmounts);

            // 3. UPDATE VOUCHER DATA
            $voucherData = [
                'entry_date' => $entryDate,
                'type' => $request->vendor_type,
                'party_id' => $request->vendor_id,
                'tel' => $request->tel,
                'remarks' => $request->remarks,
                'reference_no' => $request->ref_no_header,
                'narration_id' => json_encode($validNarrationIds),
                'row_account_head' => json_encode(array_fill(0, count($validCategories), "0")),
                'row_account_id' => json_encode($validCategories),
                'amount' => json_encode($validAmounts),
                'total_amount' => $totalAmount,
            ];

            $expense->update($voucherData);

            // 4. POST BALANCED DOUBLE ENTRY
            $expenseHead = AccountHead::firstOrCreate(
                ['name' => 'Expense'],
                ['opening_balance' => 0]
            );

            // DEBIT SIDE: Each Expense Category
            foreach ($validCategories as $index => $accId) {
                $rowAmount = $validAmounts[$index];
                $cat = DB::table('expense_categories')->find($accId);
                $catName = $cat ? $cat->name : 'General Expense';

                $categoryAccount = Account::firstOrCreate(
                    ['title' => $catName, 'head_id' => $expenseHead->id],
                    [
                        'account_code' => $cat && !empty($cat->code) ? $cat->code : 'EXP-' . str_pad($accId, 3, '0', STR_PAD_LEFT),
                        'head_id' => $expenseHead->id,
                        'title' => $catName,
                        'opening_balance' => 0,
                        'current_balance' => 0,
                        'type' => 'Debit',
                        'status' => 1
                    ]
                );

                $journalService->recordEntry(
                    $expense,
                    $categoryAccount->id,
                    $rowAmount, // Debit
                    0, // Credit
                    "Expense Voucher #$evid ($catName)",
                    $entryDate
                );
            }

            // CREDIT SIDE: Single Total Entry
            if ($request->vendor_type === 'vendor') {
                $vendor = \App\Models\Vendor::find($request->vendor_id);
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsPayableId(),
                    0, // Debit
                    $totalAmount, // Credit
                    "Expense Voucher #$evid",
                    $entryDate,
                    $vendor
                );
            } elseif ($request->vendor_type === 'customer') {
                $customer = \App\Models\Customer::find($request->vendor_id);
                $journalService->recordEntry(
                    $expense,
                    $balanceService->getAccountsReceivableId(),
                    0, // Debit
                    $totalAmount, // Credit
                    "Expense Voucher #$evid",
                    $entryDate,
                    $customer
                );

                $latestLedger = CustomerLedger::where('customer_id', $request->vendor_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : ($customer->opening_balance ?? 0);
                CustomerLedger::create([
                    'customer_id' => $request->vendor_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance' => 0,
                    'closing_balance' => $prevBal - $totalAmount,
                    'description' => "Expense Voucher #$evid",
                ]);
            } else {
                $account = Account::find($request->vendor_id);
                if ($account) {
                    $journalService->recordEntry(
                        $expense,
                        $account->id,
                        0, // Debit
                        $totalAmount, // Credit
                        "Expense Voucher #$evid",
                        $entryDate
                    );
                }
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Expense Voucher updated successfully!',
                    'voucher_id' => $expense->id,
                    'print_url' => route('expenseprint', $expense->id),
                    'all_vouchers_url' => route('all_expense_vochers'),
                ]);
            }

            return redirect()->route('all_expense_vochers')->with('success', 'Expense Voucher updated successfully!');
        } catch (\Exception $e) {
            DB::rollBack();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            return back()->with('error', $e->getMessage());
        }
    }

    public function all_expense_vochers()
    {
        $receipts = \App\Models\ExpenseVoucher::orderBy('id', 'DESC')->get();

        foreach ($receipts as $voucher) {
            $partyName = '-';
            $typeLabel = '-';

            // 🧩 If type is numeric → Account Head / Account
            if (is_numeric($voucher->type)) {
                $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
                $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

                $typeLabel = $accountHead->name ?? 'Account';
                $partyName = $account->title ?? '-';
            } elseif ($voucher->type === 'vendor') {
                $vendor = DB::table('vendors')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Vendor';
                $partyName = $vendor->name ?? '-';
            } elseif ($voucher->type === 'customer') {
                $customer = DB::table('customers')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Customer';
                $partyName = $customer->customer_name ?? '-';
            } elseif ($voucher->type === 'walkin') {
                $walkin = DB::table('customers')
                    ->where('id', $voucher->party_id)
                    ->where('customer_type', 'Walking Customer')
                    ->first();
                $typeLabel = 'Walk-in';
                $partyName = $walkin->customer_name ?? '-';
            } else {
                $account = DB::table('accounts')->where('id', $voucher->party_id)->first();
                $typeLabel = 'Account';
                $partyName = $account->title ?? '-';
            }

            // 🔗 Attach extra fields for Blade
            $voucher->type_label = $typeLabel;
            $voucher->party_name = $partyName;
        }

        return view('admin_panel.vochers.expense_vochers.all_expense_vochers', compact('receipts'));
    }

    public function expenseprint($id)
    {
        $voucher = \App\Models\ExpenseVoucher::findOrFail($id);

        // Decode JSON arrays safely
        $narrations = json_decode($voucher->narration_id, true) ?? [];
        $references = json_decode($voucher->reference_no, true) ?? [];
        $accountHeads = json_decode($voucher->row_account_head, true) ?? [];
        $accounts = json_decode($voucher->row_account_id, true) ?? [];
        $amounts = json_decode($voucher->amount, true) ?? [];

        // 🧾 Prepare detailed rows
        $rows = [];
        $loopItems = !empty($accounts) ? $accounts : (!empty($amounts) ? $amounts : $narrations);
        foreach ($loopItems as $index => $accId) {
            $narrId = $narrations[$index] ?? null;
            $narration = $narrId ? DB::table('narrations')->where('id', $narrId)->value('narration') : null;
            $ref = $references[$index] ?? null;

            // Check if it is a new custom category or a legacy account
            $accId = $accounts[$index] ?? null;
            $expenseCategory = DB::table('expense_categories')->where('id', $accId)->first();
            if ($expenseCategory) {
                $accountHead = 'Expense Category';
                $accountName = $expenseCategory->name;
                $accountCode = $expenseCategory->code;
            } else {
                $accountHead = DB::table('account_heads')->where('id', $accountHeads[$index] ?? null)->value('name');
                $account = DB::table('accounts')->where('id', $accId)->first();
                $accountName = $account->title ?? null;
                $accountCode = $account->account_code ?? null;
            }

            $amount = (float) ($amounts[$index] ?? 0);

            $rows[] = [
                'narration' => $narration,
                'reference' => $ref,
                'account_head' => $accountHead,
                'account_name' => $accountName,
                'account_code' => $accountCode,
                'amount' => $amount,
            ];
        }

        // 🧩 Party Setup Based on Type
        $party = null;
        $previousBalance = 0;

        if (is_numeric($voucher->type)) {
            // ✅ Account Head type (numeric)
            $accountHead = DB::table('account_heads')->where('id', $voucher->type)->first();
            $account = DB::table('accounts')->where('id', $voucher->party_id)->first();

            if ($account) {
                $party = (object) [
                    'name' => $account->title ?? '—',
                    'address' => '—',
                    'phone' => $account->account_code ?? '—',
                    'head_name' => $accountHead->name ?? '—',
                ];
            }

            $previousBalance = $account->opening_balance ?? 0;
        } elseif ($voucher->type === 'vendor') {
            // ✅ Vendor Type
            $party = DB::table('vendors')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('vendor_ledgers')
                ->where('vendor_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;
        } elseif ($voucher->type === 'customer') {
            // ✅ Customer Type
            $party = DB::table('customers')->where('id', $voucher->party_id)->first();
            $previousBalance = DB::table('customer_ledgers')
                ->where('customer_id', $voucher->party_id)
                ->orderByDesc('id')
                ->value('closing_balance') ?? 0;
        } elseif ($voucher->type === 'walkin') {
            // ✅ Walking Customer
            $party = DB::table('customers')
                ->where('id', $voucher->party_id)
                ->where('customer_type', 'Walking Customer')
                ->first();
        }

        return view('admin_panel.vochers.expense_vochers.print', compact('voucher', 'rows', 'party', 'previousBalance'));
    }

    public function fetchReceiptVouchers(Request $request)
    {

        // Fetch all accounts for the dropdown
        $accounts = \Illuminate\Support\Facades\DB::table('accounts')
            ->select('id', 'title', 'head_id')
            ->orderBy('title')
            ->get()
            ->map(function ($account) {
                // Get account head name
                $headName = \Illuminate\Support\Facades\DB::table('account_heads')
                    ->where('id', $account->head_id)
                    ->value('name');

                return [
                    'id' => $account->id,
                    'title' => $account->title,
                    'head_name' => $headName,
                    'display_name' => ($headName ? $headName.' - ' : '').$account->title,
                ];
            });

        return response()->json([
            'accounts' => $accounts,
        ]);
    }

    public function destroyReceiptVoucher($id)
    {
        DB::beginTransaction();
        try {
            // 1. Try finding V2 VoucherMaster
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                ->first();

            $legacyRec = null;
            if ($voucherMaster) {
                // Find matching legacy ReceiptsVoucher if exists
                $legacyRec = ReceiptsVoucher::where('rvid', $voucherMaster->voucher_no)
                    ->orWhere('remarks', 'like', "%{$voucherMaster->voucher_no}%")
                    ->first();
                if (!$legacyRec && preg_match('/Ref:\s*([^)]+)/', $voucherMaster->remarks ?? '', $m)) {
                    $legacyRec = ReceiptsVoucher::where('rvid', trim($m[1]))->first();
                }
            } else {
                // Check if $id is from legacy ReceiptsVoucher
                $legacyRec = ReceiptsVoucher::find($id);
                if ($legacyRec) {
                    $voucherMaster = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_RECEIPT)
                        ->where(function($q) use ($legacyRec) {
                            $q->where('voucher_no', $legacyRec->rvid)
                              ->orWhere('remarks', 'like', "%{$legacyRec->rvid}%");
                        })
                        ->first();
                }
            }

            if (!$voucherMaster && !$legacyRec) {
                return back()->with('error', 'Receipt Voucher not found.');
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            if ($voucherMaster) {
                // Reverse Journal Entries and update Account Balances
                $journalService->reverseEntriesForSource($voucherMaster);

                // Delete Details
                $voucherMaster->details()->delete();

                // Delete linked customer ledger entry if any
                $partyId = $voucherMaster->party_id;
                $vNo = $voucherMaster->voucher_no;
                if ($partyId && \Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $partyId)
                        ->where(function($q) use ($vNo, $legacyRec) {
                            $q->where('description', 'like', "%{$vNo}%");
                            if ($legacyRec && $legacyRec->rvid) {
                                $q->orWhere('description', 'like', "%{$legacyRec->rvid}%");
                            }
                        })->delete();
                }

                $voucherMaster->delete();
            }

            if ($legacyRec) {
                $journalService->reverseEntriesForSource($legacyRec);
                $legacyRec->delete();
            }

            // Clean up linked in-hand cheques for this voucher
            if ($legacyRec && !empty($legacyRec->rvid)) {
                \App\Models\Cheque::where('note', 'like', "%{$legacyRec->rvid}%")->where('status', 'in_hand')->delete();
            }
            if ($voucherMaster && !empty($voucherMaster->voucher_no)) {
                \App\Models\Cheque::where('note', 'like', "%{$voucherMaster->voucher_no}%")->where('status', 'in_hand')->delete();
            }

            DB::commit();

            return back()->with('success', 'Receipt Voucher deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Receipt Voucher Delete Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to delete Receipt Voucher: ' . $e->getMessage());
        }
    }

    public function destroyPaymentVoucher($id)
    {
        DB::beginTransaction();
        try {
            // 1. Try finding V2 VoucherMaster
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                ->first();

            $legacyPayment = null;
            if ($voucherMaster) {
                $legacyPayment = PaymentVoucher::where('pvid', $voucherMaster->voucher_no)
                    ->orWhere('remarks', 'like', "%{$voucherMaster->voucher_no}%")
                    ->first();
                if (!$legacyPayment && preg_match('/Ref:\s*([^)]+)/', $voucherMaster->remarks ?? '', $m)) {
                    $legacyPayment = PaymentVoucher::where('pvid', trim($m[1]))->first();
                }
            } else {
                $legacyPayment = PaymentVoucher::find($id);
                if ($legacyPayment) {
                    $voucherMaster = \App\Models\VoucherMaster::where('voucher_type', \App\Models\VoucherMaster::TYPE_PAYMENT)
                        ->where(function($q) use ($legacyPayment) {
                            $q->where('voucher_no', $legacyPayment->pvid)
                              ->orWhere('remarks', 'like', "%{$legacyPayment->pvid}%");
                        })
                        ->first();
                }
            }

            if (!$voucherMaster && !$legacyPayment) {
                return back()->with('error', 'Payment Voucher not found.');
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            if ($voucherMaster) {
                // Reverse Journal Entries and update Account Balances
                $journalService->reverseEntriesForSource($voucherMaster);

                // Delete Details
                $voucherMaster->details()->delete();

                // Clean up customer ledger entries if applicable
                $partyId = $voucherMaster->party_id;
                $vNo = $voucherMaster->voucher_no;
                if ($partyId && \Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $partyId)
                        ->where(function($q) use ($vNo, $legacyPayment) {
                            $q->where('description', 'like', "%{$vNo}%");
                            if ($legacyPayment && $legacyPayment->pvid) {
                                $q->orWhere('description', 'like', "%{$legacyPayment->pvid}%");
                            }
                        })->delete();
                }

                $voucherMaster->delete();
            }

            if ($legacyPayment) {
                \App\Models\SalesOfficerPayout::where('payment_voucher_id', $legacyPayment->id)
                    ->orWhere('voucher_no', $legacyPayment->pvid)
                    ->delete();
                if ($legacyPayment->pvid) {
                    \App\Models\VendorIncentiveLedger::where('reference_no', $legacyPayment->pvid)->delete();
                }
                $journalService->reverseEntriesForSource($legacyPayment);
                $legacyPayment->delete();
            }
            if ($voucherMaster && !empty($voucherMaster->voucher_no)) {
                \App\Models\SalesOfficerPayout::where('voucher_no', $voucherMaster->voucher_no)->delete();
                \App\Models\VendorIncentiveLedger::where('reference_no', $voucherMaster->voucher_no)->delete();
            }

            DB::commit();

            return back()->with('success', 'Payment Voucher deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Payment Voucher Delete Error: ' . $e->getMessage());
            return back()->with('error', 'Failed to delete Payment Voucher: ' . $e->getMessage());
        }
    }

    public function destroyExpenseVoucher($id)
    {
        DB::beginTransaction();
        try {
            $expense = ExpenseVoucher::find($id);

            if (!$expense) {
                return back()->with('error', 'Expense Voucher not found.');
            }

            $journalService = app(\App\Services\JournalEntryService::class);

            // 1. Reverse all journal entries (this restores cash/bank/general expense account balances)
            $journalService->reverseEntriesForSource($expense);

            // 2. Revert customer ledger if affected
            $evid = $expense->evid;
            if ($expense->type === 'customer' && $expense->party_id) {
                if (\Illuminate\Support\Facades\Schema::hasColumn('customer_ledgers', 'description')) {
                    CustomerLedger::where('customer_id', $expense->party_id)
                        ->where('description', 'like', "%{$evid}%")
                        ->delete();
                }
            }

            // 3. Delete expense voucher
            $expense->delete();

            DB::commit();

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Expense Voucher deleted successfully.']);
            }
            return back()->with('success', 'Expense Voucher deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Expense Voucher Delete Error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Failed to delete Expense Voucher: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Failed to delete Expense Voucher: ' . $e->getMessage());
        }
    }

    /**
     * Store Party-to-Party Transfer Voucher
     */
    public function store_party_transfer(Request $request)
    {
        $request->validate([
            'transfer_date' => 'required|date',
            'source_party_type' => 'required|in:customer,vendor',
            'source_party_id' => 'required',
            'destination_party_type' => 'required|in:customer,vendor',
            'destination_party_id' => 'required',
            'amount' => 'required|numeric|min:0.01',
            'remarks' => 'nullable|string',
        ]);

        if ($request->source_party_type === $request->destination_party_type && $request->source_party_id == $request->destination_party_id) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Source party and Destination party cannot be the same.',
                ], 422);
            }
            return back()->with('error', 'Source party and Destination party cannot be the same.');
        }

        DB::beginTransaction();
        try {
            $amount = (float) $request->amount;
            $date = $request->transfer_date;
            $remarks = $request->remarks;

            // Generate TVID
            $lastTv = \App\Models\VoucherMaster::where('voucher_no', 'like', 'TVID-%')
                ->orWhere('voucher_type', 'journal')
                ->latest('id')
                ->first();
            $nextNum = $lastTv ? ($lastTv->id + 1) : 1;
            $tvid = 'TVID-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

            // Fetch Party Models & Names
            $srcPartyModel = null;
            $sourceName = '';
            if ($request->source_party_type === 'customer') {
                $srcPartyModel = Customer::find($request->source_party_id);
                $sourceName = $srcPartyModel ? $srcPartyModel->customer_name : 'Customer #' . $request->source_party_id;
            } else {
                $srcPartyModel = \App\Models\Vendor::find($request->source_party_id);
                $sourceName = $srcPartyModel ? $srcPartyModel->name : 'Vendor #' . $request->source_party_id;
            }

            $dstPartyModel = null;
            $destName = '';
            if ($request->destination_party_type === 'customer') {
                $dstPartyModel = Customer::find($request->destination_party_id);
                $destName = $dstPartyModel ? $dstPartyModel->customer_name : 'Customer #' . $request->destination_party_id;
            } else {
                $dstPartyModel = \App\Models\Vendor::find($request->destination_party_id);
                $destName = $dstPartyModel ? $dstPartyModel->name : 'Vendor #' . $request->destination_party_id;
            }

            $balanceService = app(\App\Services\BalanceService::class);
            $journalService = app(\App\Services\JournalEntryService::class);
            $arId = $balanceService->getAccountsReceivableId();
            $apId = $balanceService->getAccountsPayableId();

            $isSrcCust = ($request->source_party_type === 'customer');
            $isDstCust = ($request->destination_party_type === 'customer');
            $isSameSide = ($isSrcCust === $isDstCust);

            // Double-entry sides:
            // Customer Source -> Cr AR; Vendor Source -> Dr AP
            // Same-side Dest -> opposite of Source; Cross-side Dest (C<->V offset) -> both parties reduce (Dr AP / Cr AR)
            $srcDebit  = $isSrcCust ? 0.0 : $amount;
            $srcCredit = $isSrcCust ? $amount : 0.0;
            $dstDebit  = $srcCredit;
            $dstCredit = $srcDebit;

            // 1. Source Party Ledger (Always decreases source balance)
            if ($isSrcCust) {
                $latestLedger = CustomerLedger::where('customer_id', $request->source_party_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : (Customer::find($request->source_party_id)->opening_balance ?? 0);
                CustomerLedger::create([
                    'customer_id'      => $request->source_party_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance'  => 0,
                    'closing_balance'  => $prevBal - $amount,
                    'description'      => "Party Transfer to {$destName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                ]);
            } else {
                $latestLedger = VendorLedger::where('vendor_id', $request->source_party_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : (\App\Models\Vendor::find($request->source_party_id)->opening_balance ?? 0);
                VendorLedger::create([
                    'vendor_id'        => $request->source_party_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance'  => 0,
                    'closing_balance'  => $prevBal - $amount,
                ]);
            }

            // 2. Destination Party Ledger (Same-side increases destination; cross-side Customer<->Vendor offset reduces destination too)
            $dstDelta = $isSameSide ? $amount : -$amount;
            if ($isDstCust) {
                $latestLedger = CustomerLedger::where('customer_id', $request->destination_party_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : (Customer::find($request->destination_party_id)->opening_balance ?? 0);
                CustomerLedger::create([
                    'customer_id'      => $request->destination_party_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance'  => 0,
                    'closing_balance'  => $prevBal + $dstDelta,
                    'description'      => "Party Transfer from {$sourceName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                ]);
            } else {
                $latestLedger = VendorLedger::where('vendor_id', $request->destination_party_id)->latest()->first();
                $prevBal = $latestLedger ? $latestLedger->closing_balance : (\App\Models\Vendor::find($request->destination_party_id)->opening_balance ?? 0);
                VendorLedger::create([
                    'vendor_id'        => $request->destination_party_id,
                    'admin_or_user_id' => auth()->id(),
                    'previous_balance' => $prevBal,
                    'opening_balance'  => 0,
                    'closing_balance'  => $prevBal + $dstDelta,
                ]);
            }

            // 3. Control Accounts & VoucherMaster
            $srcAccountId = $isSrcCust ? $arId : $apId;
            $dstAccountId = $isDstCust ? $arId : $apId;

            $voucher = \App\Models\VoucherMaster::create([
                'voucher_type' => 'journal',
                'voucher_no'   => $tvid,
                'date'         => $date,
                'status'       => 'posted',
                'party_type'   => $isSrcCust ? Customer::class : \App\Models\Vendor::class,
                'party_id'     => $request->source_party_id,
                'remarks'      => "Party Transfer: {$sourceName} -> {$destName}" . ($remarks ? " | {$remarks}" : ""),
                'total_amount' => $amount,
                'created_by'   => auth()->id(),
            ]);

            if ($srcAccountId && $dstAccountId) {
                \App\Models\VoucherDetail::create([
                    'voucher_master_id' => $voucher->id,
                    'account_id'        => $srcAccountId,
                    'debit'             => $srcDebit,
                    'credit'            => $srcCredit,
                    'narration'         => "Party Transfer to {$destName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                ]);
                \App\Models\VoucherDetail::create([
                    'voucher_master_id' => $voucher->id,
                    'account_id'        => $dstAccountId,
                    'debit'             => $dstDebit,
                    'credit'            => $dstCredit,
                    'narration'         => "Party Transfer from {$sourceName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                ]);
            }

            // 4. Record Journal Entries for Ledgers & Real-time Balances (Strictly Balanced Dr == Cr)
            if ($srcAccountId && $srcPartyModel) {
                $journalService->recordEntry(
                    $voucher,
                    $srcAccountId,
                    $srcDebit,
                    $srcCredit,
                    "Party Transfer to {$destName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                    $date,
                    $srcPartyModel
                );
            }

            if ($dstAccountId && $dstPartyModel) {
                $journalService->recordEntry(
                    $voucher,
                    $dstAccountId,
                    $dstDebit,
                    $dstCredit,
                    "Party Transfer from {$sourceName} (Ref: {$tvid})" . ($remarks ? " - {$remarks}" : ""),
                    $date,
                    $dstPartyModel
                );
            }

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Party Transfer of Rs. " . number_format($amount, 2) . " processed successfully!",
                    'voucher_id' => $voucher->id,
                    'print_url' => route('print', $voucher->id),
                    'all_vouchers_url' => route('voucher.history'),
                ]);
            }

            return redirect()->route('voucher.history')->with('success', 'Party Transfer processed successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Delete Party-to-Party Transfer Voucher
     */
    public function destroyPartyTransferVoucher($id)
    {
        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', 'journal')
                ->first();

            if (!$voucherMaster) {
                return back()->with('error', 'Party Transfer Voucher not found.');
            }

            $vNo = $voucherMaster->voucher_no;

            // Reverse Journal Entries and update Account Balances
            $journalService = app(\App\Services\JournalEntryService::class);
            $journalService->reverseEntriesForSource($voucherMaster);

            // Clean up customer ledger entries linked to this voucher
            CustomerLedger::where('description', 'like', "%{$vNo}%")->delete();

            $voucherMaster->details()->delete();
            $voucherMaster->delete();

            DB::commit();

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Party Transfer Voucher deleted successfully.']);
            }
            return back()->with('success', 'Party Transfer Voucher deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Party Transfer Delete Error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Failed to delete Party Transfer Voucher: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Failed to delete Party Transfer Voucher: ' . $e->getMessage());
        }
    }

    /**
     * Store Internal Transfer Voucher (Cash/Bank to Cash/Bank / Contra)
     */
    public function storeInternalTransfer(Request $request)
    {
        $request->validate([
            'transfer_date'   => 'required|date',
            'from_account_id' => 'required|exists:accounts,id',
            'to_account_id'   => 'required|exists:accounts,id',
            'amount'          => 'required|numeric|min:0.01',
            'remarks'         => 'nullable|string',
        ]);

        if ($request->from_account_id == $request->to_account_id) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Source Account and Destination Account cannot be the same.',
                ], 422);
            }
            return back()->with('error', 'Source Account and Destination Account cannot be the same.');
        }

        DB::beginTransaction();
        try {
            $amount = (float) $request->amount;
            $date = $request->transfer_date;
            $remarks = $request->remarks;

            $fromAccount = Account::with('head')->find($request->from_account_id);
            $toAccount   = Account::with('head')->find($request->to_account_id);

            $fromName = $fromAccount ? $fromAccount->title : 'Account #' . $request->from_account_id;
            $toName   = $toAccount ? $toAccount->title : 'Account #' . $request->to_account_id;

            // Generate ITV Voucher Number
            $lastItv = \App\Models\VoucherMaster::where('voucher_no', 'like', 'ITV-%')
                ->orWhere('voucher_type', \App\Models\VoucherMaster::TYPE_CONTRA)
                ->latest('id')
                ->first();
            $nextNum = $lastItv ? ($lastItv->id + 1) : 1;
            $itvid = 'ITV-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

            // Create VoucherMaster of type 'contra'
            $voucher = \App\Models\VoucherMaster::create([
                'voucher_type' => \App\Models\VoucherMaster::TYPE_CONTRA,
                'voucher_no'   => $itvid,
                'date'         => $date,
                'status'       => \App\Models\VoucherMaster::STATUS_POSTED,
                'party_type'   => Account::class,
                'party_id'     => $request->from_account_id,
                'remarks'      => "Internal Transfer: {$fromName} -> {$toName}" . ($remarks ? " | {$remarks}" : ""),
                'total_amount' => $amount,
                'created_by'   => auth()->id(),
            ]);

            // Voucher Details:
            // Debit Destination Account (Money enters)
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id'        => $request->to_account_id,
                'debit'             => $amount,
                'credit'            => 0,
                'narration'         => "Transfer from {$fromName}" . ($remarks ? " - {$remarks}" : ""),
            ]);

            // Credit Source Account (Money leaves)
            \App\Models\VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id'        => $request->from_account_id,
                'debit'             => 0,
                'credit'            => $amount,
                'narration'         => "Transfer to {$toName}" . ($remarks ? " - {$remarks}" : ""),
            ]);

            // General Ledger / Journal Entries:
            $journalService = app(\App\Services\JournalEntryService::class);

            // Destination Journal Entry (Debit)
            $journalService->recordEntry(
                $voucher,
                $request->to_account_id,
                $amount,
                0,
                "Internal Transfer from {$fromName} (Ref: {$itvid})" . ($remarks ? " - {$remarks}" : ""),
                $date,
                $fromAccount
            );

            // Source Journal Entry (Credit)
            $journalService->recordEntry(
                $voucher,
                $request->from_account_id,
                0,
                $amount,
                "Internal Transfer to {$toName} (Ref: {$itvid})" . ($remarks ? " - {$remarks}" : ""),
                $date,
                $toAccount
            );

            DB::commit();

            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => "Internal Transfer of Rs. " . number_format($amount, 2) . " processed successfully!",
                    'voucher_id' => $voucher->id,
                    'print_url' => route('print', $voucher->id),
                    'all_vouchers_url' => route('voucher.history'),
                ]);
            }

            return redirect()->route('voucher.history')->with('success', 'Internal Transfer processed successfully!');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Internal Transfer Error: ' . $e->getMessage());
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Delete Internal Transfer Voucher
     */
    public function destroyInternalTransferVoucher($id)
    {
        DB::beginTransaction();
        try {
            $voucherMaster = \App\Models\VoucherMaster::where('id', $id)
                ->where('voucher_type', \App\Models\VoucherMaster::TYPE_CONTRA)
                ->first();

            if (!$voucherMaster) {
                return back()->with('error', 'Internal Transfer Voucher not found.');
            }

            // Reverse Journal Entries and update Account Balances
            $journalService = app(\App\Services\JournalEntryService::class);
            $journalService->reverseEntriesForSource($voucherMaster);

            $voucherMaster->details()->delete();
            $voucherMaster->delete();

            DB::commit();

            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['success' => true, 'message' => 'Internal Transfer Voucher deleted successfully.']);
            }
            return back()->with('success', 'Internal Transfer Voucher deleted successfully.');
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Internal Transfer Delete Error: ' . $e->getMessage());
            if (request()->ajax() || request()->wantsJson()) {
                return response()->json(['message' => 'Failed to delete Internal Transfer Voucher: ' . $e->getMessage()], 500);
            }
            return back()->with('error', 'Failed to delete Internal Transfer Voucher: ' . $e->getMessage());
        }
    }

    /**
     * Unified All Vouchers Creation View
     */
    public function createUnified()
    {
        $excludedCodes = ['AR', 'AP', 'SALES', 'PURCHASE', 'GEN-EXP'];
        $excludedTitles = ['Accounts Receivable', 'Accounts Payable', 'Sales Revenue', 'Purchase Expense'];

        $accounts = DB::table('accounts')
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id')
            ->where('accounts.status', 1)
            ->where(function ($q) use ($excludedCodes) {
                $q->whereNull('accounts.account_code')
                  ->orWhereNotIn('accounts.account_code', $excludedCodes);
            })
            ->whereNotIn('accounts.title', $excludedTitles)
            ->select('accounts.*', 'account_heads.name as head_name')
            ->orderBy('accounts.title')
            ->get();

        $cashBankAccounts = Account::with('head')
            ->where('status', 1)
            ->orderBy('title')
            ->get()
            ->filter(fn (Account $acc) => $acc->isCashBankAccount())
            ->values();

        $customers = DB::table('customers')
            ->select('id', 'customer_name', 'mobile', 'opening_balance')
            ->orderBy('customer_name')
            ->get();

        $vendors = DB::table('vendors')
            ->select('id', 'name', 'phone', 'opening_balance')
            ->orderBy('name')
            ->get();

        $expenseCategories = DB::table('expense_categories')
            ->orderBy('name')
            ->get();

        $lastExp = DB::table('expense_vouchers')->latest('id')->first();
        $nextEvid = 'EVID-' . str_pad($lastExp ? $lastExp->id + 1 : 1, 3, '0', STR_PAD_LEFT);

        $lastTv = DB::table('voucher_masters')
            ->where('voucher_no', 'like', 'TVID-%')
            ->orWhere('voucher_type', 'journal')
            ->latest('id')
            ->first();
        $nextTvid = 'TVID-' . str_pad($lastTv ? $lastTv->id + 1 : 1, 3, '0', STR_PAD_LEFT);

        $lastItv = DB::table('voucher_masters')
            ->where('voucher_no', 'like', 'ITV-%')
            ->orWhere('voucher_type', 'contra')
            ->latest('id')
            ->first();
        $nextItvid = 'ITV-' . str_pad($lastItv ? $lastItv->id + 1 : 1, 3, '0', STR_PAD_LEFT);

        $rebateYear = date('Y');
        $lastRbv = DB::table('vendor_rebate_vouchers')
            ->where('voucher_no', 'like', "RBV-{$rebateYear}-%")
            ->orderByDesc('id')
            ->first();
        $nextRbvNum = 1;
        if ($lastRbv && preg_match('/(\d+)$/', $lastRbv->voucher_no, $m)) {
            $nextRbvNum = ((int) $m[1]) + 1;
        }
        $nextRbvid = sprintf('RBV-%s-%04d', $rebateYear, $nextRbvNum);

        return view('admin_panel.vochers.unified_create', compact(
            'accounts',
            'cashBankAccounts',
            'customers',
            'vendors',
            'expenseCategories',
            'nextEvid',
            'nextTvid',
            'nextItvid',
            'nextRbvid'
        ));
    }

    /**
     * Unified All Vouchers History View
     */
    public function voucherHistory()
    {
        $accounts = DB::table('accounts')
            ->where('status', 1)
            ->orderBy('title')
            ->get();

        return view('admin_panel.vochers.history', compact('accounts'));
    }

    /**
     * DataTables JSON for Unified All Vouchers History
     */
    public function voucherHistoryData(Request $request)
    {
        $type = $request->get('type', 'all');
        $fromDate = $request->get('from_date');
        $toDate = $request->get('to_date');
        $partyType = $request->get('party_type');
        $accountId = $request->get('account_id');
        $minAmount = $request->get('min_amount');
        $maxAmount = $request->get('max_amount');
        $searchValue = strtolower(trim($request->input('search.value') ?? ''));

        $user = auth()->user();
        $canDeleteExpense = $user ? ($user->can('expense.voucher.delete') || $user->can('all.vouchers.delete')) : false;
        $canDeleteReceipt = $user ? ($user->can('receipts.voucher.delete') || $user->can('all.vouchers.delete')) : false;
        $canDeletePayment = $user ? ($user->can('payment.voucher.delete') || $user->can('all.vouchers.delete')) : false;

        $records = collect();

        // 1. Expense Vouchers
        if ($type === 'all' || $type === 'expense') {
            $evQuery = DB::table('expense_vouchers');

            if ($fromDate) {
                $evQuery->whereDate('entry_date', '>=', $fromDate);
            }
            if ($toDate) {
                $evQuery->whereDate('entry_date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $evQuery->whereIn('type', ['customer', 'walkin']);
                } elseif ($partyType === 'vendor') {
                    $evQuery->where('type', 'vendor');
                }
            }
            if ($accountId) {
                $evQuery->where(function($q) use ($accountId) {
                    $q->where('row_account_id', 'like', '%"' . $accountId . '"%')
                      ->orWhere('row_account_id', 'like', '%[' . $accountId . ']%')
                      ->orWhere('row_account_id', 'like', '%,' . $accountId . ',%');
                });
            }
            if ($minAmount !== null && $minAmount !== '') {
                $evQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $evQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $expenseList = $evQuery->orderBy('id', 'desc')->get();

            $customerIds = $expenseList->whereIn('type', ['customer', 'walkin'])->pluck('party_id')->unique()->filter();
            $vendorIds = $expenseList->where('type', 'vendor')->pluck('party_id')->unique()->filter();
            $accountIds = $expenseList->whereNotIn('type', ['customer', 'walkin', 'vendor'])->pluck('party_id')->unique()->filter();

            $customers = DB::table('customers')->whereIn('id', $customerIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendorIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accountIds)->pluck('title', 'id');

            foreach ($expenseList as $ev) {
                $pName = '-';
                $pType = '-';
                if ($ev->type === 'vendor') {
                    $pName = $vendors[$ev->party_id] ?? 'Vendor #' . $ev->party_id;
                    $pType = 'Vendor';
                } elseif ($ev->type === 'customer' || $ev->type === 'walkin') {
                    $pName = $customers[$ev->party_id] ?? 'Customer #' . $ev->party_id;
                    $pType = 'Customer';
                } elseif (is_numeric($ev->type)) {
                    $pName = $accountsMap[$ev->party_id] ?? 'Account #' . $ev->party_id;
                    $pType = 'Account';
                }

                // Determine expense category or account name
                $accIds = json_decode($ev->row_account_id, true);
                $detailText = 'Expense Account';
                if (is_array($accIds) && !empty($accIds)) {
                    $firstId = $accIds[0];
                    $catName = DB::table('expense_categories')->where('id', $firstId)->value('name');
                    if (!$catName) {
                        $catName = DB::table('accounts')->where('id', $firstId)->value('title');
                    }
                    if ($catName) $detailText = $catName;
                }
                if ($detailText === 'Expense Account' && $ev->reference_no) {
                    $detailText = 'Ref: ' . $ev->reference_no;
                }

                $canDelete = $canDeleteExpense;

                $records->push([
                    'id' => $ev->id,
                    'voucher_no' => $ev->evid ?: 'EV-' . $ev->id,
                    'type_label' => 'Expense',
                    'source' => 'expense',
                    'date' => $ev->entry_date ? date('Y-m-d', strtotime($ev->entry_date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailText,
                    'amount' => (float)$ev->total_amount,
                    'remarks' => $ev->remarks ?: '-',
                    'print_url' => route('expenseprint', $ev->id),
                    'delete_url' => $canDelete ? route('expense_vouchers.destroy', $ev->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $ev->created_at ?? $ev->entry_date,
                ]);
            }
        }

        // 2. Receipt Vouchers (Payment In)
        if ($type === 'all' || $type === 'payment_in') {
            $rvQuery = DB::table('voucher_masters')->where('voucher_type', 'receipt');

            if ($fromDate) {
                $rvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $rvQuery->whereDate('date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $rvQuery->where('party_type', 'like', '%Customer%');
                } elseif ($partyType === 'vendor') {
                    $rvQuery->where('party_type', 'like', '%Vendor%');
                }
            }
            if ($accountId) {
                $matchingMasterIds = DB::table('voucher_details')->where('account_id', $accountId)->pluck('voucher_master_id');
                $rvQuery->whereIn('id', $matchingMasterIds);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $rvQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $rvQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $receiptList = $rvQuery->orderBy('id', 'desc')->get();

            $custIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Customer'))->pluck('party_id')->unique();
            $vendIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Vendor'))->pluck('party_id')->unique();
            $accIds = $receiptList->filter(fn($v) => str_contains($v->party_type ?? '', 'Account'))->pluck('party_id')->unique();

            $customers = DB::table('customers')->whereIn('id', $custIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accIds)->pluck('title', 'id');

            // Find Cash/Bank Accounts used in Receipt Voucher details (where debit > 0)
            $receiptAccounts = DB::table('voucher_details')
                ->join('accounts', 'accounts.id', '=', 'voucher_details.account_id')
                ->whereIn('voucher_details.voucher_master_id', $receiptList->pluck('id'))
                ->where('voucher_details.debit', '>', 0)
                ->select('voucher_details.voucher_master_id', 'accounts.title')
                ->get()
                ->keyBy('voucher_master_id');

            foreach ($receiptList as $rv) {
                $pName = '-';
                $pType = '-';
                if (str_contains($rv->party_type ?? '', 'Customer')) {
                    $pName = $customers[$rv->party_id] ?? 'Customer #' . $rv->party_id;
                    $pType = 'Customer';
                } elseif (str_contains($rv->party_type ?? '', 'Vendor')) {
                    $pName = $vendors[$rv->party_id] ?? 'Vendor #' . $rv->party_id;
                    $pType = 'Vendor';
                } elseif (str_contains($rv->party_type ?? '', 'Account')) {
                    $pName = $accountsMap[$rv->party_id] ?? 'Account #' . $rv->party_id;
                    $pType = 'Account';
                }

                $canDelete = $canDeleteReceipt;
                $detailName = isset($receiptAccounts[$rv->id]) ? $receiptAccounts[$rv->id]->title : 'Receipt';

                $records->push([
                    'id' => $rv->id,
                    'voucher_no' => $rv->voucher_no ?: 'RV-' . $rv->id,
                    'type_label' => 'Payment In',
                    'source' => 'payment_in',
                    'date' => $rv->date ? date('Y-m-d', strtotime($rv->date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailName,
                    'amount' => (float)$rv->total_amount,
                    'remarks' => $rv->remarks ?: '-',
                    'print_url' => route('print', $rv->id),
                    'delete_url' => $canDelete ? route('receipt_vouchers.destroy', $rv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $rv->created_at ?? $rv->date,
                ]);
            }
        }

        // 3. Payment Vouchers (Payment Out)
        if ($type === 'all' || $type === 'payment_out') {
            $pvQuery = DB::table('voucher_masters')->where('voucher_type', 'payment');

            if ($fromDate) {
                $pvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $pvQuery->whereDate('date', '<=', $toDate);
            }
            if ($partyType) {
                if ($partyType === 'customer') {
                    $pvQuery->where('party_type', 'like', '%Customer%');
                } elseif ($partyType === 'vendor') {
                    $pvQuery->where('party_type', 'like', '%Vendor%');
                }
            }
            if ($accountId) {
                $matchingMasterIds = DB::table('voucher_details')->where('account_id', $accountId)->pluck('voucher_master_id');
                $pvQuery->whereIn('id', $matchingMasterIds);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $pvQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $pvQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $paymentList = $pvQuery->orderBy('id', 'desc')->get();

            $custIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Customer'))->pluck('party_id')->unique();
            $vendIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Vendor'))->pluck('party_id')->unique();
            $accIds = $paymentList->filter(fn($v) => str_contains($v->party_type ?? '', 'Account'))->pluck('party_id')->unique();

            $customers = DB::table('customers')->whereIn('id', $custIds)->pluck('customer_name', 'id');
            $vendors = DB::table('vendors')->whereIn('id', $vendIds)->pluck('name', 'id');
            $accountsMap = DB::table('accounts')->whereIn('id', $accIds)->pluck('title', 'id');

            // Find Cash/Bank Accounts used in Payment Voucher details (where credit > 0)
            $paymentAccounts = DB::table('voucher_details')
                ->join('accounts', 'accounts.id', '=', 'voucher_details.account_id')
                ->whereIn('voucher_details.voucher_master_id', $paymentList->pluck('id'))
                ->where('voucher_details.credit', '>', 0)
                ->select('voucher_details.voucher_master_id', 'accounts.title')
                ->get()
                ->keyBy('voucher_master_id');

            foreach ($paymentList as $pv) {
                $pName = '-';
                $pType = '-';
                if (str_contains($pv->party_type ?? '', 'Vendor')) {
                    $pName = $vendors[$pv->party_id] ?? 'Vendor #' . $pv->party_id;
                    $pType = 'Vendor';
                } elseif (str_contains($pv->party_type ?? '', 'Customer')) {
                    $pName = $customers[$pv->party_id] ?? 'Customer #' . $pv->party_id;
                    $pType = 'Customer';
                } elseif (str_contains($pv->party_type ?? '', 'Account')) {
                    $pName = $accountsMap[$pv->party_id] ?? 'Account #' . $pv->party_id;
                    $pType = 'Account';
                }

                $canDelete = $canDeletePayment;
                $detailName = isset($paymentAccounts[$pv->id]) ? $paymentAccounts[$pv->id]->title : 'Payment';

                $records->push([
                    'id' => $pv->id,
                    'voucher_no' => $pv->voucher_no ?: 'PV-' . $pv->id,
                    'type_label' => 'Payment Out',
                    'source' => 'payment_out',
                    'date' => $pv->date ? date('Y-m-d', strtotime($pv->date)) : '-',
                    'party_name' => $pName,
                    'party_type_label' => $pType,
                    'detail' => $detailName,
                    'amount' => (float)$pv->total_amount,
                    'remarks' => $pv->remarks ?: '-',
                    'print_url' => route('Paymentprint', $pv->id),
                    'delete_url' => $canDelete ? route('payment_vouchers.destroy', $pv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $pv->created_at ?? $pv->date,
                ]);
            }
        }

        // 4. Party Transfers (Party to Party)
        if ($type === 'all' || $type === 'party_transfer' || $type === 'transfer') {
            $tvQuery = DB::table('voucher_masters')->where('voucher_type', 'journal');

            if ($fromDate) {
                $tvQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $tvQuery->whereDate('date', '<=', $toDate);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $tvQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $tvQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $transferList = $tvQuery->orderBy('id', 'desc')->get();

            foreach ($transferList as $tv) {
                $partyName = '-';
                if ($tv->remarks && str_contains($tv->remarks, 'Party Transfer:')) {
                    $parts = explode('|', $tv->remarks);
                    $partyName = trim(str_replace('Party Transfer:', '', $parts[0]));
                } else {
                    $partyName = $tv->remarks ?: 'Party Transfer';
                }

                $canDelete = $user && ($user->can('all.vouchers.delete') || $user->can('vouchers.create') || $user->can('payment.voucher.delete'));

                $records->push([
                    'id' => $tv->id,
                    'voucher_no' => $tv->voucher_no ?: 'TVID-' . $tv->id,
                    'type_label' => 'Party Transfer',
                    'source' => 'party_transfer',
                    'date' => $tv->date ? date('Y-m-d', strtotime($tv->date)) : '-',
                    'party_name' => $partyName,
                    'party_type_label' => 'Party Transfer',
                    'detail' => 'Transfer',
                    'amount' => (float)$tv->total_amount,
                    'remarks' => $tv->remarks ?: '-',
                    'print_url' => route('print', $tv->id),
                    'delete_url' => $canDelete ? route('party_transfer.destroy', $tv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $tv->created_at ?? $tv->date,
                ]);
            }
        }

        // 5. Internal Transfers (Bank/Cash to Bank/Cash)
        if ($type === 'all' || $type === 'internal_transfer' || $type === 'contra') {
            $itQuery = DB::table('voucher_masters')->where('voucher_type', \App\Models\VoucherMaster::TYPE_CONTRA);

            if ($fromDate) {
                $itQuery->whereDate('date', '>=', $fromDate);
            }
            if ($toDate) {
                $itQuery->whereDate('date', '<=', $toDate);
            }
            if ($accountId) {
                $matchingMasterIds = DB::table('voucher_details')->where('account_id', $accountId)->pluck('voucher_master_id');
                $itQuery->whereIn('id', $matchingMasterIds);
            }
            if ($minAmount !== null && $minAmount !== '') {
                $itQuery->where('total_amount', '>=', (float)$minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $itQuery->where('total_amount', '<=', (float)$maxAmount);
            }

            $itList = $itQuery->orderBy('id', 'desc')->get();

            foreach ($itList as $it) {
                $transferDesc = '-';
                if ($it->remarks && str_contains($it->remarks, 'Internal Transfer:')) {
                    $parts = explode('|', $it->remarks);
                    $transferDesc = trim(str_replace('Internal Transfer:', '', $parts[0]));
                } else {
                    $transferDesc = $it->remarks ?: 'Internal Transfer';
                }

                $canDelete = $user && ($user->can('all.vouchers.delete') || $user->can('vouchers.create') || $user->can('payment.voucher.delete'));

                $records->push([
                    'id' => $it->id,
                    'voucher_no' => $it->voucher_no ?: 'ITV-' . $it->id,
                    'type_label' => 'Internal Transfer',
                    'source' => 'internal_transfer',
                    'date' => $it->date ? date('Y-m-d', strtotime($it->date)) : '-',
                    'party_name' => $transferDesc,
                    'party_type_label' => 'Bank/Cash',
                    'detail' => 'Internal Transfer',
                    'amount' => (float)$it->total_amount,
                    'remarks' => $it->remarks ?: '-',
                    'print_url' => route('print', $it->id),
                    'delete_url' => $canDelete ? route('internal_transfer.destroy', $it->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $it->created_at ?? $it->date,
                ]);
            }
        }

        // 6. Vendor Rebate Vouchers
        if ($type === 'all' || $type === 'vendor_rebate') {
            $rbvQuery = DB::table('vendor_rebate_vouchers as vrv')
                ->leftJoin('vendors as v', 'v.id', '=', 'vrv.vendor_id')
                ->whereNull('vrv.deleted_at')
                ->where('vrv.status', 'posted');

            if ($fromDate) {
                $rbvQuery->whereDate('vrv.voucher_date', '>=', $fromDate);
            }
            if ($toDate) {
                $rbvQuery->whereDate('vrv.voucher_date', '<=', $toDate);
            }
            if ($partyType && $partyType !== 'vendor') {
                // Only vendors have rebate vouchers
                $rbvQuery->whereRaw('1 = 0');
            }
            if ($minAmount !== null && $minAmount !== '') {
                $rbvQuery->where('vrv.total_rebate', '>=', (float) $minAmount);
            }
            if ($maxAmount !== null && $maxAmount !== '') {
                $rbvQuery->where('vrv.total_rebate', '<=', (float) $maxAmount);
            }

            $rbvList = $rbvQuery->select('vrv.*', 'v.name as vendor_name')->orderBy('vrv.id', 'desc')->get();
            $canDeleteRebate = $user && ($user->can('all.vouchers.delete') || $user->can('vouchers.create') || $user->can('payment.voucher.delete'));

            foreach ($rbvList as $rbv) {
                $records->push([
                    'id' => $rbv->id,
                    'voucher_no' => $rbv->voucher_no,
                    'type_label' => 'Vendor Rebate',
                    'source' => 'vendor_rebate',
                    'date' => $rbv->voucher_date ? date('Y-m-d', strtotime($rbv->voucher_date)) : '-',
                    'party_name' => $rbv->vendor_name ?: ('Vendor #' . $rbv->vendor_id),
                    'party_type_label' => 'Vendor',
                    'detail' => ($rbv->items_count ?? 0) . ' item(s) rebated',
                    'amount' => (float) $rbv->total_rebate,
                    'remarks' => $rbv->remarks ?: '-',
                    'print_url' => route('vendor_rebate_vouchers.print', $rbv->id),
                    'delete_url' => $canDeleteRebate ? route('vendor_rebate_vouchers.destroy', $rbv->id) : null,
                    'delete_method' => 'DELETE',
                    'created_at' => $rbv->created_at ?? $rbv->voucher_date,
                ]);
            }
        }

        // Global search filtering
        if (!empty($searchValue)) {
            $records = $records->filter(function($item) use ($searchValue) {
                return str_contains(strtolower($item['voucher_no']), $searchValue)
                    || str_contains(strtolower($item['party_name']), $searchValue)
                    || str_contains(strtolower($item['party_type_label']), $searchValue)
                    || str_contains(strtolower($item['remarks']), $searchValue)
                    || str_contains(strtolower($item['detail']), $searchValue)
                    || str_contains((string)$item['amount'], $searchValue)
                    || str_contains(strtolower($item['date']), $searchValue);
            });
        }

        // Calculate summaries
        $totalAmount = $records->sum('amount');
        $totalExpense = $records->where('source', 'expense')->sum('amount');
        $totalPaymentIn = $records->where('source', 'payment_in')->sum('amount');
        $totalPaymentOut = $records->where('source', 'payment_out')->sum('amount');
        $totalPartyTransfer = $records->where('source', 'party_transfer')->sum('amount');
        $totalInternalTransfer = $records->where('source', 'internal_transfer')->sum('amount');
        $totalVendorRebate = $records->where('source', 'vendor_rebate')->sum('amount');

        // Sort records by date descending
        $sorted = $records->sortByDesc(function($item) {
            return $item['date'] . ' ' . ($item['created_at'] ?? '');
        })->values();

        $totalCount = $sorted->count();
        $start = (int)$request->input('start', 0);
        $length = (int)$request->input('length', 25);
        if ($length > 0) {
            $pagedData = $sorted->slice($start, $length)->values();
        } else {
            $pagedData = $sorted;
        }

        return response()->json([
            'draw' => (int)$request->input('draw', 1),
            'recordsTotal' => $totalCount,
            'recordsFiltered' => $totalCount,
            'data' => $pagedData,
            'summary' => [
                'total_amount' => $totalAmount,
                'total_expense' => $totalExpense,
                'total_income' => 0,
                'total_payment_in' => $totalPaymentIn,
                'total_payment_out' => $totalPaymentOut,
                'total_party_transfer' => $totalPartyTransfer,
                'total_internal_transfer' => $totalInternalTransfer,
                'total_vendor_rebate' => $totalVendorRebate,
            ]
        ]);
    }
}

