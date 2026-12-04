<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Review extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['rating' => 'integer', 'product_id' => 'integer'];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'product_id' => $this->product_id,
            'rating' => $this->rating,
            'title' => $this->title,
            'body' => $this->body,
            // First name and initial only.
            'author' => trim(strtok($this->buyer_name, ' ').' '.mb_substr((string) strtok(' '), 0, 1)).'.',
            'verified_purchase' => true,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
