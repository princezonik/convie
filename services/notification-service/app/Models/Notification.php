<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['data' => 'array', 'sent_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'template' => $this->template,
            'title' => $this->subject,
            'body' => $this->body,
            'link' => $this->data['link'] ?? null,
            'read' => $this->read_at !== null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
