<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\User\UpdateProfileRequest;

/** Profil sayfasındaki formun hataları kendi torbasında ("profile") durur: aynı sayfadaki öteki formlara karışmaz. */
class UpdateProfileForm extends UpdateProfileRequest
{
    protected $errorBag = 'profile';
}
