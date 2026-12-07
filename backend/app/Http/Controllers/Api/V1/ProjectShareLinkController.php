<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Portal\StoreShareLinkRequest;
use App\Http\Resources\ProjectShareLinkResource;
use App\Models\Project;
use App\Models\ProjectShareLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/** CU-15: el gestor comparte y revoca enlaces de solo lectura. */
class ProjectShareLinkController
{
    public function index(Project $project): AnonymousResourceCollection
    {
        Gate::authorize('update', $project);

        return ProjectShareLinkResource::collection(
            $project->shareLinks()->with('issuedBy')->orderByDesc('created_at')->get(),
        );
    }

    public function store(StoreShareLinkRequest $request, Project $project): JsonResponse
    {
        Gate::authorize('update', $project);

        $data = $request->validated();
        $token = Str::random(64);

        /** @var ProjectShareLink $link */
        $link = $project->shareLinks()->create([
            'created_by' => $request->user()?->getKey(),
            'token_hash' => hash('sha256', $token),
            'token_prefix' => substr($token, 0, 10),
            'label' => $data['label'] ?? null,
            'expires_at' => isset($data['expires_at'])
                ? Carbon::parse((string) $data['expires_at'])->endOfDay()
                : null,
        ]);

        $link->load('issuedBy');

        return (new ProjectShareLinkResource($link))
            ->additional([
                'token' => $token,
                'url' => $this->url($token),
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function destroy(Project $project, ProjectShareLink $shareLink): Response
    {
        Gate::authorize('update', $project);

        abort_unless((string) $shareLink->project_id === (string) $project->getKey(), 404);

        if ($shareLink->revoked_at === null) {
            $shareLink->update(['revoked_at' => now()]);
        }

        return response()->noContent();
    }

    private function url(string $token): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/portal/'.$token;
    }
}
