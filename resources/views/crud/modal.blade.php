{{-- Only the form of a "new record" screen, shown in the "add new" pop-up beside a pick list (see ERP quick add in app.js). --}}
<form method="POST" action="{{ $action }}" class="erp-form" data-quick-form>
    @csrf
    <input type="hidden" name="_quick" value="1">
    <div class="alert alert-danger" data-quick-errors hidden></div>
    @include('crud.fields')
    <div class="erp-form-foot mt-3">
        @include('crud.footer-switches')
        <button type="button" class="btn btn-light-secondary ms-auto" data-bs-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save') }}</button>
    </div>
</form>
