@php($pt = $p->translation())
<article class="card card-md reveal"><div class="thumb-wrap">@include('site.partials.thumb', ['cls' => 'thumb-portrait', 'sizes' => \App\Support\ImageSizes::CARD_MD])@include('site.partials.chips', ['post' => $p])</div><h3 class="card-title "><a href="{{ $p->url(app()->getLocale()) }}">{{ $pt->title }}</a></h3>@include('site.partials.meta', ['post' => $p])</article>
