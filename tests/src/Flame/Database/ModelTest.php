<?php

declare(strict_types=1);

namespace Igniter\Tests\Flame\Database;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Database\Pivot;
use Igniter\System\Models\Country;
use Igniter\System\Models\Currency;
use Igniter\System\Models\Language;
use Igniter\System\Models\MailLayout;
use Igniter\System\Models\MailTemplate;
use Igniter\User\Models\User;
use Igniter\User\Models\UserGroup;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Support\Facades\Event;
use Mockery;
use ReflectionClass;

it('calls afterBoot method if it exists', function() {
    $model = new class extends Model
    {
        public static bool $afterBootCalled = false;

        public function afterBoot(): void
        {
            self::$afterBootCalled = true;
        }
    };

    expect($model::$afterBootCalled)->toBeTrue();
});

it('returns instance if fetching event returns false', function() {
    $events = [];
    Event::listen('eloquent.fetching: '.Currency::class, function() use (&$events): false {
        $events[] = 'eloquent.fetching';

        return false;
    });
    Event::listen('eloquent.fetched: '.Currency::class, function() use (&$events): false {
        $events[] = 'eloquent.fetched';

        return false;
    });

    Currency::query()->find(1);

    expect($events)->toContain('eloquent.fetching')->not->toContain('eloquent.fetched');
});

it('creates a new pivot model instance using the provided class', function() {
    $model = mock(Model::class)->makePartial();
    $parent = mock(Model::class)->makePartial();
    $attributes = ['attribute' => 'value'];
    $table = 'pivot_table';
    $exists = true;
    $using = mock(Pivot::class);

    $using->shouldReceive('fromRawAttributes')->with($parent, $attributes, $table, $exists)->andReturnSelf();

    $result = $model->newPivot($parent, $attributes, $table, $exists, $using::class);
    expect($result)->toBe($using);
});

it('creates a new pivot model instance if pivotModel is defined', function() {
    $model = mock(Model::class)->makePartial();
    $parent = mock(Model::class)->makePartial();
    $attributes = ['attribute' => 'value'];
    $table = 'pivot_table';
    $exists = true;

    $model->shouldReceive('getRelationDefinition')->with('relationName')->andReturn(['pivotModel' => Pivot::class]);

    $result = $model->newRelationPivot('relationName', $parent, $attributes, $table, $exists);
    expect($result)->toBeInstanceOf(Pivot::class);
});

it('returns false if saveInternal event returns false', function() {
    $model = new Currency;
    $model->fill(['currency_name' => 'United States Dollar']);
    $model->bindEvent('model.saveInternal', fn(): false => false);

    expect($model->save())->toBeFalse();
});

it('returns false if saving event returns false', function() {
    $model = new Currency;
    $model->fill(['currency_name' => 'United States Dollar']);
    Event::listen('eloquent.saving: '.Currency::class, fn(): false => false);

    expect($model->save())->toBeFalse();
});

it('fires updated and saved events if parent save returns null', function() {
    $model = mock(Model::class)->makePartial()->shouldAllowMockingProtectedMethods();
    $model->shouldReceive('performInsert')->andReturn(null);

    expect($model->save())->toBeNull();
});

it('returns false if save fails and always option is false', function() {
    $model = new Currency;
    $model->fill(['currency_name' => 'United States Dollar']);
    $model->bindEvent('model.saveInternal', fn(): false => false);

    expect($model->push())->toBeFalse();
});

it('skip pushing relations when push is disabled', function() {
    $model = new class extends Currency
    {
        public $relation = [
            'belongsTo' => [
                'country' => [Country::class, 'push' => false],
            ],
        ];
    };
    $model->save();
    $model->country;

    expect($model->push())->toBeTrue();
});

it('returns false if a relation push fails', function() {
    $model = MailLayout::factory()->create();
    $model->templates;
    $model->language;

    $model->language->fill(['name' => 'New Language']);
    $model->language->bindEvent('model.saveInternal', fn(): false => false);

    expect($model->push())->toBeFalse();
});

it('returns true if all relations push successfully', function() {
    $model = MailLayout::factory()->create();
    $model->templates;
    $model->language;

    expect($model->alwaysPush())->toBeTrue();
});

it('deletes the model and its relations', function() {
    $model = new class extends MailLayout
    {
        public $relation = [
            'hasMany' => [
                'templates' => [MailTemplate::class, 'foreignKey' => 'layout_id', 'delete' => true],
            ],
            'belongsTo' => [
                'language' => [Language::class, 'delete' => true],
            ],
        ];
    };
    $model->language()->associate($language = Language::factory()->create());
    $model->save();
    $model->templates()->save($mailTemplate = MailTemplate::create(['code' => '_mail.test_template']));

    $model->delete();

    expect(MailLayout::find($model->getKey()))->toBeNull()
        ->and(Language::find($language->getKey()))->toBeNull()
        ->and(MailTemplate::find($mailTemplate->getKey()))->toBeNull();
});

it('deletes the model and its belongsToMany relations', function() {
    $model = User::factory()->create();
    $model->relation['belongsToMany']['groups'] = [
        UserGroup::class, 'table' => 'admin_users_groups', 'delete' => true,
    ];
    $model->groups()->attach($group = UserGroup::factory()->create());

    $model->delete();

    expect(User::find($model->getKey()))->toBeNull()
        ->and(UserGroup::find($group->getKey()))->not->toBeNull();
});

it('reads the table, key and fillable columns from model attributes', function(): void {
    $model = new #[Table(name: 'test_banners', key: 'banner_id'), Fillable(['name', 'status'])] class extends Model {};

    expect($model->getTable())->toBe('test_banners')
        ->and($model->getKeyName())->toBe('banner_id')
        ->and($model->getFillable())->toBe(['name', 'status'])
        ->and($model->newQuery()->toBase()->from)->toBe('test_banners');
});

it('keeps flame defaults for guarding and timestamps without model attributes', function(): void {
    $model = new class extends Model {};

    expect($model->getGuarded())->toBe([])
        ->and($model->usesTimestamps())->toBeFalse();
});

it('guards the columns named by the guarded model attribute', function(): void {
    $model = new #[Guarded(['id', 'secret'])] class extends Model {};

    expect($model->getGuarded())->toBe(['id', 'secret'])
        ->and($model->isFillable('secret'))->toBeFalse()
        ->and($model->isFillable('name'))->toBeTrue();
});

it('leaves a model unguarded with the unguarded model attribute', function(): void {
    $model = new #[Unguarded] class extends Model {};

    expect($model->getGuarded())->toBe([]);
});

it('turns on timestamps from the table model attribute', function(): void {
    $model = new #[Table(name: 'test_sliders', timestamps: true)] class extends Model {};

    expect($model->usesTimestamps())->toBeTrue();
});

it('uses the flame builder unless a model attribute names another', function(): void {
    $default = new class extends Model {};
    $custom = new #[UseEloquentBuilder(TestFlameModelBuilder::class)] class extends Model {};

    expect($default->newQuery())->toBeInstanceOf(Builder::class)
        ->and($custom->newQuery())->toBeInstanceOf(TestFlameModelBuilder::class);
});

it('keeps the guarded columns and timestamps a model declares over its parent attributes', function(): void {
    $model = new class extends TestFlameGuardedModel
    {
        protected $guarded = [];

        public $timestamps = false;
    };

    expect($model->getGuarded())->toBe([])
        ->and($model->usesTimestamps())->toBeFalse()
        ->and((new class extends TestFlameGuardedModel {})->getGuarded())->toBe(['id']);
});

it('reads the table, key and casts for a model made without its constructor', function(): void {
    $model = (new ReflectionClass(TestFlameAttributeModel::class))->newInstanceWithoutConstructor();

    expect($model->getTable())->toBe('test_attribute_models')
        ->and($model->getKeyName())->toBe('model_id')
        ->and($model->getCasts())->toMatchArray(['options' => 'array']);
});

it('reads model attributes from the mocked class for a mockery mock', function(): void {
    $model = Mockery::mock(TestFlameAttributeModel::class)->makePartial();

    expect($model->getTable())->toBe('test_attribute_models')
        ->and($model->getKeyName())->toBe('model_id');
});

it('keeps the parent table key when a subclass names only its table', function(): void {
    $model = new #[Table(name: 'test_child_models')] class extends TestFlameAttributeModel {};
    $ownKey = new #[Table(name: 'test_child_models')] class extends TestFlameAttributeModel
    {
        protected $primaryKey = 'id';
    };

    expect($model->getTable())->toBe('test_child_models')
        ->and($model->getKeyName())->toBe('model_id')
        ->and($ownKey->getKeyName())->toBe('id');
});

class TestFlameModelBuilder extends Builder {}

#[Table(name: 'test_attribute_models', key: 'model_id')]
class TestFlameAttributeModel extends Model
{
    protected function casts(): array
    {
        return ['options' => 'array'];
    }
}

#[Guarded(['id']), Table(name: 'test_guarded', timestamps: true)]
abstract class TestFlameGuardedModel extends Model {}
