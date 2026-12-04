<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Currency extends Model
{
    use ClearsModelCache;

    protected $fillable = ["name", "code", "exchange_rate", "is_active"];

    public function cacheKeysToForget(string $event = 'saved'): array
    {
        return ['currency', 'currency_' . $this->id];
    }
}
