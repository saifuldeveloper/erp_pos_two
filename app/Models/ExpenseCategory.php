<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class ExpenseCategory extends Model
{
    use ClearsModelCache;

    protected array $cacheKeys = ['expense_category_list', 'active_expense_categories'];

    protected $fillable =[
        "code", "name", "is_active"
    ];

    public function expense() {
    	return $this->hasMany(Expense::class);
    }
}
