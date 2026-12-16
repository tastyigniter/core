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
use Igniter\System\Http\Requests\MailLayoutRequest;
use Igniter\System\Models\MailLayout;
use Igniter\System\Models\MailTemplate;

class MailLayouts extends AdminController
{
    use HasMailBuilder;

    protected string $mailBuilderUrl = 'mail_layouts';

    public array $implement = [
        ListController::class,
        FormController::class,
    ];

    public array $listConfig = [
        'list' => [
            'model' => MailLayout::class,
            'title' => 'lang:igniter::system.mail_templates.text_title',
            'emptyMessage' => 'lang:igniter::system.mail_templates.text_empty',
            'defaultSort' => ['layout_id', 'DESC'],
            'configFile' => 'maillayout',
            'back' => 'mail_templates',
        ],
    ];

    public array $formConfig = [
        'name' => 'lang:igniter::system.mail_templates.text_form_name',
        'model' => MailLayout::class,
        'request' => MailLayoutRequest::class,
        'create' => [
            'title' => 'lang:igniter::admin.form.create_title',
            'redirect' => 'mail_layouts/builder/{layout_id}',
            'redirectClose' => 'mail_layouts',
            'redirectNew' => 'mail_layouts/create',
        ],
        'edit' => [
            'title' => 'lang:igniter::admin.form.edit_title',
            'redirect' => 'mail_layouts/edit/{layout_id}',
            'redirectClose' => 'mail_layouts',
            'redirectNew' => 'mail_layouts/create',
        ],
        'preview' => [
            'title' => 'lang:igniter::admin.form.preview_title',
            'back' => 'mail_layouts',
        ],
        'delete' => [
            'redirect' => 'mail_layouts',
        ],
        'configFile' => 'maillayout',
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

    public function formBeforeSave(MailLayout $model): void
    {
        $model->setAttribute('is_locked', true);
    }

    protected function mailBuilderFields(): array
    {
        return [
            'blocks' => [
                'type' => 'mailbuilder',
                'mode' => 'layout',
            ],
        ];
    }

    protected function mailBuilderBeforeSave(Model $model): void
    {
        $model->setAttribute('is_locked', true);
    }

    protected function mailBuilderIsRegistered(Model $model): bool
    {
        return $model instanceof MailLayout && !is_null($model->getRegisteredView());
    }

    protected function mailBuilderResync(): void
    {
        MailLayout::createLayouts();
    }
}
