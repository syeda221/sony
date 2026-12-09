<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use App\Models\AccountHead;
use App\Models\Account;

class AccountsAndHeadsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function () {
            // Create or get Bank head
            $bankHead = AccountHead::firstOrCreate(
                ['name' => 'Bank'],
                ['opening_balance' => 0]
            );

            // Create or get Cash head
            $cashHead = AccountHead::firstOrCreate(
                ['name' => 'Cash'],
                ['opening_balance' => 0]
            );

            // Create a common bank account (UBL) under Bank head
            Account::firstOrCreate(
                ['title' => 'UBL Bank', 'head_id' => $bankHead->id],
                ['account_code' => 'UBL', 'opening_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );

            // Create Cash in Hand under Cash head
            Account::firstOrCreate(
                ['title' => 'Cash in Hand', 'head_id' => $cashHead->id],
                ['account_code' => 'CASH', 'opening_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );

            // Equity & Capital head + Owner's Capital
            $equityHead = AccountHead::firstOrCreate(
                ['name' => 'Equity & Capital'],
                ['type' => 'Equity', 'opening_balance' => 0]
            );
            Account::firstOrCreate(
                ['account_code' => 'CAP-0001'],
                [
                    'head_id'         => $equityHead->id,
                    'title'           => "Owner's Capital",
                    'opening_balance' => 0,
                    'current_balance' => 0,
                    'type'            => 'Credit',
                    'status'          => 1,
                ]
            );

            // Expense head + standard expense accounts
            $expenseHead = AccountHead::firstOrCreate(
                ['name' => 'Expense'],
                ['type' => 'Expense', 'opening_balance' => 0]
            );
            Account::firstOrCreate(
                ['title' => 'Petrol Expense', 'head_id' => $expenseHead->id],
                ['account_code' => 'EXP-006', 'opening_balance' => 0, 'current_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );
            Account::firstOrCreate(
                ['title' => 'Office Expense', 'head_id' => $expenseHead->id],
                ['account_code' => 'EXP-007', 'opening_balance' => 0, 'current_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );

            // Revenue / Income head + Other Income
            $revenueHead = AccountHead::firstOrCreate(
                ['name' => 'Revenue & Income'],
                ['type' => 'Revenue', 'opening_balance' => 0]
            );
            Account::firstOrCreate(
                ['title' => 'Other Income', 'head_id' => $revenueHead->id],
                ['account_code' => 'INC-0001', 'opening_balance' => 0, 'current_balance' => 0, 'type' => 'Credit', 'status' => 1]
            );

            // Fixed Assets head + standard fixed asset accounts
            $fixedAssetHead = AccountHead::firstOrCreate(
                ['name' => 'Fixed Assets'],
                ['type' => 'Asset', 'opening_balance' => 0]
            );
            Account::firstOrCreate(
                ['title' => 'Furniture & Fixtures', 'head_id' => $fixedAssetHead->id],
                ['account_code' => 'FA-0001', 'opening_balance' => 0, 'current_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );
            Account::firstOrCreate(
                ['title' => 'Office Equipment', 'head_id' => $fixedAssetHead->id],
                ['account_code' => 'FA-0002', 'opening_balance' => 0, 'current_balance' => 0, 'type' => 'Debit', 'status' => 1]
            );
        });
    }
}
