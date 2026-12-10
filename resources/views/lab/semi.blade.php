@extends('layouts.app', ['title' => __('Semi Final Product Test')])

@php
    // start with the company's own list of things to check, or three empty rows
    $startLines = old('lines') ?? ($parameters ? array_map(fn ($name) => ['parameter' => $name], array_values($parameters)) : [[], [], []]);
@endphp

@section('content')
<x-page-header :title="__('Semi Final Product Test')" icon="blender" :crumbs="[[__('All lab tests'), route('lab.index')], [__('Semi Final Product Test')]]" :subtitle="__('A check during production, before the product is finished (for example the mix before filling).')" />

<form method="POST" action="{{ route('lab.store') }}">
    @csrf
    <input type="hidden" name="subject" value="semi">
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <label class="form-label" for="f-date">{{ __('Date') }} <span class="text-danger">*</span></label>
                    <x-date name="date" :value="old('date', today_iso())" id="f-date" required />
                </div>
                <div class="col-12 col-md-5">
                    <label class="form-label" for="f-batch">{{ __('Batch (from production)') }}</label>
                    <select class="form-select" id="f-batch" name="production_batch_id" data-search>
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach ($batches as $option)
                            <option value="{{ $option->id }}" @selected((string) old('production_batch_id', $batch?->id) === (string) $option->id)>{{ $option->batch_no }} · {{ $option->item->label() }} · {{ fmt_date($option->date) }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">{{ __('Or choose the product it becomes:') }}</div>
                </div>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="f-item">{{ __('Product it becomes') }}</label>
                    <select class="form-select" id="f-item" name="item_id" data-search>
                        <option value="">{{ __('Choose…') }}</option>
                        @foreach ($items as $item)
                            <option value="{{ $item->id }}" @selected((string) old('item_id', $batch?->item_id) === (string) $item->id)>{{ $item->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="f-batchno">{{ __('Batch number') }}</label>
                    <input type="text" class="form-control" id="f-batchno" name="batch_no" value="{{ old('batch_no') }}" maxlength="60">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="f-stage">{{ __('Stage') }}</label>
                    <input type="text" class="form-control" id="f-stage" name="stage" value="{{ old('stage') }}" maxlength="150" placeholder="{{ __('For example: base mix before filling') }}">
                </div>
                @include('lab._tester')
            </div>
        </div>
    </div>

    @include('lab._results')
</form>
@endsection
