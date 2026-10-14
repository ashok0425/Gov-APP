<?php

use App\Models\Category;
use App\Models\Cms;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

if (! function_exists('getCategory')) {
    function getCategory()
    {
        $categories = Cache::remember('categories', 86400, function () {
            return Category::latest()->get();
        });

        return $categories;
    }
}

if (! function_exists('cms')) {
    function cms($key = null)
    {
        static $cms = null;
        $cms ??= Cms::first() ?? new Cms();

        return $key ? $cms->$key : $cms;
    }
}


function getImage($image_file, $static = false)
{
    if ($static) {
        return asset($image_file);
    }

    if ($image_file) {
        return Storage::disk('local')->url($image_file);
    }

    return '';
}

if (! function_exists('money')) {
    /** An amount in the books' currency: "Rs. 1,250.00". */
    function money($amount, $withCurrency = true)
    {
        $formatted = number_format((float) $amount, 2);

        return $withCurrency ? \App\Models\InvoiceSetting::current()->currency.' '.$formatted : $formatted;
    }
}
