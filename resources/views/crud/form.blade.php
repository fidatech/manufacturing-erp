@extends('layouts.app', ['title' => ($record ? __('Edit :name', ['name' => $singular]) : __('Add :name', ['name' => $singular]))])

@section('content')
<x-page-header :title="$record ? __('Edit :name', ['name' => $singular]) : __('Add :name', ['name' => $singular])" :icon="$icon" :crumbs="[[$title, route($route.'.index', $routeParams)], [$record ? __('Edit') : __('Add')]]" />

<form method="POST" action="{{ $action }}" class="card erp-form">
    @csrf
    @if ($record)
        @method('PUT')
    @endif
    <div class="card-body">
        @include('crud.fields')
    </div>
    <div class="card-footer erp-form-foot">
        @include('crud.footer-switches')
        <a class="btn btn-light-secondary ms-auto" href="{{ route($route.'.index', $routeParams) }}">{{ __('Cancel') }}</a>
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button>
    </div>
</form>
@endsection
