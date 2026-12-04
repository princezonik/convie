<?php

namespace App\Platform\Events;

use Illuminate\Database\Eloquent\Model;

class OutboxMessage extends Model
{
    protected $table = 'outbox_messages';

    protected $fillable = ['event_id', 'type', 'envelope', 'published_at', 'attempts', 'last_error'];

    protected function casts(): array
    {
        return [
            'envelope' => 'array',
            'published_at' => 'datetime',
        ];
    }
}
