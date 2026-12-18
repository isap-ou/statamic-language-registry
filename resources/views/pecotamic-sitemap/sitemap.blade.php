{!! $xml_header !!}
{{-- isapp/statamic-language-registry: the pecotamic/sitemap view with the xhtml:link hreflang alternates of translated pairs (FR-6). View\SitemapAlternates gives $alternates. The XML header must stay the first output. --}}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">
    @foreach ($entries as $entry)
        <url>
            <loc>{{ $entry->loc }}</loc>
            @foreach ($alternates->get($entry->loc, []) as $alternate)
                <xhtml:link rel="alternate" hreflang="{{ $alternate->hreflang }}" href="{{ $alternate->url }}" />
            @endforeach
            @if ($entry->lastmod)
                <lastmod>{{ $entry->lastmod->format('c') }}</lastmod>
            @endif
            @if ($entry->changefreq)
                <changefreq>{{ $entry->changefreq }}</changefreq>
            @endif
            <priority>{{ $entry->priority }}</priority>
        </url>
    @endforeach
</urlset>
