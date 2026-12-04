<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    use ClearsModelCache;

    protected array $cacheKeys = ['supplier_list', 'top_head_suppliers'];

    protected $fillable = [
        "name",
        "image",
        "company_name",
        "vat_number",
        "email",
        "phone_number",
        "address",
        "city",
        "state",
        "postal_code",
        "country",
        "is_active"

    ];

    public function product()
    {
        return $this->hasMany(Product::class);
    }

    public function supplierDue()
    {
        return $this->hasMany(SupplierDue::class);
    }
}
