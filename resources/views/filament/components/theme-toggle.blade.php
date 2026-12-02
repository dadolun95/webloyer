@php
    use Filament\Support\Icons\Heroicon;
@endphp

{{-- Light / dark switch shown in the topbar, before the global search. --}}
<div
    x-data="{
        theme: null,
        isDark() {
            return this.theme === 'dark'
                || (this.theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)
        },
        toggle() {
            this.theme = this.isDark() ? 'light' : 'dark'
            $dispatch('theme-changed', this.theme)
        },
    }"
    x-init="theme = localStorage.getItem('filament:theme:mode') || @js(filament()->getDefaultThemeMode()->value);"
    x-on:theme-changed.window="theme = $event.detail"
    class="webloyer-theme-toggle"
>
    <button
        type="button"
        x-on:click="toggle()"
        x-bind:aria-label="isDark() ? 'Switch to light mode' : 'Switch to dark mode'"
        x-tooltip="{ content: isDark() ? 'Light mode' : 'Dark mode', theme: $store.theme }"
        class="fi-icon-btn fi-size-md fi-color-gray"
    >
        <span x-show="! isDark()" x-cloak>
            {{ \Filament\Support\generate_icon_html(Heroicon::OutlinedMoon) }}
        </span>
        <span x-show="isDark()" x-cloak>
            {{ \Filament\Support\generate_icon_html(Heroicon::OutlinedSun) }}
        </span>
    </button>
</div>
