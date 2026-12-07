<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Audit\IndexAuditLogRequest;
use App\Http\Resources\AuditLogResource;
use App\Models\Project;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

/** CU-14: consultar la bitácora; solo lectura (RN-17). */
class AuditLogController
{
    public function index(IndexAuditLogRequest $request, Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        $filters = $request->validated();
        $query = $project->auditLogs()->orderByDesc('created_at');

        if (! empty($filters['from'])) {
            $query->where('created_at', '>=', Carbon::parse((string) $filters['from'])->startOfDay());
        }

        if (! empty($filters['to'])) {
            $query->where('created_at', '<=', Carbon::parse((string) $filters['to'])->endOfDay());
        }

        if (! empty($filters['action'])) {
            $query->where('action', (string) $filters['action']);
        }

        $limit = (int) ($filters['limit'] ?? 100);

        return AuditLogResource::collection($query->limit($limit)->get());
    }
}
