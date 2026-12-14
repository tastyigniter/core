<?php

declare(strict_types=1);

namespace Igniter\Tests\Admin\Widgets;

use Igniter\Admin\Classes\AdminController;
use Igniter\Admin\Classes\ListColumn;
use Igniter\Admin\Models\Status;
use Igniter\Admin\Models\StatusHistory;
use Igniter\Admin\Widgets\Lists;
use Igniter\Flame\Exception\FlashException;
use Igniter\Flame\Exception\SystemException;
use Igniter\Local\Facades\Location as LocationFacade;
use Igniter\Local\Models\Location;
use Igniter\System\Facades\Assets;
use Igniter\System\Models\Currency;
use Igniter\User\Models\User;
use InvalidArgumentException;
use ReflectionProperty;

beforeEach(function() {
    $this->controller = new class extends AdminController
    {
        public function refreshList($alias = null): array
        {
            return [$alias => 'refreshed'];
        }
    };
    $this->widgetConfig = [
        'title' => 'Statuses',
        'model' => new Status,
        'toolbar' => [
            'buttons' => [
                'new' => [
                    'label' => 'New',
                    'class' => 'btn btn-primary',
                    'href' => 'admin/model/create',
                ],
            ],
        ],
        'bulkActions' => [
            'delete' => [
                'label' => 'Delete',
            ],
            'status' => [
                'label' => 'Status',
                'type' => 'dropdown',
                'menuItems' => [
                    'active' => [
                        'label' => 'Active',
                        'icon' => 'fa fa-check',
                    ],
                    'inactive' => [
                        'label' => 'Inactive',
                        'icon' => 'fa fa-times',
                    ],
                ],
            ],
        ],
        'columns' => [
            'status_id' => [
                'label' => 'ID',
                'type' => 'number',
                'searchable' => true,
            ],
            'name' => [
                'label' => 'Name',
                'type' => 'text',
                'select' => 'status_name',
                'searchable' => true,
            ],
            'status_for' => [
                'label' => 'Status For',
                'type' => 'switch',
                'searchable' => true,
            ],
            'created_at' => [
                'label' => 'Created At',
                'type' => 'datetime',
                'invisible' => true,
            ],
        ],
    ];
    $this->listsWidget = new Lists($this->controller, $this->widgetConfig);
    $this->listsWidget->bindToController();
});

it('loads assets correctly', function() {
    Assets::shouldReceive('addJs')->once()->with('lists.js', 'lists-js');

    $this->listsWidget->assetPath = [];

    $this->listsWidget->loadAssets();
});

it('renders correctly', function() {
    $this->listsWidget->columns = array_map(function(array $column): array {
        $column['sortable'] = false;

        return $column;
    }, $this->listsWidget->columns);

    expect($this->listsWidget->render())->toBeString();
});

it('renders the bulk actions total as the number of matching records across pages', function() {
    $this->listsWidget->pageLimit = 1;

    $total = Status::count();
    expect($total)->toBeGreaterThan(1)
        ->and($this->listsWidget->render())->toContain('data-action-total-records="'.$total.'"');
});

it('prepares var correctly', function() {
    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars)->toBeArray()
        ->toHaveKey('listId')
        ->toHaveKey('bulkActions')
        ->toHaveKey('columns')
        ->toHaveKey('columnTotal')
        ->toHaveKey('records')
        ->toHaveKey('emptyMessage')
        ->toHaveKey('showCheckboxes')
        ->toHaveKey('showDragHandle')
        ->toHaveKey('showSetup')
        ->toHaveKey('showPagination')
        ->toHaveKey('showPageNumbers')
        ->toHaveKey('showSorting')
        ->toHaveKey('sortColumn')
        ->toHaveKey('sortDirection');
});

it('refreshes list widget on paginate', function() {
    $this->listsWidget->putSession('sort', ['name', 'desc']);
    $this->listsWidget->columns['name']['valueFrom'] = 'status_name';
    unset($this->listsWidget->columns['name']['select']);
    $this->listsWidget->columns['notify_customer'] = [
        'label' => 'Notify',
        'relation' => 'status_history',
        'valueFrom' => 'notify',
    ];

    expect($this->listsWidget->onPaginate())->toBeArray();
});

it('applies search term to list results', function() {
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->bindToController();
    $listsWidget->setSearchTerm('Test');

    $listsWidget->prepareVars();

    expect($listsWidget->vars['records'])->toHaveCount(0);
});

it('applies search term on related column', function() {
    $this->widgetConfig['showDragHandle'] = true;
    $this->widgetConfig['model'] = new Currency;
    $this->widgetConfig['columns'] = [
        'related' => [
            'label' => 'Related',
            'type' => 'text',
            'relation' => 'country',
            'select' => 'country_name',
            'searchable' => true,
        ],
        'country_id' => [
            'label' => 'Related',
            'type' => 'text',
            'relation' => 'country',
            'searchable' => true,
        ],
    ];
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->setSearchOptions(['scope' => 'applySwitchable']);
    $listsWidget->setSearchTerm('Test');

    $listsWidget->prepareVars();

    expect($listsWidget->vars['records']->isNotEmpty())->toBeTrue();
});

it('throws an exception when applying custom select query on morphTo relation', function() {
    $this->widgetConfig['model'] = new StatusHistory;
    $this->widgetConfig['columns'] = [
        'order_id' => [
            'label' => 'Related',
            'type' => 'text',
            'relation' => 'object',
            'select' => 'name',
            'searchable' => true,
        ],
    ];
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->setSearchTerm('Test');

    $this->expectException(SystemException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.list.alert_relationship_not_supported'), 'morphTo'));

    $listsWidget->prepareVars();
});

it('extends list query using events', function() {
    $this->widgetConfig['model'] = new Status;
    $this->widgetConfig['columns'] = [
        'status_name' => [
            'label' => 'Related',
            'type' => 'text',
            'searchable' => true,
        ],
    ];
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->bindEvent('list.extendQuery', fn($query) => $query->where('status_id', 1));

    $listsWidget->prepareVars();

    expect($listsWidget->vars['records'])->toHaveCount(1);
});

it('extends list records using events', function() {
    $this->listsWidget->showPagination = false;
    $this->listsWidget->bindEvent('list.extendRecords', fn($records) => $records);

    expect($this->listsWidget->render())->toBeString();
});

it('returns all defined columns', function() {
    expect($this->listsWidget->getColumns())->toBeArray();
});

it('throws exception when missing defined columns', function() {
    $this->widgetConfig['columns'] = [];

    $this->expectException(SystemException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.list.missing_column'), $this->controller::class));

    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->prepareVars();
});

it('filter list columns using model filterColumns method', function() {
    $this->widgetConfig['model'] = new class extends Status
    {
        public function filterColumns(array &$listColumn): array
        {
            unset($listColumn['status_id']);

            return $listColumn;
        }
    };
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->prepareVars();

    expect($listsWidget->vars['columns'])->toHaveCount(2);
});

it('makes list column with custom name', function() {
    $listColumn = $this->listsWidget->makeListColumn('pivot[testColumn]', 'Test Column');

    expect($listColumn)->toBeInstanceOf(ListColumn::class)
        ->and($listColumn->valueFrom)->toBe('testColumn')
        ->and($listColumn->relation)->toBe('pivot');
});

it('makes list column with nested name', function() {
    $listColumn = $this->listsWidget->makeListColumn('relation[testColumn]', 'Test Column');

    expect($listColumn)->toBeInstanceOf(ListColumn::class)
        ->and($listColumn->valueFrom)->toBe('testColumn')
        ->and($listColumn->relation)->toBe('relation');
});

it('returns column', function() {
    $this->listsWidget->prepareVars();

    $column = $this->listsWidget->getColumn('status_id');

    expect($column)->toBeInstanceOf(ListColumn::class);
});

it('returns visible column', function() {
    LocationFacade::setModel(Location::factory()->create());
    $this->listsWidget->columns['notify_customer'] = [
        'label' => 'Notify Customer',
        'type' => 'text',
    ];
    $this->listsWidget->columns['status_color'] = [
        'label' => 'Status Color',
        'type' => 'text',
        'permissions' => ['Admin.Statuses'],
    ];
    $this->listsWidget->columns['status_comment'] = [
        'label' => 'Status Color',
        'type' => 'text',
        'locationAware' => true,
    ];
    $visibleColumns = $this->listsWidget->getVisibleColumns();

    expect($visibleColumns)->toBeArray()
        ->not->toHaveKeys(['created_at', 'status_color', 'status_comment']);
});

it('adds column', function() {
    $columns = ['testColumn' => ['label' => 'Test Column']];

    $this->listsWidget->addColumns($columns);

    expect($this->listsWidget->getColumns())->toHaveKey('testColumn');
});

it('removes column', function() {
    $columns = ['testColumn' => ['label' => 'Test Column']];

    $this->listsWidget->addColumns($columns);

    expect($this->listsWidget->getColumns())->toHaveKey('testColumn');

    $this->listsWidget->removeColumn('testColumn');

    expect($this->listsWidget->getColumns())->not->toHaveKey('testColumn');
});

it('returns button attributes', function() {
    $listColumn = new ListColumn('testColumn', 'Test Column');
    $listColumn->displayAs('text', ['attributes' => ['class' => 'btn btn-primary', 'href' => 'model/edit']]);

    $record = Status::factory()->create();

    $buttonAttributes = $this->listsWidget->getButtonAttributes($record, $listColumn);

    expect($buttonAttributes)->toBeString()
        ->toBe(' class="btn btn-primary" href="http://localhost/admin/model/edit"');
});

it('overrides list header value using event', function() {
    $this->listsWidget->bindEvent('list.overrideHeaderValue', fn($column, $value): string => 'Overridden Value');

    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->displayAs('text', []);

    $columnValue = $this->listsWidget->getHeaderValue($listColumn);

    expect($columnValue)->toBe('Overridden Value');
});

it('returns list column value', function($columnName, ?string $type, $value, $expected, array $config) {
    $this->travelTo('2024-12-31 23:59:59');
    $listColumn = new ListColumn($columnName, 'Test Column');
    $listColumn->displayAs($type, $config);

    $record = Status::factory()->create([
        $columnName => $value,
    ]);

    $columnValue = $this->listsWidget->getColumnValue($record, $listColumn);

    expect($columnValue)->toBe($expected);
})->with([
    ['status_comment', 'text', null, 'Test Value', ['default' => 'Test Value']],
    ['status_name', 'text', 'Test Value', 'Test Value', []],
    ['status_name', 'partial', "This is a test partial content\n", "This is a test partial content\n", ['path' => 'tests.admin::_partials.test-partial']],
    ['status_name', 'money', 100.1234567, '100.12', []],
    ['status_name', 'switch', 1, 'Yes', ['onText' => 'Yes']],
    ['updated_at', 'datetime', '2022-12-31 23:59:59', '31 December 2022 23:59', ['format' => 'DD MMMM YYYY HH:mm']],
    ['updated_at', 'datesince', '2022-12-31 23:59:59', '31 Dec 2022', []],
    ['updated_at', 'timesince', '2022-12-31 23:59:59', '2 years ago', []],
    ['updated_at', 'timetense', '2022-12-31 23:59:59', '31 Dec 2022 at 11:59 pm', []],
    ['updated_at', 'time', '23:59:59', '23:59', ['format' => 'HH:mm']],
    ['updated_at', 'date', '2022-12-31', '31 December 2022', ['format' => 'DD MMMM YYYY']],
    ['status_name', 'currency', 100, '£100.00', []],
    ['updated_at', 'datetime', null, null, []],
    ['updated_at', 'date', null, null, []],
    ['updated_at', 'time', null, null, []],
    ['updated_at', 'datesince', null, null, []],
    ['updated_at', 'timesince', null, null, []],
    ['updated_at', 'timetense', null, null, []],
]);

it('returns column value from formatter', function() {
    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->formatter = fn($value): string => 'Formatted Value';
    $record = Status::factory()->create([
        'status_name' => 'Test Value',
    ]);

    $columnValue = $this->listsWidget->getColumnValue($record, $listColumn);

    expect($columnValue)->toBe('Formatted Value');
});

it('returns null list column value from unloaded model relation', function() {
    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->displayAs('text', ['relation' => 'status_history']);

    $record = Status::factory()->create();

    expect($this->listsWidget->getColumnValue($record, $listColumn))->toBe($record->status_name);
});

it('returns list column value from model relation', function() {
    $listColumn = new ListColumn('status_id', 'Test Column');
    $listColumn->displayAs('text', ['relation' => 'status_history']);

    $status = Status::factory()->create();
    $status->setRelation('status_history', StatusHistory::factory()->create([
        'status_id' => $status->getKey(),
    ]));

    $columnValue = $this->listsWidget->getColumnValue($status, $listColumn);

    expect($columnValue)->toEqual($status->getKey());
});

it('returns list column value from model pivot relation', function() {
    $this->listsWidget->model = new User;
    $listColumn = new ListColumn('pivot[location_name]', 'Test Column');
    $listColumn->displayAs('text', ['relation' => 'pivot', 'valueFrom' => 'location_name']);

    $user = User::factory()->create();
    $location = Location::factory()->create();
    $user->setRelation('pivot', $location);
    $user->locations()->attach($location);

    $columnValue = $this->listsWidget->getColumnValue($user, $listColumn);

    expect($columnValue)->toBe($location->location_name);
});

it('overrides list column value using event', function() {
    $this->listsWidget->bindEvent('list.overrideColumnValue', fn($column, $record, $value): string => 'Overridden Value');
    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->displayAs('text');

    $record = Status::factory()->create();
    $columnValue = $this->listsWidget->getColumnValue($record, $listColumn);

    expect($columnValue)->toBe('Overridden Value');
});

it('overrides button attributes using event', function() {
    $this->listsWidget->bindEvent('list.overrideColumnValue', fn($column, $record, $attributes): array => [
        'title' => 'Overridden Title',
        'url' => 'model/edit',
    ]);
    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->displayAs('text', ['attributes' => ['class' => 'btn btn-primary', 'href' => 'model/edit']]);

    $record = Status::factory()->create();
    $buttonAttributes = $this->listsWidget->getButtonAttributes($record, $listColumn);

    expect($buttonAttributes)->toBe(' title="Overridden Title" href="model/edit"');
});

it('throws exception with datetime value is invalid', function() {
    $listColumn = new ListColumn('status_name', 'Test Column');
    $listColumn->displayAs('datetime');

    $record = Status::factory()->create([
        'status_name' => 'Invalid Date',
    ]);

    $this->expectException(InvalidArgumentException::class);
    $this->expectExceptionMessage('Invalid date value supplied to DateTime helper.');

    $this->listsWidget->getColumnValue($record, $listColumn);
});

it('throws exception when model does not have relation', function() {
    $listColumn = new ListColumn('status_id', 'Test Column');
    $listColumn->displayAs('text', ['relation' => 'invalid_relation', 'valueFrom' => 'status_id']);

    $status = Status::factory()->create();
    $status->setRelation('invalid_relation', StatusHistory::factory()->create([
        'status_id' => $status->getKey(),
    ]));

    $this->expectException(SystemException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.alert_missing_model_definition'), Status::class, 'invalid_relation'));

    $this->listsWidget->getColumnValue($status, $listColumn);
});

it('adds filter', function() {
    $calledFilter = false;

    $this->listsWidget->addFilter(function($query) use (&$calledFilter) {
        $calledFilter = true;
    });

    $this->listsWidget->prepareVars();

    expect($calledFilter)->toBeTrue();
});

it('handles onSort action', function() {
    $this->listsWidget->defaultSort = 'status_id desc';
    $this->listsWidget->columns['status_id']['sortable'] = true;
    expect($this->listsWidget->onSort())->toBeArray();

    request()->query->add(['sort_by' => 'status_id']);

    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars['sortDirection'])->toBe('desc');

    $this->listsWidget->onSort();

    expect($this->listsWidget->vars['sortDirection'])->toBe('asc');

    $this->listsWidget->onSort();

    expect($this->listsWidget->vars['sortDirection'])->toBe('desc');
});

it('ignores invalid sort_by values in onSort action', function() {
    $this->listsWidget->columns['status_id']['sortable'] = true;
    $this->listsWidget->defaultSort = ['status_id', 'desc'];
    $this->listsWidget->putSession('sort', ['status_id', 'desc']);
    $this->listsWidget->prepareVars();

    request()->merge(['sort_by' => '(SELECT SLEEP(5))']);

    $this->listsWidget->onSort();

    expect($this->listsWidget->vars['sortColumn'])->toBe('status_id')
        ->and($this->listsWidget->getSession('sort'))->toBe(['status_id', 'desc']);
});

it('handles onLoadSetup action', function() {
    $this->listsWidget->pageLimit = 200;
    $loadSetupResult = $this->listsWidget->onLoadSetup();

    expect($loadSetupResult)
        ->toBeArray()
        ->toHaveKey('#'.$this->listsWidget->getId().'-setup-modal-content');
});

it('handles onApplySetup action', closure: function() {
    request()->request->add([
        'visible_columns' => $visibleColumns = ['status_id', 'name'],
        'page_limit' => $pageLimit = 20,
    ]);

    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars['columns'])->toBeArray()->toHaveKey('status_for');

    $this->listsWidget->onApplySetup();

    expect($this->listsWidget->vars['columns'])
        ->toBeArray()
        ->not->toHaveKey('status_for')
        ->and($this->listsWidget->getSession('visible'))->toBe($visibleColumns)
        ->and($this->listsWidget->getSession('order'))->toBe($visibleColumns)
        ->and($this->listsWidget->getSession('page_limit'))->toBe($pageLimit);
});

it('throws an exception when override column is defined', function() {
    request()->request->add([
        'visible_columns' => ['status_name'],
    ]);

    $this->listsWidget->prepareVars();

    $this->expectException(SystemException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.list.invalid_column_override'), 'status_name'));

    $this->listsWidget->onApplySetup();
});

it('applies list setup with columns added via extendColumns event', function() {
    $this->listsWidget->bindEvent('list.extendColumns', function() {
        $this->listsWidget->addColumns([
            'my_column' => [
                'label' => 'My Column',
            ],
        ]);
    });

    request()->request->add([
        'visible_columns' => $visibleColumns = ['status_id', 'name', 'my_column'],
        'page_limit' => 20,
    ]);

    $this->listsWidget->onApplySetup();

    expect($this->listsWidget->vars['columns'])
        ->toBeArray()
        ->toHaveKey('my_column')
        ->and($this->listsWidget->getSession('visible'))->toBe($visibleColumns);
});

it('loads visible columns from session including extendColumns columns', function() {
    $this->listsWidget->bindEvent('list.extendColumns', function() {
        $this->listsWidget->addColumns([
            'my_column' => [
                'label' => 'My Column',
            ],
        ]);
    });
    $this->listsWidget->putSession('visible', ['status_id', 'my_column']);

    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars['columns'])
        ->toBeArray()
        ->toHaveKeys(['status_id', 'my_column'])
        ->not->toHaveKey('name');
});

it('handles onResetSetup action', function() {
    $this->listsWidget->putSession('visible', ['status_id', 'status_name']);
    $this->listsWidget->putSession('order', ['status_id', 'status_name']);
    $this->listsWidget->putSession('page_limit', 20);

    $this->listsWidget->onResetSetup();

    expect($this->listsWidget->getSession('visible'))->toBeNull()
        ->and($this->listsWidget->getSession('order'))->toBeNull()
        ->and($this->listsWidget->getSession('page_limit'))->toBeNull();

});

it('applies the configured page limit when the setup is reset', function() {
    $this->listsWidget->putSession('page_limit', 40);
    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    expect($listsWidget->pageLimit)->toBe(40);

    $listsWidget->onResetSetup();

    expect($listsWidget->pageLimit)->toBe(20)
        ->and($listsWidget->vars['records']->perPage())->toBe(20);
});

it('handles onBulkAction action', function() {
    request()->query->add([
        'code' => 'delete',
        'checked' => [
            $status1 = Status::factory()->create()->getKey(),
            $status2 = Status::factory()->create()->getKey(),
            $status3 = Status::factory()->create()->getKey(),
        ],
    ]);

    $this->listsWidget->prepareVars();

    $this->listsWidget->onBulkAction();

    expect($this->listsWidget->renderBulkActionButton('checked'))->toBe('checked');

    $this->assertDatabaseMissing('statuses', ['status_id' => $status1]);
    $this->assertDatabaseMissing('statuses', ['status_id' => $status2]);
    $this->assertDatabaseMissing('statuses', ['status_id' => $status3]);
});

it('filters restricted and location aware bulk action buttons', function() {
    LocationFacade::setModel(Location::factory()->create());
    $this->listsWidget->bulkActions = [
        'delete' => [
            'label' => 'Delete',
            'permissions' => ['Admin.Statuses'],
        ],
        'status' => [
            'label' => 'Status',
            'locationAware' => true,
        ],
    ];

    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars['bulkActions'])->toHaveCount(0);
});

it('throws exception when code is missing in request', function() {
    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(lang('igniter::admin.list.missing_action_code'));

    $this->listsWidget->onBulkAction();
});

it('throws exception when bulk action code is invalid', function() {
    request()->query->add(['code' => 'invalid']);

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.list.action_not_found'), 'invalid'));

    $this->listsWidget->onBulkAction();
});

it('throws exception when checked value is not an array', function() {
    request()->query->add(['code' => 'delete', 'checked' => 'invalid']);

    $this->expectException(FlashException::class);
    $this->expectExceptionMessage(lang('igniter::admin.list.delete_empty'));

    $this->listsWidget->onBulkAction();
});

it('handles onBulkAction action deletes all records', function() {
    request()->query->add([
        'code' => 'delete',
        'select_all' => '1',
        'checked' => [
            $status1 = Status::factory()->create()->getKey(),
        ],
    ]);

    $this->listsWidget->prepareVars();

    $this->listsWidget->onBulkAction();

    $this->assertDatabaseMissing('statuses', ['status_id' => $status1]);
});

it('throws exception when bulk action widget class does not exists', function() {
    $this->widgetConfig['bulkActions'] = [
        'invalidAction' => [
            'label' => 'Invalid Action',
            'type' => 'invalid',
        ],
    ];

    $this->expectException(SystemException::class);
    $this->expectExceptionMessage(sprintf(lang('igniter::admin.alert_widget_class_name'), 'invalidAction'));

    $listsWidget = new Lists($this->controller, $this->widgetConfig);
    $listsWidget->bindToController();

    $listsWidget->prepareVars();
});

it('discards a preset sort column that is not sortable', function() {
    $this->listsWidget->defaultSort = ['status_id', 'asc'];
    (new ReflectionProperty(Lists::class, 'sortColumn'))->setValue($this->listsWidget, 'not_a_column');

    $this->listsWidget->prepareVars();

    expect($this->listsWidget->vars['sortColumn'])->toBe('status_id')
        ->and($this->listsWidget->vars['sortDirection'])->toBe('asc');
});
