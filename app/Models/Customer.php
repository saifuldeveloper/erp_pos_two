<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    use ClearsModelCache;

    protected $fillable =[
        "customer_group_id", "user_id", "name", "company_name",
        "email", "phone_number", "tax_no", "address", "city",
        "state", "postal_code", "country", "points", "deposit", "expense", "is_active"
    ];

    public function customerGroup()
    {
        return $this->belongsTo(CustomerGroup::class);
    }

    public function user()
    {
    	return $this->belongsTo(User::class);
    }

    public function discountPlans()
    {
        return $this->belongsToMany(DiscountPlan::class, 'discount_plan_customers');
    }

    /**
     * Invalidate customer caches only when relevant attributes change.
     */
    public function cacheKeysToForget(string $event = 'saved'): array
    {
        $isFullFlush = $event === 'deleted' || $this->wasRecentlyCreated;
        $keys = [];

        if ($isFullFlush || $this->wasChanged(['name', 'phone_number', 'deposit', 'points', 'is_active'])) {
            $keys[] = 'customer_list';
        }

        if ($isFullFlush || $this->wasChanged(['name', 'phone_number', 'is_active'])) {
            $keys[] = 'top_head_customers';
        }

        return $keys;
    }
}
