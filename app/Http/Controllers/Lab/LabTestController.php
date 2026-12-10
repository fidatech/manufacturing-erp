<?php

namespace App\Http\Controllers\Lab;

use App\Exceptions\UserError;
use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\LabTest;
use App\Models\Lookup;
use App\Models\ProductionBatch;
use App\Services\Sequence;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Laboratory and quality control.
 * A test belongs to a batch we made, or to a raw material that arrived.
 * It is a list of things checked (Brix, pH, colour, taste ...) with what was found.
 * A test passes only when every line passes. The result is shown on the batch.
 */
class LabTestController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('lab.view');

        $filters = $this->filters($request);
        $tests = $this->query($filters)->orderByDesc('date')->orderByDesc('id')->paginate(per_page(25))->withQueryString();

        // how many of each kind, for the tabs (same days and search, any kind)
        $counts = $this->query(['subject' => null] + $filters)->selectRaw('subject, COUNT(*) AS n')->groupBy('subject')->pluck('n', 'subject');

        return view('lab.index', [
            'tests' => $tests,
            'filters' => $filters,
            'counts' => $counts,
            'items' => Item::whereIn('id', LabTest::select('item_id')->distinct())->orderBy('type')->orderBy('name')->get(),
            'waiting' => ProductionBatch::with('item')->where('status', 'posted')->where('qc_status', 'pending')->orderBy('date')->limit(5)->get(),
            'waitingCount' => ProductionBatch::where('status', 'posted')->where('qc_status', 'pending')->count(),
        ]);
    }

    /** Every test of the days chosen, kind by kind: final products, semi-final products, raw materials. */
    public function report(Request $request): View
    {
        Gate::authorize('lab.view');

        $filters = $this->filters($request);
        $filters['from'] ??= now()->startOfMonth()->toDateString();
        $filters['to'] ??= today_iso();
        $tests = $this->query($filters)->orderBy('date')->orderBy('id')->get()->groupBy('subject');

        return view('lab.report', ['filters' => $filters, 'tests' => $tests]);
    }

    /** The old address (lab/create?subject=...&batch=...): on to the form of that kind. */
    public function create(Request $request): RedirectResponse
    {
        Gate::authorize('lab.manage');
        $subject = array_key_exists((string) $request->query('subject'), LabTest::TYPES) ? (string) $request->query('subject') : 'product';
        if ($request->query('batch') && $subject === 'raw') {
            $subject = 'product';
        }

        return redirect()->route('lab.form', array_filter(['kind' => LabTest::FORMS[$subject], 'batch' => $request->query('batch')]));
    }

    /** One form per kind of test: raw material, semi final product, final product. */
    public function form(Request $request): View
    {
        Gate::authorize('lab.manage');

        $subject = array_search($request->route('kind'), LabTest::FORMS, true);
        $batch = $subject !== 'raw' && $request->query('batch') ? ProductionBatch::with('item')->where('status', 'posted')->find($request->query('batch')) : null;

        return view(['raw' => 'lab.raw', 'semi' => 'lab.semi', 'product' => 'lab.final'][$subject], [
            'batch' => $batch,
            'items' => Item::where('type', $subject === 'raw' ? 'raw' : 'product')->where('is_active', true)->orderBy('name')->get(),
            'batches' => $subject === 'raw' ? collect() : ProductionBatch::with('item')->where('status', 'posted')->orderByDesc('date')->limit(100)->get(),
            'parameters' => Lookup::options('qc_parameter'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('lab.manage');

        $data = $request->validate([
            'subject' => ['required', 'in:'.implode(',', array_keys(LabTest::TYPES))],
            'date' => ['required', 'date'],
            'production_batch_id' => ['nullable', 'exists:production_batches,id'],
            'item_id' => ['nullable', 'exists:items,id'],
            'batch_no' => ['nullable', 'string', 'max:60'],
            'stage' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array'],
            'lines.*.parameter' => ['nullable', 'string', 'max:150'],
            'lines.*.standard' => ['nullable', 'string', 'max:150'],
            'lines.*.result' => ['nullable', 'string', 'max:150'],
            'lines.*.ok' => ['nullable'],
        ]);
        $subject = $data['subject'];

        // a final or semi-final product: the production batch, or the product by name (with its batch number)
        $batch = $subject !== 'raw' && ! empty($data['production_batch_id']) ? ProductionBatch::findOrFail($data['production_batch_id']) : null;
        $itemId = $batch?->item_id ?? ($data['item_id'] ?? null);
        if (! $itemId) {
            throw new UserError(match ($subject) {
                'raw' => __('Choose the raw material that was tested.'),
                default => __('Choose the batch, or the product that was tested.'),
            });
        }
        // a product chosen by name whose batch number is one of our production batches: that batch
        if (! $batch && $subject !== 'raw' && ! empty($data['batch_no'])) {
            $batch = ProductionBatch::where('status', 'posted')->where('item_id', $itemId)->where('batch_no', trim($data['batch_no']))->first();
        }

        $results = [];
        foreach ($data['lines'] as $line) {
            if (empty($line['parameter'])) {
                continue;
            }
            $results[] = ['parameter' => $line['parameter'], 'standard' => $line['standard'] ?? '', 'result' => $line['result'] ?? '', 'ok' => ! empty($line['ok'])];
        }
        if (! $results) {
            throw new UserError(__('Add at least one thing that was checked.'));
        }
        $passed = collect($results)->every(fn ($row) => $row['ok']);

        $test = DB::transaction(function () use ($data, $subject, $batch, $itemId, $results, $passed, $request) {
            $test = LabTest::create([
                'number' => Sequence::next('QC'),
                'date' => $data['date'],
                'subject' => $subject,
                'item_id' => $itemId,
                'batch_no' => $batch?->batch_no ?? ($data['batch_no'] ?? null),
                'stage' => $subject === 'semi' ? ($data['stage'] ?? null) : null,
                'production_batch_id' => $batch?->id,
                'results' => $results,
                'status' => $passed ? 'passed' : 'failed',
                'tested_by' => $request->user()->signature(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            // only the final product test decides what the batch shows (the newest one)
            if ($subject === 'product') {
                $batch?->update(['qc_status' => $test->status]);
            }

            return $test;
        });

        return redirect()->route('lab.show', ['id' => $test->id])->with($passed ? 'success' : 'warning', $passed ? __('Test :number saved: passed.', ['number' => $test->number]) : __('Test :number saved: FAILED.', ['number' => $test->number]));
    }

    private function filters(Request $request): array
    {
        return $request->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'status' => ['nullable', 'in:passed,failed'],
            'subject' => ['nullable', 'in:'.implode(',', array_keys(LabTest::TYPES))], 'item' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:100']]);
    }

    private function query(array $filters)
    {
        return LabTest::with(['item', 'batch'])
            ->when($filters['from'] ?? null, fn ($q, $date) => $q->whereDate('date', '>=', $date))
            ->when($filters['to'] ?? null, fn ($q, $date) => $q->whereDate('date', '<=', $date))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['subject'] ?? null, fn ($q, $subject) => $q->where('subject', $subject))
            ->when($filters['item'] ?? null, fn ($q, $item) => $q->where('item_id', $item))
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($i) => $i->where('number', 'like', "%$term%")->orWhere('batch_no', 'like', "%$term%")->orWhere('stage', 'like', "%$term%")->orWhereHas('item', fn ($p) => $p->where('name', 'like', "%$term%"))));
    }

    public function show(Request $request): View
    {
        Gate::authorize('lab.view');

        return view('lab.show', ['test' => LabTest::with(['item', 'batch'])->findOrFail($request->route('id'))]);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Gate::authorize('lab.manage');

        $test = LabTest::findOrFail($request->route('id'));
        DB::transaction(function () use ($test) {
            $batch = $test->batch;
            $test->delete();
            // the batch goes back to its previous test, or to "not tested"
            $batch?->update(['qc_status' => $batch->tests()->orderByDesc('id')->value('status') ?? 'pending']);
        });

        return redirect()->route('lab.index')->with('success', __('Test deleted.'));
    }
}
