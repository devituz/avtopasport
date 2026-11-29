{{-- Til almashtirgich (UZ | RU): POST /locale — cookie + kirgan foydalanuvchining users.locale. --}}
@php
    $current = app()->getLocale();
    $locales = ['uz' => 'O‘zbekcha', 'ru' => 'Русский'];
@endphp

@if ($compact ?? false)
    <div class="ap-locale-switcher" style="display:flex;justify-content:center;gap:.5rem;margin-top:1rem">
        @foreach ($locales as $code => $label)
            <form method="POST" action="{{ route('locale.update') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $code }}">
                <button
                    type="submit"
                    lang="{{ $code }}"
                    @if ($code === $current) aria-current="true" @endif
                    style="min-height:44px;padding:.5rem 1rem;border-radius:.5rem;font-size:.875rem;font-weight:{{ $code === $current ? '600' : '400' }};color:{{ $code === $current ? 'var(--primary-600)' : 'var(--gray-500)' }};background:{{ $code === $current ? 'color-mix(in oklab, var(--primary-500) 10%, transparent)' : 'transparent' }}"
                >{{ $label }}</button>
            </form>
        @endforeach
    </div>
@else
    <x-filament::dropdown.list>
        @foreach ($locales as $code => $label)
            <form method="POST" action="{{ route('locale.update') }}">
                @csrf
                <input type="hidden" name="locale" value="{{ $code }}">
                <x-filament::dropdown.list.item
                    tag="button"
                    type="submit"
                    icon="heroicon-o-language"
                    :color="$code === $current ? 'primary' : 'gray'"
                    :lang="$code"
                >
                    {{ $label }}
                </x-filament::dropdown.list.item>
            </form>
        @endforeach
    </x-filament::dropdown.list>
@endif
