<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Geri alınamayan silmeler (kredi, borç, elle izlenen varlık) yalnızca tarayıcı
 * onayına güvenmez: JavaScript çalışmazsa sunucu ayrı bir onay sayfası gösterir.
 *
 * Sıra: kayıt kullanıcının değilse 404, yetki yoksa 403, sonra onay. Onay sayfası
 * başkasının kaydının var olduğunu böylece belli etmez.
 */
class ConfirmDeletion
{
    /** @param  class-string<Model>  $model  Adresteki son parametrenin kaydı; user_id sütunu vardır. */
    public function handle(Request $request, Closure $next, string $model): Response
    {
        if (! $request->boolean('_confirmed')) {
            $id = Arr::last($request->route()?->parameters() ?? []);
            $record = $model::query()->where('user_id', $request->user()?->id)->find($id) ?? abort(404);
            Gate::authorize('delete', $record);

            return response()->view('confirm-deletion');
        }

        return $next($request);
    }
}
