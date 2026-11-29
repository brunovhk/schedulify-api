<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Data\IssuedToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property IssuedToken $resource
 */
final class IssuedTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token_type' => 'Bearer',
            'access_token' => $this->resource->plainTextToken,
            'user' => new UserResource($this->resource->user),
        ];
    }
}
