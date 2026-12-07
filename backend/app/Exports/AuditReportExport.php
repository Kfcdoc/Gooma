<?php

namespace App\Exports;

use App\Models\AuditLog;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Hoja de cálculo del reporte de auditoría (RN-18).
 *
 * Incluye una fila por entrada de bitácora con la divisa, el importe, el tipo
 * de cambio congelado del movimiento y los valores anterior y nuevo.
 */
class AuditReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    /** @param array<string, mixed> $report */
    public function __construct(private readonly array $report)
    {
        //
    }

    /** @return array<int, array<int, mixed>> */
    public function array(): array
    {
        return array_map(function (array $entry): array {
            return [
                $entry['created_at_label'],
                $entry['user_name'],
                $entry['user_email'],
                $entry['action_label'],
                $this->typeLabel((string) $entry['auditable_type']),
                $entry['auditable_label'],
                $entry['summary'],
                $entry['movement_date'],
                $entry['currency'],
                $entry['amount'],
                $entry['fx_rate'],
                $entry['fx_date'],
                $entry['fx_source'],
                $entry['base_currency'],
                $entry['base_amount'],
                $entry['before_summary'],
                $entry['after_summary'],
                $this->json($entry['before']),
                $this->json($entry['after']),
                $entry['id'],
            ];
        }, $this->report['entries']);
    }

    /** @return array<int, string> */
    public function headings(): array
    {
        return [
            'Fecha y hora',
            'Usuario',
            'Correo',
            'Acción',
            'Tipo de registro',
            'Registro',
            'Detalle',
            'Fecha del movimiento',
            'Divisa',
            'Monto',
            'Tipo de cambio (MXN por unidad)',
            'Fecha FX',
            'Fuente FX',
            'Divisa base',
            'Monto base',
            'Valor anterior',
            'Valor nuevo',
            'Valor anterior (JSON)',
            'Valor nuevo (JSON)',
            'ID de bitácora',
        ];
    }

    public function title(): string
    {
        return 'Bitácora';
    }

    private function typeLabel(string $type): string
    {
        return match ($type) {
            AuditLog::TYPE_ADVANCE => 'Anticipo',
            AuditLog::TYPE_INVOICE => 'Factura',
            AuditLog::TYPE_EXPENSE => 'Gasto',
            AuditLog::TYPE_PROJECT => 'Proyecto',
            default => $type,
        };
    }

    /** @param array<string, mixed>|null $value */
    private function json(?array $value): string
    {
        if ($value === null) {
            return '';
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false ? '' : $encoded;
    }
}
