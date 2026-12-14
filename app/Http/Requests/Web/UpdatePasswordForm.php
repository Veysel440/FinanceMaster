<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\User\UpdatePasswordRequest;

/** Profil sayfasındaki formun hataları kendi torbasında ("password") durur: aynı sayfadaki öteki formlara karışmaz. */
class UpdatePasswordForm extends UpdatePasswordRequest
{
    protected $errorBag = 'password';
}
