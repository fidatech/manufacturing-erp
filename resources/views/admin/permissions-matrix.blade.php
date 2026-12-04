{{--
    Every permission, screen by screen, as ticks. Needs:
      $granted    permissions ticked now (list of names)
      $inherited  (optional) permissions that come from the role: shown ticked and locked, for a user's own extras
      $copyFrom   (optional) [role name => [permissions]] for "copy from a role"
    Sends permissions[] with the ticked names.
--}}
@php
    $granted = array_flip(old('permissions', $granted ?? []));
    $inherited = array_flip($inherited ?? []);
    $actions = \App\Support\Access::ACTIONS;
    $catalogue = \App\Support\Access::catalogue();
    $total = count(\App\Support\Access::all());
@endphp
<div class="perm-matrix" data-perm-matrix>
    <input type="hidden" name="permissions" value="">
    <div class="perm-tools">
        <input type="search" class="form-control" placeholder="{{ __('Find a screen or permission…') }}" aria-label="{{ __('Find a screen or permission') }}" data-perm-find>
        @if (! empty($copyFrom))
            <select class="form-select" aria-label="{{ __('Copy the permissions of a role') }}" data-perm-copy>
                <option value="">{{ __('Copy from a role…') }}</option>
                @foreach ($copyFrom as $roleName => $rolePermissions)
                    <option value="{{ json_encode(array_values($rolePermissions)) }}">{{ __($roleName) }}</option>
                @endforeach
            </select>
        @endif
        <button type="button" class="btn btn-light-secondary" data-perm-all="1"><x-icon name="check-double" class="me-1" /> {{ __('Tick all') }}</button>
        <button type="button" class="btn btn-light-secondary" data-perm-all="0"><x-icon name="xmark" class="me-1" /> {{ __('Untick all') }}</button>
        <span class="perm-count"><strong data-perm-on>0</strong> / {{ $total }} {{ __('switched on') }}</span>
    </div>
    @if ($inherited)
        <p class="form-text mb-2"><x-icon name="lock" /> {{ __('Locked ticks come from the role. Tick more boxes to give this user extra permissions.') }}</p>
    @endif

    @foreach ($catalogue as $group => $screens)
        <section class="perm-group" data-perm-group>
            <header>
                <label class="perm-group-title"><input class="form-check-input" type="checkbox" data-perm-group-all aria-label="{{ __('All of :group', ['group' => __($group)]) }}"> <span>{{ __($group) }}</span></label>
                <span class="perm-group-count" data-perm-group-count></span>
            </header>
            <div class="table-responsive">
                <table class="table perm-table keep-table mb-0">
                    <colgroup><col class="perm-c-screen">@foreach ($actions as $action => $label)<col class="perm-c-action">@endforeach<col class="perm-c-more"></colgroup>
                    <thead>
                        <tr>
                            <th>{{ __('Screen') }}</th>
                            @foreach ($actions as $action => $label)
                                <th class="text-center"><label class="perm-col"><input class="form-check-input" type="checkbox" data-perm-col="{{ $action }}" aria-label="{{ __($label) }}: {{ __('all of :group', ['group' => __($group)]) }}"><span>{{ __($label) }}</span></label></th>
                            @endforeach
                            <th>{{ __('More') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($screens as $key => [$label, $allowed, $extras])
                            <tr data-perm-row data-perm-text="{{ mb_strtolower(__($label).' '.$label.' '.implode(' ', array_map(fn ($e) => __($e).' '.$e, $extras))) }}">
                                <th scope="row">
                                    <label class="perm-row-title"><input class="form-check-input" type="checkbox" data-perm-row-all aria-label="{{ __('All of :screen', ['screen' => __($label)]) }}"> <span>{{ __($label) }}</span></label>
                                </th>
                                @foreach ($actions as $action => $actionLabel)
                                    <td class="text-center">
                                        @if (in_array($action, $allowed, true))
                                            @php $name = $key.'.'.$action; @endphp
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}" data-perm="{{ $action }}"
                                                aria-label="{{ __($label) }}: {{ __($actionLabel) }}"
                                                @checked(isset($granted[$name]) || isset($inherited[$name])) @disabled(isset($inherited[$name]))>
                                        @else
                                            <span class="perm-none" aria-hidden="true">·</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td>
                                    @foreach ($extras as $extra => $extraLabel)
                                        @php $name = $key.'.'.$extra; @endphp
                                        <label class="perm-extra">
                                            <input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $name }}" data-perm="{{ $extra }}"
                                                @checked(isset($granted[$name]) || isset($inherited[$name])) @disabled(isset($inherited[$name]))>
                                            <span>{{ __($extraLabel) }}</span>
                                        </label>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</div>
