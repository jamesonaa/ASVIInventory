<?php

namespace App\Services\Pricelist;

use App\Models\Item;
use App\Models\Rfq;
use App\Models\Supplier;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomMatcher;
use App\Services\Ledger\LedgerSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Supplier prices from the General Pricelist Google Sheet (read only). The last good copy is kept, so a
 * lost connection or a changed header never leaves the secretary without prices.
 *
 * @phpstan-type Offer array{key: string, supplier_id: int, supplier: string, product: string, price: float, compare: float, unit: ?string, vat: string, availability: ?string, in_stock: bool, fits: bool, list_date: ?string, notes: ?string}
 */
class Pricelist
{
    public const VAT_NOT_INCLUDED = 'VAT not included';

    public const VAT_INCLUDED = 'VAT included';

    public const VAT_NOT_STATED = 'VAT not stated';

    private const CACHE_KEY = 'pricelist:rows';

    private const FRESH_MINUTES = 10;

    private const LOOK_ALIKES = 8;

    private const NEEDED = ['Brand', 'Model', 'Description', 'Price', 'Supplier'];

    private const NOT_IN_STOCK = ['OUT OF STOCK', 'NO STOCK', 'TO BE RELEASED'];

    /** @var Collection<int, array<string, mixed>>|null */
    private ?Collection $offers = null;

    public function __construct(
        private readonly ?LedgerSource $source,
        private readonly string $tab,
        private readonly BomMatcher $matcher,
        private readonly BomComparison $units,
    ) {}

    public function isSetUp(): bool
    {
        return $this->source !== null;
    }

    /** Read the sheet again when the kept copy is old. Returns what went wrong, or null. */
    public function refresh(bool $force = false): ?string
    {
        $at = $this->readAt();
        if (! $force && $at !== null && $at->gt(now()->subMinutes(self::FRESH_MINUTES))) {
            return null;
        }

        try {
            if ($this->source === null) {
                throw new RuntimeException('The pricelist sheet is not set up (PRICELIST_SPREADSHEET_ID in .env).');
            }
            $rows = self::parse($this->source->fetch()[$this->tab] ?? []);
        } catch (Throwable $e) {
            report($e);

            return Str::limit($e->getMessage(), 200);
        }

        $known = Supplier::query()->pluck('name')->mapWithKeys(fn (string $name) => [mb_strtolower($name) => true]);
        collect($rows)->pluck('supplier')->unique(fn (string $name) => mb_strtolower($name))
            ->reject(fn (string $name) => $known->has(mb_strtolower($name)))
            ->each(fn (string $name) => Supplier::query()->create(['name' => $name, 'is_active' => true]));

        Cache::forever(self::CACHE_KEY, ['at' => now()->toIso8601String(), 'rows' => $rows]);
        $this->offers = null;

        return null;
    }

    public function readAt(): ?Carbon
    {
        $at = Cache::get(self::CACHE_KEY)['at'] ?? null;

        return $at === null ? null : Carbon::parse($at);
    }

    /**
     * What each supplier asks for this material, cheapest first; products out of stock come last.
     * A catalog item is compared on exactly the same brand and model. A line typed by hand is matched by its
     * words and ratings, so its offers can be different products. Those that have every word and rating win;
     * when none does, the look-alikes are returned with 'fits' false, for a person to choose from.
     *
     * @param  object  $material  see JobOrder::materials()
     * @return Collection<int, Offer>
     */
    public function offersFor(object $material): Collection
    {
        if ($material->item !== null) {
            $offers = $this->offersOf($material->item);
        } else {
            $fits = $this->matcher->candidates($material->description, null, null, 40)
                ->where('score', '>=', BomMatcher::MIN_SCORE)
                ->reject(fn (array $fit) => $this->units->unitsDiffer($material->unit, $fit['item']->unit))
                ->flatMap(fn (array $fit) => $this->offersOf($fit['item'])
                    ->map(fn (array $o) => ['fits' => $this->matcher->hasEverything($material->description, $fit['item'])] + $o))
                ->sortByDesc('fits')->unique('key');
            $offers = $fits->contains('fits', true) ? $fits->where('fits', true) : $fits->take(self::LOOK_ALIKES);
        }

        return $offers->sortBy([['in_stock', 'desc'], ['compare', 'asc']])->values();
    }

    /**
     * A supplier that would be cheaper than the first offer if its price already has VAT in it, which its list
     * does not say.
     *
     * @param  Collection<int, Offer>  $offers  from offersFor()
     * @return Offer|null
     */
    public function maybeCheaper(Collection $offers): ?array
    {
        $best = $offers->first();

        return $best === null || $best['vat'] === self::VAT_NOT_STATED ? null : $offers->first(fn (array $o) => $o['vat'] === self::VAT_NOT_STATED
            && $o['in_stock'] === $best['in_stock'] && $best['compare'] > $o['price'] / (1 + Rfq::VAT_RATE));
    }

    /** @return Offer|null */
    public function find(string $key): ?array
    {
        return $this->offers()->firstWhere('key', $key);
    }

    private function offersOf(Item $item): Collection
    {
        $code = self::code(filled($item->model) ? $item->model : $item->name);
        $brand = self::code($item->brand);

        return $code === '' ? collect() : $this->offers()
            ->filter(fn (array $o) => $o['code'] === $code && ($brand === '' || $o['brand_code'] === '' || $o['brand_code'] === $brand))
            ->values();
    }

    private function offers(): Collection
    {
        if ($this->offers !== null) {
            return $this->offers;
        }

        $suppliers = Supplier::query()->where('is_active', true)->get(['id', 'name'])->keyBy(fn (Supplier $s) => mb_strtolower($s->name));

        return $this->offers = collect(Cache::get(self::CACHE_KEY)['rows'] ?? [])
            ->filter(fn (array $row) => $suppliers->has(mb_strtolower($row['supplier'])))
            ->map(fn (array $row) => [
                ...$row,
                'supplier_id' => $suppliers[mb_strtolower($row['supplier'])]->id,
                'fits' => true,
                'in_stock' => ! in_array(mb_strtoupper((string) $row['availability']), self::NOT_IN_STOCK, true),
            ])->values();
    }

    /**
     * Rows with a supplier and a readable price. Columns are found by their title, so they can be moved.
     *
     * @param  list<list<string>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function parse(array $rows): array
    {
        $titles = array_map(fn (string $t) => mb_strtolower(trim($t)), $rows[0] ?? []);
        $missing = array_filter(self::NEEDED, fn (string $t) => ! in_array(mb_strtolower($t), $titles, true));
        if ($missing !== []) {
            throw new RuntimeException('The pricelist sheet has no column named '.implode(', ', $missing).'.');
        }

        $out = [];
        foreach (array_slice($rows, 1) as $row) {
            $get = function (string $title) use ($titles, $row): ?string {
                $i = array_search(mb_strtolower($title), $titles, true);
                $value = $i === false ? '' : trim((string) ($row[$i] ?? ''));

                return $value === '' ? null : $value;
            };
            $price = str_replace([',', '₱', ' '], '', (string) $get('Price'));
            $name = $get('Model') ?? $get('Description');
            if ($get('Supplier') === null || $name === null || ! is_numeric($price) || (float) $price <= 0) {
                continue;
            }

            $notes = (string) $get('Notes');
            $product = implode(' ', array_filter([$get('Brand'), $name]));
            $vat = match (true) {
                (bool) preg_match('/VAT[\s-]*ex/i', $notes) => self::VAT_NOT_INCLUDED,
                (bool) preg_match('/VAT[\s-]*inc/i', $notes) => self::VAT_INCLUDED,
                default => self::VAT_NOT_STATED,
            };
            $out[] = [
                'key' => substr(sha1(implode('|', [mb_strtolower($get('Supplier')), $product, $get('Description'), $get('Specification')])), 0, 16),
                'code' => self::code($name),
                'brand_code' => self::code($get('Brand')),
                'supplier' => Str::limit($get('Supplier'), 150, ''),
                'product' => Str::limit($product.($get('Model') !== null && $get('Description') !== null ? ' - '.$get('Description') : ''), 250, ''),
                'price' => round((float) $price, 2),
                'unit' => preg_match('/\bUnit:\s*([A-Za-z]+)/i', $notes, $m) ? mb_strtolower($m[1]) : null,
                'compare' => round((float) $price / ($vat === self::VAT_INCLUDED ? 1 + Rfq::VAT_RATE : 1), 2),
                'vat' => $vat,
                'availability' => $get('Availability') === 'Not stated' ? null : $get('Availability'),
                'list_date' => $get('File Date'),
                'notes' => $notes === '' ? null : $notes,
            ];
        }
        if ($out === []) {
            throw new RuntimeException('The pricelist sheet has no prices.');
        }

        return $out;
    }

    private static function code(?string $text): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtoupper((string) $text));
    }
}
