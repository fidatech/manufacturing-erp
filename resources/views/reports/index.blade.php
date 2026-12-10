@extends('layouts.app', ['title' => __('Reports')])

@php
    $reports = [
        [__('Profit and loss'), __('What we earned and what it cost.'), 'reports.profit', 'chart-line'],
        [__('Who owes us, whom we owe'), __('Customers, suppliers and everyone else with a balance.'), 'reports.balances', 'scale-balanced'],
        [__('Cash flow'), __('Money in and out of every cash box, bank and sarafi.'), 'reports.cash', 'money-bill-wave'],
        [__('Sales report'), __('Sales by product and by customer, with profit.'), 'reports.sales', 'file-invoice-dollar'],
        [__('Purchases report'), __('Purchases by item and by supplier.'), 'reports.purchases', 'cart-flatbed'],
        [__('Balance sheet'), __('What the company has, owes and is worth.'), 'reports.balance', 'building-columns'],
        [__('Enterprise transactions'), __('Every entry of every account, by module, with filters.'), 'reports.transactions', 'list-ul'],
        [__('Trial balance'), __('Every account with its balance. For the accountant.'), 'reports.trial', 'list-check'],
        [__('Lab test report'), __('Every lab test, kind by kind: final products, semi-final products, raw materials.'), 'lab.report', 'vial'],
    ];
@endphp

@section('content')
<x-page-header :title="__('Reports')" icon="chart-pie" />

{{-- every report in one designed Excel file, for the dates chosen here --}}
<form class="card enterprise-card mb-3" method="GET" action="{{ route('reports.enterprise') }}">
    <div class="card-body d-flex flex-wrap align-items-center gap-3">
        <span class="page-header-icon enterprise-icon"><x-icon name="file-excel" /></span>
        <div class="flex-grow-1" style="min-width:240px">
            <h5 class="mb-1">{{ __('Enterprise report (Excel)') }}</h5>
            <p class="text-muted mb-0 small">{{ __('The whole business in one Excel file: an overview with the key figures, then profit and loss, balance sheet, trial balance, cash flow, sales, purchases, who owes whom, stock, production and every transaction, on linked sheets.') }}</p>
        </div>
        <div class="d-flex flex-wrap align-items-end gap-2">
            <div>
                <label class="form-label small mb-1">{{ __('From') }}</label>
                <x-date name="from" :value="now()->startOfYear()->toDateString()" />
            </div>
            <div>
                <label class="form-label small mb-1">{{ __('To') }}</label>
                <x-date name="to" :value="today_iso()" />
            </div>
            <button type="submit" class="btn btn-success"><x-icon name="download" class="me-1" /> {{ __('Download') }}</button>
        </div>
    </div>
</form>

<div class="row g-3">
    @foreach ($reports as [$name, $text, $routeName, $reportIcon])
        <div class="col-12 col-md-6 col-xl-4">
            <a class="card h-100 text-decoration-none" href="{{ route($routeName) }}">
                <div class="card-body d-flex gap-3 align-items-start">
                    <span class="page-header-icon"><x-icon :name="$reportIcon" /></span>
                    <div><h5 class="mb-1">{{ $name }}</h5><p class="text-muted mb-0">{{ $text }}</p></div>
                </div>
            </a>
        </div>
    @endforeach
    <div class="col-12 col-md-6 col-xl-4">
        <a class="card h-100 text-decoration-none" href="{{ route('stock.index') }}">
            <div class="card-body d-flex gap-3 align-items-start">
                <span class="page-header-icon"><x-icon name="boxes-stacked" /></span>
                <div><h5 class="mb-1">{{ __('Stock on hand') }}</h5><p class="text-muted mb-0">{{ __('What is in the warehouses and what it is worth.') }}</p></div>
            </div>
        </a>
    </div>
    <div class="col-12 col-md-6 col-xl-4">
        <a class="card h-100 text-decoration-none" href="{{ route('chart') }}">
            <div class="card-body d-flex gap-3 align-items-start">
                <span class="page-header-icon"><x-icon name="sitemap" /></span>
                <div><h5 class="mb-1">{{ __('Account statements') }}</h5><p class="text-muted mb-0">{{ __('Open any account and see every movement.') }}</p></div>
            </div>
        </a>
    </div>
</div>
@endsection
