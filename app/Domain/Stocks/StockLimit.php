<?php

namespace App\Domain\Stocks;

use RuntimeException;

/** Adet, fiyat ya da değer izin verilen sınırın dışına çıkıyor. */
final class StockLimit extends RuntimeException {}
