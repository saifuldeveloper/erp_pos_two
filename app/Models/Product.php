<?php

namespace App\Models;

use App\Enums\ProductType;
use App\Traits\ClearsModelCache;
use Illuminate\Database\Eloquent\Model;

class Product extends Model
{
    use ClearsModelCache;

    public static function getNextId()
    {
        $last = self::where('id', 'not like', 'X-%')->orderByRaw('convert(conv(id, 16, 10), signed) desc')->first();
        if (!$last) {
            return '100';
        }
        $lastId = hexdec($last->id);
        $nextId = dechex($lastId + 1);
        return 'R-' . strtoupper($nextId);
    }




    protected $fillable = [
        "name",
        "code",
        "type",
        "barcode_symbology",
        "brand_id",
        "category_id",
        "unit_id",
        "purchase_unit_id",
        "sale_unit_id",
        "cost",
        "price",
        "qty",
        "alert_quantity",
        "daily_sale_objective",
        "promotion",
        "promotion_price",
        "starting_date",
        "last_date",
        "tax_id",
        "tax_method",
        "image",
        "file",
        "is_embeded",
        "is_batch",
        "is_variant",
        "is_diffPrice",
        "is_imei",
        "featured",
        "product_list",
        "variant_list",
        "qty_list",
        "price_list",
        "product_details",
        "variant_option",
        "variant_value",
        "is_active",
        "is_sync_disable",
        "woocommerce_product_id",
        "woocommerce_media_id",
        "tags",
        "meta_title",
        "meta_description"

    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function brand()
    {
        return $this->belongsTo(Brand::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function variant()
    {
        return $this->belongsToMany(Variant::class, 'product_variants')->withPivot('id', 'item_code', 'additional_cost', 'additional_price');
    }

    public function scopeActiveStandard($query)
    {
        return $query->where([
            ['is_active', true],
            ['type', 'standard']
        ]);
    }

    public function scopeActiveFeatured($query)
    {
        return $query->where([
            ['is_active', true],
            ['featured', 1]
        ]);
    }

    public function productSales()
    {
        return $this->hasMany(Product_Sale::class);
    }

    public function productVariants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function productImages()
    {
        return $this->hasMany(ProductImage::class);
    }

    public function colors()
    {
        $variantValues = is_string($this->variant_value)
            ? json_decode($this->variant_value, true)
            : $this->variant_value;
        $colors = isset($variantValues[0]) && is_string($variantValues[0])
            ? array_filter(array_map('trim', explode(',', $variantValues[0])))
            : [];

        return Color::whereIn('name', $colors)->get();
    }

    public function purchases()
    {
        return $this->belongsToMany(Purchase::class, 'product_purchases');
    }

    public function productPurchases()
    {
        return $this->hasMany(ProductPurchase::class);
    }

    public function stockCountItems()
    {
        return $this->hasMany(StockCountItem::class);
    }

    public function isType(ProductType $type): bool
    {
        return $this->type === $type->value;
    }

    /**
     * Invalidate product caches only when relevant attributes change.
     */
    public function cacheKeysToForget(string $event = 'saved'): array
    {
        $isFullFlush = $event === 'deleted' || $this->wasRecentlyCreated;
        $keys = [];

        if ($isFullFlush || $this->wasChanged(['name', 'code', 'image', 'is_batch', 'is_imei', 'is_variant', 'featured', 'is_active'])) {
            $keys[] = 'product_list';
            $keys[] = 'product_list_with_variant';
        }

        if ($isFullFlush || $this->wasChanged(['qty', 'alert_quantity', 'is_active'])) {
            $keys[] = 'alert_product_count';
        }

        return $keys;
    }
}
