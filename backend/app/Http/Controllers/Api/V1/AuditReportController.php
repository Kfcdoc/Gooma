<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Audit\AuditReportService;
use App\Exports\AuditReportExport;
use App\Http\Requests\Audit\AuditReportRequest;
use App\Models\Project;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** CU-13: reporte de auditoría en PDF o Excel con divisa y FX (RN-18). */
class AuditReportController
{
    public function __construct(private readonly AuditReportService $reports)
    {
        //
    }

    public function download(AuditReportRequest $request, Project $project): Response|BinaryFileResponse
    {
        Gate::authorize('view', $project);

        $filters = $request->validated();
        $report = $this->reports->build(
            $project,
            $filters['from'] ?? null,
            $filters['to'] ?? null,
        );

        $baseName = 'goomaps-auditoria-'.Str::slug((string) ($project->code ?: $project->name))
            .'-'.now()->format('Ymd-His');

        if (($filters['format'] ?? 'pdf') === 'excel') {
            return Excel::download(new AuditReportExport($report), $baseName.'.xlsx');
        }

        return Pdf::loadView('reports.audit', ['report' => $report])
            ->setPaper('a4', 'landscape')
            ->download($baseName.'.pdf');
    }
}
