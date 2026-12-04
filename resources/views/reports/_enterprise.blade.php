{{-- The whole business in one Excel file, for the period of this report (or this year). --}}
<a class="btn btn-success" href="{{ route('reports.enterprise', array_filter(['from' => $from ?? request('from'), 'to' => $to ?? request('to')])) }}" title="{{ __('Every report in one designed Excel file, with linked sheets') }}">
    <x-icon name="file-excel" class="me-1" /> {{ __('Enterprise report (Excel)') }}
</a>
