<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

abstract class Controller
{
    /** Başkasına ait ya da olmayan kayıt: ikisi de aynı yanıtı alır, varlık sızdırılmaz. */
    protected function notFound(string $message): JsonResponse
    {
        return response()->json(['message' => __($message), 'code' => 'not_found'], 404);
    }
}
