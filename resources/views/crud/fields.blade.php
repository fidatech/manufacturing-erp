{{--
    The boxes of a form, in a compact 12-column grid. A field may start a group with 'section' => 'Contact'
    (and 'section_help'); a checkbox with 'place' => 'footer' is shown beside the Save button instead.
--}}
@php
    $section = null;
@endphp
<div class="row erp-form-grid">
    @foreach ($fields as $field)
        @continue(! empty($field['hidden']) || ($field['place'] ?? null) === 'footer')
        @if (! empty($field['section']) && $field['section'] !== $section)
            @php
                $section = $field['section'];
            @endphp
            <div class="col-12 erp-section">
                <h6>{{ __($section) }}</h6>
                @if (! empty($field['section_help']))
                    <small>{{ __($field['section_help']) }}</small>
                @endif
            </div>
        @endif
        @include('crud.field', ['field' => $field])
    @endforeach
    @foreach ($fields as $field)
        @if (! empty($field['hidden']))
            @include('crud.field', ['field' => $field])
        @endif
    @endforeach
</div>
