{{-- Switches such as "Active" beside the Save button: they need no row of their own. --}}
@foreach ($fields as $field)
    @if (($field['place'] ?? null) === 'footer')
        @php
            $fname = $field['name'];
            $fstored = $record?->{$fname};
        @endphp
        <div class="form-check form-switch erp-foot-switch" @if (! empty($field['help'])) title="{{ __($field['help']) }}" @endif>
            <input type="hidden" name="{{ $fname }}" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="f-{{ $fname }}" name="{{ $fname }}" value="1" @checked(old($fname, $fstored ?? ($field['default'] ?? false)))>
            <label class="form-check-label" for="f-{{ $fname }}">{{ __($field['label']) }}</label>
        </div>
    @endif
@endforeach
