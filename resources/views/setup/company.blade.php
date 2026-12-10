@extends('layouts.app', ['title' => __('Company')])

@section('content')
<x-page-header :title="__('Company')" icon="building" />

<form method="POST" action="{{ route('company.update') }}" class="card" enctype="multipart/form-data">
    @csrf
    @method('PUT')
    <div class="card-body">
        <p class="text-muted">{{ __('These details are printed at the top of bills and statements.') }}</p>
        <div class="row g-3">
            @foreach ($fields as $key => $label)
                <div class="col-12 col-md-6">
                    <label class="form-label" for="f-{{ $key }}">{{ __($label) }}</label>
                    <input type="text" class="form-control @error($key) is-invalid @enderror" id="f-{{ $key }}" name="{{ $key }}" value="{{ old($key, setting($key)) }}">
                </div>
            @endforeach
            <div class="col-12 col-md-6">
                <label class="form-label" for="f-font">{{ __('Font for Dari and Pashto') }}</label>
                <select class="form-select @error('app_font') is-invalid @enderror" id="f-font" name="app_font">
                    <option value="">{{ __('The device\'s own font') }}</option>
                    @foreach (config('fonts') as $key => $font)
                        <option value="{{ $key }}" @selected(old('app_font', setting('app_font')) === $key)>{{ $font['name'] }}{{ $font['pashto'] ? '' : ' · '.__('Dari only') }}</option>
                    @endforeach
                </select>
                @error('app_font')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div class="form-text">{{ __('Used for Dari and Pashto text on every screen and printed paper. English text and numbers keep the usual font.') }}</div>
                <div class="erp-font-sample" dir="rtl" lang="fa">تولید مواد غذایی · د خوراکي توکو تولید · ۱۲۳۴۵</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="f-logo">{{ __('Logo') }}</label>
                <input type="file" class="form-control @error('logo') is-invalid @enderror" id="f-logo" name="logo" accept="image/png,image/jpeg,image/webp">
                @error('logo')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div class="form-text">{{ __('PNG, JPG or WebP, up to 300 KB. It is shown in the menu and printed on bills.') }}</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="f-print-logo">{{ __('Black and white logo for papers') }}</label>
                <input type="file" class="form-control @error('print_logo') is-invalid @enderror" id="f-print-logo" name="print_logo" accept="image/png,image/jpeg,image/webp">
                @error('print_logo')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div class="form-text">{{ __('Printed on receipts, bills, statements and reports instead of the colour logo. Without it the colour logo is printed.') }}</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="f-invoice-logo">{{ __('Logo for sales bills (black and white)') }}</label>
                <input type="file" class="form-control @error('invoice_logo') is-invalid @enderror" id="f-invoice-logo" name="invoice_logo" accept="image/png,image/jpeg,image/webp">
                @error('invoice_logo')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div class="form-text">{{ __('Printed across the top of every sales bill. Without it the logo for papers is printed.') }}</div>
            </div>
            <div class="col-12 col-md-6">
                <label class="form-label" for="f-invoice-qr">{{ __('QR code for sales bills') }}</label>
                <input type="file" class="form-control @error('invoice_qr') is-invalid @enderror" id="f-invoice-qr" name="invoice_qr" accept="image/png,image/jpeg,image/webp">
                @error('invoice_qr')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
                <div class="form-text">{{ __('A picture of a QR code (for example your WhatsApp link), printed beside the phone and email on sales bills.') }}</div>
            </div>
            @if ($hasInvoiceLogo)
                <div class="col-12 col-md-6">
                    <img src="{{ \App\Http\Controllers\Setup\CompanyController::pictureUrl('invoice') }}" alt="{{ __('Logo for sales bills (black and white)') }}" class="erp-logo-preview">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="f-remove-invoice-logo" name="remove_invoice_logo" value="1">
                        <label class="form-check-label" for="f-remove-invoice-logo">{{ __('Remove the logo for sales bills') }}</label>
                    </div>
                </div>
            @endif
            @if ($hasInvoiceQr)
                <div class="col-12 col-md-6">
                    <img src="{{ \App\Http\Controllers\Setup\CompanyController::pictureUrl('qr') }}" alt="{{ __('QR code for sales bills') }}" class="erp-logo-preview">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="f-remove-invoice-qr" name="remove_invoice_qr" value="1">
                        <label class="form-check-label" for="f-remove-invoice-qr">{{ __('Remove the QR code') }}</label>
                    </div>
                </div>
            @endif
            @if ($hasPrintLogo)
                <div class="col-12 col-md-6">
                    <img src="{{ route('company.logo', ['print' => 1]) }}&v={{ substr(md5((string) \App\Http\Controllers\Setup\CompanyController::logoPath(\App\Http\Controllers\Setup\CompanyController::PRINT_LOGO)), 0, 8) }}" alt="{{ __('Black and white logo for papers') }}" class="erp-logo-preview">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="f-remove-print-logo" name="remove_print_logo" value="1">
                        <label class="form-check-label" for="f-remove-print-logo">{{ __('Remove the black and white logo') }}</label>
                    </div>
                </div>
            @endif
            @if ($hasLogo)
                <div class="col-12 col-md-6">
                    <img src="{{ \App\Http\Controllers\Setup\CompanyController::logoUrl() }}" alt="{{ __('Logo') }}" class="erp-logo-preview">
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="f-remove-logo" name="remove_logo" value="1">
                        <label class="form-check-label" for="f-remove-logo">{{ __('Remove the logo') }}</label>
                    </div>
                </div>
            @endif
        </div>

        {{-- which signature boxes the delivery note and the GRN carry --}}
        <h6 class="mt-4 mb-2">{{ __('Printed papers') }}</h6>
        <p class="text-muted small mb-2">{{ __('Turn off a box the paper should not carry: the box and its label are left off.') }}</p>
        <div class="row g-2">
            @foreach (\App\Http\Controllers\Setup\CompanyController::PAPER_BOXES as $key => $label)
                @php $field = str_replace('.', '_', $key); @endphp
                <div class="col-12 col-md-6">
                    <div class="form-check form-switch">
                        <input type="hidden" name="{{ $field }}" value="0">
                        <input class="form-check-input" type="checkbox" role="switch" id="f-{{ $field }}" name="{{ $field }}" value="1" @checked(setting($key, '1') !== '0')>
                        <label class="form-check-label" for="f-{{ $field }}">{{ __($label) }}</label>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @can('setup.manage')
        <div class="card-footer d-flex justify-content-end">
            <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button>
        </div>
    @endcan
</form>
@endsection
