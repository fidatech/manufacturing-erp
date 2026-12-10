@extends('layouts.app', ['title' => __('Raw Material Test')])

@php
    // start with the company's own list of things to check, or three empty rows
    $startLines = old('lines') ?? ($parameters ? array_map(fn ($name) => ['parameter' => $name], array_values($parameters)) : [[], [], []]);
@endphp

@section('content')
<x-page-header :title="__('Raw Material Test')" icon="flask" :crumbs="[[__('All lab tests'), route('lab.index')], [__('Raw Material Test')]]" :subtitle="__('A raw material that arrived: choose it and write the batch number on its bag or invoice.')" />

<form method="POST" action="{{ route('lab.store') }}">
    @csrf
    <input type="hidden" name="subject" value="raw">
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="f-date">{{ __('Date') }} <span class="text-danger">*</span></label>
                    <x-date name="date" :value="old('date', today_iso())" id="f-date" required />
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="f-item">{{ __('Raw material') }} <span class="text-danger">*</span></label>
                    <select class="form-select" id="f-item" name="item_id" required data-search>
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}" @selected((string) old('item_id', $batch?->item_id) === (string) $item->id)>{{ $item->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="f-batchno">{{ __('Batch number') }}</label>
                    <input type="text" class="form-control" id="f-batchno" name="batch_no" value="{{ old('batch_no') }}" maxlength="60">
                </div>
                @include('lab._tester')
            </div>
        </div>
    </div>

    @include('lab._results')
</form>
@endsection
