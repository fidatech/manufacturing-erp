{{--
    The signature or stamp of the person who made a paper ($maker, a User or null), drawn just above the
    signature line ($inline: beside the words instead). Nothing at all when they have not uploaded one.
--}}
@php $signatureImage = ($maker ?? null)?->signatureImage(); @endphp
@if ($signatureImage)
    @if (! empty($inline))
        <img src="{{ $signatureImage }}" alt="{{ __('Signature / stamp') }}" style="max-height:72px;max-width:220px;vertical-align:middle;margin:0 14px;mix-blend-mode:multiply">
    @else
        <img src="{{ $signatureImage }}" alt="{{ __('Signature / stamp') }}" style="position:absolute;left:50%;bottom:calc(100% + 2px);transform:translateX(-50%);max-height:70px;max-width:190px;mix-blend-mode:multiply">
    @endif
@endif
