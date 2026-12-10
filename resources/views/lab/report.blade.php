@extends(request()->boolean('print') ? 'layouts.print' : 'layouts.app', ['title' => __('Lab test report')])

{{-- every test of the days chosen, kind by kind: final products, semi-final products, raw materials --}}
@section('content')
<x-page-header :title="__('Lab test report')" icon="vial" :crumbs="[[__('Lab Tests'), route('lab.index')], [__('Lab test report')]]"
    :subtitle="__('From :from to :to', ['from' => fmt_date($filters['from']), 'to' => fmt_date($filters['to'])])" />

<div class="card mb-4 no-print">
    <div class="card-body">
        <form method="GET" class="row g-2 align-items-end">
            @include('partials.date-filter', ['from' => $filters['from'], 'to' => $filters['to']])
            <div class="col-6 col-md-auto">
                <label class="form-label small mb-1">{{ __('Kind of test') }}</label>
                <select class="form-select" name="subject">
                    <option value="">{{ __('All') }}</option>
                    @foreach (\App\Models\LabTest::TYPES as $key => $label)
                        <option value="{{ $key }}" @selected(($filters['subject'] ?? '') === $key)>{{ __($label) }}</option>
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
            <div class="col-auto"><button class="btn btn-light-secondary" type="submit">{{ __('Show') }}</button></div>
        </form>
    </div>
</div>

{{-- the three kinds side by side --}}
<div class="card mb-4">
    <div class="card-body">
        <h5>{{ __('Summary') }}</h5>
        <table class="table w-100 keep-table mb-0">
            <thead><tr><th>{{ __('Kind of test') }}</th><th class="text-end">{{ __('Tests') }}</th><th class="text-end">{{ __('Passed') }}</th><th class="text-end">{{ __('Failed') }}</th><th class="text-end">{{ __('Passed (%)') }}</th></tr></thead>
            <tbody>
                @php $all = collect(); @endphp
                @foreach (\App\Models\LabTest::TYPES as $key => $label)
                    @php
                        $list = $tests[$key] ?? collect();
                        $all = $all->merge($list);
                        $passed = $list->where('status', 'passed')->count();
                    @endphp
                    <tr>
                        <td><a href="#lab-{{ $key }}">{{ __($label) }}</a></td>
                        <td class="text-end">{{ $list->count() }}</td>
                        <td class="text-end text-success">{{ $passed }}</td>
                        <td class="text-end {{ $list->count() - $passed ? 'text-danger fw-bold' : '' }}">{{ $list->count() - $passed }}</td>
                        <td class="text-end">{{ $list->count() ? round($passed * 100 / $list->count(), 1).'%' : '-' }}</td>
                    </tr>
                @endforeach
                @php $allPassed = $all->where('status', 'passed')->count(); @endphp
                <tr class="fw-bold">
                    <td>{{ __('Total') }}</td><td class="text-end">{{ $all->count() }}</td><td class="text-end">{{ $allPassed }}</td><td class="text-end">{{ $all->count() - $allPassed }}</td>
                    <td class="text-end">{{ $all->count() ? round($allPassed * 100 / $all->count(), 1).'%' : '-' }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

@foreach (\App\Models\LabTest::TYPES as $key => $label)
    @continue(($filters['subject'] ?? null) && $filters['subject'] !== $key)
    <div class="card mb-4" id="lab-{{ $key }}">
        <div class="card-body">
            <h5>{{ __($label) }} <span class="badge-soft secondary ms-1">{{ ($tests[$key] ?? collect())->count() }}</span></h5>
            <table class="table table-hover w-100 keep-table mb-0">
                <thead>
                    <tr>
                        <th>{{ __('No.') }}</th><th>{{ __('Date') }}</th><th>{{ $key === 'raw' ? __('Raw material') : __('Product') }}</th><th>{{ __('Batch') }}</th>
                        @if ($key === 'semi')<th>{{ __('Stage') }}</th>@endif
                        <th>{{ __('What was checked') }}</th><th>{{ __('Tested by') }}</th><th>{{ __('Result') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tests[$key] ?? [] as $test)
                        <tr>
                            <td class="text-nowrap"><a href="{{ route('lab.show', ['id' => $test->id]) }}">{{ $test->number }}</a></td>
                            <td class="text-nowrap">{{ fmt_date($test->date) }}</td>
                            <td>{{ $test->item->label() }}</td>
                            <td>{{ $test->batch_no }}</td>
                            @if ($key === 'semi')<td>{{ $test->stage }}</td>@endif
                            <td class="small">
                                @foreach ($test->results as $row)
                                    <div class="{{ $row['ok'] ? '' : 'text-danger fw-semibold' }}">{{ $row['parameter'] }}: {{ $row['result'] }}@if ($row['standard'] !== '') <span class="text-muted">({{ $row['standard'] }})</span>@endif</div>
                                @endforeach
                            </td>
                            <td>{{ $test->tested_by }}</td>
                            <td><span class="badge-soft {{ $test->status === 'passed' ? 'success' : 'danger' }}">{{ $test->status === 'passed' ? __('Passed') : __('Failed') }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $key === 'semi' ? 8 : 7 }}" class="text-center text-muted py-3">{{ __('No tests in these days.') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endforeach
@endsection
