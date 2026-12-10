@extends('layouts.app', ['title' => __('All lab tests')])

{{-- every lab test together, newest first, with filters: kind of test, product or material, result, days, search --}}
@section('content')
<x-page-header :title="__('All lab tests')" icon="vial" :subtitle="__('Raw material, semi final and final product tests together. Use the filters to narrow them down.')">
    @can('lab.manage')
        @foreach (\App\Models\LabTest::TYPES as $key => $label)
            <a class="btn {{ $loop->last ? 'btn-primary' : 'btn-outline-soft' }}" href="{{ route('lab.form', ['kind' => \App\Models\LabTest::FORMS[$key]]) }}"><x-icon name="plus" class="me-1" /> {{ __($label) }}</a>
        @endforeach
    @endcan
    <a class="btn btn-light-secondary" href="{{ route('lab.report', request()->only(['from', 'to', 'subject', 'status'])) }}"><x-icon name="chart-column" class="me-1" /> {{ __('Lab Test Report') }}</a>
</x-page-header>

@if ($waiting->isNotEmpty())
    <div class="card mb-4">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">{{ __('Batches waiting for a test') }} <span class="badge-soft warning ms-1">{{ $waitingCount }}</span></h5>
            @if ($waitingCount > $waiting->count())<a href="{{ route('production.index', ['qc' => 'pending']) }}">{{ __('See all') }}</a>@endif
        </div>
        <div class="card-body">
            <table class="table w-100 keep-table mb-0">
                <tbody>
                    @foreach ($waiting as $batch)
                        <tr>
                            <td><a href="{{ route('production.show', ['id' => $batch->id]) }}">{{ $batch->batch_no }}</a> · {{ $batch->item->label() }}</td>
                            <td class="text-nowrap">{{ fmt_date($batch->date) }}</td>
                            <td class="text-end">@can('lab.manage')<a class="btn btn-sm btn-primary" href="{{ route('lab.form', ['kind' => 'final-product', 'batch' => $batch->id]) }}">{{ __('Final Product Test') }}</a>@endcan</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<div class="card">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-auto">
                <label class="form-label small mb-1">{{ __('Kind of test') }}</label>
                <select class="form-select" name="subject">
                    <option value="">{{ __('All') }} ({{ $counts->sum() }})</option>
                    @foreach (\App\Models\LabTest::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['subject'] ?? '') === $key)>{{ __($label) }} ({{ $counts[$key] ?? 0 }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md">
                <label class="form-label small mb-1">{{ __('Product or material') }}</label>
                <select class="form-select" name="item" data-search>
                    <option value="">{{ __('All') }}</option>
                    @foreach ($items as $item)
                        <option value="{{ $item->id }}" @selected((string) ($filters['item'] ?? '') === (string) $item->id)>{{ $item->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">{{ __('Result') }}</label>
                <select class="form-select" name="status">
                    <option value="">{{ __('All') }}</option>
                    <option value="passed" @selected(($filters['status'] ?? '') === 'passed')>{{ __('Passed') }}</option>
                    <option value="failed" @selected(($filters['status'] ?? '') === 'failed')>{{ __('Failed') }}</option>
                </select>
            </div>
            @include('partials.date-filter', ['from' => $filters['from'] ?? null, 'to' => $filters['to'] ?? null])
            <div class="col-12 col-md">
                <label class="form-label small mb-1">{{ __('Search') }}</label>
                <input type="search" class="form-control" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="{{ __('Test no., batch, stage…') }}">
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-light-secondary" type="submit">{{ __('Show') }}</button>
                @if (array_filter($filters))<a class="btn btn-link" href="{{ route('lab.index') }}">{{ __('Clear') }}</a>@endif
            </div>
        </form>
        <table class="table table-hover w-100">
            <thead><tr><th>{{ __('No.') }}</th><th>{{ __('Date') }}</th><th>{{ __('Kind of test') }}</th><th>{{ __('Product or material') }}</th><th>{{ __('Batch') }}</th><th>{{ __('Stage') }}</th><th>{{ __('Tested by') }}</th><th>{{ __('Result') }}</th><th class="text-end no-print">{{ __('Actions') }}</th></tr></thead>
            <tbody>
                @forelse ($tests as $test)
                    <tr>
                        <td class="text-nowrap"><a class="fw-semibold" href="{{ route('lab.show', ['id' => $test->id]) }}">{{ $test->number }}</a></td>
                        <td class="text-nowrap">{{ fmt_date($test->date) }}</td>
                        <td class="text-nowrap"><span class="badge-soft {{ ['raw' => 'warning', 'semi' => 'info', 'product' => 'primary'][$test->subject] ?? 'secondary' }}">{{ $test->typeName() }}</span></td>
                        <td>{{ $test->item->label() }}</td>
                        <td>{{ $test->batch_no }}</td>
                        <td>{{ $test->stage }}</td>
                        <td>{{ $test->tested_by }}</td>
                        <td><span class="badge-soft {{ $test->status === 'passed' ? 'success' : 'danger' }}">{{ $test->status === 'passed' ? __('Passed') : __('Failed') }}</span></td>
                        <td class="text-end"><a class="btn btn-sm btn-light-secondary" href="{{ route('lab.show', ['id' => $test->id]) }}">{{ __('Open') }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="9" class="text-center text-muted py-4">{{ __('Nothing here yet') }}</td></tr>
                @endforelse
            </tbody>
        </table>
        {{ $tests->links('partials.pagination') }}
    </div>
</div>
@endsection
