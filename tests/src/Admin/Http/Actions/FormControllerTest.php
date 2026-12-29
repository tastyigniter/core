<?php

declare(strict_types=1);

namespace Igniter\Tests\Admin\Http\Actions;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Facades\Template;
use Igniter\Admin\Http\Actions\FormController;
use Igniter\Admin\Http\Requests\StatusRequest;
use Igniter\Admin\Models\Status;
use Igniter\Admin\Widgets\Form;
use Igniter\Admin\Widgets\Toolbar;
use Igniter\Flame\Exception\FlashException;
use Igniter\System\Models\Currency;
use Illuminate\Http\RedirectResponse;

beforeEach(function() {
    $this->controller = new class extends AdminController
    {
        public array $implement = [
            FormController::class,
        ];

        public $formConfig = [
            'name' => 'Controller',
            'model' => Status::class,
            'create' => [
                'title' => 'Create record',
                'redirect' => 'path/edit/{id}',
                'redirectClose' => 'path',
                'redirectNew' => 'path/create',
            ],
            'edit' => [
                'title' => 'Edit record',
                'redirect' => 'path/edit/{id}',
                'redirectClose' => 'path',
                'redirectNew' => 'path/create',
            ],
            'preview' => [
                'title' => 'Preview record',
                'back' => 'path',
            ],
            'delete' => [
                'redirect' => 'path',
            ],
            'configFile' => [
                'form' => [
                    'toolbar' => [
                        'buttons' => [],
                    ],
                    'fields' => [
                        'status_name' => [],
                        'status_comment' => [],
                        'status_for' => [],
                        'status_color' => [],
                        'notify_customer' => [],
                    ],
                ],
            ],
        ];

        public function formValidate($model, $formWidget)
        {
            return $formWidget->getSaveData() ?: false;
        }
    };
    $this->controller->widgets['toolbar'] = new Toolbar($this->controller);
    $this->formController = new FormController($this->controller);
});

it('initializes form with model and context', function() {
    $model = Status::factory()->create();
    $context = 'create';

    $this->formController->initForm($model, $context);

    expect($this->formController->getFormModel())->toBe($model)
        ->and($this->formController->getFormContext())->toBe($context);
});

it('runs the create action', function() {
    $this->formController->create();

    expect($this->formController->getFormModel())->toBeInstanceOf(Status::class)
        ->and($this->formController->getFormContext())->toBe('create');
});

it('creates a new record', function() {
    request()->request->add([
        'Status' => [
            'status_name' => 'New status',
            'status_comment' => 'Test comment new record',
            'status_for' => 'order',
            'status_color' => '#000000',
            'notify_customer' => 1,
        ],
    ]);

    $formConfig = $this->formController->getConfig();
    $formConfig['request'] = StatusRequest::class;
    $this->formController->setConfig($formConfig);

    $response = $this->formController->create_onSave();

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($this->formController->getFormModel())->toBeInstanceOf(Status::class)
        ->and($this->formController->getFormContext())->toBe('create');

    $this->assertDatabaseHas('statuses', [
        'status_name' => 'New status',
        'status_comment' => 'Test comment new record',
        'status_for' => 'order',
        'status_color' => '#000000',
        'notify_customer' => 1,
    ]);
});

it('create_onSave returns null when controller level form validation fails', function() {
    $response = $this->formController->create_onSave();

    expect($response)->toBeNull();
});

it('runs the edit action', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();

    $this->formController->edit('edit', $recordId);

    expect($this->formController->getFormModel())->toBeInstanceOf(Status::class)
        ->and($this->formController->getFormModel()->getKey())->toBe($recordId)
        ->and($this->formController->getFormContext())->toBe('edit', $recordId);
});

it('displays record name from config in edit page title and heading', function() {
    $record = Status::factory()->create(['status_name' => 'Pending <b>']);

    $formConfig = $this->formController->getConfig();
    $formConfig['recordName'] = 'status_name';
    $this->formController->setConfig($formConfig);

    $this->formController->edit('edit', $record->getKey());

    expect(Template::getTitle())->toBe('Edit record - Pending <b>')
        ->and(Template::getHeading())->toBe('Edit record - Pending &lt;b&gt;');
});

it('displays record name from fallback attribute in preview page title', function() {
    $record = Status::factory()->create();
    $record->setAttribute('name', 'Fallback name');

    $controller = new class extends AdminController
    {
        public array $implement = [FormController::class];

        public $formConfig = [
            'name' => 'Controller',
            'model' => Status::class,
            'preview' => ['title' => 'Preview record'],
            'configFile' => ['form' => ['fields' => ['status_name' => []]]],
        ];

        public $record;

        public function formFindModelObject($recordId)
        {
            return $this->record;
        }
    };
    $controller->record = $record;

    (new FormController($controller))->preview('preview', $record->getKey());

    expect(Template::getTitle())->toBe('Preview record - Fallback name');
});

it('prefixes record name with # when recordName is the primary key', function() {
    $record = Status::factory()->create();

    $formConfig = $this->formController->getConfig();
    $formConfig['recordName'] = $record->getKeyName();
    $this->formController->setConfig($formConfig);

    $this->formController->edit('edit', $record->getKey());

    expect(Template::getTitle())->toBe('Edit record - #'.$record->getKey());
});

it('does not append record name when no name attribute exists', function() {
    $record = Status::factory()->create();

    $this->formController->edit('edit', $record->getKey());

    expect(Template::getTitle())->toBe('Edit record');
});

it('edits an existing record', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();
    $context = 'edit';
    request()->request->add([
        'Status' => [
            'status_name' => 'New status - '.$recordId,
            'status_comment' => 'Test comment new record',
            'status_for' => 'order',
            'status_color' => '#000000',
            'notify_customer' => 1,
        ],
    ]);

    $response = $this->formController->edit_onSave($context, $recordId);

    expect($response)->toBeInstanceOf(RedirectResponse::class)
        ->and($this->formController->getFormModel())->toBeInstanceOf(Status::class)
        ->and($this->formController->getFormContext())->toBe($context);

    $this->assertDatabaseHas('statuses', [
        'status_name' => 'New status - '.$recordId,
        'status_comment' => 'Test comment new record',
        'status_for' => 'order',
        'status_color' => '#000000',
        'notify_customer' => 1,
    ]);
});

it('edits an existing record with relationship', function() {
    $currency = Currency::factory()->create();
    $recordId = $currency->getKey();
    $context = 'edit';
    request()->request->add([
        'Currency' => [
            'currency_name' => 'New currency - '.$recordId,
            'currency_code' => 'GBP',
            'currency_rate' => 1.0,
            'country_id' => 1,
            'symbol_position' => '1',
            'currency_symbol' => '£',
            'thousand_sign' => ',',
            'decimal_sign' => '.',
            'decimal_position' => '2',
            'currency_status' => 1,
            'country' => [
                'country_id' => 1,
            ],
        ],
    ]);

    $controller = new class extends AdminController
    {
        public array $implement = [
            FormController::class,
        ];

        public $formConfig = [
            'name' => 'Controller',
            'model' => Currency::class,
            'edit' => [
                'title' => 'Edit record',
                'redirect' => 'path/edit/{id}',
                'redirectClose' => 'path',
                'redirectNew' => 'path/create',
            ],
            'configFile' => [
                'form' => [
                    'toolbar' => [
                        'buttons' => [],
                    ],
                    'fields' => [
                        'currency_name' => [],
                        'currency_code' => [],
                        'country_id' => [],
                        'currency_rate' => [],
                        'symbol_position' => [],
                        'currency_symbol' => [],
                        'thousand_sign' => [],
                        'decimal_sign' => [],
                        'decimal_position' => [],
                        'currency_status' => [],
                        'country' => [],
                    ],
                ],
            ],
        ];
    };
    $formController = new FormController($controller);
    $response = $formController->edit_onSave($context, $recordId);

    expect($response)->toBeInstanceOf(RedirectResponse::class);
});

it('edit_onSave returns null when controller level form validation fails', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();
    $context = 'edit';
    $response = $this->formController->edit_onSave($context, $recordId);

    expect($response)->toBeNull();
});

it('deletes an existing record', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();
    $context = 'edit';

    $response = $this->formController->edit_onDelete($context, $recordId);

    expect($response)->toBeInstanceOf(RedirectResponse::class);

    $this->assertDatabaseMissing('statuses', ['status_id' => $recordId]);
});

it('returns error when deleting fails', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();
    $context = 'edit';

    Status::deleting(fn(): false => false);

    $response = $this->formController->edit_onDelete($context, $recordId);

    expect($response)->toBeInstanceOf(RedirectResponse::class);

    $this->assertDatabaseHas('statuses', ['status_id' => $recordId]);
});

it('previews an existing record', function() {
    $record = Status::factory()->create();
    $recordId = $record->getKey();
    $context = 'preview';

    $this->formController->preview($context, $recordId);

    expect($this->formController->getFormModel())->toBeInstanceOf(Status::class)
        ->and($this->formController->getFormModel()->getKey())->toBe($recordId)
        ->and($this->formController->getFormContext())->toBe($context);
});

it('binds events correctly', function() {
    $recordId = Status::factory()->create()->getKey();
    $context = 'edit';
    $controller = new class extends AdminController
    {
        public array $implement = [
            FormController::class,
        ];

        public $formConfig = [
            'name' => 'Controller',
            'model' => Status::class,
            'edit' => [
                'title' => 'Edit record',
                'redirect' => 'path/edit/{id}',
                'redirectClose' => 'path',
                'redirectNew' => 'path/create',
            ],
            'configFile' => [
                'form' => [
                    'toolbar' => [
                        'buttons' => [],
                    ],
                    'fields' => [
                        'status_name' => [],
                        'status_for' => [],
                        'status_color' => [],
                        'status_comment' => [],
                        'notify_customer' => [],
                    ],
                ],
            ],
        ];

        public function formExtendRefreshData(Form $host, array $saveData): array
        {
            return [];
        }
    };
    $formController = new FormController($controller);
    $formController->edit($context, $recordId);

    expect($controller->widgets['form']->onRefresh())->toBeArray();
});

it('renders form correctly', function() {
    $recordId = Status::factory()->create()->getKey();
    $context = 'edit';
    $this->formController->edit($context, $recordId);

    expect($this->formController->renderForm())->toBeString()
        ->and($this->controller->widgets['form']->onRefresh())->toBeArray();
});

it('renders form toolbar correctly', function() {
    $recordId = Status::factory()->create()->getKey();
    $context = 'edit';
    $this->formController->edit($context, $recordId);

    expect($this->formController->renderFormToolbar())->toBeString();
});

it('appends new to redirect context when post new is true', function() {
    request()->request->add(['new' => 1]);
    $this->formController->setConfig(['context' => ['redirectNew' => 'redirect-url']]);

    $result = $this->formController->makeRedirect('context');

    expect($result->getTargetUrl())->toBe(admin_url('redirect-url'));
});

it('appends close to redirect context when post close is true', function() {
    request()->request->add(['close' => 1]);
    $this->formController->setConfig(['context' => ['redirectClose' => 'redirect-url']]);

    $result = $this->formController->makeRedirect('context');

    expect($result->getTargetUrl())->toBe(admin_url('redirect-url'));
});

it('refreshes controller when post refresh is true', function() {
    request()->request->add(['refresh' => 1]);

    $result = $this->formController->makeRedirect('context');

    expect($result)->toBeInstanceOf(RedirectResponse::class);
});

it('escapes the record title in the delete success message', function() {
    $this->controller->formConfig['name'] = '<img src=x onerror=alert(1)>';
    $formController = new FormController($this->controller);
    $record = Status::factory()->create();

    $formController->edit_onDelete('edit', $record->getKey());

    $message = flash()->messages()->first();
    expect($message->level)->toBe('success')
        ->and($message->message)->not->toContain('<img')
        ->and($message->message)->toContain('&lt;img src=x onerror=alert(1)&gt;');
});

it('hides non action public methods from being routed as actions', function(string $method) {
    expect(fn() => $this->controller->checkAction($method))
        ->toThrow(FlashException::class, sprintf('Method [%s] is not allowed', $method));
})->with([
    'initForm',
    'renderForm',
    'renderFormToolbar',
    'getFormModel',
    'getFormContext',
    'makeRedirect',
    'setConfig',
    'getConfig',
    'makePartial',
    'makeConfig',
]);

it('ignores a form context sent with the request', function() {
    request()->request->add(['form_context' => 'edit']);

    $this->formController->initForm(Status::factory()->create(), 'account');

    expect($this->formController->getFormContext())->toBe('account')
        ->and($this->controller->widgets['form']->context)->toBe('account');
});
