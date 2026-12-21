<?php

declare(strict_types=1);

namespace Igniter\System\Models;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Factories\HasFactory;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Exception\SystemException;
use Igniter\Flame\Mail\MailParser;
use Igniter\Flame\Support\Facades\File;
use Igniter\Flame\Support\RequestCache;
use Igniter\System\Classes\MailBuilder\CompileContext;
use Igniter\System\Classes\MailBuilder\MailBuilder;
use Igniter\System\Classes\MailManager;
use Igniter\System\Models\Concerns\Switchable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;
use Override;

/**
 * MailLayout Model Class
 *
 * @property int $layout_id
 * @property string $name
 * @property int $language_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property bool $status
 * @property string $code
 * @property string|null $layout
 * @property string|null $plain_layout
 * @property string|null $layout_css
 * @property bool $is_locked
 * @property array|null $blocks
 * @method static Builder<static>|MailLayout applyFilters(array $options = [])
 * @method static Builder<static>|MailLayout applySorts(array $sorts = [])
 * @method static Builder<static>|MailLayout applySwitchable(bool $switch = true)
 * @method static Builder<static>|MailLayout isEnabled()
 * @method static Builder<static>|MailLayout listFrontEnd(array $options = [])
 * @method static Builder<static>|MailLayout newModelQuery()
 * @method static Builder<static>|MailLayout newQuery()
 * @method static Builder<static>|MailLayout query()
 * @method static Builder<static>|MailLayout whereIsDisabled()
 * @method static Builder<static>|MailLayout whereIsEnabled()
 * @mixin \Illuminate\Database\Eloquent\Model
 */
#[Table(name: 'mail_layouts', key: 'layout_id')]
class MailLayout extends Model
{
    use HasFactory;
    use Switchable;

    public $timestamps = true;

    public $relation = [
        'hasMany' => [
            'templates' => [MailTemplate::class, 'foreignKey' => 'layout_id'],
        ],
        'belongsTo' => [
            'language' => Language::class,
        ],
    ];

    protected $attributes = [
        'status' => true,
    ];

    public function usesBuilder(): bool
    {
        return !is_null($this->blocks);
    }

    /**
     * The registered view the layout is defined in, when it is a registered layout.
     */
    public function getRegisteredView(): ?string
    {
        return array_get(resolve(MailManager::class)->listRegisteredLayouts(), (string)$this->code);
    }

    /**
     * Compiles the builder blocks into the layout and plain-text layout.
     */
    public function compileBuilderContent(): void
    {
        if (!$this->usesBuilder()) {
            return;
        }

        $builder = resolve(MailBuilder::class);
        $context = $builder->makeContext(CompileContext::MODE_LAYOUT, $this->code);
        $blocks = $builder->normalize($this->blocks, $context);

        $this->blocks = $blocks;
        $this->layout = $builder->compileHtml($blocks, $context);
        $this->plain_layout = $builder->compileText($blocks, $context);
    }

    public static function getDropdownOptions()
    {
        return self::dropdown('name');
    }

    #[Override]
    protected function beforeSave()
    {
        $this->compileBuilderContent();
    }

    #[Override]
    protected function afterSave()
    {
        static::clearCodeCache();
    }

    #[Override]
    protected function afterDelete()
    {
        static::clearCodeCache();
    }

    #[Override]
    protected function afterFetch()
    {
        if (!$this->is_locked) {
            $this->fillFromCode();
        }
    }

    //
    // Helpers
    //

    /**
     * Layout codes by id, read once per request (see RequestCache).
     */
    public static function listCodes(): mixed
    {
        return RequestCache::instance()->remember('mailLayout.codes', fn() => self::lists('code', 'layout_id'));
    }

    public static function clearCodeCache(): void
    {
        RequestCache::instance()->forget('mailLayout.codes');
    }

    public static function getIdFromCode($code)
    {
        return array_get(self::listCodes()->flip(), $code);
    }

    public function fillFromCode($code = null): void
    {
        $code ??= $this->code;

        if (is_null($code)) {
            return;
        }

        $definitions = resolve(MailManager::class)->listRegisteredLayouts();
        if (!$definition = array_get($definitions, $code)) {
            throw new SystemException('Unable to find a registered layout with code: '.$code);
        }

        $this->fillFromView($definition);
    }

    public function fillFromView($path): void
    {
        $sections = self::getTemplateSections($path);

        $this->layout_css = '';
        $this->name = array_get($sections, 'settings.name', '???');
        $this->layout = array_get($sections, 'html');
        $this->plain_layout = array_get($sections, 'text');
    }

    protected static function getTemplateSections($code): array
    {
        return rescue(function() use ($code): array {
            /** @var View $view */
            $view = ViewFacade::make($code);

            return MailParser::parse(File::get($view->getPath()));
        }, []);
    }

    /**
     * Loops over each mail layout and ensures the system has a layout,
     * if the layout does not exist, it will create one.
     */
    public static function createLayouts(): void
    {
        $dbLayouts = self::lists('code', 'code')->all();

        $definitions = resolve(MailManager::class)->listRegisteredLayouts();
        foreach ($definitions as $code => $path) {
            if (array_key_exists($code, (array)$dbLayouts)) {
                continue;
            }

            $sections = self::getTemplateSections($path);

            $layout = new static;
            $layout->code = $code;
            $layout->is_locked = false;
            $layout->name = array_get($sections, 'settings.name', '???');
            $layout->language_id = Language::getDefault()->getKey();
            $layout->save();
        }
    }

    protected function casts(): array
    {
        return [
            'language_id' => 'integer',
            'status' => 'boolean',
            'is_locked' => 'boolean',
            'blocks' => 'array',
        ];
    }
}
