<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\AccountHead;
use App\Models\AccountHistory;
use App\Models\JournalEntry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountsHeadController extends Controller
{
    public function index()
    {
        $heads = AccountHead::all();

        // Exclude system control accounts (AR, AP, SALES, PURCHASE)
        $excludedCodes = ['AR', 'AP', 'SALES', 'PURCHASE'];
        $excludedTitles = ['Accounts Receivable', 'Accounts Payable', 'Sales Revenue', 'Purchase Expense'];

        $accounts = Account::with(['head', 'histories.user'])
            ->whereNotIn('account_code', $excludedCodes)
            ->whereNotIn('title', $excludedTitles)
            ->orderBy('id', 'asc')
            ->get();

        return view('admin_panel.chart_of_accounts', compact('heads', 'accounts'));
    }

    public function storeHead(Request $request)
    {
        $request->validate([
            'name' => 'required|unique:account_heads,name',
        ]);

        AccountHead::create([
            'name' => $request->name,
        ]);

        return back()->with('success', 'Account Head added successfully!');
    }

    public function storeAccount(Request $request)
    {
        $request->validate([
            'head_id' => 'required|exists:account_heads,id',
            'title' => 'required',
            'opening_balance' => 'required|numeric',
            'type' => 'required',
        ]);

        $initialBalance = (float) $request->opening_balance;

        $account = Account::create([
            'head_id' => $request->head_id,
            'title' => $request->title,
            'opening_balance' => $initialBalance,
            'current_balance' => $initialBalance, // Sync current balance initially
            'type' => $request->type,
            'status' => $request->has('status') ? 1 : 0,
        ]);

        $account->account_code = 'ACC-'.str_pad($account->id, 4, '0', STR_PAD_LEFT);
        $account->save();

        // Log initial balance history
        AccountHistory::create([
            'account_id' => $account->id,
            'old_balance' => 0,
            'new_balance' => $initialBalance,
            'user_id' => auth()->id(),
            'user_name' => auth()->user()->name ?? 'User',
            'note' => 'Account created with initial balance: Rs ' . number_format($initialBalance, 2),
        ]);

        return back()->with('success', 'Account added successfully!');
    }

    public function updateAccount(Request $request, $id)
    {
        $request->validate([
            'head_id' => 'required|exists:account_heads,id',
            'title' => 'required',
            'opening_balance' => 'required|numeric',
            'current_balance' => 'required|numeric',
            'type' => 'required',
        ]);

        $account = Account::findOrFail($id);

        $oldOpening = (float) $account->opening_balance;
        $newOpening = (float) $request->opening_balance;

        $oldCurrent = (float) $account->current_balance;
        $newCurrent = (float) $request->current_balance;

        DB::transaction(function () use ($request, $account, $oldOpening, $newOpening, $oldCurrent, $newCurrent) {
            $account->title = $request->title;
            $account->head_id = $request->head_id;
            $account->type = $request->type;
            $account->opening_balance = $newOpening;
            $account->current_balance = $newCurrent;
            $account->status = $request->has('status') ? 1 : 0;

            $account->save();

            // Calculate whether journal entries + opening_balance match the requested current_balance
            $totalDebits = (float) JournalEntry::where('account_id', $account->id)->sum('debit');
            $totalCredits = (float) JournalEntry::where('account_id', $account->id)->sum('credit');
            $journalCalculated = $newOpening + $totalDebits - $totalCredits;
            $journalDiff = round($newCurrent - $journalCalculated, 2);

            // Create detailed audit log entry if opening balance, current balance changed, note provided, or journal adjustment needed
            if ($oldOpening != $newOpening || $oldCurrent != $newCurrent || $request->filled('note') || abs($journalDiff) >= 0.01) {
                $user = auth()->user();

                $noteParts = [];
                if ($oldCurrent != $newCurrent) {
                    $diff = $newCurrent - $oldCurrent;
                    $diffStr = ($diff >= 0 ? '+' : '') . number_format($diff, 2);
                    $noteParts[] = "Current Balance: Rs " . number_format($oldCurrent, 2) . " -> Rs " . number_format($newCurrent, 2) . " (Diff: " . $diffStr . ")";
                }
                if ($oldOpening != $newOpening) {
                    $noteParts[] = "Opening: Rs " . number_format($oldOpening, 2) . " -> Rs " . number_format($newOpening, 2);
                }
                if ($request->filled('note')) {
                    $noteParts[] = "Reason: " . $request->note;
                }
                if (empty($noteParts) && abs($journalDiff) >= 0.01) {
                    $noteParts[] = "Ledger balance synced to Rs " . number_format($newCurrent, 2);
                }

                $history = AccountHistory::create([
                    'account_id' => $account->id,
                    'old_balance' => $oldCurrent,
                    'new_balance' => $newCurrent,
                    'user_id' => $user ? $user->id : null,
                    'user_name' => $user ? $user->name : 'User',
                    'note' => implode(' | ', $noteParts),
                ]);

                // Record adjustment journal entry so Ledger and Balance Sheet reflect the updated current_balance
                if (abs($journalDiff) >= 0.01) {
                    JournalEntry::create([
                        'source_type' => AccountHistory::class,
                        'source_id'   => $history->id,
                        'account_id'  => $account->id,
                        'entry_date'  => now()->toDateString(),
                        'debit'       => $journalDiff > 0 ? $journalDiff : 0,
                        'credit'      => $journalDiff < 0 ? abs($journalDiff) : 0,
                        'description' => $request->filled('note')
                            ? 'Manual Balance Adjustment: ' . $request->note
                            : 'Manual Balance Adjustment (Chart of Accounts Edit)',
                    ]);
                }
            }
        });

        return back()->with('success', 'Account "' . $account->title . '" ledger balance updated successfully!');
    }

    public function showLedger($id, Request $request)
    {
        $account = Account::with('head')->findOrFail($id);

        // Dynamically calculate accurate live balance from journal entries + opening balance
        $totalDebits = (float) JournalEntry::where('account_id', $id)->sum('debit');
        $totalCredits = (float) JournalEntry::where('account_id', $id)->sum('credit');
        $isCreditNormal = $account->isCreditNormal();

        $calculatedBalance = (float) ($account->opening_balance ?? 0) + $totalDebits - $totalCredits;

        // Auto-heal current_balance in database if it went out of sync
        if (round((float) $account->current_balance, 2) !== round($calculatedBalance, 2)) {
            $account->current_balance = $calculatedBalance;
            $account->save();
        }

        // Display balance in the account's natural normal-balance direction
        $displayBalance = $isCreditNormal
            ? (float) ($account->opening_balance ?? 0) + $totalCredits - $totalDebits
            : $calculatedBalance;

        $query = JournalEntry::where('account_id', $id)
            ->with('party')
            ->orderBy('entry_date', 'asc')
            ->orderBy('id', 'asc');

        if ($request->has('from_date') && $request->has('to_date') && $request->from_date && $request->to_date) {
            $query->whereBetween('entry_date', [$request->from_date, $request->to_date]);
        }

        $entries = $query->get();

        return view('admin_panel.accounts.ledger', compact('account', 'entries', 'displayBalance', 'isCreditNormal'));
    }

    public function toggleStatus($id)
    {
        $account = Account::findOrFail($id);
        $account->status = ! $account->status;
        $account->save();

        return back()->with('success', 'Account status updated successfully!');
    }
}
