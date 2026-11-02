
    @php
        $page=App\Models\Page::where('slug',$slug)->firstOrFail();
    @endphp



<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="X-UA-Compatible" content="ie=edge">
    <title>{{$page->slug}}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.6/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-4Q6Gf2aSP4eDXB8Miphtr37CMZZQ5oXLH2yaXMJ2w8e2ZtHTl7GptT4jmndRuHDT" crossorigin="anonymous">
    @include('partials.clarity')
</head>
<body>
    <div class="container mt-5">
        <div class="card">
            <div class="card-body">
                {!!$page->description!!}
            </div>
        </div>
    </div>
</body>
</html>
