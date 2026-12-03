<div class="permission-flags">
    @foreach (\B2BMarket\ForumCore\ForumPermissions::ABILITIES as $ability => $label)
        @if (!empty($guest) && $ability !== 'view')
            <input type="hidden" name="permissions[{{ $ability }}]" value="0">
        @else
            <label>{{ $label }}<select name="permissions[{{ $ability }}]">
                <option value="1" @selected($flags[$ability] ?? false)>允許</option>
                <option value="0" @selected(!($flags[$ability] ?? false))>不允許</option>
            </select></label>
        @endif
    @endforeach
</div>
