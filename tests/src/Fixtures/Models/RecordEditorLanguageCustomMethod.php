<?php

declare(strict_types=1);

namespace Igniter\Tests\Fixtures\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table(name: 'languages')]
class RecordEditorLanguageCustomMethod extends Model
{
    public function getTestFieldRecordEditorOptions(): array
    {
        return [];
    }

    public function attachRecordTo($model) {}
}
