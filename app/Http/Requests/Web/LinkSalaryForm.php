<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Salary\LinkSalaryRequest;

/** API kuralları; hatalar düzenli gelir bölümünde görünür. */
class LinkSalaryForm extends LinkSalaryRequest
{
    protected $errorBag = 'link';
}
