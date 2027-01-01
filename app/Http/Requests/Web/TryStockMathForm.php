<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Stock\StockMathRequest;
use App\Http\Support\DecimalInput;
use Illuminate\Http\Request;

/**
 * Hesaplayıcıların web formu (ADR 0097): sayıyı dilin yazımından çevirir. Sayılar adreste görünmesin
 * diye her hesaplayıcının son denemesi oturumda durur (ADR 0042 ile aynı yol).
 */
class TryStockMathForm extends StockMathRequest
{
    private const SESSION_KEY = 'stock_math.';

    protected function prepareForValidation(): void
    {
        foreach (array_keys($this->fields()) as $field) {
            $this->merge([$field => DecimalInput::normalize($this->input($field), app()->getLocale())]);
        }
    }

    /** Hata, sayfanın başına değil gönderilen hesaplayıcıya döner. */
    protected function getRedirectUrl(): string
    {
        $kind = $this->input('kind');

        return route('stocks.calc').(is_string($kind) && isset(self::FIELDS[$kind]) ? '#'.$kind : '');
    }

    public function remember(): string
    {
        $kind = (string) $this->validated('kind');
        $this->session()->put(self::SESSION_KEY.$kind, $this->numbers());

        return $kind;
    }

    /** @return array<string, array<string, int|null>|null> Hesaplayıcı → son denemenin alanları. */
    public static function stored(Request $request): array
    {
        $stored = [];
        foreach (array_keys(self::FIELDS) as $kind) {
            $stored[$kind] = $request->session()->get(self::SESSION_KEY.$kind);
        }

        return $stored;
    }
}
