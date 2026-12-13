<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $all ? 'Full Business Report' : $sections[0]['title'] . ' Report' }}</title>
    <style>
        @page {
            margin: 28px 32px 34px 32px;
            @bottom-left {
                content: "Silva LPG Trading";
                color: #6b7280;
                font-size: 8px;
            }
            @bottom-right {
                content: "Page " counter(page) " of " counter(pages);
                color: #6b7280;
                font-size: 8px;
            }
        }

        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1f2937;
            font-size: 8.5px;
            line-height: 1.35;
        }

        .header {
            border-bottom: 3px solid #7a1f24;
            margin-bottom: 12px;
            padding-bottom: 8px;
        }

        .brand {
            color: #7a1f24;
            font-size: 18px;
            font-weight: bold;
            margin: 0;
        }

        .document-title {
            color: #111827;
            font-size: 13px;
            font-weight: bold;
            margin: 3px 0 0 0;
        }

        .header-meta {
            width: 100%;
            margin-top: 7px;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .header-meta td {
            color: #4b5563;
            padding: 3px 5px;
            vertical-align: top;
            text-align: center;
            border: 1px solid #e5e7eb;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .header-meta strong {
            color: #7a1f24;
            font-size: 7px;
            text-transform: uppercase;
            margin-right: 4px;
        }

        .section {
            page-break-before: always;
            margin-bottom: 12px;
        }

        .section.first {
            page-break-before: auto;
        }

        .section-title {
            color: #7a1f24;
            border-bottom: 1px solid #d1d5db;
            font-size: 12px;
            margin: 0 0 5px 0;
            padding-bottom: 4px;
        }

        .description {
            color: #6b7280;
            margin: 0 0 7px 0;
        }

        .framework {
            width: 100%;
            border-collapse: collapse;
            margin: 8px 0;
            table-layout: fixed;
        }

        .framework td {
            border: 1px solid #e5e7eb;
            padding: 5px;
            vertical-align: middle;
            text-align: center;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .framework td:first-child {
            width: 50%;
            background: #f8fafc;
            color: #7a1f24;
            font-size: 7px;
            text-transform: uppercase;
            font-weight: bold;
        }

        .framework td:last-child {
            width: 50%;
        }

        .framework tr,
        .header-meta tr {
            page-break-inside: avoid;
        }

        .kpi-grid {
            width: 100%;
            border-collapse: separate;
            border-spacing: 4px;
            margin: 0 -4px 7px -4px;
            table-layout: fixed;
        }

        .kpi-grid td {
            width: 25%;
            border: 1px solid #e5e7eb;
            padding: 6px 7px;
            vertical-align: top;
            background: #fafafa;
            text-align: center;
        }

        .kpi-grid tr {
            page-break-inside: avoid;
        }

        .kpi-card {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        .kpi-card td {
            width: 100%;
            border: 0;
            padding: 0;
        }

        .kpi-grid thead th {
            background: #7a1f24;
            color: #ffffff;
            padding: 5px 7px;
            text-align: center;
            font-size: 8.5px;
            text-transform: uppercase;
        }

        .kpi-label {
            color: #6b7280;
            font-size: 7px;
            text-transform: uppercase;
            min-height: 9px;
        }

        .kpi-value {
            color: #111827;
            font-size: 11px;
            font-weight: bold;
            margin-top: 3px;
            text-align: center;
            white-space: nowrap;
            overflow-wrap: normal;
            font-variant-numeric: tabular-nums;
        }

        .kpi-sub {
            color: #9ca3af;
            font-size: 7px;
            margin-top: 3px;
            min-height: 10px;
        }

        .insights {
            margin: 4px 0 8px 14px;
            padding: 0;
        }

        .insights li {
            margin-bottom: 2px;
        }

        h3 {
            color: #111827;
            font-size: 9.5px;
            margin: 10px 0 3px 0;
        }

        table.data {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
            margin-bottom: 7px;
            word-spacing: 0;
        }

        table.data th {
            background: #7a1f24;
            color: #ffffff;
            font-size: 7px;
            font-weight: bold;
            padding: 5px 6px;
            text-align: center;
            text-transform: uppercase;
            vertical-align: middle;
            white-space: normal;
            overflow-wrap: anywhere;
            border-right: 1px solid #a65a5f;
            page-break-inside: avoid;
        }

        table.data thead {
            display: table-header-group;
        }

        table.data thead th.table-title {
            background: #7a1f24;
            color: #ffffff;
            padding: 6px 7px;
            text-align: center;
            text-transform: uppercase;
            font-size: 8.5px;
        }

        table.data thead th.table-description {
            background: #f8fafc;
            color: #6b7280;
            border: 1px solid #e5e7eb;
            padding: 4px 7px;
            text-align: center;
            font-size: 7px;
            font-style: italic;
        }

        table.data tbody tr,
        table.data tfoot tr,
        table.data thead tr {
            page-break-inside: avoid;
        }

        table.data td {
            border-bottom: 1px solid #e5e7eb;
            font-size: 7px;
            padding: 4px 6px;
            text-align: center;
            vertical-align: middle;
            white-space: normal;
            overflow-wrap: anywhere;
            border-right: 1px solid #f1f5f9;
            font-variant-numeric: tabular-nums;
        }

        table.data th:last-child,
        table.data td:last-child {
            border-right: 0;
        }

        table.data tbody tr,
        table.data tfoot tr {
            page-break-inside: avoid;
        }

        table.data tr:nth-child(even) td {
            background: #fafafa;
        }

        table.data tfoot td {
            background: #f3f4f6;
            border-top: 2px solid #9ca3af;
            font-weight: bold;
        }

        table.data tr.income-subtotal td {
            background: #f3f4f6;
            border-top: 1px solid #9ca3af;
            font-weight: bold;
        }

        table.data tr.income-net td {
            background: #fce7f3;
            border-top: 2px solid #7a1f24;
            border-bottom: 2px solid #7a1f24;
            color: #7a1f24;
            font-size: 8px;
            font-weight: bold;
        }

        table.data.compact th,
        table.data.compact td {
            font-size: 6px;
            padding: 4px 3px;
        }

        .right,
        .r {
            text-align: center;
            white-space: nowrap;
        }

        .table-note,
        .empty {
            color: #9ca3af;
            font-size: 7px;
            font-style: italic;
            margin: 0 0 4px 0;
        }
    </style>
</head>

<body>
    <div class="header">
        <p class="brand">Silva LPG Trading</p>
        <p class="document-title">{{ $all ? 'Full Business Report' : $sections[0]['title'] . ' Report' }}</p>
        <table class="header-meta">
            <colgroup>
                <col style="width: 25%">
                <col style="width: 25%">
                <col style="width: 25%">
                <col style="width: 25%">
            </colgroup>
            <tr>
                <td><strong>Report ID</strong></td>
                <td>{{ $reportId }}</td>
                <td><strong>Generated by</strong></td>
                <td>{{ $generatedBy }}</td>
            </tr>
            <tr>
                <td><strong>Generated on</strong></td>
                <td>{{ $generatedAt->format('F j, Y g:i A') }}</td>
                <td><strong>Date range</strong></td>
                <td>{{ \Carbon\Carbon::parse($f['from'])->format('M j, Y') }} – {{ \Carbon\Carbon::parse($f['to'])->format('M j, Y') }}</td>
            </tr>
        </table>
    </div>

    @foreach($sections as $section)
    @php
        $source = match ($section['key']) {
            'sales' => 'Sales module',
            'expenses' => 'Expenses module',
            'payments' => 'Payments / Sales module',
            'inventory' => 'Inventory module',
            'customers' => 'Customers / Orders module',
            'delivery' => 'Delivery / Orders module',
            'cancelled' => 'Orders cancellation module',
            default => 'Reports module',
        };
        $how = match ($section['key']) {
            'payments' => 'Payment method and payment status',
            'expenses' => 'Expense category and expense transaction',
            'sales' => 'Sale, fulfillment, and payment',
            'inventory' => 'Stock movement and transaction type',
            default => 'System transaction and report category',
        };
    @endphp
    <div class="section {{ $loop->first ? 'first' : '' }}">
        <h2 class="section-title">{{ $section['title'] }}</h2>
        @if(!empty($section['description']))
        <p class="description">{{ $section['description'] }}</p>
        @endif

        <table class="framework">
            <colgroup>
                <col style="width: 50%">
                <col style="width: 50%">
            </colgroup>
            <tr>
                <td>WHO</td><td>{{ $generatedBy }} · record creators shown below</td>
            </tr>
            <tr>
                <td>WHAT</td><td>{{ $section['title'] }} · {{ $section['key'] }}</td>
            </tr>
            <tr>
                <td>WHEN</td><td>{{ $generatedAt->format('M j, Y g:i A') }} · {{ $f['days'] }} day(s)</td>
            </tr>
            <tr>
                <td>WHERE</td><td>Silva LPG Trading, Davao City · {{ $source }}</td>
            </tr>
            <tr>
                <td>HOW</td><td>{{ $how }}</td>
            </tr>
            <tr>
                <td>HOW MUCH</td><td>Amounts, quantities, counts, and totals</td>
            </tr>
        </table>

        @if(!empty($section['kpis']))
        <table class="kpi-grid">
            <colgroup>
                <col style="width: 25%">
                <col style="width: 25%">
                <col style="width: 25%">
                <col style="width: 25%">
            </colgroup>
            <thead>
                <tr>
                    <th colspan="4">Summary</th>
                </tr>
            </thead>
            @foreach(array_chunk($section['kpis'], 4) as $row)
            <tr>
                @foreach($row as $kpi)
                <td>
                    <table class="kpi-card">
                        <tr><td class="kpi-label">{{ $kpi['label'] }}</td></tr>
                        <tr><td class="kpi-value">{{ $kpi['value'] }}</td></tr>
                        @if($kpi['sub'])<tr><td class="kpi-sub">{{ $kpi['sub'] }}</td></tr>@endif
                    </table>
                </td>
                @endforeach
                @for($pad = count($row); $pad < 4; $pad++)<td></td>@endfor
            </tr>
            @endforeach
        </table>
        @endif

        @if(!empty($section['insights']))
        <h3>Key Findings</h3>
        <ul class="insights">
            @foreach($section['insights'] as $line)<li>{{ $line }}</li>@endforeach
        </ul>
        @endif

        @foreach($section['tables'] as $table)
        @if(empty($table['rows']))
        <table class="data {{ count($table['columns']) > 6 ? 'compact' : '' }}">
            <colgroup>
                @for($columnIndex = 0; $columnIndex < count($table['columns']); $columnIndex++)
                <col style="width: {{ number_format(100 / count($table['columns']), 4, '.', '') }}%">
                @endfor
            </colgroup>
            <thead>
                <tr><th class="table-title" colspan="{{ count($table['columns']) }}">{{ $table['title'] }}</th></tr>
                @if(!empty($table['note']))<tr><th class="table-description" colspan="{{ count($table['columns']) }}">{{ $table['note'] }}</th></tr>@endif
            </thead>
            <tbody>
                <tr><td class="empty" colspan="{{ count($table['columns']) }}">No records in this period.</td></tr>
            </tbody>
        </table>
        @else
        <table class="data {{ count($table['columns']) > 6 ? 'compact' : '' }}">
            <colgroup>
                @foreach($table['columns'] as $column)
                <col style="width: {{ number_format(100 / count($table['columns']), 4, '.', '') }}%">
                @endforeach
            </colgroup>
            <thead>
                <tr>
                    <th class="table-title" colspan="{{ count($table['columns']) }}">{{ $table['title'] }}</th>
                </tr>
                @if(!empty($table['note']))
                <tr>
                    <th class="table-description" colspan="{{ count($table['columns']) }}">{{ $table['note'] }}</th>
                </tr>
                @endif
                <tr>
                    @foreach($table['columns'] as $column)
                    <th class="{{ $column['align'] === 'right' ? 'right' : '' }}">{{ $column['label'] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach($table['rows'] as $row)
                @php
                    $incomeRowLabel = is_array($row[0] ?? null) ? ($row[0]['t'] ?? '') : ($row[0] ?? '');
                    $incomeSubtotals = ['Total Revenue', 'Total Expenses'];
                    $incomeRowClass = $table['title'] === 'Income statement'
                        ? (str_starts_with((string) $incomeRowLabel, 'Less:') ? 'income-subtotal'
                            : (in_array((string) $incomeRowLabel, $incomeSubtotals, true) ? 'income-subtotal'
                                : ((string) $incomeRowLabel === 'Net Income' ? 'income-net' : '')))
                        : '';
                @endphp
                <tr class="{{ $incomeRowClass }}">
                    @foreach($row as $columnIndex => $cell)
                    @php
                        $pdfCell = is_array($cell) ? $cell['t'] : $cell;
                        $pdfCell = str_replace('—', '0', (string) $pdfCell);
                    @endphp
                    <td class="{{ $table['columns'][$columnIndex]['align'] === 'right' ? 'right' : '' }}">{{ $pdfCell }}</td>
                    @endforeach
                </tr>
                @endforeach
            </tbody>
            @if(!empty($table['footer']))
            <tfoot>
                <tr>
                    @foreach($table['footer'] as $columnIndex => $cell)
                    <td class="{{ $table['columns'][$columnIndex]['align'] === 'right' ? 'right' : '' }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            </tfoot>
            @endif
        </table>
        @endif
        @endforeach
    </div>
    @endforeach
</body>
</html>
