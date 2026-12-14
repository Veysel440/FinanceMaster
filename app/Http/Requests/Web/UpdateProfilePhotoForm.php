<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\User\UpdateProfilePhotoRequest;

/** Profil sayfasındaki formun hataları kendi torbasında ("photo") durur: aynı sayfadaki öteki formlara karışmaz. */
class UpdateProfilePhotoForm extends UpdateProfilePhotoRequest
{
    protected $errorBag = 'photo';
}
