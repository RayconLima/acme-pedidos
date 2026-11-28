<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StockItem extends Model
{
    use HasFactory;

    protected $table = 'stock_items';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'id_product',
        'quantity_available',
        'quantity_reserved',
    ];
}
