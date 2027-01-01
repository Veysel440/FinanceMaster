<?php

namespace App\Http\Resources\Stock;

use App\Models\StockWatch;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StockWatch */
class StockWatchResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => (int) $this->id,
            'code' => (string) $this->stock->code,
            /** @var string|null */
            'name' => $this->stock->name,
            /** @var string|null Bugünkü işlem kodu; hisse artık listede yoksa null. */
            'live_code' => $this->stock->live_code,
            /** @var string|null */
            'note' => $this->note,
        ];
    }
}
