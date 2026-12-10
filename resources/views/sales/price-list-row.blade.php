<tr data-row>
    <td>
        <select class="form-select" name="lines[{{ $i }}][item_id]" data-search data-item>
            <option value="">{{ __('Choose…') }}</option>
            @foreach ($items as $item)
                <option value="{{ $item->id }}" data-unit="{{ $item->unit->symbol ?: $item->unit->name }}" @selected((string) ($line['item_id'] ?? '') === (string) $item->id)>{{ $item->label() }}</option>
            @endforeach
        </select>
    </td>
    <td><div class="input-group input-group-unit" dir="ltr"><input type="text" inputmode="decimal" dir="ltr" autocomplete="off" class="form-control text-end" name="lines[{{ $i }}][price]" value="{{ $line['price'] ?? '' }}" aria-label="{{ __('Price for this customer') }}"><span class="input-group-text" data-unit>{{ ($u = $items->firstWhere('id', (int) ($line['item_id'] ?? 0))?->unit) ? ($u->symbol ?: $u->name) : '—' }}</span></div></td>
    <td class="text-end"><button type="button" class="btn btn-sm btn-light-danger" data-remove-row aria-label="{{ __('Remove') }}"><x-icon name="xmark" /></button></td>
</tr>
