<?php

namespace App\Domain\Market;

/** İzlenen fiyatlar; sıra ekrandaki sıradır. Altın, gram has altındır. */
enum MarketSymbol: string
{
    case Gold = 'gold';
    case Usd = 'usd';
    case Eur = 'eur';
}
