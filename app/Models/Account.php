<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use HasFactory;

    protected $guarded = [];

    public function head()
    {
        return $this->belongsTo(AccountHead::class, 'head_id');
    }

    public function histories()
    {
        return $this->hasMany(AccountHistory::class, 'account_id')->latest();
    }

    /**
     * Determine whether this account has a Credit-normal balance
     * (Capital, Equity, Liability, Payable, Revenue, Income).
     */
    public function isCreditNormal(): bool
    {
        if (strtolower((string) $this->type) === 'credit') {
            return true;
        }

        $code = strtoupper((string) ($this->account_code ?? ''));
        if (in_array($code, ['AP', 'SALES', 'DISC_REC'])
            || str_starts_with(strtolower($code), 'rev')
            || str_starts_with(strtolower($code), 'inc')) {
            return true;
        }

        $head = $this->head;
        if ($head) {
            $headType = strtolower(trim((string) ($head->type ?? '')));
            if (in_array($headType, ['liability', 'revenue', 'income'])) {
                return true;
            }
            $headName = strtolower(trim((string) ($head->name ?? '')));
            foreach (['liability', 'payable', 'revenue', 'income'] as $kw) {
                if (str_contains($headName, $kw)) {
                    return true;
                }
            }
        }

        $title = strtolower((string) ($this->title ?? ''));
        foreach (['payable', 'revenue'] as $kw) {
            if (str_contains($title, $kw)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Determine whether this account is an active Cash / Bank / Liquid Asset account
     * suitable for Cash & Bank transfers, receipts, and payments.
     */
    public function isCashBankAccount(): bool
    {
        if ((int) $this->status !== 1 || $this->isCreditNormal()) {
            return false;
        }

        $code = strtoupper((string) ($this->account_code ?? ''));
        if (in_array($code, ['AP', 'AR', 'PURCHASE', 'SALES', 'CAP-0001', 'DISC_REC', 'FREIGHT', 'GEN-EXP'])) {
            return false;
        }

        $codeLower = strtolower($code);
        foreach (['exp', 'rev', 'inc', 'freight'] as $prefix) {
            if (str_starts_with($codeLower, $prefix)) {
                return false;
            }
        }
        if (str_contains($codeLower, 'cap') || str_contains($codeLower, 'disc')) {
            return false;
        }

        $titleLower = strtolower(trim((string) ($this->title ?? '')));
        foreach (['expense', 'capital', 'owner', 'revenue', 'payable', 'receivable', 'discount', 'freight'] as $kw) {
            if (str_contains($titleLower, $kw)) {
                return false;
            }
        }

        $head = $this->head;
        $headNameLower = strtolower(trim((string) ($head->name ?? '')));
        $headTypeLower = strtolower(trim((string) ($head->type ?? '')));

        if (in_array($headTypeLower, ['expense', 'revenue', 'income', 'equity', 'liability', 'fixed asset'])) {
            return false;
        }

        foreach (['expense', 'revenue', 'income', 'capital', 'equity', 'liability', 'payable'] as $kw) {
            if (str_contains($headNameLower, $kw)) {
                return false;
            }
        }

        if (in_array($headNameLower, ['assets', 'asset', 'fixed assets', 'fixed asset', 'property, plant & equipment', 'property & equipment', 'ppe'])) {
            return false;
        }

        if ((str_contains($headNameLower, 'fixed') || str_contains($headNameLower, 'property') || str_contains($headNameLower, 'equipment') || str_contains($headNameLower, 'machinery') || str_contains($headNameLower, 'furniture') || str_contains($headNameLower, 'vehicle') || str_contains($headNameLower, 'building') || str_contains($headNameLower, 'land'))
            && !str_contains($headNameLower, 'current')
            && !str_contains($headNameLower, 'cash')
            && !str_contains($headNameLower, 'bank')
            && !str_contains($headNameLower, 'cheque')) {
            return false;
        }

        return true;
    }
}
