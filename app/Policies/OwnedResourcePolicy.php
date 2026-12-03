<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * user_id alanı taşıyan kayıtlar için ortak kural: yalnızca sahibi
 * görebilir, değiştirebilir ve silebilir. Repository'deki kullanıcı
 * filtresinin arkasındaki ikinci savunma katmanıdır.
 */
abstract class OwnedResourcePolicy
{
    protected function owns(User $user, Model $model): bool
    {
        return (int) $model->getAttribute('user_id') === (int) $user->id;
    }

    public function view(User $user, Model $model): Response|bool
    {
        return $this->owns($user, $model);
    }

    public function update(User $user, Model $model): Response|bool
    {
        return $this->owns($user, $model);
    }

    public function delete(User $user, Model $model): Response|bool
    {
        return $this->owns($user, $model);
    }
}
