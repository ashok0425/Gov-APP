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

if (! function_exists('bs_date')) {
    /** A stored (AD) date as the office reads it, in Bikram Sambat: "2083-07-15". */
    function bs_date($date, $format = 'Y-m-d')
    {
        return \App\Support\Bs::format($date, $format);
    }
}

if (! function_exists('bs_datetime')) {
    /** A timestamp in BS with its time of day: "2083-07-15 14:30". */
    function bs_datetime($date)
    {
        return $date ? bs_date($date).' '.\Carbon\Carbon::parse($date)->format('H:i') : '';
    }
}

if (! function_exists('money')) {
    /** An amount in the books' currency: "Rs. 1,250.00". */
    function money($amount, $withCurrency = true)
    {
        $formatted = number_format((float) $amount, 2);

        return $withCurrency ? \App\Models\InvoiceSetting::current()->currency.' '.$formatted : $formatted;
    }
}
