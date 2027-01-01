<?php

namespace App\Models;

use App\Domain\Deposit\DepositRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Vadeli hesap (ADR 0095). Vade günü paranın ödendiği gündür, faiz o güne kadar işler.
 *
 * @property int $user_id
 * @property string $bank
 * @property string $currency
 * @property int $principal_minor
 * @property int $rate Yıllık brüt faiz ya da kâr payı; yüzdenin yüzde biri.
 * @property int|null $tax_rate Kullanıcının yazdığı kesinti; boşsa yasal oran.
 * @property CarbonImmutable $opened_on
 * @property CarbonImmutable $matures_on
 * @property CarbonImmutable|null $closed_on
 * @property int|null $received_minor Kapanınca ele geçen toplam, anapara dâhil.
 */
class TermDeposit extends Model
{
    public const MAX_PER_USER = 500;

    public const MAX_YEARS = 10;

    protected $fillable = ['user_id', 'bank', 'currency', 'principal_minor', 'rate', 'tax_rate', 'opened_on', 'matures_on', 'closed_on', 'received_minor'];

    protected $casts = [
        'principal_minor' => 'integer',
        'rate' => 'integer',
        'tax_rate' => 'integer',
        'opened_on' => 'immutable_date:Y-m-d',
        'matures_on' => 'immutable_date:Y-m-d',
        'closed_on' => 'immutable_date:Y-m-d',
        'received_minor' => 'integer',
    ];

    /**
     * Sürenler vadesi en yakın olandan, kapananlar son kapanandan başlar.
     *
     * @return array{open: Collection<int, self>, closed: Collection<int, self>}
     */
    public static function listOf(int $userId): array
    {
        [$open, $closed] = self::where('user_id', $userId)->orderBy('matures_on')->orderBy('id')->get()->partition(fn (self $d) => $d->closed_on === null);

        return ['open' => $open->values(), 'closed' => $closed->sortBy([['closed_on', 'desc'], ['id', 'desc']])->values()];
    }

    public function days(): int
    {
        return (int) $this->opened_on->diffInDays($this->matures_on);
    }

    public function taxRate(): int
    {
        return $this->tax_rate ?? (int) DepositRules::legalTax($this->currency, $this->opened_on, $this->matures_on);
    }

    /** @return array{gross: int, tax: int, net: int} Vade sonuna kadar beklenirse. */
    public function earnings(): array
    {
        return DepositRules::earnings($this->principal_minor, $this->rate, $this->days(), $this->taxRate());
    }

    /** Vade sonunda ele geçecek tutar. */
    public function total(): int
    {
        return $this->principal_minor + $this->earnings()['net'];
    }

    public function isMature(CarbonImmutable $today): bool
    {
        return $this->matures_on->lte($today);
    }

    /**
     * Aynı bankadaki TL hesapların vade sonu toplamı sınırı aşanlar. Banka adının büyük küçük harfi ve boşluğu önemsizdir.
     *
     * @param  Collection<int, self>  $open
     * @return list<array{bank: string, total: int, over: int}>
     */
    public static function overGuarantee(Collection $open, int $limit): array
    {
        $over = [];
        foreach ($open->where('currency', 'TRY')->groupBy(fn (self $d) => self::bankKey($d->bank)) as $deposits) {
            $total = $deposits->sum(fn (self $d) => $d->total());
            if ($total > $limit) {
                $over[] = ['bank' => $deposits[0]->bank, 'total' => $total, 'over' => $total - $limit];
            }
        }

        return $over;
    }

    private static function bankKey(string $bank): string
    {
        return (string) preg_replace('/\s+/u', '', mb_strtolower(strtr($bank, ['İ' => 'i', 'I' => 'i', 'ı' => 'i'])));
    }
}
