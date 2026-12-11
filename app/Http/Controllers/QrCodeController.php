<?php

namespace App\Http\Controllers;

use App\Models\Item;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\View\View;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Item QR codes: the image (SVG, no Imagick needed), download, printable labels, the scanner page and the lookup.
 * The QR image holds only the item's permanent identifier (items.qr_code).
 */
class QrCodeController extends Controller
{
    /** Make sure an item has its identifier before showing it (covers anything created outside the app). */
    private function ensureCode(Item $item): string
    {
        if (empty($item->qr_code)) {
            $item->qr_code = Item::newQrCode();
            $item->saveQuietly();
        }

        return $item->qr_code;
    }

    /** SVG markup of the QR code. Inline use (inside a page) drops the XML declaration. */
    public static function svg(string $code, int $size = 240, bool $inline = true): string
    {
        $svg = (string) QrCode::format('svg')->size($size)->margin(1)->errorCorrection('M')->encoding('UTF-8')->generate($code);

        return $inline ? (string) preg_replace('/^<\?xml[^>]*>\s*/', '', $svg) : $svg;
    }

    public function image(Item $item): Response
    {
        Gate::authorize('view', $item);

        return response(self::svg($this->ensureCode($item), 320, false), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function download(Item $item): Response
    {
        Gate::authorize('view', $item);
        $file = Str::slug($item->sku ?: 'item').'-qr.svg';

        $this->ensureCode($item);

        return response(self::labelSvg($item), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
        ]);
    }

    /** The printable label as an image (QR, item code, item name): used to draw the PNG download. */
    public function labelImage(Item $item): Response
    {
        Gate::authorize('view', $item);
        $this->ensureCode($item);

        return response(self::labelSvg($item), 200, [
            'Content-Type' => 'image/svg+xml',
            'Cache-Control' => 'private, no-cache',
        ]);
    }

    /**
     * A label image for printing: the QR (which still holds only the permanent ASVI-QR- code), then the item
     * code in bold, the item name on up to two lines, and a small brand line, inside a thin border.
     */
    public static function labelSvg(Item $item): string
    {
        $w = 600;
        $qrSize = 480;
        $qrX = ($w - $qrSize) / 2;
        $qrY = 36;
        $qr = (string) preg_replace('/^<\?xml[^>]*>\s*/', '', self::svg((string) $item->qr_code, $qrSize, false));
        $qr = (string) preg_replace('/^<svg /', '<svg x="'.$qrX.'" y="'.$qrY.'" ', $qr, 1);

        $x = fn (?string $t): string => htmlspecialchars((string) $t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $y = $qrY + $qrSize + 46;
        $parts = [];
        if ($item->sku) {
            $parts[] = '<text x="300" y="'.$y.'" text-anchor="middle" font-family="Consolas, \'Courier New\', monospace" font-size="40" font-weight="700" fill="#0b2d50">'.$x($item->sku).'</text>';
            $y += 44;
        }
        foreach (self::wrapName((string) $item->name, 34, 2) as $line) {
            $parts[] = '<text x="300" y="'.$y.'" text-anchor="middle" font-family="Arial, \'Helvetica Neue\', sans-serif" font-size="27" font-weight="700" fill="#0b2d50">'.$x($line).'</text>';
            $y += 34;
        }
        $y += 8;
        $parts[] = '<text x="300" y="'.$y.'" text-anchor="middle" font-family="Arial, sans-serif" font-size="17" letter-spacing="2" fill="#5b6b7d">ASVI INVENTORY</text>';
        $h = $y + 26;

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<svg xmlns="http://www.w3.org/2000/svg" version="1.1" width="'.$w.'" height="'.$h.'" viewBox="0 0 '.$w.' '.$h.'">'
            .'<title>'.$x(trim(($item->sku ? $item->sku.' ' : '').$item->name)).'</title>'
            .'<rect x="1" y="1" width="'.($w - 2).'" height="'.($h - 2).'" rx="18" fill="#ffffff" stroke="#9aa3ad" stroke-width="2"/>'
            .$qr.implode('', $parts).'</svg>';
    }

    /** @return list<string> the name split into at most $maxLines lines, the last one ending in "…" if cut. */
    public static function wrapName(string $name, int $perLine, int $maxLines): array
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lines = [];
        $line = '';
        $cut = false;
        foreach ($words as $i => $word) {
            while (mb_strlen($word) > $perLine) { // one very long word: break it
                if ($line !== '') { $lines[] = $line; $line = ''; }
                $lines[] = mb_substr($word, 0, $perLine);
                $word = mb_substr($word, $perLine);
            }
            $try = $line === '' ? $word : $line.' '.$word;
            if (mb_strlen($try) <= $perLine) { $line = $try; continue; }
            $lines[] = $line;
            $line = $word;
        }
        if ($line !== '') { $lines[] = $line; }
        if (count($lines) > $maxLines) {
            $lines = array_slice($lines, 0, $maxLines);
            $cut = true;
        }
        if ($cut) {
            $last = rtrim(mb_substr($lines[$maxLines - 1], 0, $perLine - 1), ' -,');
            $lines[$maxLines - 1] = $last.'…';
        }

        return $lines;
    }

    public function label(Item $item): View
    {
        Gate::authorize('view', $item);
        $this->ensureCode($item);

        return view('qr.labels', ['items' => collect([$item]), 'single' => true]);
    }

    /** Several labels on one sheet, e.g. the items on the current Inventory List page. */
    public function labels(Request $request): View
    {
        Gate::authorize('viewAny', Item::class);
        $ids = collect((array) $request->query('ids', []))->map(fn ($id) => (int) $id)->filter()->unique()->take(200);
        $items = Item::query()->whereIn('id', $ids)->orderBy('sku')->get();
        abort_if($items->isEmpty(), 404);
        $items->each(fn (Item $item) => $this->ensureCode($item));

        return view('qr.labels', ['items' => $items, 'single' => false]);
    }

    public function scanner(): View
    {
        Gate::authorize('viewAny', Item::class);

        return view('qr.scan');
    }

    /** Scanner lookup: QR identifier in, item out. */
    public function lookup(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Item::class);

        $code = strtoupper(trim((string) $request->query('code', '')));
        if ($code === '') {
            return response()->json(['message' => 'No QR code was read. Try again.'], 422);
        }
        if (! Item::isValidQrCode($code)) {
            return response()->json([
                'code' => Str::limit($code, 60),
                'message' => 'This is not an ASVI item QR code.',
            ], 422);
        }

        $item = Item::query()->with(['category'])->where('qr_code', $code)->first();
        if ($item === null) {
            return response()->json(['code' => $code, 'message' => 'No item has this QR code. It may belong to an item that was deleted.'], 404);
        }

        return response()->json([
            'code' => $code,
            'item' => [
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'spec' => $item->spec,
                'unit' => $item->unit,
                'category' => $item->category->name ?? null,
                'is_active' => (bool) $item->is_active,
                'current_stock' => (float) $item->current_stock,
                'available_stock' => $item->available_stock,
                'stock_label' => Item::formatQuantity($item->current_stock, $item->unit).' '.$item->unit,
                'url' => route('items.show', $item),
            ],
        ]);
    }
}
