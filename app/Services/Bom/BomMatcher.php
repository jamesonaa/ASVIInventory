<?php

namespace App\Services\Bom;

use App\Models\BomAlias;
use App\Models\Item;
use Illuminate\Support\Collection;

/**
 * Finds the catalog item that best fits a BOQ line ("620W PV Panel", "DC MCB 20A 2P").
 *
 * Score (0-100) = how many of the line's words appear in the item (rare words count more)
 * and how many of its ratings (620W, 20A, 2P, 51.2V, 314Ah, 6mm², 2.4 m ...) the item has,
 * plus small nudges for the BOQ brand and for the same BOQ section (A. MAIN COMPONENTS...).
 * A description someone matched by hand before (bom_aliases) always wins.
 */
class BomMatcher
{
    public const MIN_SCORE = 60;

    /** At or above this the match is shown as sure; between MIN_SCORE and this, "please check". */
    public const SURE_SCORE = 85;

    private const STOP_WORDS = [
        'the', 'of', 'for', 'and', 'with', 'to', 'in', 'on', 'a', 'an', 'type', 'any', 'brand', 'pcs', 'pc',
        'set', 'unit', 'units', 'meters', 'meter', 'mtrs', 'roll', 'rolls', 'pair', 'pairs', 'pack', 'packs', 'box',
        'lot', 'per', 'w', 'x', 'only', 'complete', 'including', 'incl', 'color', 'colour',
    ];

    /** Words that mean the same thing in a BOQ and in the catalog. */
    private const SYNONYMS = [
        'railing' => 'rail', 'railings' => 'rail', 'rails' => 'rail',
        'twincore' => 'dual', 'twin' => 'dual',
        'lfoot' => 'foot', 'feet' => 'foot',
        'midclamp' => 'mid', 'endclamp' => 'end',
        'module' => 'panel', 'modules' => 'panel', 'panels' => 'panel',
        'breaker' => 'breaker', 'breakers' => 'breaker',
        'lugs' => 'lug', 'connectors' => 'connector', 'clamps' => 'clamp', 'cables' => 'cable', 'wires' => 'wire',
        'batteries' => 'battery', 'inverters' => 'inverter', 'boxes' => 'box', 'ties' => 'tie', 'rods' => 'rod',
        'surge' => 'spd', 'arrester' => 'spd',
    ];

    /** Ratings that decide what the item is; an item silent on one is unlikely to be it. */
    private const KEY_RATING_UNITS = ['w', 'kw', 'kwh', 'ah', 'a', 'mm2', 'awg'];

    /** Ratings: number + unit, normalised (lengths in mm). */
    private const RATING_PATTERN = '/(\d+(?:\.\d+)?)\s*(kwp|kwh|kw|wp|w|vdc|vac|v|ah|a|mm2|sqmm|mm|cm|meters|meter|mtrs|m|ft|feet|p|pole|way|ways)(?![a-z])/';

    /** @var array<int, array{item: Item, words: array<string, float>, ratings: array<string, true>, rating_units: array<string, true>, part: string, text: string}>|null */
    private ?array $catalog = null;

    /** @var array<string, float> */
    private array $idf = [];

    /**
     * @return array{item_id: ?int, score: int, source: string}
     */
    public function match(string $description, ?string $section = null, ?string $brand = null): array
    {
        $alias = BomAlias::query()->where('description_key', BomAlias::key($description))->first();
        if ($alias !== null) {
            return ['item_id' => $alias->item_id, 'score' => $alias->item_id ? 100 : 0, 'source' => $alias->item_id ? 'alias' : 'none'];
        }

        $best = $this->candidates($description, $section, $brand, 1)->first();
        if ($best === null || $best['score'] < self::MIN_SCORE) {
            return ['item_id' => null, 'score' => (int) ($best['score'] ?? 0), 'source' => 'auto'];
        }

        return ['item_id' => $best['item']->id, 'score' => $best['score'], 'source' => 'auto'];
    }

    /**
     * @return Collection<int, array{item: Item, score: int}>
     */
    public function candidates(string $description, ?string $section = null, ?string $brand = null, int $limit = 5): Collection
    {
        $this->loadCatalog();

        $words = $this->words($description);
        $ratings = $this->ratings($description);
        if ($words === [] && $ratings === []) {
            return collect();
        }

        $brandWords = $brand !== null ? array_keys($this->words(str_replace('/', ' ', $brand))) : [];
        $part = $this->sectionKey($section);

        $wordWeight = 0.0;
        foreach (array_keys($words) as $word) {
            $wordWeight += $this->idf[$word] ?? 3.0;
        }

        $scored = [];
        foreach ($this->catalog as $entry) {
            $hit = 0.0;
            $matchedWords = 0;
            foreach (array_keys($words) as $word) {
                if (isset($entry['words'][$word])) {
                    $hit += ($this->idf[$word] ?? 3.0) * $entry['words'][$word];
                    $matchedWords++;
                }
            }
            if ($matchedWords === 0) {
                continue;
            }

            $wordScore = $wordWeight > 0 ? $hit / $wordWeight : 0.0;
            if ($ratings !== []) {
                // Same rating: full marks. Item silent on it: half. Item has a different value
                // of the same kind (63A for a 200A line): a conflict, which sinks the match.
                $ratingTotal = 0.0;
                $conflicts = 0;
                $silentKeys = 0;
                foreach (array_keys($ratings) as $rating) {
                    $unit = $this->ratingUnit($rating);
                    if (isset($entry['ratings'][$rating])) {
                        $ratingTotal += 1.0;
                    } elseif (isset($entry['rating_units'][$unit])) {
                        $conflicts++;
                    } elseif (in_array($unit, self::KEY_RATING_UNITS, true)) {
                        // A 620W panel line and an item that states no wattage at all.
                        $ratingTotal += 0.2;
                        $silentKeys++;
                    } else {
                        $ratingTotal += 0.5;
                    }
                }
                $score = (0.55 * $wordScore + 0.45 * ($ratingTotal / count($ratings)))
                    * (0.55 ** $conflicts) * (0.85 ** $silentKeys);
            } else {
                $score = $wordScore;
            }

            foreach ($brandWords as $brandWord) {
                if (strlen($brandWord) > 1 && isset($entry['words'][$brandWord])) {
                    $score += 0.08;
                    break;
                }
            }
            if ($part !== '' && $entry['part'] !== '') {
                $score += $entry['part'] === $part ? 0.05 : -0.05;
            }

            // Prefer an item with stock when two fit equally well.
            $tieBreak = ((float) $entry['item']->current_stock - (float) $entry['item']->reserved_stock) > 0 ? 0.001 : 0.0;

            $scored[] = ['item' => $entry['item'], 'raw' => $score + $tieBreak, 'score' => (int) round(min(1, max(0, $score)) * 100)];
        }

        $ranked = collect($scored)->sortByDesc('raw')->values();

        // Several items fit equally well (e.g. "Combiner Box" with no size): someone should
        // pick, so none of them is shown as sure.
        if ($ranked->count() > 1 && $ranked[0]['score'] >= self::SURE_SCORE && $ranked[1]['score'] >= $ranked[0]['score'] - 2) {
            $top = $ranked[0]['score'];
            $ranked = $ranked->map(fn (array $row) => $row['score'] >= $top - 2
                ? array_merge($row, ['score' => min($row['score'], self::SURE_SCORE - 5)])
                : $row);
        }

        return $ranked
            ->take($limit)
            ->map(fn (array $row) => ['item' => $row['item'], 'score' => $row['score']])
            ->values();
    }

    /** Every word and rating of the description is found in the item: "6kW Hybrid Inverter" is not a grid-tied one. */
    public function hasEverything(string $description, Item $item): bool
    {
        $text = implode(' ', array_filter([$item->name, $item->brand, $item->model, $item->spec]));

        return array_diff_key($this->words($description), $this->words($text)) === []
            && array_diff_key($this->ratings($description), $this->ratings($text)) === [];
    }

    private function loadCatalog(): void
    {
        if ($this->catalog !== null) {
            return;
        }

        $items = Item::query()
            ->with('category:id,name,boq_part')
            ->where('is_active', true)
            ->get(['id', 'sku', 'name', 'brand', 'model', 'spec', 'unit', 'category_id', 'current_stock', 'reserved_stock']);

        $this->catalog = [];
        $documentFrequency = [];
        foreach ($items as $item) {
            // The category name is left out of the words: "PV Cable Tray" or "FEEO DC Breakers"
            // would make every item in it look like a tray or a DC part. The BOQ section is
            // compared with the category's BOQ part instead.
            // Catalog names read "MODEL CODE - What it is". Words in "what it is" (and the
            // brand) count in full; words only in the model code or spec count for less, so
            // "Battery Busbar" does not land on a breaker sold "complete with busbar".
            $text = implode(' ', array_filter([$item->name, $item->brand, $item->model, $item->spec]));
            $name = (string) $item->name;
            $what = str_contains($name, ' - ') ? substr($name, strrpos($name, ' - ') + 3) : $name;
            $words = array_map(fn () => 0.6, $this->words($text));
            foreach (array_keys($this->words($what.' '.$item->brand)) as $word) {
                $words[$word] = 1.0;
            }
            $ratings = $this->ratings($text);
            foreach (array_keys($words) as $word) {
                $documentFrequency[$word] = ($documentFrequency[$word] ?? 0) + 1;
            }
            $this->catalog[] = [
                'item' => $item,
                'words' => $words,
                'ratings' => $ratings,
                'rating_units' => array_fill_keys(array_map(fn (string $r) => $this->ratingUnit($r), array_keys($ratings)), true),
                'part' => $this->sectionKey($item->category?->boq_part),
                'text' => $text,
            ];
        }

        $total = max(1, count($this->catalog));
        foreach ($documentFrequency as $word => $count) {
            $this->idf[$word] = log(1 + $total / $count);
        }
    }

    public static function normalise(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['²' => '2', '³' => '3', '–' => '-', '—' => '-', '×' => 'x', 'ø' => '', '"' => ' ', '′' => ' ']);
        $text = (string) preg_replace('/mm\s*\^?\s*2\b|sq\.?\s*mm/', 'mm2', $text);

        return $text;
    }

    /**
     * @return array<string, true>
     */
    private function words(string $text): array
    {
        $text = self::normalise($text);
        $text = (string) preg_replace(self::RATING_PATTERN, ' ', $text);
        $text = (string) preg_replace('/\b(l|u)\s*-\s*(foot|type)\b/', '$1$2', $text);
        $text = (string) preg_replace('/\b(mid|end)\s*-\s*clamp/', '$1 clamp', $text);

        $words = [];
        foreach (preg_split('/[^a-z0-9#]+/', $text) ?: [] as $word) {
            $word = ltrim($word, '#');
            if ($word === '' || is_numeric($word) || in_array($word, self::STOP_WORDS, true)) {
                continue;
            }
            if (strlen($word) > 4 && str_ends_with($word, 's') && ! str_ends_with($word, 'ss')) {
                $word = substr($word, 0, -1);
            }
            $word = self::SYNONYMS[$word] ?? $word;
            if ($word === 'lfoot') {
                $words['foot'] = true;
            }
            $words[$word] = true;
        }

        return $words;
    }

    /**
     * @return array<string, true>
     */
    private function ratings(string $text): array
    {
        $text = self::normalise($text);
        $ratings = [];

        if (preg_match_all(self::RATING_PATTERN, $text, $matches, PREG_SET_ORDER)) {
            foreach ($matches as [, $value, $unit]) {
                $number = (float) $value;
                [$number, $unit] = match ($unit) {
                    'kwp' => [$number, 'kw'],
                    'wp' => [$number, 'w'],
                    'vdc', 'vac' => [$number, 'v'],
                    'sqmm' => [$number, 'mm2'],
                    'meters', 'meter', 'mtrs', 'm' => [$number * 1000, 'mm'],
                    'cm' => [$number * 10, 'mm'],
                    'feet' => [$number, 'ft'],
                    'pole' => [$number, 'p'],
                    'ways' => [$number, 'way'],
                    default => [$number, $unit],
                };
                $ratings[rtrim(rtrim(number_format($number, 3, '.', ''), '0'), '.').$unit] = true;
            }
        }

        // "#10" / "No. 10" wire gauge, "4-pole" is handled above.
        if (preg_match_all('/#\s*(\d+)/', $text, $gauges)) {
            foreach ($gauges[1] as $gauge) {
                $ratings[$gauge.'awg'] = true;
            }
        }
        if (preg_match_all('/(\d+)\s*awg/', $text, $gauges)) {
            foreach ($gauges[1] as $gauge) {
                $ratings[$gauge.'awg'] = true;
            }
        }

        return $ratings;
    }

    private function ratingUnit(string $rating): string
    {
        return (string) preg_replace('/^[\d.]+/', '', $rating);
    }

    private function sectionKey(?string $section): string
    {
        if ($section === null) {
            return '';
        }

        $section = mb_strtolower(trim($section));
        $section = (string) preg_replace('/^[a-z0-9]{1,3}[.)]\s*/', '', $section);

        return trim((string) preg_replace('/[^a-z]+/', ' ', $section));
    }
}
