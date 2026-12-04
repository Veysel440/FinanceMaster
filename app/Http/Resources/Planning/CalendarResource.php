<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property array{month: string, days: list<array<string, mixed>>, events: list<array<string, mixed>>} $resource
 */
class CalendarResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            /** YYYY-AA */
            'month' => (string) $this->resource['month'],
            'days' => CalendarDayResource::collection($this->resource['days']),
            'events' => CalendarEventResource::collection($this->resource['events']),
        ];
    }
}
