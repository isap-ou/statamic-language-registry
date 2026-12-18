{{-- The language switcher of {{ language_switcher }}. Override it in resources/views/vendor/language-registry/switcher.blade.php. $languages holds SwitcherLanguageData rows. --}}
<nav class="language-switcher" aria-label="{{ __('language-registry::switcher.label') }}">
    <ul>
        @foreach ($languages as $language)
            <li>
                @if ($language->current)
                    <span aria-current="true" title="{{ $language->name }}">{{ $language->label }}</span>
                @elseif ($language->url !== null)
                    <a href="{{ $language->url }}" hreflang="{{ $language->hreflang }}" lang="{{ $language->hreflang }}"
                        title="{{ $language->name }}">{{ $language->label }}</a>
                @endif
            </li>
        @endforeach
    </ul>
</nav>
