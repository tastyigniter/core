<div class="filter-scope select form-group mb-0">
    <select
        name="{{ $this->getScopeName($scope) }}"
        data-control="selectlist"
        {!! $scope->disabled ? 'disabled="disabled"' : '' !!}
    >
        <option value="">@lang($scope->label ?: 'igniter::admin.text_please_select')</option>
        @php $options = $this->getSelectOptions($scope->scopeName) @endphp
        @foreach($options['available'] as $key => $value)
            <option
                value="{{ $key }}"
                {!! (!is_null($options['active']) && (string)$options['active'] === (string)$key) ? 'selected="selected"' : '' !!}
            >{{ is_lang_key((string)$value) ? lang($value) : $value }}</option>
        @endforeach
    </select>
</div>
