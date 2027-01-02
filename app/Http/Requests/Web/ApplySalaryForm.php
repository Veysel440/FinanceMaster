<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Salary\ApplySalaryRequest;

/** API kuralları; hatalar düzenli gelir bölümünde görünür. */
class ApplySalaryForm extends ApplySalaryRequest
{
    protected $errorBag = 'link';
}
