<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Account extends Model
{
    use ClearsModelCache;

    protected $fillable =[
        "account_no", "name", "initial_balance", "total_balance", "note", "is_default", "is_active"
    ];

    /**
     * Invalidate account dropdown cache only when non-balance attributes change.
     */
    public function cacheKeysToForget(string $event = 'saved'): array
    {
        if ($event === 'deleted' || $this->wasRecentlyCreated || $this->wasChanged(['name', 'account_no', 'is_default', 'is_active'])) {
            return ['active_accounts_list'];
        }

        return [];
    }
}
