@php
    $actionObj = $action->getActionObject();
    $hasFields = $actionObj?->hasFieldConfig() && $actionFormWidget;
    $collapseId = $this->getId('action-'.$actionKey);
@endphp
<div class="card mb-2" data-automation-action>
    <input type="hidden" name="{{ $fieldName }}[actions][{{ $actionKey }}][class_name]" value="{{ $action->class_name }}">
    <div class="card-header bg-transparent d-flex align-items-center gap-2">
        @unless($this->previewMode)
            <span
                class="btn btn-link text-muted px-1"
                role="button"
                tabindex="0"
                aria-label="{{ __('igniter.automation::default.text_drag_to_reorder') }}"
                data-automation-handle
            ><i class="fa fa-grip-vertical"></i></span>
        @endunless
        <span class="badge rounded-pill text-bg-light border" data-automation-action-number></span>
        <div class="flex-grow-1 text-truncate">
            <div class="fw-semibold">{{ $actionObj?->getActionName() ?? $action->class_name }}</div>
            <div class="small text-muted text-truncate">{{ $actionObj?->getActionDescription() }}</div>
        </div>
        @if($hasFields)
            <button
                type="button"
                class="btn btn-light btn-sm"
                data-bs-toggle="collapse"
                data-bs-target="#{{ $collapseId }}"
                aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                aria-controls="{{ $collapseId }}"
            >@lang($this->previewMode ? 'igniter.automation::default.button_view_action' : 'igniter.automation::default.button_edit_action')</button>
        @endif
        @unless($this->previewMode)
            <button
                type="button"
                class="btn btn-light btn-sm text-danger"
                aria-label="{{ __('igniter.automation::default.button_remove_action') }}"
                data-automation-remove
            ><i class="fa fa-trash"></i></button>
        @endunless
    </div>
    @if($hasFields)
        <div @class(['collapse', 'show' => $expanded]) id="{{ $collapseId }}">
            <div class="card-body">
                <div
                    class="form-fields p-0"
                    data-control="formwidget"
                    data-alias="{{ $actionFormWidget->alias }}"
                    data-refresh-handler="{{ $actionFormWidget->getEventHandler('onRefresh') }}"
                >
                    @foreach($actionFormWidget->getFields() as $actionField)
                        {!! $actionFormWidget->renderField($actionField) !!}
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>
