<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use ClearsModelCache;

    protected array $cacheKeys = ['brand_list'];

    protected $fillable =[

        "title", "image", "is_active"
    ];

    public function product()
    {
    	return $this->hasMany(Product::class);
    }
}
