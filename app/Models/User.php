<?php

namespace App\Models;

use App\Traits\ClearsModelCache;
use Illuminate\Notifications\Notifiable;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use Notifiable;
    use HasRoles;
    use ClearsModelCache;

    protected array $cacheKeys = ['top_head_users'];

    protected $fillable = [
        'name', 'email', 'password',"phone","company_name", "role_id", "biller_id", "warehouse_id", "is_active", "is_deleted"
    ];

    protected $hidden = [
        'password', 'remember_token',
    ];

    public function isActive()
    {
        return $this->is_active;
    }

    public function holiday() {
        return $this->hasMany(Holiday::class);
    }

    public function role()
    {
        return $this->belongsTo(Roles::class, 'role_id');
    }
}
