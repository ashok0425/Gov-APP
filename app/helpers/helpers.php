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


if (! function_exists('placeholderImage')) {
    /** The grey "no picture" tile the admin shows in place of an image. */
    function placeholderImage()
    {
        return asset('img/placeholder.png');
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

    return placeholderImage();
}
