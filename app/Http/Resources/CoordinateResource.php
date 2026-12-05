<?php

namespace App\Http\Resources;

use App\DTOs\CoordinateData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CoordinateData */
class CoordinateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'lat' => $this->lat,
            'lng' => $this->lng,
            'alt' => $this->alt,
        ];
    }
}
