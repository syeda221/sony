<?php

namespace App\Services;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\Customer;
use App\Models\JournalEntry;
use App\Models\VoucherDetail;
use App\Models\VoucherMaster;
use Illuminate\Support\Facades\DB;

class BalanceService
{
    /**
     * Get account (Cash/Bank/any GL account) balance
     * Positive = net Dr balance, Negative = net Cr balance
     */
    public function getAccountBalance(int $accountId): float
    {
        $account = Account::find($accountId);
        if (!$account) {
            return 0.0;
        }

        if ($account->current_balance !== null) {
            return (float) $account->current_balance;
        }

        $opening = (float) ($account->opening_balance ?? 0);
        $type = strtolower((string) ($account->type ?? 'debit'));
        $journalDiff = (float) (JournalEntry::where('account_id', $accountId)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0);

        if ($type === 'credit') {
            return -$opening + $journalDiff;
        }

        return $opening + $journalDiff;
    }

    /**
     * Get customer balance from journal entries
     * Positive = Customer owes money (Dr)
     * Negative = Customer has advance/credit (Cr)
     */
    public function getCustomerBalance($customer): float
    {
        if (!($customer instanceof Customer)) {
            $customer = Customer::find($customer);
        }

        if (! $customer) {
            return 0;
        }

        $this->ensureCustomerOpeningBalance($customer);

        // Sum of all journal entries for this customer (includes Opening Balance journal entry)
        $journalBalance = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customer->id)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $journalBalance;
    }

    /**
     * Ensure Opening Balance Journal Entry and CustomerLedger exist if customer has opening_balance > 0.
     */
    public function ensureCustomerOpeningBalance(Customer $customer): void
    {
        $opening = (float) ($customer->opening_balance ?? 0);
        if ($opening <= 0) {
            return;
        }

        $hasObJournal = JournalEntry::where(function ($q) use ($customer) {
            $q->where('source_type', Customer::class)->where('source_id', $customer->id)
              ->orWhere(function ($sq) use ($customer) {
                  $sq->where('party_type', Customer::class)->where('party_id', $customer->id);
              });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->exists();

        if (! $hasObJournal) {
            try {
                $this->syncCustomerOpeningBalanceJournal($customer, $opening);

                \App\Models\CustomerLedger::firstOrCreate(
                    [
                        'customer_id' => $customer->id,
                        'previous_balance' => 0,
                        'opening_balance' => $opening,
                    ],
                    [
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'closing_balance' => $opening,
                        'description' => 'Opening Balance',
                        'created_at' => $customer->created_at ?? now(),
                    ]
                );
            } catch (\Exception $e) {
                \Log::error('ensureCustomerOpeningBalance error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Create, update, or remove double-entry Opening Balance journal entries for a Customer
     * (Dr Accounts Receivable / Cr Opening Balance Capital).
     */
    public function syncCustomerOpeningBalanceJournal(Customer $customer, float $newOpening): void
    {
        $journalService = app(JournalEntryService::class);
        $arId = $this->getAccountsReceivableId();
        $equityId = $this->getOpeningBalanceEquityId();
        $entryDate = $customer->created_at ? $customer->created_at->format('Y-m-d') : now()->format('Y-m-d');

        $obJournals = JournalEntry::where(function ($q) use ($customer) {
            $q->where(function ($sq) use ($customer) {
                $sq->where('source_type', Customer::class)->where('source_id', $customer->id);
            })->orWhere(function ($sq) use ($customer) {
                $sq->where('party_type', Customer::class)->where('party_id', $customer->id);
            });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->get();

        // Reverse and delete any existing opening entries for this customer so Dr & Cr always stay balanced
        foreach ($obJournals as $je) {
            $acc = Account::find($je->account_id);
            if ($acc) {
                $acc->current_balance = ($acc->current_balance ?? 0) - (float) $je->debit + (float) $je->credit;
                $acc->save();
            }
            $je->delete();
        }

        if ($newOpening > 0) {
            // Dr Accounts Receivable (with Customer party)
            $journalService->recordEntry($customer, $arId, $newOpening, 0, 'Opening Balance', $entryDate, $customer);
            // Cr Opening Balance Capital (Equity offset)
            $journalService->recordEntry($customer, $equityId, 0, $newOpening, "Opening Balance Offset (Customer: {$customer->customer_name})", $entryDate);
        }
    }

    /**
     * Create, update, or remove double-entry Opening Balance journal entries for a Vendor
     * (Dr Opening Balance Capital / Cr Accounts Payable).
     */
    public function syncVendorOpeningBalanceJournal(\App\Models\Vendor $vendor, float $newOpening): void
    {
        $journalService = app(JournalEntryService::class);
        $apId = $this->getAccountsPayableId();
        $equityId = $this->getOpeningBalanceEquityId();
        $entryDate = $vendor->created_at ? $vendor->created_at->format('Y-m-d') : now()->format('Y-m-d');

        $obJournals = JournalEntry::where(function ($q) use ($vendor) {
            $q->where(function ($sq) use ($vendor) {
                $sq->where('source_type', \App\Models\Vendor::class)->where('source_id', $vendor->id);
            })->orWhere(function ($sq) use ($vendor) {
                $sq->where('party_type', \App\Models\Vendor::class)->where('party_id', $vendor->id);
            });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->get();

        foreach ($obJournals as $je) {
            $acc = Account::find($je->account_id);
            if ($acc) {
                $acc->current_balance = ($acc->current_balance ?? 0) - (float) $je->debit + (float) $je->credit;
                $acc->save();
            }
            $je->delete();
        }

        if ($newOpening > 0) {
            // Cr Accounts Payable (with Vendor party)
            $journalService->recordEntry($vendor, $apId, 0, $newOpening, 'Opening Balance', $entryDate, $vendor);
            // Dr Opening Balance Capital (Equity offset)
            $journalService->recordEntry($vendor, $equityId, $newOpening, 0, "Opening Balance Offset (Vendor: {$vendor->name})", $entryDate);
        }
    }

    /**
     * Get customer balance before a specific date
     */
    public function getCustomerBalanceBeforeDate(int $customerId, string $date): float
    {
        $journalBalance = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customerId)
            ->where('entry_date', '<', $date)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $journalBalance;
    }

    /**
     * Get customer balance as of (inclusive of) a specific date
     */
    public function getCustomerBalanceAsOfDate(int $customerId, string $date): float
    {
        $customer = Customer::find($customerId);
        if ($customer) {
            $this->ensureCustomerOpeningBalance($customer);
        }

        $dateOnly = substr($date, 0, 10);
        $journalBalance = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customerId)
            ->whereDate('entry_date', '<=', $dateOnly)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $journalBalance;
    }

    /**
     * Get customer ledger entries for a date range
     */
    public function getCustomerLedger(int $customerId, string $startDate, string $endDate): array
    {
        $customer = Customer::find($customerId);
        if (! $customer) {
            return [
                'customer' => null,
                'opening_balance' => 0,
                'transactions' => [],
            ];
        }

        $this->ensureCustomerOpeningBalance($customer);

        // Get opening balance (balance before start date)
        $openingBalance = $this->getCustomerBalanceBeforeDate($customerId, $startDate);

        // Get journal entries in range
        $entries = JournalEntry::where('party_type', Customer::class)
            ->where('party_id', $customerId)
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->orderBy('id', 'asc')
            ->get();

        // Calculate running balance
        $runningBalance = $openingBalance;
        $transactions = $entries->map(function ($entry) use (&$runningBalance) {
            $runningBalance += ($entry->debit - $entry->credit);

            return [
                'id' => $entry->id,
                'date' => $entry->entry_date,
                'description' => $entry->description,
                'debit' => $entry->debit,
                'credit' => $entry->credit,
                'balance' => $runningBalance,
                'source_type' => $entry->source_type,
                'source_id' => $entry->source_id,
            ];
        });

        return [
            'customer' => $customer,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'transactions' => $transactions,
        ];
    }

    /**
     * Get vendor balance directly from purchases & payments
     * Positive = We owe vendor (Payable)
     * Logic: Opening + Purchases - Payments - Purchase Returns
     */
    public function getVendorBalance(int $vendorId): float
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if ($vendor) {
            $this->ensureVendorOpeningBalance($vendor);
        }

        $apId = $this->getAccountsPayableId();
        
        $balance = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $balance;
    }

    /**
     * Ensure Opening Balance Journal Entry and VendorLedger exist if vendor has opening_balance > 0.
     */
    public function ensureVendorOpeningBalance(\App\Models\Vendor $vendor): void
    {
        $opening = (float) ($vendor->opening_balance ?? 0);
        if ($opening <= 0) {
            return;
        }

        $hasObJournal = JournalEntry::where(function ($q) use ($vendor) {
            $q->where('source_type', \App\Models\Vendor::class)->where('source_id', $vendor->id)
              ->orWhere(function ($sq) use ($vendor) {
                  $sq->where('party_type', \App\Models\Vendor::class)->where('party_id', $vendor->id);
              });
        })
        ->where(function ($q) {
            $q->where('description', 'Opening Balance')
              ->orWhere('description', 'LIKE', 'Opening Balance%');
        })
        ->exists();

        if (! $hasObJournal) {
            try {
                $this->syncVendorOpeningBalanceJournal($vendor, $opening);

                \App\Models\VendorLedger::firstOrCreate(
                    [
                        'vendor_id' => $vendor->id,
                        'previous_balance' => 0,
                        'opening_balance' => $opening,
                    ],
                    [
                        'admin_or_user_id' => auth()->id() ?? 1,
                        'closing_balance' => $opening,
                        'description' => 'Opening Balance',
                        'created_at' => $vendor->created_at ?? now(),
                    ]
                );
            } catch (\Exception $e) {
                \Log::error('ensureVendorOpeningBalance error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Get vendor balance before a specific date
     */
    public function getVendorBalanceBeforeDate(int $vendorId, string $date): float
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if ($vendor) {
            $this->ensureVendorOpeningBalance($vendor);
        }

        $apId = $this->getAccountsPayableId();

        $balance = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->where('entry_date', '<', $date)
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $balance;
    }

    /**
     * Get vendor balance as of (inclusive of) a specific date
     */
    public function getVendorBalanceAsOfDate(int $vendorId, string $date): float
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if ($vendor) {
            $this->ensureVendorOpeningBalance($vendor);
        }

        $apId = $this->getAccountsPayableId();
        $dateOnly = substr($date, 0, 10);

        $balance = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->whereDate('entry_date', '<=', $dateOnly)
            ->selectRaw('COALESCE(SUM(credit) - SUM(debit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $balance;
    }

    /**
     * Get Financial Summary for Dashboard
     */
    public function getFinancialSummary(string $startDate, string $endDate): array
    {
        // 1. Sales Revenue (Credit entries in Sales Account)
        // Assuming Sales Account ID is 4 (Standard) or fetch by code
        $salesHeadId = 4; // Income
        $sales = JournalEntry::whereHas('account', function ($q) use ($salesHeadId) {
            $q->where('head_id', $salesHeadId);
        })
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('credit');

        // 2. Purchase Expense (Debit entries in Expense Account)
        $expenseHeadId = 3; // Expense
        $purchases = JournalEntry::whereHas('account', function ($q) use ($expenseHeadId) {
            $q->where('head_id', $expenseHeadId);
        })
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->sum('debit');

        // 3. Total Receivables (Money people owe us)
        $receivables = \App\Models\CustomerLedger::sum('closing_balance'); // Use legacy for now or calculate from journals

        // 4. Total Payables (Money we owe vendors)
        // Calculate from Journal Entries since we just implemented it
        $payables = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->selectRaw('SUM(credit) - SUM(debit) as balance')
            ->value('balance') ?? 0;

        return [
            'sales' => $sales,
            'purchases' => $purchases,
            'receivables' => $receivables,
            'payables' => $payables,
            'net_cash_flow' => $sales - $purchases, // Rough estimate
        ];
    }

    /**
     * Get vendor ledger entries for a date range
     * Builds from purchases + payment journal entries directly
     */
    public function getVendorLedger(int $vendorId, string $startDate, string $endDate): array
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if (! $vendor) {
            return ['vendor' => null, 'opening_balance' => 0, 'transactions' => []];
        }

        $openingBalance = $this->getVendorBalanceBeforeDate($vendorId, $startDate);

        // Purchases in range (Increase payable - they go in Credit column = money we owe)
        $purchaseCols = ['id', 'invoice_no', 'purchase_order_no', 'net_amount', 'total_scheme_amount', 'purchase_date'];
        if (\Illuminate\Support\Facades\Schema::hasColumn('purchases', 'order_discount')) {
            $purchaseCols[] = 'order_discount';
        }
        $purchasesRaw = DB::table('purchases')
            ->where('vendor_id', $vendorId)
            ->whereIn('status_purchase', ['approved', 'Returned'])
            ->whereNull('deleted_at')
            ->whereBetween('purchase_date', [$startDate, $endDate])
            ->select($purchaseCols)
            ->get();

        $purchases = [];
        foreach ($purchasesRaw as $p) {
            $schemeAmt = (float) ($p->total_scheme_amount ?? 0);
            $orderDisc = (float) ($p->order_discount ?? 0);
            $grossCredit = (float) $p->net_amount + $schemeAmt + $orderDisc;

            $purchases[] = [
                'source_type'       => 'Purchase',
                'source_id'         => $p->id,
                'date'              => $p->purchase_date,
                'invoice_no'        => $p->invoice_no,
                'vendor_invoice_no' => $p->purchase_order_no,
                'description'       => 'Purchase Invoice #' . $p->invoice_no . ($p->purchase_order_no ? ' (Vendor Inv#: ' . $p->purchase_order_no . ')' : ''),
                'debit'             => 0,
                'credit'            => $grossCredit,
                'sort_date'         => $p->purchase_date ? \Carbon\Carbon::parse($p->purchase_date)->format('Y-m-d') : '1970-01-01',
                'sort_rank'         => 1,
            ];

            if ($orderDisc > 0) {
                $purchases[] = [
                    'source_type'       => 'PurchaseDiscount',
                    'source_id'         => $p->id,
                    'date'              => $p->purchase_date,
                    'invoice_no'        => $p->invoice_no,
                    'vendor_invoice_no' => null,
                    'description'       => 'Purchase Discount Received (Inv #' . $p->invoice_no . ')',
                    'debit'             => $orderDisc, // Dr = reduces what we owe
                    'credit'            => 0,
                    'sort_date'         => $p->purchase_date ? \Carbon\Carbon::parse($p->purchase_date)->format('Y-m-d') : '1970-01-01',
                    'sort_rank'         => 2,
                ];
            }
        }

        // Purchase Returns in range (Reduce payable)
        $returns = DB::table('purchase_returns')
            ->where('vendor_id', $vendorId)
            ->whereBetween('return_date', [$startDate, $endDate])
            ->select('id', 'return_invoice', 'net_amount', 'return_date')
            ->get()
            ->map(fn($r) => [
                'source_type'       => 'PurchaseReturn',
                'source_id'         => $r->id,
                'date'              => $r->return_date,
                'invoice_no'        => $r->return_invoice,
                'vendor_invoice_no' => null,
                'description'       => 'Purchase Return #' . $r->return_invoice,
                'debit'             => (float) $r->net_amount, // Dr = reduces what we owe
                'credit'            => 0,
                'sort_date'         => $r->return_date ? \Carbon\Carbon::parse($r->return_date)->format('Y-m-d') : '1970-01-01',
                'sort_rank'         => 3,
            ]);

        // Payments in range: AP debit journal entries against this vendor (excluding duplicate purchase/return voucher entries)
        $apId = $this->getAccountsPayableId();
        $payments = JournalEntry::where('party_type', \App\Models\Vendor::class)
            ->where('party_id', $vendorId)
            ->where('account_id', $apId)
            ->whereNot('description', 'like', 'Payable to Vendor%')
            ->whereNot('description', 'like', 'Debit Note for Return%')
            ->whereBetween('entry_date', [$startDate, $endDate])
            ->orderBy('entry_date')
            ->orderBy('id')
            ->get()
            ->map(function ($e) {
                $refNo = null;
                if ($e->source_type === \App\Models\VoucherMaster::class && $e->source_id) {
                    $vm = \App\Models\VoucherMaster::find($e->source_id);
                    if ($vm) {
                        if (preg_match('/Ref:\s*([^)]+)/', $vm->remarks, $m)) {
                            $refNo = trim($m[1]);
                        } else {
                            $refNo = $vm->voucher_no;
                        }
                    }
                } elseif ($e->source_type === \App\Models\PaymentVoucher::class && $e->source_id) {
                    $pv = \App\Models\PaymentVoucher::find($e->source_id);
                    $refNo = $pv?->pvid;
                }

                $isOpening = stripos((string) $e->description, 'Opening Balance') === 0;

                return [
                    'source_type'       => $e->source_type,
                    'source_id'         => $e->source_id,
                    'je_id'             => $e->id,
                    'date'              => $e->entry_date,
                    'invoice_no'        => $refNo ?: ($isOpening ? 'OPENING' : null),
                    'vendor_invoice_no' => null,
                    'description'       => $e->description,
                    'debit'             => (float) $e->debit,   // Dr = reduces what we owe
                    'credit'            => (float) $e->credit,  // Cr = increases what we owe (e.g. refunds/adjustments)
                    'sort_date'         => $e->entry_date ? \Carbon\Carbon::parse($e->entry_date)->format('Y-m-d') : '1970-01-01',
                    'sort_rank'         => $isOpening ? 0 : 4,
                ];
            });

        // Merge & sort chronologically (strict Y-m-d then sort_rank then source/je id)
        $all = collect([])
            ->merge($purchases)
            ->merge($returns)
            ->merge($payments)
            ->sortBy([
                ['sort_date', 'asc'],
                ['sort_rank', 'asc'],
                ['source_id', 'asc'],
            ])
            ->values();

        $runningBalance = $openingBalance;
        $transactions = $all->map(function ($row) use (&$runningBalance) {
            // Credit = payable increases | Debit = payable decreases
            $runningBalance += $row['credit'] - $row['debit'];
            // Preserve sort_date as Y-m-d for downstream combined ledgers while formatting display date
            $row['date'] = $row['date'] ? \Carbon\Carbon::parse($row['date'])->format('d M Y') : '-';
            return array_merge($row, ['balance' => $runningBalance]);
        });

        return [
            'vendor'          => $vendor,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'transactions'    => $transactions,
        ];
    }

    /**
     * Get Combined Consolidated Ledger for a Party that operates as BOTH Customer and Vendor.
     * Accounting Convention (Net Balance):
     * - Debit (Dr) = Sale / Debit Note / Payment to them -> We are owed / Receivable increases
     * - Credit (Cr) = Purchase / Receipt / Return -> We owe them / Payable increases
     * - Net Balance > 0: "Lene hain" (Receivable from Party)
     * - Net Balance < 0: "Dene hain" (Payable to Party)
     */
    public function getCombinedPartyLedger(?int $customerId, ?int $vendorId, string $startDate, string $endDate): array
    {
        $customer = $customerId ? \App\Models\Customer::find($customerId) : null;
        $vendor = $vendorId ? \App\Models\Vendor::find($vendorId) : null;

        if (!$customer && $vendor) {
            if ($vendor->linked_customer_id) {
                $customer = \App\Models\Customer::find($vendor->linked_customer_id);
            }
            if (!$customer) {
                $customer = \App\Models\Customer::where('linked_vendor_id', $vendor->id)->first();
            }
            $customerId = $customer ? $customer->id : null;
        }
        if (!$vendor && $customer) {
            if ($customer->linked_vendor_id) {
                $vendor = \App\Models\Vendor::find($customer->linked_vendor_id);
            }
            if (!$vendor) {
                $vendor = \App\Models\Vendor::where('linked_customer_id', $customer->id)->first();
            }
            $vendorId = $vendor ? $vendor->id : null;
        }

        // Opening Balance calculation before start date
        if ($customer) {
            $this->ensureCustomerOpeningBalance($customer);
        }
        // Customer opening (Positive = Receivable / Dr)
        $custOpening = $customerId ? $this->getCustomerBalanceBeforeDate($customerId, $startDate) : 0;
        // Vendor opening (Positive in getVendorBalance = Payable / Cr, so subtract to net)
        $vendOpening = $vendorId ? $this->getVendorBalanceBeforeDate($vendorId, $startDate) : 0;
        $netOpeningBalance = $custOpening - $vendOpening; // Net > 0 means Receivable (Dr)

        $allRows = collect([]);

        // 1. Customer Transactions (Sales, Returns, Receipts)
        if ($customerId) {
            $custEntries = JournalEntry::where('party_type', Customer::class)
                ->where('party_id', $customerId)
                ->whereBetween('entry_date', [$startDate, $endDate])
                ->orderBy('entry_date')
                ->orderBy('id')
                ->get();

            foreach ($custEntries as $entry) {
                $isoDate = $entry->entry_date ? \Carbon\Carbon::parse($entry->entry_date)->format('Y-m-d') : '1970-01-01';
                $isOpening = stripos((string) $entry->description, 'Opening Balance') === 0;
                $allRows->push([
                    'date'        => $entry->entry_date ? \Carbon\Carbon::parse($entry->entry_date)->format('d M Y') : '-',
                    'type'        => 'Customer',
                    'ref_no'      => $entry->source_type ? (class_basename($entry->source_type) . ' #' . $entry->source_id) : '-',
                    'description' => '[Sale/Cust] ' . $entry->description,
                    'debit'       => (float) $entry->debit,   // Dr = Sale (Receivable increases)
                    'credit'      => (float) $entry->credit,  // Cr = Receipt/Return (Receivable decreases)
                    'sort_date'   => $isoDate,
                    'sort_rank'   => $isOpening ? 0 : 1,
                    'sort_id'     => $entry->id,
                ]);
            }
        }

        // 2. Vendor Transactions (Purchases, Returns, Payments)
        if ($vendorId) {
            $vendLedger = $this->getVendorLedger($vendorId, $startDate, $endDate);
            foreach ($vendLedger['transactions'] as $tx) {
                // In Vendor ledger:
                // tx['credit'] = Purchase (Payable increases) -> In net combined view, this is Credit (Cr)
                // tx['debit']  = Payment/Return (Payable decreases) -> In net combined view, this is Debit (Dr)
                $isoDate = $tx['sort_date'] ?? ($tx['date'] && $tx['date'] !== '-' ? \Carbon\Carbon::parse($tx['date'])->format('Y-m-d') : '1970-01-01');
                $allRows->push([
                    'date'        => $tx['date'] ?: '-',
                    'type'        => 'Vendor',
                    'ref_no'      => $tx['invoice_no'] ?: ($tx['source_type'] ? (class_basename($tx['source_type']) . ' #' . $tx['source_id']) : '-'),
                    'description' => '[Purchase/Vend] ' . $tx['description'],
                    'debit'       => (float) $tx['debit'],  // Dr = Payment to vendor or Purch Return (We reduce what we owe)
                    'credit'      => (float) $tx['credit'], // Cr = Purchase (We owe them)
                    'sort_date'   => $isoDate,
                    'sort_rank'   => $tx['sort_rank'] ?? 1,
                    'sort_id'     => $tx['je_id'] ?? $tx['source_id'] ?? 0,
                ]);
            }
        }

        // Sort all chronologically using strict Y-m-d dates
        $sorted = $allRows->sortBy([
            ['sort_date', 'asc'],
            ['sort_rank', 'asc'],
            ['sort_id', 'asc']
        ])->values();

        $running = $netOpeningBalance;
        $transactions = $sorted->map(function ($row) use (&$running) {
            // Net balance: Dr increases receivable, Cr increases payable
            $running += ($row['debit'] - $row['credit']);
            $statusText = $running >= 0 ? 'Lene hain (Dr / Receivable)' : 'Dene hain (Cr / Payable)';
            return array_merge($row, [
                'balance' => $running,
                'status_label' => $statusText,
                'abs_balance' => abs($running)
            ]);
        });

        return [
            'customer'          => $customer,
            'vendor'            => $vendor,
            'opening_balance'   => $netOpeningBalance,
            'closing_balance'   => $running,
            'closing_status'    => $running >= 0 ? 'Lene hain (Dr)' : 'Dene hain (Cr)',
            'transactions'      => $transactions,
        ];
    }

    /**
     * Create a Receipt Voucher using VoucherMaster + JournalEntry
     */
    public function createReceiptVoucher(
        Customer $customer,
        float $amount,
        int $cashAccountId,
        string $date,
        ?string $description = null,
        $source = null
    ): VoucherMaster {
        return DB::transaction(function () use ($customer, $amount, $cashAccountId, $date, $description) {

            // 1. Generate voucher number
            $voucherNo = $this->generateVoucherNo('receipt');

            // 2. Create VoucherMaster
            $voucher = VoucherMaster::create([
                'voucher_type' => VoucherMaster::TYPE_RECEIPT,
                'voucher_no' => $voucherNo,
                'date' => $date,
                'party_type' => Customer::class,
                'party_id' => $customer->id,
                'total_amount' => $amount,
                'remarks' => $description ?? "Receipt from {$customer->customer_name}",
                'status' => VoucherMaster::STATUS_POSTED,
                'created_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            // 3. Create VoucherDetails (Dr Cash, Cr Receivable)
            $receivableAccountId = $this->getAccountsReceivableId();

            // Debit Cash/Bank
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $cashAccountId,
                'debit' => $amount,
                'credit' => 0,
                'narration' => 'Cash/Bank received',
            ]);

            // Credit Accounts Receivable
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $receivableAccountId,
                'debit' => 0,
                'credit' => $amount,
                'narration' => 'Customer payment received',
            ]);

            // 4. Create Journal Entries
            $journalService = app(JournalEntryService::class);

            // Dr Cash
            $journalService->recordEntry(
                $voucher,
                $cashAccountId,
                $amount,
                0,
                $description ?? "Receipt #{$voucherNo}",
                $date
            );

            // Cr Receivable (with Customer party)
            $journalService->recordEntry(
                $voucher,
                $receivableAccountId,
                0,
                $amount,
                $description ?? "Receipt #{$voucherNo}",
                $date,
                $customer
            );

            return $voucher;
        });
    }

    /**
     * Create a Sale Invoice Voucher
     */
    public function createSaleVoucher(
        Customer $customer,
        float $amount,
        string $invoiceNo,
        string $date
    ): VoucherMaster {
        return DB::transaction(function () use ($customer, $amount, $invoiceNo, $date) {

            $voucherNo = $this->generateVoucherNo('journal');

            $voucher = VoucherMaster::create([
                'voucher_type' => VoucherMaster::TYPE_JOURNAL,
                'voucher_no' => $voucherNo,
                'date' => $date,
                'party_type' => Customer::class,
                'party_id' => $customer->id,
                'total_amount' => $amount,
                'remarks' => "Sale Invoice #{$invoiceNo}",
                'status' => VoucherMaster::STATUS_POSTED,
                'created_by' => auth()->id(),
                'posted_at' => now(),
            ]);

            $receivableAccountId = $this->getAccountsReceivableId();
            $salesAccountId = $this->getSalesRevenueId();

            // Dr Receivable
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $receivableAccountId,
                'debit' => $amount,
                'credit' => 0,
                'narration' => "Sale Invoice #{$invoiceNo}",
            ]);

            // Cr Sales Revenue
            VoucherDetail::create([
                'voucher_master_id' => $voucher->id,
                'account_id' => $salesAccountId,
                'debit' => 0,
                'credit' => $amount,
                'narration' => "Sale Invoice #{$invoiceNo}",
            ]);

            // Journal Entries
            $journalService = app(JournalEntryService::class);

            // Dr Receivable with customer party
            $journalService->recordEntry(
                $voucher,
                $receivableAccountId,
                $amount,
                0,
                "Sale Invoice #{$invoiceNo}",
                $date,
                $customer
            );

            // Cr Sales
            $journalService->recordEntry(
                $voucher,
                $salesAccountId,
                0,
                $amount,
                "Sale Invoice #{$invoiceNo}",
                $date
            );

            return $voucher;
        });
    }

    /**
     * Generate unique voucher number
     */
    private function generateVoucherNo(string $type): string
    {
        $prefix = match ($type) {
            'receipt' => 'RV',
            'payment' => 'PV',
            'expense' => 'EV',
            'journal' => 'JV',
            default => 'V',
        };

        $year = date('Y');
        $lastVoucher = VoucherMaster::where('voucher_type', $type)
            ->where('voucher_no', 'like', "{$prefix}-{$year}-%")
            ->orderBy('id', 'desc')
            ->first();

        if ($lastVoucher) {
            $lastNum = (int) substr($lastVoucher->voucher_no, -4);
            $nextNum = $lastNum + 1;
        } else {
            $nextNum = 1;
        }

        return "{$prefix}-{$year}-".str_pad($nextNum, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Get Accounts Receivable account ID
     */
    public function getAccountsReceivableId(): int
    {
        $account = Account::where('title', 'like', '%Receivable%')
            ->orWhere('account_code', 'AR')
            ->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Accounts Receivable',
                'account_code' => 'AR',
                'type' => 'Debit',
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Sales Revenue account ID
     */
    public function getSalesRevenueId(): int
    {
        $account = Account::where('title', 'like', '%Sales%')
            ->orWhere('account_code', 'SALES')
            ->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Sales Revenue',
                'account_code' => 'SALES',
                'type' => 'Credit', // Income is Credit nature
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Cash account ID
     */
    public function getCashAccountId(): int
    {
        $account = Account::where('title', 'like', '%Cash%')
            ->orWhere('account_code', 'CASH')
            ->first();

        if (! $account) {
            $account = Account::create([
                'title' => 'Cash Account',
                'account_code' => 'CASH',
                'type' => 'Debit', // Asset is Debit nature
                'head_id' => null,
                'opening_balance' => 0,
                'status' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Accounts Payable account ID (Liability)
     * Auto-creates if missing.
     */
    public function getAccountsPayableId(): int
    {
        $account = Account::where('title', 'like', '%Payable%')
            ->orWhere('account_code', 'AP')
            ->first();

        if (! $account) {
            \Log::info("BalanceService: 'Accounts Payable' missing, creating it.");
            // Ideally should find a Liability Head, but for now create without head or default
            $account = Account::create([
                'title' => 'Accounts Payable',
                'account_code' => 'AP',
                'type' => 'Credit', // Liability is Cr nature
                'head_id' => null, // Or look for Liability head
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Opening Balance Capital / Equity account ID (Equity - Credit nature)
     * Used as balancing offset for Customer/Vendor opening balances so GL/Trial Balance stays balanced.
     */
    public function getOpeningBalanceEquityId(): int
    {
        $account = Account::where('account_code', 'CAP-0001')
            ->orWhere('title', 'like', '%Opening Balance Capital%')
            ->orWhere('title', 'like', "%Owner's Capital%")
            ->first();

        if (! $account) {
            $equityHead = AccountHead::where('type', 'Equity')
                ->orWhere('name', 'like', '%Equity%')
                ->orWhere('name', 'like', '%Capital%')
                ->first();

            if (! $equityHead) {
                $equityHead = AccountHead::create([
                    'name' => 'Equity & Capital',
                    'type' => 'Equity',
                ]);
            }

            $account = Account::create([
                'title' => "Opening Balance Capital",
                'account_code' => 'CAP-0001',
                'type' => 'Credit',
                'head_id' => $equityHead?->id,
                'opening_balance' => 0,
                'current_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Purchase Expense account ID (Expense)
     * Auto-creates if missing.
     */
    public function getPurchaseExpenseId(): int
    {
        $account = Account::where('title', 'like', '%Purchase%')
            ->orWhere('title', 'like', '%Cost of Goods%')
            ->orWhere('account_code', 'PURCHASE')
            ->orWhere('account_code', 'COGS')
            ->first();

        if (! $account) {
            \Log::info("BalanceService: 'Purchase Expense' missing, creating it.");
            $account = Account::create([
                'title' => 'Purchase Expense',
                'account_code' => 'PURCHASE',
                'type' => 'Debit', // Expense is Dr nature
                'head_id' => null, // Or look for Expense head
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Purchase Discount Received account ID (Income)
     * Auto-creates if missing.
     */
    public function getPurchaseDiscountReceivedId(): int
    {
        $account = Account::where('title', 'like', '%Purchase Discount%')
            ->orWhere('title', 'like', '%Discount Received%')
            ->orWhere('account_code', 'DISC_REC')
            ->first();

        if (! $account) {
            \Log::info("BalanceService: 'Purchase Discount Received' missing, creating it.");
            $incomeHead = AccountHead::where('type', 'Income')->orWhere('name', 'Income')->first();
            $account = Account::create([
                'title' => 'Purchase Discount Received',
                'account_code' => 'DISC_REC',
                'type' => 'Credit', // Income is Cr nature
                'head_id' => $incomeHead?->id,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Get Freight / Shipping In Expense account ID (Expense)
     * Auto-creates if missing.
     */
    public function getFreightExpenseId(): int
    {
        $account = Account::where('title', 'like', '%Freight%')
            ->orWhere('title', 'like', '%Shipping%')
            ->orWhere('account_code', 'FREIGHT')
            ->first();

        if (! $account) {
            \Log::info("BalanceService: 'Freight In Expense' missing, creating it.");
            $expenseHead = AccountHead::where('type', 'Expense')->orWhere('name', 'Expense')->first();
            $account = Account::create([
                'title' => 'Freight In Expense',
                'account_code' => 'FREIGHT',
                'type' => 'Debit', // Expense is Dr nature
                'head_id' => $expenseHead?->id,
                'opening_balance' => 0,
                'status' => 1,
                'is_active' => 1,
            ]);
        }

        return $account->id;
    }

    /**
     * Format balance with Dr/Cr indicator
     */
    public static function formatBalance(float $balance): string
    {
        $formatted = number_format(abs($balance), 2);
        $suffix = $balance >= 0 ? 'Dr' : 'Cr';

        return "{$formatted} {$suffix}";
    }

    /**
     * Get vendor incentive ledger entries for a date range (Backup or Annual)
     */
    public function getVendorIncentiveLedger(int $vendorId, string $type, string $startDate, string $endDate): array
    {
        $vendor = \App\Models\Vendor::find($vendorId);
        if (!$vendor) {
            return [
                'vendor' => null,
                'type' => $type,
                'opening_balance' => 0,
                'closing_balance' => 0,
                'total_claims' => 0,
                'total_settled' => 0,
                'transactions' => collect([])
            ];
        }

        // Calculate opening balance before $startDate
        // In incentive ledgers: Debit = Claim Accrued (+), Credit = Paid/Settled (-)
        $opening = \App\Models\VendorIncentiveLedger::where('vendor_id', $vendorId)
            ->where('type', $type)
            ->where('date', '<', $startDate)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        $openingBalance = (float) $opening;

        $records = \App\Models\VendorIncentiveLedger::where('vendor_id', $vendorId)
            ->where('type', $type)
            ->whereBetween('date', [$startDate, $endDate])
            ->orderBy('date')
            ->orderBy('id')
            ->get();

        $runningBalance = $openingBalance;
        $totalClaims = 0;
        $totalSettled = 0;

        $transactions = $records->map(function ($row) use (&$runningBalance, &$totalClaims, &$totalSettled) {
            $debit = (float) $row->debit;
            $credit = (float) $row->credit;
            $totalClaims += $debit;
            $totalSettled += $credit;
            $runningBalance += ($debit - $credit);

            return [
                'id' => $row->id,
                'date' => $row->date ? $row->date->format('Y-m-d') : null,
                'reference_no' => $row->reference_no,
                'entry_type' => $row->entry_type,
                'description' => $row->notes ?: ($row->entry_type === 'claim' ? 'Claim accrued' : 'Settlement payout/adjustment'),
                'debit' => $debit,
                'credit' => $credit,
                'balance' => $runningBalance,
                'purchase_id' => $row->purchase_id,
            ];
        });

        return [
            'vendor' => $vendor,
            'type' => $type,
            'opening_balance' => $openingBalance,
            'closing_balance' => $runningBalance,
            'total_claims' => $totalClaims,
            'total_settled' => $totalSettled,
            'transactions' => $transactions,
        ];
    }

    /**
     * Get vendor current incentive balance (Backup or Annual)
     */
    public function getVendorIncentiveBalance(int $vendorId, string $type): float
    {
        $bal = \App\Models\VendorIncentiveLedger::where('vendor_id', $vendorId)
            ->where('type', $type)
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as balance')
            ->value('balance') ?? 0;

        return (float) $bal;
    }

    /**
     * Get commission earned by a Sales Officer
     * Calculates line-by-line or snapshots for all eligible sales
     */
    public function getSalesOfficerCommissionEarned(int $officerId, ?string $dateTo = null, ?string $dateFrom = null): float
    {
        $officer = \App\Models\SalesOfficer::find($officerId);
        if (!$officer) return 0.0;

        $query = \App\Models\Sale::with(['items.product', 'returns.items'])
            ->whereNotIn('sale_status', ['cancelled', 'quotation'])
            ->where(function($q) use ($officerId) {
                $q->where('sales_officer_id', $officerId)
                  ->orWhere(function($sub) use ($officerId) {
                      $sub->where(function($nullQ) {
                          $nullQ->whereNull('sales_officer_id')
                                ->orWhere('sales_officer_id', 0)
                                ->orWhere('sales_officer_id', '');
                      })->whereHas('customer_relation', function($custQ) use ($officerId) {
                          $custQ->where('sales_officer_id', $officerId);
                      });
                  });
            });

        if ($dateFrom) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $sales = $query->get();
        $totalComm = 0;

        foreach ($sales as $sale) {
            $gross = (float)($sale->total_gross > 0 ? $sale->total_gross : $sale->total_bill_amount);
            $inlineDisc = 0;
            $totalSaleCogs = 0;

            foreach ($sale->items as $it) {
                $inlineDisc += (float) ($it->discount_amount ?? 0);
                $itQty = (float) ($it->qty_box ?? $it->qty ?? $it->total_pieces ?? 0);
                $itemCost = (float)($it->purchase_price ?? 0);
                if ($itemCost <= 0 && $it->product) {
                    $itemCost = (float)($it->product->purchase_price_per_piece ?? $it->product->purchase_price ?? 0);
                }
                $pieces = (float)($it->total_pieces > 0 ? $it->total_pieces : $itQty);
                $totalSaleCogs += ($pieces * $itemCost);
            }

            $addDisc = (float) ($sale->total_extradiscount ?? 0);
            $totalDiscount = $inlineDisc + $addDisc;
            if ($gross <= 0) $gross = (float)$sale->total_net + $totalDiscount;
            $billNet = (float) ($sale->total_net ?? ($gross - $totalDiscount));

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

            $netRealized = max(0, $billNet - $retAmount);
            $saleGrossProfit = max(0, $netRealized - $totalSaleCogs);

            $saleCommRate = (float)($sale->sales_officer_sale_comm_rate ?? $officer->sale_commission_rate ?? $officer->commission_rate ?? 0);
            $profitCommRate = (float)($sale->sales_officer_profit_comm_rate ?? $officer->profit_commission_rate ?? 0);

            $volComm = ($netRealized * $saleCommRate) / 100;
            $profComm = ($saleGrossProfit * $profitCommRate) / 100;

            $totalComm += ($volComm + $profComm);
        }

        return round($totalComm, 2);
    }

    /**
     * Get commission paid to a Sales Officer via Payment Vouchers
     */
    public function getSalesOfficerCommissionPaid(int $officerId, ?string $dateTo = null, ?string $dateFrom = null): float
    {
        $query = \App\Models\SalesOfficerPayout::where('sales_officer_id', $officerId);
        if ($dateFrom) {
            $query->whereDate('date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $query->whereDate('date', '<=', $dateTo);
        }

        return round((float)$query->sum('amount'), 2);
    }

    /**
     * Get remaining payable balance for a Sales Officer
     */
    public function getSalesOfficerBalance(int $officerId, ?string $dateTo = null): float
    {
        $earned = $this->getSalesOfficerCommissionEarned($officerId, $dateTo);
        $paid = $this->getSalesOfficerCommissionPaid($officerId, $dateTo);

        return round($earned - $paid, 2);
    }

    /**
     * Get total outstanding commission payable across all Sales Officers as of date
     */
    public function getTotalSalesOfficerPayableAsOfDate(?string $dateTo = null): float
    {
        $officers = \App\Models\SalesOfficer::all();
        $totalPayable = 0;

        foreach ($officers as $officer) {
            $bal = $this->getSalesOfficerBalance($officer->id, $dateTo);
            if ($bal > 0) {
                $totalPayable += $bal;
            }
        }

        return round($totalPayable, 2);
    }

    /**
     * Get total commission earned across all Sales Officers between two dates (for P&L)
     */
    public function getTotalSalesOfficerCommissionEarnedBetween(string $start, string $end): float
    {
        $officers = \App\Models\SalesOfficer::all();
        $total = 0;

        $startDateOnly = substr($start, 0, 10);
        $endDateOnly = substr($end, 0, 10);

        foreach ($officers as $officer) {
            $total += $this->getSalesOfficerCommissionEarned($officer->id, $endDateOnly, $startDateOnly);
        }

        return round($total, 2);
    }

    /**
     * Get all Expense Accounts from Chart of Accounts.
     * Matches accounts under Expense heads, EXP-* codes, FREIGHT, or Expense titles,
     * while excluding the system Purchase COGS control account (PURCHASE).
     */
    public function getExpenseAccounts()
    {
        return Account::query()
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id')
            ->where(function ($q) {
                $q->where('account_heads.type', 'Expense')
                  ->orWhereRaw("LOWER(COALESCE(account_heads.name, '')) LIKE '%expense%'")
                  ->orWhereRaw("LOWER(COALESCE(accounts.account_code, '')) LIKE 'exp%'")
                  ->orWhere('accounts.account_code', 'FREIGHT')
                  ->orWhereRaw("LOWER(COALESCE(accounts.title, '')) LIKE '%expense%'");
            })
            ->where(function ($q) {
                $q->whereNull('accounts.account_code')
                  ->orWhere('accounts.account_code', '!=', 'PURCHASE');
            })
            ->where('accounts.title', '!=', 'Purchase Expense')
            ->select(
                'accounts.*',
                'account_heads.name as head_name',
                'account_heads.type as head_type'
            )
            ->orderBy('accounts.title', 'asc')
            ->get();
    }

    /**
     * Build base posted JournalEntry query for an Expense Account,
     * excluding draft/cancelled vouchers, draft/cancelled/deleted sales, and soft-deleted purchases.
     */
    private function postedAccountJournalQuery(int $accountId)
    {
        return DB::table('journal_entries as je')
            ->leftJoin('voucher_masters as vm', function ($join) {
                $join->on('vm.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', VoucherMaster::class);
            })
            ->leftJoin('sales as s', function ($join) {
                $join->on('s.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', \App\Models\Sale::class);
            })
            ->leftJoin('purchases as p', function ($join) {
                $join->on('p.id', '=', 'je.source_id')
                     ->where('je.source_type', '=', \App\Models\Purchase::class);
            })
            ->where('je.account_id', $accountId)
            ->where(function ($q) {
                $q->where('je.source_type', '!=', VoucherMaster::class)
                  ->orWhereNull('je.source_type')
                  ->orWhere('vm.status', '=', VoucherMaster::STATUS_POSTED);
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

    /**
     * Get all Chart of Accounts for the general Account Ledger
     * (Cash, Bank, Cheque, Capital, Revenue, Liability, Expense, etc.).
     */
    public function getChartAccounts(?int $headId = null)
    {
        $query = Account::query()
            ->leftJoin('account_heads', 'account_heads.id', '=', 'accounts.head_id');

        if ($headId) {
            $query->where('accounts.head_id', $headId);
        }

        return $query->select(
                'accounts.*',
                'account_heads.name as head_name',
                'account_heads.type as head_type'
            )
            ->orderByRaw('CASE WHEN account_heads.name IS NULL THEN 1 ELSE 0 END')
            ->orderBy('account_heads.name', 'asc')
            ->orderBy('accounts.title', 'asc')
            ->get();
    }

    /**
     * Get Account opening balance strictly before a specific date (Y-m-d).
     */
    public function getAccountBalanceBeforeDate(int $accountId, string $date): float
    {
        $account = Account::with('head')->find($accountId);
        if (! $account) {
            return 0.0;
        }

        $dateOnly = substr($date, 0, 10);
        $opening = (float) ($account->opening_balance ?? 0);
        $isCreditNormal = $account->isCreditNormal();
        $signedOpening = $isCreditNormal ? -$opening : $opening;

        $prior = $this->postedAccountJournalQuery($accountId)
            ->whereDate('je.entry_date', '<', $dateOnly)
            ->selectRaw('COALESCE(SUM(je.debit), 0) as total_debit, COALESCE(SUM(je.credit), 0) as total_credit')
            ->first();

        $priorDr = $prior ? (float) $prior->total_debit : 0.0;
        $priorCr = $prior ? (float) $prior->total_credit : 0.0;

        $balance = $signedOpening + ($priorDr - $priorCr);

        return $isCreditNormal ? -$balance : $balance;
    }

    /**
     * Get Expense Account opening balance strictly before a specific date (Y-m-d).
     */
    public function getExpenseAccountBalanceBeforeDate(int $accountId, string $date): float
    {
        return $this->getAccountBalanceBeforeDate($accountId, $date);
    }

    /**
     * Get complete ledger entries for any Chart of Accounts account within a date range.
     */
    public function getAccountLedger(int $accountId, string $startDate, string $endDate): array
    {
        return $this->getExpenseAccountLedger($accountId, $startDate, $endDate);
    }

    /**
     * Get complete ledger entries for a single Expense Account within a date range.
     */
    public function getExpenseAccountLedger(int $accountId, string $startDate, string $endDate): array
    {
        $account = Account::with('head')->find($accountId);
        if (! $account) {
            return [
                'account'          => null,
                'opening_balance'  => 0.0,
                'total_debit'      => 0.0,
                'total_credit'     => 0.0,
                'closing_balance'  => 0.0,
                'is_credit_normal' => false,
                'transactions'     => [],
            ];
        }

        $startOnly = substr($startDate, 0, 10);
        $endOnly = substr($endDate, 0, 10);
        $isCreditNormal = $account->isCreditNormal();
        $openingBalance = round($this->getExpenseAccountBalanceBeforeDate($accountId, $startOnly), 2);

        $rawEntries = $this->postedAccountJournalQuery($accountId)
            ->whereDate('je.entry_date', '>=', $startOnly)
            ->whereDate('je.entry_date', '<=', $endOnly)
            ->select('je.id', 'je.source_type', 'je.source_id', 'je.entry_date', 'je.debit', 'je.credit', 'je.description', 'je.party_type', 'je.party_id')
            ->orderBy('je.entry_date', 'asc')
            ->orderBy('je.id', 'asc')
            ->get();

        // Preload sources and parties to avoid N+1 queries
        $vmIds = $rawEntries->where('source_type', VoucherMaster::class)->pluck('source_id')->filter()->unique()->values();
        $evIds = $rawEntries->where('source_type', \App\Models\ExpenseVoucher::class)->pluck('source_id')->filter()->unique()->values();
        $pvIds = $rawEntries->where('source_type', \App\Models\PaymentVoucher::class)->pluck('source_id')->filter()->unique()->values();
        $rvIds = $rawEntries->where('source_type', \App\Models\ReceiptsVoucher::class)->pluck('source_id')->filter()->unique()->values();
        $purIds = $rawEntries->where('source_type', \App\Models\Purchase::class)->pluck('source_id')->filter()->unique()->values();
        $saleIds = $rawEntries->where('source_type', \App\Models\Sale::class)->pluck('source_id')->filter()->unique()->values();

        $voucherMasters = $vmIds->isNotEmpty() ? VoucherMaster::whereIn('id', $vmIds)->get()->keyBy('id') : collect();
        $expenseVouchers = $evIds->isNotEmpty() ? \App\Models\ExpenseVoucher::whereIn('id', $evIds)->get()->keyBy('id') : collect();
        $paymentVouchers = $pvIds->isNotEmpty() ? \App\Models\PaymentVoucher::whereIn('id', $pvIds)->get()->keyBy('id') : collect();
        $receiptVouchers = $rvIds->isNotEmpty() ? \App\Models\ReceiptsVoucher::whereIn('id', $rvIds)->get()->keyBy('id') : collect();
        $purchases = $purIds->isNotEmpty() ? DB::table('purchases')->whereIn('id', $purIds)->pluck('invoice_no', 'id') : collect();
        $sales = $saleIds->isNotEmpty() ? DB::table('sales')->whereIn('id', $saleIds)->pluck('invoice_no', 'id') : collect();

        // Map PVIDs to PaymentVoucher IDs for clickable print links on VoucherMaster payment entries
        $pvidRefs = [];
        foreach ($voucherMasters as $vm) {
            if (!empty($vm->remarks) && preg_match('/Ref:\s*([^)]+)/', $vm->remarks, $m)) {
                $pvidRefs[] = trim($m[1]);
            }
        }
        $pvidToIdMap = !empty($pvidRefs)
            ? DB::table('payment_vouchers')->whereIn('pvid', $pvidRefs)->pluck('id', 'pvid')
            : collect();

        $custIds = $rawEntries->where('party_type', Customer::class)->pluck('party_id')->filter()->unique()->values();
        $vendIds = $rawEntries->where('party_type', \App\Models\Vendor::class)->pluck('party_id')->filter()->unique()->values();
        $soIds = $rawEntries->where('party_type', \App\Models\SalesOfficer::class)->pluck('party_id')->filter()->unique()->values();
        $accPartyIds = $rawEntries->where('party_type', Account::class)->pluck('party_id')->filter()->unique()->values();

        $customersMap = $custIds->isNotEmpty() ? DB::table('customers')->whereIn('id', $custIds)->pluck('customer_name', 'id') : collect();
        $vendorsMap = $vendIds->isNotEmpty() ? DB::table('vendors')->whereIn('id', $vendIds)->pluck('name', 'id') : collect();
        $soMap = $soIds->isNotEmpty() ? DB::table('sales_officers')->whereIn('id', $soIds)->pluck('name', 'id') : collect();
        $accMap = $accPartyIds->isNotEmpty() ? DB::table('accounts')->whereIn('id', $accPartyIds)->pluck('title', 'id') : collect();

        $runningBalance = $openingBalance;
        $totalDebit = 0.0;
        $totalCredit = 0.0;
        $transactions = [];

        foreach ($rawEntries as $idx => $entry) {
            $debit = (float) ($entry->debit ?? 0);
            $credit = (float) ($entry->credit ?? 0);
            $totalDebit += $debit;
            $totalCredit += $credit;

            $runningBalance = $isCreditNormal
                ? ($runningBalance + $credit - $debit)
                : ($runningBalance + $debit - $credit);

            $voucherNo = '-';
            $voucherUrl = null;
            $voucherType = 'Journal Entry';

            if ($entry->source_type === \App\Models\ExpenseVoucher::class && $entry->source_id) {
                $ev = $expenseVouchers->get($entry->source_id);
                $voucherNo = $ev ? ($ev->evid ?: ('EV-' . $ev->id)) : ('EV-' . $entry->source_id);
                $voucherType = 'Expense Voucher';
                try {
                    $voucherUrl = route('expenseprint', $entry->source_id);
                } catch (\Throwable $e) {
                }
            } elseif ($entry->source_type === VoucherMaster::class && $entry->source_id) {
                $vm = $voucherMasters->get($entry->source_id);
                if ($vm) {
                    $voucherNo = $vm->voucher_no;
                    $voucherType = ucfirst($vm->voucher_type) . ' Voucher';
                    if (!empty($vm->remarks) && preg_match('/Ref:\s*([^)]+)/', $vm->remarks, $m)) {
                        $refCode = trim($m[1]);
                        $voucherNo = $refCode . ' (' . $vm->voucher_no . ')';
                        if (isset($pvidToIdMap[$refCode])) {
                            try {
                                $voucherUrl = route('Paymentprint', $pvidToIdMap[$refCode]);
                            } catch (\Throwable $e) {
                            }
                        }
                    } elseif ($vm->voucher_type === VoucherMaster::TYPE_PAYMENT) {
                        try {
                            $voucherUrl = route('Paymentprint', $vm->id);
                        } catch (\Throwable $e) {
                        }
                    }
                }
            } elseif ($entry->source_type === \App\Models\PaymentVoucher::class && $entry->source_id) {
                $pv = $paymentVouchers->get($entry->source_id);
                $voucherNo = $pv ? ($pv->pvid ?: ('PV-' . $pv->id)) : ('PV-' . $entry->source_id);
                $voucherType = 'Payment Voucher';
                try {
                    $voucherUrl = route('Paymentprint', $entry->source_id);
                } catch (\Throwable $e) {
                }
            } elseif ($entry->source_type === \App\Models\ReceiptsVoucher::class && $entry->source_id) {
                $rv = $receiptVouchers->get($entry->source_id);
                $voucherNo = $rv ? ($rv->rvid ?: ('RV-' . $rv->id)) : ('RV-' . $entry->source_id);
                $voucherType = 'Receipt Voucher';
                try {
                    $voucherUrl = route('print', $entry->source_id);
                } catch (\Throwable $e) {
                }
            } elseif ($entry->source_type === \App\Models\Purchase::class && $entry->source_id) {
                $invNo = $purchases->get($entry->source_id);
                $voucherNo = $invNo ?: ('PUR-' . $entry->source_id);
                $voucherType = 'Purchase';
                try {
                    $voucherUrl = route('purchase.invoice', $entry->source_id);
                } catch (\Throwable $e) {
                }
            } elseif ($entry->source_type === \App\Models\Sale::class && $entry->source_id) {
                $invNo = $sales->get($entry->source_id);
                $voucherNo = $invNo ?: ('SALE-' . $entry->source_id);
                $voucherType = 'Sale';
                try {
                    $voucherUrl = route('sales.invoice', $entry->source_id);
                } catch (\Throwable $e) {
                }
            } elseif ($entry->source_type === \App\Models\AccountHistory::class && $entry->source_id) {
                $voucherNo = 'ADJ-' . $entry->source_id;
                $voucherType = 'Balance Adjustment';
            } elseif (!empty($entry->description) && preg_match('/#([A-Za-z0-9\-]+)/', $entry->description, $m)) {
                $voucherNo = $m[1];
            }

            $partyName = null;
            if ($entry->party_type === Customer::class && $entry->party_id) {
                $partyName = $customersMap->get($entry->party_id);
            } elseif ($entry->party_type === \App\Models\Vendor::class && $entry->party_id) {
                $partyName = $vendorsMap->get($entry->party_id);
            } elseif ($entry->party_type === \App\Models\SalesOfficer::class && $entry->party_id) {
                $partyName = $soMap->get($entry->party_id);
            } elseif ($entry->party_type === Account::class && $entry->party_id) {
                $partyName = $accMap->get($entry->party_id);
            }

            $description = $entry->description ?: $voucherType;
            if ($partyName && !str_contains(strtolower($description), strtolower($partyName))) {
                $description .= ' [Party: ' . $partyName . ']';
            }

            $parsedDate = $entry->entry_date ? \Carbon\Carbon::parse($entry->entry_date) : null;

            $transactions[] = [
                'sno'          => $idx + 1,
                'entry_id'     => $entry->id,
                'sort_date'    => $parsedDate ? $parsedDate->format('Y-m-d') : '1970-01-01',
                'date'         => $parsedDate ? $parsedDate->format('d-M-Y') : '-',
                'voucher_no'   => $voucherNo,
                'voucher_type' => $voucherType,
                'voucher_url'  => $voucherUrl,
                'description'  => $description,
                'debit'        => round($debit, 2),
                'credit'       => round($credit, 2),
                'balance'      => round($runningBalance, 2),
            ];
        }

        return [
            'account'          => $account,
            'opening_balance'  => round($openingBalance, 2),
            'total_debit'      => round($totalDebit, 2),
            'total_credit'     => round($totalCredit, 2),
            'closing_balance'  => round($runningBalance, 2),
            'is_credit_normal' => $isCreditNormal,
            'transactions'     => $transactions,
        ];
    }
}
