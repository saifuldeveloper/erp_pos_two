<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use ClearsModelCache;

    protected array $cacheKeys = ['warehouse_list', 'active_warehouses_list'];

    protected $fillable =[

        "name", "phone", "email", "address", "is_active"
    ];

    public function product()
    {
    	return $this->hasMany(Product::class);

    }
}
