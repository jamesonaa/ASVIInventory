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

        return response(self::svg($this->ensureCode($item), 600, false), 200, [
            'Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="'.$file.'"',
        ]);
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
