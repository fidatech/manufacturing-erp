{{-- the tester is the person signed in (for example the lab manager): the test is saved under that name and role --}}
                <div class="col-6 col-md-3">
                    <label class="form-label" for="f-by">{{ __('Tested by') }}</label>
                    <div class="input-group">
                        <span class="input-group-text"><x-icon name="user-check" /></span>
                        <input type="text" class="form-control fw-semibold" id="f-by" value="{{ auth()->user()->signature() }}" readonly>
                    </div>
                    <div class="form-text">{{ __('The person signed in. Each tester signs in with their own account.') }}</div>
                </div>
