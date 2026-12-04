@extends('layouts.app', ['title' => __('Permissions')])

@section('content')
<x-page-header :title="__('Permissions')" icon="key" :subtitle="__('What every role may do, screen by screen. To change it, edit the role.')">
    <a class="btn btn-primary" href="{{ route('roles.index') }}">{{ __('Roles') }}</a>
</x-page-header>

@php
    $letters = ['view' => ['V', 'View'], 'create' => ['A', 'Add'], 'edit' => ['E', 'Edit'], 'delete' => ['D', 'Delete / cancel'], 'print' => ['P', 'Print, PDF, Excel']];
@endphp
<div class="card">
    <div class="card-body">
        <p class="small text-muted">
            @foreach ($letters as [$letter, $meaning])
                <span class="perm-letter on">{{ $letter }}</span> {{ __($meaning) }}@if (! $loop->last) · @endif
            @endforeach
            · <span class="perm-letter on">+</span> {{ __('more switches') }}
        </p>
        <div class="table-responsive">
            <table class="table table-hover w-100 keep-table perm-overview">
                <thead><tr><th>{{ __('Screen') }}</th>@foreach ($roles as $role)<th class="text-center"><a href="{{ route('roles.edit', ['id' => $role->id]) }}">{{ __($role->name) }}</a></th>@endforeach</tr></thead>
                <tbody>
                    @foreach (\App\Support\Access::catalogue() as $group => $screens)
                        <tr class="table-light"><th colspan="{{ $roles->count() + 1 }}">{{ __($group) }}</th></tr>
                        @foreach ($screens as $key => [$label, $actions, $extras])
                            <tr>
                                <td>{{ __($label) }}</td>
                                @foreach ($roles as $role)
                                    @php
                                        $all = $role->name === \App\Models\User::ADMIN_ROLE;
                                        $has = fn ($p) => $all || in_array($key.'.'.$p, $granted[$role->id], true);
                                        $more = collect(array_keys($extras))->filter($has);
                                    @endphp
                                    <td class="text-center text-nowrap">
                                        @foreach ($actions as $action)
                                            <span class="perm-letter {{ $has($action) ? 'on' : '' }}" title="{{ __($letters[$action][1]) }}">{{ $letters[$action][0] }}</span>
                                        @endforeach
                                        @if ($extras)
                                            <span class="perm-letter {{ $more->isNotEmpty() ? 'on' : '' }}" title="{{ $more->map(fn ($e) => __($extras[$e]))->implode(', ') }}">+</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
