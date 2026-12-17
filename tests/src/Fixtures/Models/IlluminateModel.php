<?php

declare(strict_types=1);

namespace Igniter\Tests\Fixtures\Models;

use Igniter\Admin\Models\StatusHistory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table(name: 'statuses')]
class IlluminateModel extends Model
{
    public function status_history()
    {
        return $this->hasMany(StatusHistory::class);
    }
}
