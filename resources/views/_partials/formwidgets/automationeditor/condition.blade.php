@php
    $inputName = $fieldName.'[conditions]['.$conditionKey.']';
    // Built from the raw key (not getId()) so the template's __key__ placeholder survives for the JS to replace
    $attribute = $condition['subject'] ? $this->getSubjectAttribute($condition['subject']) : null;
    $hasAttribute = $condition['subject'] === '' || $attribute !== null;
    $operators = $attribute['operators'] ?? [];
    // Keep an operator saved before the attribute limited its operators, so it isn't silently changed
    if ($condition['operator'] !== '' && $attribute && !array_key_exists($condition['operator'], $operators)) {
        $operators[$condition['operator']] = $condition['operator'];
    }
    $valueless = in_array($condition['operator'], \Igniter\Automation\Classes\BaseModelAttributesCondition::VALUELESS_OPERATORS, true);
    $input = $attribute['input'] ?? 'text';
    $values = (array)$condition['value'];
@endphp
<div id="{{ $this->getId('conditions').'-'.$conditionKey }}" data-automation-condition>
    <div class="small fw-bold text-warning-emphasis mb-1" data-automation-join></div>
    <div class="row g-2 align-items-center mb-2">
        <input type="hidden" name="{{ $inputName }}[id]" value="{{ $condition['id'] }}">
        @unless($this->previewMode)
            <div class="col-auto">
                <span
                    class="btn btn-link text-muted px-1"
                    role="button"
                    tabindex="0"
                    aria-label="{{ __('igniter.automation::default.text_drag_to_reorder') }}"
                    data-automation-handle
                ><i class="fa fa-grip-vertical"></i></span>
            </div>
        @endunless
        <div class="col-md">
            <select
                class="form-select"
                name="{{ $inputName }}[subject]"
                aria-label="{{ __('igniter.automation::default.column_condition_attribute') }}"
                data-automation-subject
                data-request="{{ $this->getEventHandler('onLoadConditionRow') }}"
                data-request-data="conditionKey: '{{ $conditionKey }}'"
                @disabled($this->previewMode)
            >
                <option value="">@lang('admin::lang.text_select')</option>
                @foreach($subjectOptions as $group)
                    <optgroup label="{{ $group['label'] }}">
                        @foreach($group['options'] as $subject => $label)
                            <option value="{{ $subject }}" @selected($condition['subject'] === $subject)>{{ $label }}</option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
        </div>
        <div @class(['col-md-3', 'd-none' => !$hasAttribute])>
            <select
                class="form-select"
                name="{{ $inputName }}[operator]"
                aria-label="{{ __('igniter.automation::default.column_condition_operator') }}"
                data-automation-operator
                @disabled($this->previewMode)
            >
                @foreach($operators as $operator => $operatorLabel)
                    <option
                        value="{{ $operator }}"
                        @selected($condition['operator'] === $operator)
                        @if(in_array($operator, \Igniter\Automation\Classes\BaseModelAttributesCondition::VALUELESS_OPERATORS, true)) data-valueless @endif
                    >{{ $operatorLabel }}</option>
                @endforeach
            </select>
        </div>
        <div @class(['col-md-3', 'd-none' => !$hasAttribute || $valueless]) data-automation-value>
            @if($input === 'select')
                <select
                    class="form-select"
                    name="{{ $inputName }}[value]{{ $attribute['multiple'] ? '[]' : '' }}"
                    aria-label="{{ __('igniter.automation::default.column_condition_value') }}"
                    data-control="selectlist"
                    @if($attribute['multiple']) multiple @endif
                    @disabled($this->previewMode)
                >
                    @unless($attribute['multiple'])
                        <option value="">@lang('admin::lang.text_select')</option>
                    @endunless
                    @foreach($attribute['values'] as $optionValue => $optionLabel)
                        <option value="{{ $optionValue }}" @selected(in_array((string)$optionValue, array_map('strval', $values), true))>{{ $optionLabel }}</option>
                    @endforeach
                </select>
            @elseif($input === 'switch')
                <div class="form-check form-switch mb-0">
                    <input type="hidden" name="{{ $inputName }}[value]" value="0">
                    <input
                        type="checkbox"
                        class="form-check-input"
                        role="switch"
                        id="{{ $this->getId('conditions').'-'.$conditionKey.'-value' }}"
                        name="{{ $inputName }}[value]"
                        value="1"
                        @checked(filter_var($condition['value'], FILTER_VALIDATE_BOOLEAN))
                        @disabled($this->previewMode)
                    >
                    <label class="form-check-label" for="{{ $this->getId('conditions').'-'.$conditionKey.'-value' }}">@lang('igniter::admin.text_yes')</label>
                </div>
            @else
                <input
                    type="{{ $input === 'number' ? 'number' : 'text' }}"
                    @if($input === 'number') step="any" @endif
                    class="form-control"
                    name="{{ $inputName }}[value]"
                    value="{{ is_array($condition['value']) ? implode(',', $condition['value']) : $condition['value'] }}"
                    aria-label="{{ __('igniter.automation::default.column_condition_value') }}"
                    @disabled($this->previewMode)
                >
            @endif
        </div>
        @unless($this->previewMode)
            <div class="col-auto">
                <button
                    type="button"
                    class="btn btn-light text-danger"
                    aria-label="{{ __('igniter.automation::default.button_remove_condition') }}"
                    data-automation-remove
                ><i class="fa fa-trash"></i></button>
            </div>
        @endunless
    </div>
</div>
