<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasFactory;

    protected $table = 'products';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id',
        'name',
        'sku',
        'price_cents',
    ];

    protected $casts = [
        'price_cents' => 'integer',
    ];

    public function stockItems(): HasMany
    {
        return $this->hasMany(StockItem::class, 'id_product', 'id');
    }
}
