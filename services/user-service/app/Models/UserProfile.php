<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserProfile extends Model
{
    protected $fillable = ['user_id', 'name', 'phone', 'avatar', 'bio'];

    protected function casts(): array
    {
        return ['user_id' => 'integer'];
    }

    public function toApi(): array
    {
        return [
            'id' => $this->user_id,
            'name' => $this->name,
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'bio' => $this->bio,
        ];
    }
}
