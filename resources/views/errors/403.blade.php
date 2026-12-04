@auth
@extends('layouts.app', ['title' => __('No permission')])

@section('content')
<div class="card mt-4">
    <div class="card-body">
        <div class="empty-state">
            <div class="es-icon"><x-icon name="lock" /></div>
            <h3>{{ __('You do not have permission for this.') }}</h3>
            <p>{{ __('Ask the administrator to switch it on for your role, or for you, under Roles and permissions.') }}</p>
            <div class="d-flex gap-2 justify-content-center">
                <a class="btn btn-light-secondary" href="{{ url()->previous() !== url()->current() ? url()->previous() : route('dashboard') }}">{{ __('Back') }}</a>
                <a class="btn btn-primary" href="{{ route('dashboard') }}">{{ __('Dashboard') }}</a>
            </div>
        </div>
    </div>
</div>
@endsection
@else
@include('errors::403')
@endauth
