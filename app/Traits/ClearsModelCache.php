<?php

namespace App\Traits;

use Illuminate\Support\Facades\Cache;

trait ClearsModelCache
{
    /**
     * Register model event listeners to clear cached keys on save or delete.
     */
    protected static function bootClearsModelCache(): void
    {
        static::saved(static function ($model): void {
            foreach ($model->cacheKeysToForget('saved') as $key) {
                Cache::forget($key);
            }
        });

        static::deleted(static function ($model): void {
            foreach ($model->cacheKeysToForget('deleted') as $key) {
                Cache::forget($key);
            }
        });
    }

    /**
     * Cache keys to invalidate when this model is saved or deleted.
     *
     * @param string $event 'saved' or 'deleted'
     * @return array<int, string>
     */
    public function cacheKeysToForget(string $event = 'saved'): array
    {
        return property_exists($this, 'cacheKeys') ? $this->cacheKeys : [];
    }
}
