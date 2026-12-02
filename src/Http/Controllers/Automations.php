<?php

declare(strict_types=1);

namespace Igniter\Automation\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Http\Actions\FormController;
use Igniter\Admin\Http\Actions\ListController;
use Igniter\Automation\Models\AutomationRule;
use Igniter\Flame\Exception\FlashException;
use Illuminate\Http\RedirectResponse;

/**
 * Automation Admin Controller
 */
class Automations extends AdminController
{
    public array $implement = [
        FormController::class,
        ListController::class,
    ];

    public array $listConfig = [
        'list' => [
            'model' => AutomationRule::class,
            'title' => 'lang:igniter.automation::default.text_title',
            'emptyMessage' => 'lang:igniter.automation::default.text_empty',
            'defaultSort' => ['id', 'DESC'],
            'configFile' => 'automationrule',
        ],
    ];

    public array $formConfig = [
        'name' => 'lang:igniter.automation::default.text_form_name',
        'model' => AutomationRule::class,
        'create' => [
            'title' => 'lang:admin::lang.form.create_title',
            'redirect' => 'igniter/automation/automations/edit/{id}',
            'redirectClose' => 'igniter/automation/automations',
        ],
        'edit' => [
            'title' => 'lang:admin::lang.form.edit_title',
            'redirect' => 'igniter/automation/automations/edit/{id}',
            'redirectClose' => 'igniter/automation/automations',
        ],
        'preview' => [
            'title' => 'lang:admin::lang.form.preview_title',
            'back' => 'igniter/automation/automations',
        ],
        'delete' => [
            'redirect' => 'igniter/automation/automations',
        ],
        'configFile' => 'automationrule',
    ];

    protected null|string|array $requiredPermissions = 'Igniter.Automation.*';

    public function __construct()
    {
        parent::__construct();

        AdminMenu::setContext('tools', 'automation');
    }

    public function index(): void
    {
        if ($this->getUser()->hasPermission('Igniter.Automation.Manage')) {
            AutomationRule::syncAll();
        }

        $this->asExtension('ListController')->index();
    }

    public function index_onCopy(): RedirectResponse
    {
        return $this->copyRule(post('recordId'));
    }

    public function edit_onCopy(?string $context = null, mixed $recordId = null): RedirectResponse
    {
        return $this->copyRule($recordId);
    }

    public function formBeforeCreate($model): void
    {
        $model->is_custom = true;
        $model->status = true;
    }

    public function formValidate($model, $form): array|false
    {
        $rules = [
            ['event_class', 'lang:igniter.automation::default.label_event', 'sometimes|required'],
        ];

        if ($form->getContext() !== 'create') {
            $rules[] = ['name', 'lang:igniter::admin.label_name', 'sometimes|required'];
            $rules[] = ['code', 'lang:igniter.automation::default.label_code', 'sometimes|required'];
            $rules[] = ['status', 'lang:igniter::admin.label_status', 'sometimes|required|boolean'];
        }

        return $this->validatePasses(post($form->arrayName), $rules);
    }

    protected function copyRule(mixed $recordId): RedirectResponse
    {
        throw_unless($recordId && $automation = AutomationRule::find($recordId),
            new FlashException(sprintf(lang('igniter::admin.form.not_found'), $recordId)),
        );

        $copy = $automation->duplicate();

        flash()->success(lang('igniter.automation::default.alert_rule_copied'));

        return $this->redirect('igniter/automation/automations/edit/'.$copy->getKey());
    }
}
