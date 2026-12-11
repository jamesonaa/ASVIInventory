<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\Item;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Project Materials (read-only): what was issued to each project.
 *
 * Single source: the issue rows the sheet sync imports from the ledger's "Issued" tab
 * (stock_transactions with source = sheet, type = issue). Deliveries dispatched in the app are
 * written to that tab first and arrive here through the same sync, so nothing is counted twice;
 * when a row's reference is an app delivery number (DLV-...), it is marked as such.
 */
class ProjectMaterialsController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());

        $totals = $this->issues()
            ->selectRaw('project_id, COUNT(*) as line_count, SUM(quantity) as total_qty, COUNT(DISTINCT item_id) as item_count, MIN(transaction_date) as first_date, MAX(transaction_date) as last_date')
            ->groupBy('project_id')
            ->get()
            ->keyBy('project_id');

        $projects = Project::query()
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('code', 'like', '%'.$search.'%')
                ->orWhere('location', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->get()
            ->map(function (Project $project) use ($totals): Project {
                $t = $totals->get($project->id);
                $project->setAttribute('line_count', (int) ($t->line_count ?? 0));
                $project->setAttribute('total_qty', (float) ($t->total_qty ?? 0));
                $project->setAttribute('item_count', (int) ($t->item_count ?? 0));
                $project->setAttribute('first_date', isset($t->first_date) ? Carbon::parse($t->first_date) : null);
                $project->setAttribute('last_date', isset($t->last_date) ? Carbon::parse($t->last_date) : null);

                return $project;
            })
            // Projects with deliveries first, most recent on top; the rest alphabetically.
            ->sortBy([
                fn (Project $a, Project $b) => ($b->last_date?->timestamp ?? 0) <=> ($a->last_date?->timestamp ?? 0),
                fn (Project $a, Project $b) => strcasecmp($a->name, $b->name),
            ])
            ->values();

        return view('project-materials.index', [
            'projects' => $projects,
            'search' => $search,
            'projectTotal' => Project::query()->count(),
        ]);
    }

    public function show(Request $request, Project $project): View
    {
        $filters = $this->filters($request);
        $lines = $this->linesQuery($project, $filters)->paginate(50)->withQueryString();

        return view('project-materials.show', [
            'project' => $project,
            'lines' => $lines,
            'summary' => $this->summary($project, $filters),
            'filters' => $filters,
            'deliveryNumbers' => $this->deliveryNumbers($lines->getCollection()),
            'canOpenDeliveries' => $request->user()->hasRole([Role::SLUG_ADMIN, Role::SLUG_WAREHOUSE]),
        ]);
    }

    public function print(Request $request, Project $project): View
    {
        $filters = $this->filters($request);
        $lines = $this->linesQuery($project, $filters)->get();

        return view('project-materials.print', [
            'project' => $project,
            'lines' => $lines,
            'summary' => $this->summary($project, $filters),
            'filters' => $filters,
            'deliveryNumbers' => $this->deliveryNumbers($lines),
        ]);
    }

    public function export(Request $request, Project $project): StreamedResponse
    {
        $filters = $this->filters($request);
        $lines = $this->linesQuery($project, $filters)->get();
        $filename = 'project-materials-'.str($project->code ?: $project->name)->slug().'-'.now()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($lines): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads the text as UTF-8
            fputcsv($out, ['Date', 'Item Code', 'Item', 'Quantity', 'Unit', 'Reference', 'Issued To', 'Remarks']);
            foreach ($lines as $line) {
                fputcsv($out, [
                    $line->transaction_date?->format('Y-m-d'),
                    $line->item?->sku,
                    $line->item?->name,
                    Item::formatQuantity((float) $line->quantity, $line->item?->unit ?? ''),
                    $line->item?->unit,
                    $line->reference,
                    $line->handled_by,
                    $line->notes,
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Issue rows synced from the sheet's Issued tab that belong to a project. */
    private function issues(): Builder
    {
        return StockTransaction::query()
            ->where('source', StockTransaction::SOURCE_SHEET)
            ->where('type', StockTransaction::TYPE_ISSUE)
            ->where('is_opening_balance', false)
            ->whereNull('reversed_at')
            ->whereNotNull('project_id');
    }

    /** @return array{q: string, from: ?string, to: ?string} */
    private function filters(Request $request): array
    {
        $date = function (string $key) use ($request): ?string {
            $value = trim($request->string($key)->toString());
            if ($value === '') {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
            } catch (\Throwable) {
                return null;
            }
        };

        return ['q' => trim($request->string('q')->toString()), 'from' => $date('from'), 'to' => $date('to')];
    }

    private function filtered(Project $project, array $filters): Builder
    {
        return $this->issues()
            ->where('project_id', $project->id)
            ->when($filters['from'], fn (Builder $q, string $from) => $q->whereDate('transaction_date', '>=', $from))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->whereDate('transaction_date', '<=', $to))
            ->when($filters['q'] !== '', function (Builder $q) use ($filters): void {
                $term = '%'.$filters['q'].'%';
                $q->where(fn (Builder $w) => $w
                    ->whereHas('item', fn (Builder $i) => $i->where('sku', 'like', $term)->orWhere('name', 'like', $term))
                    ->orWhere('reference', 'like', $term));
            });
    }

    private function linesQuery(Project $project, array $filters): Builder
    {
        return $this->filtered($project, $filters)
            ->with('item')
            ->orderByDesc('transaction_date')
            ->orderByDesc('id');
    }

    /** Total issued per item for the project (within the same filters). */
    private function summary(Project $project, array $filters): Collection
    {
        $rows = $this->filtered($project, $filters)
            ->selectRaw('item_id, SUM(quantity) as total_qty, COUNT(*) as line_count, MAX(transaction_date) as last_date')
            ->groupBy('item_id')
            ->get();

        $items = Item::withTrashed()->whereIn('id', $rows->pluck('item_id'))->get()->keyBy('id');

        return $rows->map(fn ($row) => (object) [
            'item' => $items->get($row->item_id),
            'total_qty' => (float) $row->total_qty,
            'line_count' => (int) $row->line_count,
            'last_date' => $row->last_date ? Carbon::parse($row->last_date) : null,
        ])->sortBy(fn ($row) => $row->item?->sku)->values();
    }

    /** References on these lines that are app delivery numbers (DLV-...). */
    private function deliveryNumbers(Collection $lines): array
    {
        $refs = $lines->pluck('reference')->filter()->unique()->values();

        return $refs->isEmpty()
            ? []
            : Delivery::query()->whereIn('delivery_no', $refs)->pluck('delivery_no')->flip()->all();
    }
}
