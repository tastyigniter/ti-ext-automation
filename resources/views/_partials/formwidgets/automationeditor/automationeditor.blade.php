<div
    id="{{ $this->getId() }}"
    class="field-automationeditor"
    data-control="automationeditor"
    data-text-and="{{ __('igniter.automation::default.text_join_and') }}"
    data-text-or="{{ __('igniter.automation::default.text_join_or') }}"
>
    <input type="hidden" name="{{ $fieldName }}[_loaded]" value="1">

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge rounded-pill text-bg-info">@lang('igniter.automation::default.text_step_when')</span>
                        <h5 class="card-title mb-0">@lang('igniter.automation::default.text_when_title')</h5>
                    </div>
                    <div class="border rounded p-3">
                        <div class="fw-semibold">{{ $eventName }}</div>
                        <div class="text-muted">{{ $eventDescription }}</div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge rounded-pill text-bg-warning">@lang('igniter.automation::default.text_step_if')</span>
                            <h5 class="card-title mb-0">@lang('igniter.automation::default.text_if_title')</h5>
                        </div>
                        <div class="btn-group" role="group" aria-label="{{ __('igniter.automation::default.label_condition_match_type') }}">
                            @foreach(['all', 'any'] as $type)
                                <input
                                    type="radio"
                                    class="btn-check"
                                    name="{{ $fieldName }}[match_type]"
                                    id="{{ $this->getId('match-'.$type) }}"
                                    value="{{ $type }}"
                                    autocomplete="off"
                                    data-automation-match-type
                                    @checked($matchType === $type)
                                    @disabled($this->previewMode)
                                >
                                <label
                                    class="btn btn-sm btn-outline-secondary"
                                    for="{{ $this->getId('match-'.$type) }}"
                                >@lang('igniter.automation::default.text_condition_match_'.$type)</label>
                            @endforeach
                        </div>
                    </div>

                    <div id="{{ $this->getId('conditions') }}" data-automation-conditions>
                        @foreach($conditions as $conditionKey => $condition)
                            {!! $this->makePartial('automationeditor/condition', [
                                'conditionKey' => $conditionKey,
                                'condition' => $condition,
                            ]) !!}
                        @endforeach
                    </div>

                    <p @class(['text-muted mb-0', 'd-none' => count($conditions)]) data-automation-conditions-empty>
                        {!! sprintf(lang('igniter.automation::default.text_conditions_empty'), e($eventName)) !!}
                    </p>

                    @unless($this->previewMode)
                        <button
                            type="button"
                            class="btn btn-outline-primary mt-3"
                            data-automation-add-condition
                        ><i class="fa fa-plus"></i>&nbsp;&nbsp;@lang('igniter.automation::default.button_add_condition')</button>

                        <template data-automation-condition-template>
                            {!! $this->makePartial('automationeditor/condition', [
                                'conditionKey' => '__key__',
                                'condition' => ['id' => null, 'subject' => '', 'operator' => '', 'value' => null],
                            ]) !!}
                        </template>
                    @endunless
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge rounded-pill text-bg-success">@lang('igniter.automation::default.text_step_then')</span>
                        <h5 class="card-title mb-0">@lang('igniter.automation::default.text_then_title')</h5>
                    </div>

                    <div id="{{ $this->getId('actions') }}" data-automation-actions>
                        @foreach($actions as $actionKey => $action)
                            {!! $this->makePartial('automationeditor/action', [
                                'actionKey' => $actionKey,
                                'action' => $action,
                                'actionFormWidget' => $actionFormWidgets[$actionKey] ?? null,
                                'expanded' => false,
                            ]) !!}
                        @endforeach
                    </div>

                    <p @class(['text-muted mb-0', 'd-none' => count($actions)]) data-automation-actions-empty>
                        @lang('igniter.automation::default.text_actions_empty')
                    </p>

                    @unless($this->previewMode)
                        <button
                            type="button"
                            class="btn btn-outline-primary mt-3"
                            data-bs-toggle="modal"
                            data-bs-target="#{{ $this->getId('picker') }}"
                        ><i class="fa fa-plus"></i>&nbsp;&nbsp;@lang('igniter.automation::default.button_add_action')</button>
                    @endunless
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-body">
                    <h6 class="card-subtitle text-muted text-uppercase small mb-2">@lang('igniter.automation::default.text_summary_title')</h6>
                    <p class="card-text mb-0">{!! $summary !!}</p>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-body pb-0">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <h6 class="card-subtitle text-muted text-uppercase small mb-2">@lang('igniter.automation::default.text_tab_logs')</h6>
                        <a href="#" class="small" data-automation-view-logs>@lang('igniter.automation::default.text_view_all_logs')</a>
                    </div>
                </div>
                <ul class="list-group list-group-flush">
                    @forelse($logs as $log)
                        <li class="list-group-item d-flex justify-content-between align-items-start gap-2">
                            <div class="text-break">
                                <div>{{ \Illuminate\Support\Str::limit($log->message, 80) }}</div>
                                <div class="small text-muted">{{ $log->created_since }} &middot; {{ $log->action_name }}</div>
                            </div>
                            <span @class(['badge', 'text-bg-success' => $log->is_success, 'text-bg-danger' => !$log->is_success])>
                                @lang($log->is_success ? 'igniter.automation::default.text_log_success' : 'igniter.automation::default.text_log_failed')
                            </span>
                        </li>
                    @empty
                        <li class="list-group-item text-muted">@lang('igniter.automation::default.text_logs_empty')</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>

    @unless($this->previewMode)
        <div
            class="modal fade"
            id="{{ $this->getId('picker') }}"
            tabindex="-1"
            aria-labelledby="{{ $this->getId('picker-title') }}"
            aria-hidden="true"
            data-automation-picker
        >
            <div class="modal-dialog modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="{{ $this->getId('picker-title') }}">@lang('igniter.automation::default.text_add_action_title')</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('igniter::admin.button_close') }}"></button>
                    </div>
                    <div class="modal-body">
                        <input
                            type="search"
                            class="form-control"
                            placeholder="{{ __('igniter.automation::default.text_search_actions') }}"
                            aria-label="{{ __('igniter.automation::default.text_search_actions') }}"
                            data-automation-picker-search
                        >
                        <p class="small text-muted mt-2">
                            {!! sprintf(lang('igniter.automation::default.text_picker_event'), e($eventName)) !!}
                        </p>
                        <div class="list-group">
                            @foreach($availableActions as $actionClass => $actionObj)
                                <button
                                    type="button"
                                    class="list-group-item list-group-item-action"
                                    data-request="{{ $this->getEventHandler('onAddAction') }}"
                                    data-request-data="actionClass: @js($actionClass)"
                                    data-bs-dismiss="modal"
                                    data-automation-picker-item
                                >
                                    <div class="fw-semibold">{{ $actionObj->getActionName() }}</div>
                                    <div class="small text-muted">{{ $actionObj->getActionDescription() }}</div>
                                </button>
                            @endforeach
                        </div>
                        <p @class(['text-muted mt-3 mb-0', 'd-none' => count($availableActions)]) data-automation-picker-empty>
                            @lang('igniter.automation::default.text_picker_empty')
                        </p>
                    </div>
                </div>
            </div>
        </div>
    @endunless
</div>
