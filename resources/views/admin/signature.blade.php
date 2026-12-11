@extends('layouts.app', ['title' => __('Signature / stamp')])

@section('content')
<x-page-header :title="$mine ? __('My signature / stamp') : __('Signature / stamp of :name', ['name' => $person->name])" icon="signature"
    :crumbs="$mine ? [[__('My signature / stamp')]] : [[__('Users'), route('users.index')], [$person->name]]"
    :subtitle="__('Printed in the signature box of every paper :name makes: bills, quotations, delivery notes, receipts, purchases, lab tests. Without one the box stays empty.', ['name' => $person->name])" />

<div class="card mb-4">
    <div class="card-body">
        <form method="POST" action="{{ $toggle }}" class="d-flex flex-wrap align-items-center gap-3">
            @csrf
            <input type="hidden" name="signature_enabled" value="0">
            <div class="form-check form-switch m-0">
                <input class="form-check-input" type="checkbox" role="switch" id="f-sign-on" name="signature_enabled" value="1" @checked($person->signsPapers()) onchange="this.form.submit()">
                <label class="form-check-label fw-semibold" for="f-sign-on">{{ __('Put the signature / stamp on the papers') }}</label>
            </div>
            <span class="text-muted small">{{ $person->signsPapers() ? __('On: the papers carry the signature box, with the picture when there is one.') : __('Off: the papers carry no signature and no signature label.') }}</span>
            <noscript><button type="submit" class="btn btn-sm btn-primary">{{ __('Save') }}</button></noscript>
        </form>
        <hr class="my-3">
        {{-- delivery notes and GRNs: the signature and 'Received by' on or off --}}
        <form method="POST" action="{{ $toggle }}" class="d-flex flex-wrap align-items-center gap-3">
            @csrf
            <span class="fw-semibold">{{ __('Delivery notes and GRNs') }}</span>
            @php $onDelivery = $person->signature_on_delivery === null || $person->signature_on_delivery; @endphp
            <div class="form-check form-check-inline m-0">
                <input class="form-check-input" type="radio" id="f-dn-on" name="signature_on_delivery" value="1" @checked($onDelivery) onchange="this.form.submit()">
                <label class="form-check-label" for="f-dn-on">{{ __('Signature and Received by on') }}</label>
            </div>
            <div class="form-check form-check-inline m-0">
                <input class="form-check-input" type="radio" id="f-dn-off" name="signature_on_delivery" value="0" @checked(! $onDelivery) onchange="this.form.submit()">
                <label class="form-check-label" for="f-dn-off">{{ __('Off: no signature and no Received by') }}</label>
            </div>
            <noscript><button type="submit" class="btn btn-sm btn-primary">{{ __('Save') }}</button></noscript>
        </form>
        <div class="form-text">{{ __('The GRN always keeps its Received by box (it can be turned off only in Company settings).') }}</div>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="card-title">{{ __('Now') }}</h5></div>
            <div class="card-body d-flex align-items-center justify-content-center" style="min-height:180px">
                @if ($person->signature_path)
                    <img src="{{ $mine ? route('signature.mine.picture') : route('users.signature.picture', ['id' => $person->id]) }}?v={{ substr(md5($person->signature_path), 0, 8) }}" alt="{{ __('Signature / stamp') }}" style="max-height:140px;max-width:100%;background:#fff;padding:8px;border:1px dashed var(--bs-border-color);border-radius:8px">
                @else
                    <span class="text-muted">{{ __('No signature yet: the signature box of the papers stays empty.') }}</span>
                @endif
            </div>
            @if ($person->signature_path)
                <div class="card-footer">
                    <form method="POST" action="{{ $remove }}" data-confirm="{{ __('Remove the signature?') }}">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-light-danger">{{ __('Remove') }}</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
    <div class="col-12 col-lg-6">
        <div class="card h-100">
            <div class="card-header"><h5 class="card-title">{{ $person->signature_path ? __('Change') : __('Add') }}</h5></div>
            <div class="card-body">
                <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
                    @csrf
                    @php $maxBytes = min(upload_limit(), 10 * 1024 * 1024) - 64 * 1024; @endphp
                    <label class="form-label" for="f-signature">{{ __('Picture of the signature or stamp') }}</label>
                    <input type="file" class="form-control @error('signature') is-invalid @enderror" id="f-signature" name="signature" accept="image/png,image/jpeg,image/webp" required
                        data-shrink data-max-bytes="{{ $maxBytes }}" data-too-big="{{ __('This file is bigger than :size MB. Take a photo instead, or make the PDF smaller.', ['size' => round($maxBytes / 1048576, 1)]) }}">
                    @error('signature')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">{{ __('Best: a PNG with a see-through background, signed in dark ink on white paper. PNG, JPG or WEBP.') }}</div>
                    <button type="submit" class="btn btn-primary mt-3">{{ __('Save') }}</button>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection
