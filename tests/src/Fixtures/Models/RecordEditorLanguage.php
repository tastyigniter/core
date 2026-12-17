<?php

declare(strict_types=1);

namespace Igniter\Tests\Fixtures\Models;

use Igniter\System\Models\Language;
use Illuminate\Database\Eloquent\Attributes\Table;

#[Table(name: 'languages')]
class RecordEditorLanguage extends Language
{
    public function getRecordEditorOptions(): array
    {
        return [];
    }

    public function attachRecordTo($model) {}
}
