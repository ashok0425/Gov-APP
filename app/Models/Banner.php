<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Banner extends Model
{
    use SoftDeletes;

    use HasFactory;

    protected $fillable = [
        'thumbnail',
        'title',
        'description',
        'status',
        'type',
    ];

    public function business(){

        return $this->belongsTo(Business::class,'business_id');

    }
}
