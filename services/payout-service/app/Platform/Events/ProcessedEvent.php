<?php

namespace App\Platform\Events;

use Illuminate\Database\Eloquent\Model;

class ProcessedEvent extends Model
{
    protected $table = 'processed_events';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['id', 'type', 'producer'];
}
