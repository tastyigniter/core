<?php

declare(strict_types=1);

namespace Igniter\System\Models;

use Igniter\Flame\Database\Builder;
use Igniter\Flame\Database\Model;
use Igniter\Flame\Mail\MailParser;
use Igniter\Flame\Support\Facades\File;
use Igniter\System\Classes\MailBuilder\CompileContext;
use Igniter\System\Classes\MailBuilder\MailBuilder;
use Igniter\System\Classes\MailManager;
use Illuminate\Database\Eloquent\Attributes\Appends;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;
use Override;

/**
 * MailTemplate Model Class
 *
 * @property int $template_id
 * @property int|null $layout_id
 * @property string|null $code
 * @property string $subject
 * @property string $body
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property string|null $label
 * @property bool|null $is_custom
 * @property string|null $plain_body
 * @property array|null $blocks
 * @property-read mixed $title
 * @property-read MailLayout $layout
 * @method BelongsTo layout()
 * @method static Builder<static>|MailTemplate applyFilters(array $options = [])
 * @method static Builder<static>|MailTemplate applySorts(array $sorts = [])
 * @method static Builder<static>|MailTemplate listFrontEnd(array $options = [])
 * @method static Builder<static>|MailTemplate newModelQuery()
 * @method static Builder<static>|MailTemplate newQuery()
 * @method static Builder<static>|MailTemplate query()
 * @mixin \Illuminate\Database\Eloquent\Model
 */
#[Appends(['title'])]
#[Unguarded]
#[Table(name: 'mail_templates', key: 'template_id')]
class MailTemplate extends Model
{
    public $relation = [
        'belongsTo' => [
            'layout' => [MailLayout::class, 'foreignKey' => 'layout_id'],
        ],
    ];

    protected $attributes = [
        'body' => '',
    ];

    public $timestamps = true;

    public function usesBuilder(): bool
    {
        return !is_null($this->blocks);
    }

    /**
     * Compiles the builder blocks into the body and plain-text body.
     */
    public function compileBuilderContent(): void
    {
        if (!$this->usesBuilder()) {
            return;
        }

        $builder = resolve(MailBuilder::class);
        $context = $builder->makeContext(CompileContext::MODE_TEMPLATE, $this->code);
        $blocks = $builder->normalize($this->blocks, $context);

        $this->blocks = $blocks;
        $this->body = $builder->compileHtml($blocks, $context);
        $this->plain_body = $builder->compileText($blocks, $context);
    }

    public static function getVariableOptions(): array
    {
        return resolve(MailManager::class)->listRegisteredVariables();
    }

    #[Override]
    protected function beforeSave()
    {
        $this->compileBuilderContent();
    }

    #[Override]
    protected function afterFetch()
    {
        if (!$this->is_custom) {
            $this->fillFromView();
        }
    }

    //
    // Accessors & Mutators
    //

    public function getTitleAttribute($value)
    {
        $langLabel = !empty($this->attributes['label']) ? $this->attributes['label'] : '';

        return is_lang_key($langLabel) ? lang($langLabel) : $langLabel;
    }

    //
    // Helpers
    //

    public function fillFromContent($content): void
    {
        $this->fillFromSections(MailParser::parse($content));
    }

    public function fillFromView(): void
    {
        $this->fillFromSections(self::getTemplateSections($this->code));
    }

    protected function fillFromSections(array $sections)
    {
        $this->subject = array_get($sections, 'settings.subject', 'No subject');
        $this->body = array_get($sections, 'html');
        $this->plain_body = array_get($sections, 'text');

        $layoutCode = array_get($sections, 'settings.layout', 'default');
        $this->layout_id = MailLayout::getIdFromCode($layoutCode);
    }

    /**
     * Synchronise all templates to the database.
     */
    public static function syncAll(): void
    {
        MailLayout::createLayouts();
        MailPartial::createPartials();

        $templates = (array)resolve(MailManager::class)->listRegisteredTemplates();
        $dbTemplates = self::query()->get()->pluck('is_custom', 'code')->all();
        $newTemplates = array_diff_key($templates, (array)$dbTemplates);

        // Clean up non-customized templates
        foreach ($dbTemplates as $code => $is_custom) {
            if ($is_custom) {
                continue;
            }

            if (!array_key_exists($code, $templates)) {
                self::whereCode($code)->delete();
            }
        }

        // Create new templates
        foreach ($newTemplates as $name => $label) {
            $sections = self::getTemplateSections($name);
            $layoutCode = array_get($sections, 'settings.layout', 'default');

            $templateModel = new MailTemplate;
            $templateModel->code = $name;
            $templateModel->label = $label;
            $templateModel->is_custom = false;
            $templateModel->layout_id = MailLayout::getIdFromCode($layoutCode);
            $templateModel->save();
        }
    }

    public static function findOrMakeTemplate($code)
    {
        if (!$template = self::whereCode($code)->first()) {
            $template = new self;
            $template->code = $code;
            $template->fillFromView();
        }

        return $template;
    }

    public static function listAllTemplates(): array
    {
        $registeredTemplates = (array)resolve(MailManager::class)->listRegisteredTemplates();
        $dbTemplates = (array)self::lists('code', 'code');
        $templates = $registeredTemplates + $dbTemplates;
        ksort($templates);

        return $templates;
    }

    protected static function getTemplateSections($code): array
    {
        return rescue(function() use ($code): array {
            /** @var View $view */
            $view = ViewFacade::make($code);

            return MailParser::parse(File::get($view->getPath()));
        }, []);
    }

    protected function casts(): array
    {
        return [
            'layout_id' => 'integer',
            'is_custom' => 'boolean',
            'blocks' => 'array',
        ];
    }
}
