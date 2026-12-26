<?php

declare(strict_types=1);

namespace Igniter\Tests\Admin\Classes;

use DOMDocument;
use DOMXPath;
use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Classes\BaseWidget;
use Igniter\Admin\Widgets\Menu;
use Igniter\Admin\Widgets\Toolbar;
use Igniter\Flame\Exception\AjaxException;
use Igniter\Flame\Exception\FlashException;
use Igniter\Flame\Translation\Models\Translation;
use Igniter\Main\Widgets\MediaManager;
use Igniter\Tests\Fixtures\Controllers\TestController;
use Igniter\User\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

beforeEach(function() {
    $this->user = User::factory()->superUser()->create();
});

it('defines paths correctly', function() {
    $controller = resolve(TestController::class);

    expect('igniter.admin::_layouts')->toBeIn($controller->layoutPath)
        ->and('igniter.tests::_layouts')->toBeIn($controller->layoutPath)
        ->and('igniter.tests::')->not()->toBeIn($controller->layoutPath)
        ->and('igniter.admin::')->toBeIn($controller->viewPath)
        ->and('igniter.tests::testcontroller')->toBeIn($controller->viewPath)
        ->and('igniter.tests::')->toBeIn($controller->viewPath)
        ->and('igniter.admin::_partials')->toBeIn($controller->partialPath)
        ->and('igniter.tests::_partials')->toBeIn($controller->partialPath)
        ->and('igniter.tests::')->not()->toBeIn($controller->partialPath)
        ->and('igniter::models/admin')->toBeIn($controller->configPath)
        ->and('igniter::models/system')->toBeIn($controller->configPath)
        ->and('igniter::models/main')->toBeIn($controller->configPath)
        ->and('igniter.tests::models')->toBeIn($controller->configPath)
        ->and('igniter.tests::')->toBeIn($controller->assetPath)
        ->and('igniter::')->toBeIn($controller->assetPath)
        ->and('igniter::js')->toBeIn($controller->assetPath)
        ->and('igniter::css')->toBeIn($controller->assetPath);
});

it('initializes toolbar, mediamanager and main menu widgets correcty', function() {
    $controller = new class extends AdminController {};
    $this->actingAs($this->user, 'igniter-admin');

    $controller->initialize();

    expect($controller->widgets['toolbar'])->toBeInstanceOf(Toolbar::class)
        ->and($controller->widgets['mediamanager'])->toBeInstanceOf(MediaManager::class)
        ->and($controller->widgets['mainmenu'])->toBeInstanceOf(Menu::class);
});

it('throws exception if user does not have permission', function() {
    $user = User::factory()->create();
    $controller = new class extends AdminController
    {
        protected null|string|array $requiredPermissions = ['Admin.Restricted.Access'];
    };
    $this->actingAs($user, 'igniter-admin');

    expect(fn() => $controller->remap('restrictedAction', ['param1', 'param2']))
        ->toThrow(FlashException::class, lang('igniter::admin.alert_user_restricted'));
});

it('returns event response if beforeResponse event is fired', function() {
    $controller = new class extends AdminController {};
    $controller->bindEvent('controller.beforeResponse', fn() => 'eventResponse');

    $response = $controller->remap('index', ['param1', 'param2']);

    expect($response)->toBe('eventResponse');
});

it('throws exception if action is 404', function() {
    $controller = new class extends AdminController {};

    expect(fn() => $controller->remap('404', ['param1', 'param2']))
        ->toThrow(FlashException::class, sprintf('Method [%s] is not found in the controller [%s]', '404', $controller::class));
});

it('throws exception if action is not found', function() {
    $controller = new class extends AdminController {};

    expect(fn() => $controller->remap('nonExistentAction', ['param1', 'param2']))
        ->toThrow(FlashException::class, sprintf('Method [%s] is not found in the controller [%s]', 'nonExistentAction', $controller::class));
});

it('processes handler throws exception if widget is not found', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'nonExistentWidget::onAjax');

    $controller = resolve(TestController::class);

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.alert_widget_not_bound_to_controller'), 'nonExistentWidget'));

    $controller->remap('index');
});

it('processes handler throws exception if widget handler does not exist', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'testWidget::onNonExistentHandler');

    $controller = resolve(TestController::class);
    $widget = new class($controller) extends BaseWidget
    {
        public ?string $alias = 'testWidget';
    };
    $widget->bindToController();

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.alert_ajax_handler_not_found'), 'testWidget::onNonExistentHandler'));

    $controller->remap('index');
});

it('processes widget handler and returns response', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'testWidget::onHandler');

    $controller = resolve(TestController::class);
    $widget = new class($controller) extends BaseWidget
    {
        public ?string $alias = 'testWidget';

        public function onHandler(): array
        {
            return ['status' => 'success'];
        }
    };
    $widget->bindToController();

    $response = $controller->remap('index');

    expect($response)->toBe(['status' => 'success']);
});

it('processes specific page handler and returns handler response', function() {
    $controller = new class extends AdminController
    {
        public function index_onAjax(): Response
        {
            return response(['status' => 'success']);
        }

        public function index(): string
        {
            return 'index content';
        }
    };
    request()->request->set('_handler', 'onAjax');

    $response = $controller->remap('index', ['param1', 'param2']);

    expect($response->getContent())->toBe(json_encode(['status' => 'success']));
});

it('processes widget generic handler and returns handler response', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onHandler');

    $controller = resolve(TestController::class);
    $widget = new class($controller) extends BaseWidget
    {
        public ?string $alias = 'testWidget';

        public function onHandler(): Response
        {
            return response(['status' => 'success']);
        }
    };
    $widget->bindToController();

    $response = $controller->remap('index');

    expect($response->getContent())->toBe(json_encode(['status' => 'success']));
});

it('returns null when no matching generic handler is found in widgets', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onNonExistentHandler');

    $controller = resolve(TestController::class);
    $widget = new class($controller) extends BaseWidget
    {
        public ?string $alias = 'testWidget';
    };
    $widget->bindToController();

    $response = $controller->remap('index');

    expect($response)->toBeNull();
});

it('processes handler and returns partial response', function() {
    request()->request->set('_handler', 'onAjax');
    request()->headers->set('X-IGNITER-REQUEST-PARTIALS', 'test-partial');
    $controller = resolve(TestController::class);

    $response = $controller->remap('index', ['param1', 'param2']);

    expect($response['test-partial'])->toContain('This is a test partial content');
});

it('processes handler and returns handler redirect response', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onAjax');

    $controller = new class extends AdminController
    {
        public function onAjax(): RedirectResponse
        {
            return $this->redirect('redirected-url');
        }

        public function index(): string
        {
            return 'index content';
        }
    };

    $response = $controller->remap('index');

    expect($response['X_IGNITER_REDIRECT'])->toContain('redirected-url');
});

it('processes handler and returns handler flash message response', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onAjax');

    $controller = new class extends AdminController
    {
        public function onAjax(): string
        {
            flash()->success('Test flash message');

            return 'This is a string response';
        }

        public function index(): string
        {
            return 'index content';
        }
    };

    $response = $controller->remap('index');

    expect($response['#notification'])->toContain('Test flash message')
        ->and($response['result'])->toContain('This is a string response');
});

it('keeps a flash message with double quotes whole in the notification markup', function(string $kind) {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onAjax');
    $message = 'Docket queued for printer "Kitchen <b>One</b>"';

    $controller = new class extends AdminController
    {
        public static string $kind;

        public static string $message;

        public function onAjax(): string
        {
            $flash = flash()->success(self::$message);
            if (self::$kind === 'overlay') {
                $flash->overlay();
            }

            return '';
        }

        public function index(): string
        {
            return '';
        }
    };
    $controller::$kind = $kind;
    $controller::$message = $message;

    $response = $controller->remap('index');

    $document = new DOMDocument;
    @$document->loadHTML('<html><body>'.$response['#notification'].'</body></html>');
    $element = (new DOMXPath($document))->query('//*[@data-html]')->item(0);

    // The script reads the message as HTML from the attribute, so the markup it carries still renders.
    expect($element?->getAttribute('data-html'))->toBe($message);
})->with(['message', 'overlay']);

it('processes handler and throws validation errors', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onAjax');

    $controller = new class extends AdminController
    {
        public function onAjax(): string
        {
            throw ValidationException::withMessages(['name' => 'Name is required']);
        }

        public function index(): string
        {
            return 'index content';
        }
    };

    $this->expectException(AjaxException::class);
    $this->expectExceptionMessage('Name is required');

    $controller->remap('index');
});

it('processes handler and throws mass assignment exception', function() {
    request()->headers->set('X-Requested-With', 'XMLHttpRequest');
    request()->headers->set('X-IGNITER-REQUEST-HANDLER', 'onAjax');

    $controller = new class extends AdminController
    {
        public function onAjax(): string
        {
            throw new MassAssignmentException('Mass assignment exception');
        }

        public function index(): string
        {
            return 'index content';
        }
    };

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage('Mass assignment exception');

    $controller->remap('index');
});

it('remaps action and renders controller action default view', function() {
    $controller = new class extends AdminController
    {
        public function test(): void {}
    };

    $response = $controller->remap('test');

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getContent())->toContain('This is a test view content');
});

it('remaps action and returns response', function() {
    $controller = new class extends AdminController
    {
        public function index(): string
        {
            return 'index content';
        }
    };

    $response = $controller->remap('index');

    expect($response)->toBeInstanceOf(Response::class)
        ->and($response->getContent())->toBe('index content');
});

it('requires the listed permissions for actions missing from an action keyed permission map', function() {
    $controller = new class extends AdminController
    {
        protected null|string|array $requiredPermissions = [
            'index' => 'Test.Index',
            'edit' => ['Test.Edit', 'Test.Manage'],
        ];

        public function permissionsFor(string $action): array
        {
            return $this->getRequiredPermissionsForAction($action);
        }
    };

    expect($controller->permissionsFor('index'))->toBe(['Test.Index'])
        ->and($controller->permissionsFor('INDEX'))->toBe(['Test.Index'])
        ->and($controller->permissionsFor('edit'))->toBe(['Test.Edit', 'Test.Manage'])
        ->and($controller->permissionsFor('makeLists'))->toBe(['Test.Index', 'Test.Edit', 'Test.Manage'])
        ->and($controller->permissionsFor('unlisted'))->toBe(['Test.Index', 'Test.Edit', 'Test.Manage']);
});

it('keeps unkeyed and wildcard permissions as the default for unlisted actions', function() {
    $controller = new class extends AdminController
    {
        protected null|string|array $requiredPermissions = ['Admin.Extensions', 'edit' => ['Site.Settings']];

        public function permissionsFor(string $action): array
        {
            return $this->getRequiredPermissionsForAction($action);
        }
    };

    $wildcardController = new class extends AdminController
    {
        protected null|string|array $requiredPermissions = ['*' => 'Test.Any', 'edit' => 'Test.Edit'];

        public function permissionsFor(string $action): array
        {
            return $this->getRequiredPermissionsForAction($action);
        }
    };

    $openController = new class extends AdminController
    {
        public function permissionsFor(string $action): array
        {
            return $this->getRequiredPermissionsForAction($action);
        }
    };

    expect($controller->permissionsFor('index'))->toBe(['Admin.Extensions'])
        ->and($controller->permissionsFor('edit'))->toBe(['Admin.Extensions', 'Site.Settings'])
        ->and($wildcardController->permissionsFor('index'))->toBe(['Test.Any'])
        ->and($wildcardController->permissionsFor('edit'))->toBe(['Test.Any', 'Test.Edit'])
        ->and($openController->permissionsFor('index'))->toBe([]);
});

it('refuses an action not named in an index only permission map for a user without the permission', function() {
    $user = User::factory()->create();
    $controller = new class extends AdminController
    {
        protected null|string|array $requiredPermissions = ['index' => 'Test.Restricted.*'];

        public function index(): string
        {
            return 'index';
        }

        public function unlisted(): string
        {
            return 'unlisted';
        }
    };
    $this->actingAs($user, 'igniter-admin');

    expect(fn() => $controller->remap('index'))
        ->toThrow(FlashException::class, lang('igniter::admin.alert_user_restricted'))
        ->and(fn() => $controller->remap('unlisted'))
        ->toThrow(FlashException::class, lang('igniter::admin.alert_user_restricted'))
        ->and(fn() => $controller->remap('makeLists'))
        ->toThrow(FlashException::class, lang('igniter::admin.alert_user_restricted'));
});

it('escapes the translated title separator in the admin layout', function() {
    // Stored like an admin edit: lines added in memory are dropped when the request starts.
    Translation::create([
        'locale' => 'en', 'namespace' => 'igniter', 'group' => 'admin', 'item' => 'site_title_separator', 'text' => '</title><script>alert(1)</script>',
    ]);

    actingAsSuperUser()
        ->get(route('igniter.system.languages'))
        ->assertOk()
        ->assertDontSee('</title><script>alert(1)</script>', false)
        ->assertSee('&lt;/title&gt;&lt;script&gt;alert(1)&lt;/script&gt;', false);
});
