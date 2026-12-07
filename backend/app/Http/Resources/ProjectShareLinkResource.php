<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Enlace público del portal; nunca expone el token completo ni su hash. */
class ProjectShareLinkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getKey(),
            'label' => $this->label,
            'token_prefix' => $this->token_prefix,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'is_active' => $this->isActive(),
            'created_by' => $this->whenLoaded('issuedBy', fn () => $this->issuedBy ? [
                'id' => $this->issuedBy->getKey(),
                'name' => $this->issuedBy->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
