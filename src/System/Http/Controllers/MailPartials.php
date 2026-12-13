<?php

declare(strict_types=1);

namespace Igniter\System\Http\Controllers;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\AdminMenu;
use Igniter\Admin\Http\Actions\FormController;
use Igniter\Admin\Http\Actions\ListController;
use Igniter\Admin\Widgets\Form;
use Igniter\Flame\Database\Model;
use Igniter\System\Http\Controllers\Concerns\HasMailBuilder;
use Igniter\System\Http\Requests\MailPartialRequest;
use Igniter\System\Models\MailPartial;
use Igniter\System\Models\MailTemplate;

class MailPartials extends AdminController
{
    use HasMailBuilder;

    protected string $mailBuilderUrl = 'mail_partials';

    public array $implement = [
        ListController::class,
        FormController::class,
    ];

    public array $listConfig = [
        'list' => [
            'model' => MailPartial::class,
            'title' => 'lang:igniter::system.mail_templates.text_partial_title',
            'emptyMessage' => 'lang:igniter::system.mail_templates.text_empty',
            'defaultSort' => ['partial_id', 'DESC'],
            'configFile' => 'mailpartial',
            'back' => 'mail_templates',
        ],
    ];

    public array $formConfig = [
        'name' => 'lang:igniter::system.mail_templates.text_partial_form_name',
        'model' => MailPartial::class,
        'request' => MailPartialRequest::class,
        'create' => [
            'title' => 'lang:igniter::system.mail_templates.text_new_partial_title',
            'redirect' => 'mail_partials/builder/{partial_id}',
            'redirectClose' => 'mail_partials',
            'redirectNew' => 'mail_partials/create',
        ],
        'edit' => [
            'title' => 'lang:igniter::system.mail_templates.text_edit_partial_title',
            'redirect' => 'mail_partials/edit/{partial_id}',
            'redirectClose' => 'mail_partials',
            'redirectNew' => 'mail_partials/create',
        ],
        'preview' => [
            'title' => 'lang:igniter::system.mail_templates.text_preview_partial_title',
            'back' => 'mail_partials',
        ],
        'delete' => [
            'redirect' => 'mail_partials',
        ],
        'configFile' => 'mailpartial',
    ];

    protected null|string|array $requiredPermissions = 'Admin.MailTemplates';

    public function __construct()
    {
        parent::__construct();

        AdminMenu::setContext('mail_templates', 'design');
    }

    public function create(?string $context = null): void
    {
        // Registered templates, layouts and partials are only written to the
        // database on a sync; the create form needs them, e.g. to list layouts.
        MailTemplate::syncAll();

        $this->asExtension('FormController')->create($context);
    }

    public function formExtendFields(Form $form): void
    {
        if ($form->context != 'create' && $field = $form->getField('code')) {
            $field->disabled = true;
        }
    }

    public function formBeforeSave(MailPartial $model): void
    {
        $model->setAttribute('is_custom', true);
    }

    protected function mailBuilderFields(): array
    {
        return [
            'blocks' => [
                'type' => 'mailbuilder',
                'mode' => 'partial',
            ],
        ];
    }

    protected function mailBuilderBeforeSave(Model $model): void
    {
        $model->setAttribute('is_custom', true);
    }

    protected function mailBuilderIsRegistered(Model $model): bool
    {
        return $model instanceof MailPartial && !is_null($model->getRegisteredView());
    }

    protected function mailBuilderResync(): void
    {
        MailPartial::createPartials();
    }
}
