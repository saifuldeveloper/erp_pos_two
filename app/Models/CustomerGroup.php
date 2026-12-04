<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class CustomerGroup extends Model
{
    use ClearsModelCache;

    protected array $cacheKeys = ['customer_group_list', 'top_head_customer_groups'];

    protected $fillable =[

        "name", "percentage", "is_active"
    ];
}
