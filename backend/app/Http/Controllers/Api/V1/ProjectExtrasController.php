<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Finance\ProjectFinanceService;
use App\Http\Requests\Finance\UpdateProjectExtrasRequest;
use App\Http\Resources\ProjectExtrasResource;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;

/** CU-10: configurar costos extra y recalcular el total (RN-13/RN-15). */
class ProjectExtrasController
{
    public function __construct(private readonly ProjectFinanceService $finance)
    {
        //
    }

    public function index(Project $project): ProjectExtrasResource
    {
        Gate::authorize('view', $project);

        return new ProjectExtrasResource($this->finance->extrasSummary($project));
    }

    public function update(
        UpdateProjectExtrasRequest $request,
        Project $project,
    ): ProjectExtrasResource {
        Gate::authorize('update', $project);

        $updated = $this->finance->updateExtras($project, $request->validated());

        return new ProjectExtrasResource($this->finance->extrasSummary($updated));
    }
}
