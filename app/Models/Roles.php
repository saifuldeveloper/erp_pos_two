<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Roles extends Model
{
    use ClearsModelCache;

    protected $fillable =[
        "name", "description", "guard_name", "is_active"
    ];

    public function cacheKeysToForget(string $event = 'saved'): array
    {
        return [
            'role_obj_' . $this->id,
            'role_has_permissions_list_' . $this->id,
            'role_has_permissions_raw_' . $this->id,
            'all_permissions_list',
        ];
    }
}
