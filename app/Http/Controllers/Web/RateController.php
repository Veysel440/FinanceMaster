<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Market\MarketRates;
use App\Services\Market\RateRefresher;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Kurlar sayfası ve açık sayfaları yenileyen parça. */
class RateController extends Controller
{
    public const VARIANTS = ['table', 'strip', 'cover'];

    public function index(MarketRates $rates): View
    {
        return view('rates.index', ['rates' => $rates->latest()]);
    }

    /**
     * Fiyatların güncel HTML parçası. Oturum ve çerez kullanılmaz: dakikada
     * bir gelen yenileme, boşta kalan oturumun süresini uzatmamalı. Zamanlayıcı
     * gecikmişse fiyat burada alınır: istek arka plandadır, kimse beklemez.
     */
    public function fragment(MarketRates $rates, RateRefresher $refresher, string $variant, string $locale): Response
    {
        app()->setLocale($locale);
        $refresher->whenOverdue();

        return response()->view('rates.fragment', [
            'variant' => $variant,
            'rates' => $variant === 'table' ? $rates->latest() : $rates->headline(),
        ])->withHeaders([
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
