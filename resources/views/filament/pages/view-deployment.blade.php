@php
    /** @var \App\Models\Deployment $deployment */
    $status = $deployment->getStatus();
    $details = [
        'Task' => null,
        'Status' => null,
        'Executed by' => $deployment->user?->email ?? '-',
        'Started' => $deployment->created_at?->toDateTimeString(),
        $status->isActive() ? 'Updated' : 'Finished' => $deployment->updated_at?->toDateTimeString(),
    ];
@endphp

<x-filament-panels::page>
    {{-- Custom views only use inline styles: Filament's prebuilt CSS does not contain arbitrary Tailwind classes. --}}
    <div @if ($status->isActive()) wire:poll.2s @endif style="display: flex; flex-direction: column; gap: 1.5rem;">
        <x-filament::section>
            <dl style="display: grid; grid-template-columns: repeat(auto-fit, minmax(10rem, 1fr)); gap: 1rem; font-size: .875rem;">
                @foreach ($details as $label => $value)
                    <div>
                        <dt style="font-weight: 500; opacity: .65;">{{ $label }}</dt>
                        <dd style="margin-top: .25rem;">
                            @if ($label === 'Task')
                                <x-filament::badge color="gray" style="display: inline-flex;">{{ $deployment->task }}</x-filament::badge>
                            @elseif ($label === 'Status')
                                <x-filament::badge :color="$status->getColor()" :icon="$status->getIcon()" style="display: inline-flex;">
                                    {{ $status->getLabel() }}
                                </x-filament::badge>
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-filament::section>

        <x-filament::section heading="Log">
            @if (filled($deployment->message))
                {{-- messageHtml() escapes the output before converting ANSI colors to HTML --}}
                <pre
                    style="max-height: 70vh; overflow: auto; margin: 0; padding: 1rem; border-radius: .5rem; background: #0b0f19; color: #e5e7eb; font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .75rem; line-height: 1.25rem; white-space: pre-wrap; word-break: break-word;"
                    x-data
                    x-init="$el.scrollTop = $el.scrollHeight"
                >{!! $deployment->messageHtml() !!}</pre>
            @else
                <p style="font-size: .875rem; opacity: .65;">
                    {{ $status->isActive() ? 'Waiting for output…' : 'No output.' }}
                </p>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
