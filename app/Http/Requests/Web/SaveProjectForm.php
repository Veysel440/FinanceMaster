<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Project\SaveProjectRequest;

/** Proje formu: API kuralları, yerel tutar yazımıyla. */
class SaveProjectForm extends SaveProjectRequest
{
    use NormalizesLocalAmounts {
        prepareForValidation as private normalizeAmounts;
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        parent::prepareForValidation();
    }

    protected function localAmountFields(): array
    {
        return ['budget'];
    }
}
