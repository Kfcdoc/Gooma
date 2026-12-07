<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de auditoría — {{ $report['project']['code'] }}</title>
    <style>
        @page {
            margin: 16mm 10mm 18mm 10mm;
        }

        * {
            box-sizing: border-box;
            font-family: 'DejaVu Sans', sans-serif;
        }

        body {
            margin: 0;
            color: #1f2937;
            font-size: 7.5px;
            line-height: 1.35;
        }

        .header {
            border-bottom: 2px solid #b8860b;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }

        .brand {
            color: #8a6508;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: .5px;
        }

        h1 {
            font-size: 15px;
            margin: 2px 0 0;
            color: #111827;
        }

        .meta {
            margin-top: 4px;
            color: #4b5563;
        }

        .meta strong {
            color: #111827;
        }

        .summary {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }

        .summary td {
            border: 1px solid #e5d3a1;
            background: #fdf8ea;
            padding: 5px 7px;
            vertical-align: top;
        }

        .summary .label {
            color: #8a6508;
            font-size: 6.8px;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .summary .value {
            font-size: 9px;
            font-weight: bold;
            color: #111827;
        }

        .section-title {
            color: #8a6508;
            font-size: 9px;
            font-weight: bold;
            margin: 10px 0 4px;
            text-transform: uppercase;
            letter-spacing: .4px;
        }

        .entries {
            width: 100%;
            border-collapse: collapse;
        }

        .entries th {
            background: #3f2f0a;
            color: #ffffff;
            font-size: 6.7px;
            padding: 5px 4px;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: .2px;
        }

        .entries td {
            border-bottom: 1px solid #e5e7eb;
            padding: 4px;
            vertical-align: top;
        }

        .entries tr:nth-child(even) td {
            background: #fafafa;
        }

        .entries tr {
            page-break-inside: avoid;
        }

        .muted {
            color: #6b7280;
            font-size: 6.7px;
        }

        .amount {
            font-weight: bold;
            white-space: nowrap;
        }

        .change-before {
            color: #92400e;
        }

        .change-after {
            color: #166534;
        }

        .empty {
            padding: 18px;
            text-align: center;
            color: #6b7280;
            border: 1px dashed #d1d5db;
        }

        .footer {
            margin-top: 10px;
            padding-top: 5px;
            border-top: 1px solid #d1d5db;
            color: #6b7280;
            font-size: 6.5px;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="brand">GooMaps</div>
        <h1>Reporte de auditoría</h1>
        <div class="meta">
            <strong>{{ $report['project']['code'] }}</strong> · {{ $report['project']['name'] }}<br>
            Cliente: {{ $report['project']['client'] ?? '—' }} ·
            Gestor: {{ $report['project']['manager'] ?? '—' }} ·
            Divisa base: {{ $report['project']['base_currency'] }}
        </div>
    </div>

    <table class="summary">
        <tr>
            <td>
                <div class="label">Periodo de bitácora</div>
                <div class="value">{{ $report['range']['from_label'] }} — {{ $report['range']['to_label'] }}</div>
            </td>
            <td>
                <div class="label">Entradas</div>
                <div class="value">{{ $report['totals']['entries'] }}</div>
            </td>
            <td>
                <div class="label">Movimientos financieros</div>
                <div class="value">{{ $report['totals']['movements'] }}</div>
            </td>
            <td>
                <div class="label">Generado</div>
                <div class="value">{{ $report['generated_at_label'] }}</div>
            </td>
        </tr>
    </table>

    @if (! empty($report['totals']['by_action']))
        <div class="muted">
            @foreach ($report['totals']['by_action'] as $label => $count)
                {{ $label }}: {{ $count }}@if (! $loop->last) · @endif
            @endforeach
        </div>
    @endif

    <div class="section-title">Bitácora de movimientos y cambios</div>

    @if (empty($report['entries']))
        <div class="empty">No hay entradas de bitácora en el periodo seleccionado.</div>
    @else
        <table class="entries">
            <thead>
                <tr>
                    <th style="width: 9%;">Fecha y hora</th>
                    <th style="width: 12%;">Usuario</th>
                    <th style="width: 9%;">Acción</th>
                    <th style="width: 14%;">Registro / detalle</th>
                    <th style="width: 7%;">Fecha mov.</th>
                    <th style="width: 10%;">Monto original</th>
                    <th style="width: 8%;">Tipo de cambio</th>
                    <th style="width: 10%;">Monto base</th>
                    <th style="width: 21%;">Valor anterior → nuevo</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['entries'] as $entry)
                    <tr>
                        <td>{{ $entry['created_at_label'] }}</td>
                        <td>
                            {{ $entry['user_name'] }}
                            @if ($entry['user_email'])
                                <div class="muted">{{ $entry['user_email'] }}</div>
                            @endif
                        </td>
                        <td>{{ $entry['action_label'] }}</td>
                        <td>
                            <strong>{{ $entry['auditable_label'] ?? '—' }}</strong>
                            @if ($entry['summary'])
                                <div class="muted">{{ $entry['summary'] }}</div>
                            @endif
                        </td>
                        <td>{{ $entry['movement_date'] ?? '—' }}</td>
                        <td class="amount">
                            @if ($entry['currency'] !== null)
                                {{ $entry['currency'] }} {{ number_format((float) $entry['amount'], 2, '.', ',') }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            @if ($entry['fx_rate'] !== null)
                                {{ $entry['fx_rate'] }}
                                <div class="muted">{{ $entry['fx_source'] ?? '' }}</div>
                            @else
                                —
                            @endif
                        </td>
                        <td class="amount">
                            @if ($entry['base_currency'] !== null)
                                {{ $entry['base_currency'] }} {{ number_format((float) $entry['base_amount'], 2, '.', ',') }}
                            @else
                                —
                            @endif
                        </td>
                        <td>
                            <div class="change-before">{{ $entry['before_summary'] }}</div>
                            <div class="change-after">→ {{ $entry['after_summary'] }}</div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="footer">
        GooMaps · Reporte inmutable generado desde la bitácora de auditoría (RN-16 a RN-18).
        El tipo de cambio corresponde al snapshot congelado de cada movimiento.
    </div>
</body>
</html>
