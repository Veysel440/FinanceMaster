<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Profil fotoğrafı dosyası, `storage:link` yapılamayan sunucu için (ADR 0033).
 * Sembolik bağ varsa dosyayı web sunucusu verir ve istek buraya gelmez.
 * Adı rota deseni sınırlar: yalnızca üretilen rastgele ad ve resim uzantısı;
 * dizin dışına çıkılamaz. Oturum açılmaz, çerez yazılmaz.
 */
class ProfilePhotoFileController extends Controller
{
    public const NAME = '[A-Za-z0-9]{40}\.(?:jpe?g|png)';

    public function __invoke(string $name): BinaryFileResponse
    {
        $disk = Storage::disk('public');
        $path = 'profile-photos/'.$name;
        abort_unless($disk->exists($path), 404);

        return response()->file($disk->path($path), [
            'Content-Type' => str_ends_with($name, '.png') ? 'image/png' : 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }
}
