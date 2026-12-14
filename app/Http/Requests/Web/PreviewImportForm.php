<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Import\PreviewImportRequest;

/** Web önizleme formu: API kurallarının aynısı; hatalar "upload" torbasında. */
class PreviewImportForm extends PreviewImportRequest
{
    protected $errorBag = 'upload';

    public function rules(): array
    {
        return [...parent::rules(), 'eslesme' => ['sometimes', 'boolean']];
    }
}
