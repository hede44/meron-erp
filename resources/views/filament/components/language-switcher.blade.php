@php
    $currentLocale = app()->getLocale();
    $locales = config('erp.locales', []);
@endphp

<div class="erp-lang-switcher">
    @foreach ($locales as $code => $meta)
        <a
            href="{{ route('erp.locale.switch', ['locale' => $code]) }}"
            class="erp-lang-btn {{ $currentLocale === $code ? 'is-active' : '' }}"
        >
            {{ $meta['name'] ?? strtoupper($code) }}
        </a>
    @endforeach
</div>
