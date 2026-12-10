{{-- what was checked and found, notes, save: the same on the three lab test forms --}}
    <div class="card mb-4">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table w-100 keep-table" data-rows>
                    <thead><tr><th>{{ __('What was checked') }}</th><th>{{ __('Should be') }}</th><th>{{ __('Found') }}</th><th class="text-center">{{ __('Good') }}</th><th></th></tr></thead>
                    <tbody data-rows-body>
                        @foreach ($startLines as $i => $line)
                            @include('lab.row', ['i' => $i, 'line' => $line])
                        @endforeach
                    </tbody>
                </table>
            </div>
            <template data-row-template>@include('lab.row', ['i' => '__i__', 'line' => []])</template>
            <datalist id="qc-parameters">
                @foreach ($parameters as $name)
                    <option value="{{ $name }}"></option>
                @endforeach
            </datalist>
            <button type="button" class="btn btn-sm btn-outline-soft" data-add-row><x-icon name="plus" /> {{ __('Add line') }}</button>
            <div class="form-text">{{ __('The usual things to check are kept under Laboratory > Test Parameters.') }}</div>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <label class="form-label" for="f-notes">{{ __('Notes') }}</label>
            <textarea class="form-control" id="f-notes" name="notes" rows="2">{{ old('notes') }}</textarea>
        </div>
        <div class="card-footer d-flex gap-2 justify-content-end">
            <a class="btn btn-light-secondary" href="{{ route('lab.index') }}">{{ __('Cancel') }}</a>
            <button type="submit" class="btn btn-primary"><x-icon name="check" class="me-1" /> {{ __('Save test') }}</button>
        </div>
    </div>
