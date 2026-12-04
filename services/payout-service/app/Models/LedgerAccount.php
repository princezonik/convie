<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LedgerAccount extends Model
{
    protected $guarded = ['id'];

    public function lines()
    {
        return $this->hasMany(JournalLine::class);
    }
}
