@php
    $entry = isset($id) ? \Statamic\Facades\Entry::find((string) $id) : null;
    $other = \Isapp\LanguageRegistry\Facades\Language::others()[0] ?? null;
    $switchUrl = \Isapp\LanguageRegistry\Facades\Translation::switchUrl($entry);
    $reviews = app(\Isapp\LanguageRegistry\LanguageFilter::class)->filter(\Statamic\Facades\Entry::query()->where('collection', 'reviews')->get());
@endphp
<!DOCTYPE html>
<html lang="{{ \Isapp\LanguageRegistry\Facades\Language::language()?->hreflang }}">
<head>
    <title>{{ $title ?? '' }}</title>
    <meta property="og:locale" content="{{ \Isapp\LanguageRegistry\Facades\Language::language()?->og }}">
@foreach (\Isapp\LanguageRegistry\Facades\Translation::alternates($entry) as $alternate)
    <link rel="alternate" hreflang="{{ $alternate->hreflang }}" href="{{ $alternate->url }}">
@endforeach
</head>
<body>
@if ($switchUrl)
    <a href="{{ $switchUrl }}" hreflang="{{ \Isapp\LanguageRegistry\Facades\Language::language($other)?->hreflang }}">switch</a>
@endif
    <p class="address">{{ isset($settings) ? $settings->get('address') : '' }}</p>
@foreach ($reviews as $review)
    <p class="review">{{ $review->get('content') }}</p>
@endforeach
</body>
</html>
