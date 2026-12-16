<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Investor extends Model
{
    protected $fillable = ['business_id', 'name', 'phone', 'profit_percent', 'start_date', 'note', 'is_active'];

    protected $casts = [
        'profit_percent' => 'float',
        'is_active' => 'boolean',
        'start_date' => 'date',
    ];

    protected static function booted()
    {
        static::addGlobalScope('business', function ($builder) {
            if (session()->has('business_id')) {
                $builder->where('investors.business_id', session('business_id'));
            }
        });
    }
}
