<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Trial Balance ({{ $from_date }} to {{ $to_date }})</title>
    <style>
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 11px;
            color: #1e293b;
            margin: 18px;
        }
        .header {
            text-align: center;
            margin-bottom: 14px;
            border-bottom: 2px solid #1e293b;
            padding-bottom: 8px;
        }
        .header h2 {
            margin: 0 0 4px 0;
            font-size: 16px;
            text-transform: uppercase;
        }
        .header h3 {
            margin: 0 0 4px 0;
            font-size: 13px;
            color: #334155;
        }
        .header p {
            margin: 0;
            font-size: 10px;
            color: #64748b;
        }
        table {
            width: 100%;
            border-collapse: collapse;
        }
        th, td {
            border: 1px solid #cbd5e1;
            padding: 6px 8px;
        }
        th {
            background-color: #1e293b;
            color: #ffffff;
            font-size: 10px;
            text-transform: uppercase;
        }
        .text-center { text-align: center; }
        .text-end { text-align: right; }
        .fw-bold { font-weight: bold; }
        tfoot td {
            background-color: #f8fafc;
            font-weight: bold;
            border-top: 2px solid #475569;
        }
        .balanced { color: #15803d; }
        .unbalanced { color: #b91c1c; }
    </style>
</head>
<body>
    <div class="header">
        <h2>{{ $companyName }}</h2>
        <h3>Trial Balance</h3>
        <p>Period: {{ $from_date }} to {{ $to_date }}</p>
    </div>

    <table>
        <thead>
            <tr>
                <th class="text-center" style="width: 45px;">S.No</th>
                <th>Account Name</th>
                <th class="text-end" style="width: 120px;">Debit</th>
                <th class="text-end" style="width: 120px;">Credit</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $r)
                <tr>
                    <td class="text-center">{{ $r['sno'] }}</td>
                    <td>{{ $r['account_name'] }}</td>
                    <td class="text-end">{{ $r['debit'] > 0 ? number_format($r['debit'], 2) : '-' }}</td>
                    <td class="text-end">{{ $r['credit'] > 0 ? number_format($r['credit'], 2) : '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center">No posted account balances found for the selected period.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="text-end">Total</td>
                <td class="text-end">{{ number_format($total_debit, 2) }}</td>
                <td class="text-end">{{ number_format($total_credit, 2) }}</td>
            </tr>
            <tr>
                <td colspan="2" class="text-end">Difference (Total Debit - Total Credit)</td>
                <td colspan="2" class="text-end {{ $is_balanced ? 'balanced' : 'unbalanced' }}">
                    {{ number_format($difference, 2) }} ({{ $is_balanced ? 'Balanced' : 'Out of Balance' }})
                </td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
