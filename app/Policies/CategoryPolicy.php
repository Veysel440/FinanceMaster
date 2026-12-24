<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/**
 * Varsayılan kategoriler herkese görünür ama kimse tarafından
 * değiştirilemez veya silinemez.
 */
class CategoryPolicy extends OwnedResourcePolicy
{
    public function view(User $user, Model $model): bool
    {
        /** @var Category $model */
        return $model->is_default || $this->owns($user, $model);
    }

    public function update(User $user, Model $model): Response
    {
        return $this->ownCustomCategory($user, $model, __('Varsayılan kategoriler düzenlenemez.'));
    }

    public function delete(User $user, Model $model): Response
    {
        return $this->ownCustomCategory($user, $model, __('Varsayılan kategoriler silinemez.'));
    }

    private function ownCustomCategory(User $user, Model $model, string $defaultMessage): Response
    {
        /** @var Category $model */
        if ($model->is_default) {
            return Response::deny($defaultMessage);
        }

        return $this->owns($user, $model) ? Response::allow() : Response::denyAsNotFound();
    }
}
