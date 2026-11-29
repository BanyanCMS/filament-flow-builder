@php
    /** The "+" between two cards: add a step here, or drop a dragged card here. */
    /** @var int $position */
    /** @var string $lane "" for the flow itself, "<branch id>:yes|no" for a branch's path */
    /** @var string $after */
    $spot = \Illuminate\Support\Js::from($lane.'#'.$position);
    $laneJs = \Illuminate\Support\Js::from($lane);
@endphp

<li
    class="ffb__plus-row"
    data-testid="flow-plus-{{ $lane === '' ? '' : $lane.'-' }}{{ $position }}"
    @unless ($this->flowIsReadOnly())
        x-on:dragover.prevent.stop="if (dragging) over = {{ $spot }}"
        x-on:dragleave="over = null"
        x-on:drop.prevent.stop="if (dragging) { $wire.moveFlowStep(dragging, {{ $position }}, {{ $laneJs }}); dragging = null; over = null }"
        x-bind:class="{ 'is-over': over === {{ $spot }} }"
    @endunless
>
    <span class="ffb__link"></span>
    @unless ($this->flowIsReadOnly())
        <x-filament::dropdown placement="right-start" width="xs">
            <x-slot name="trigger">
                <button type="button" class="ffb__plus" aria-label="{{ __('flow-builder::flow.add_after', ['name' => $after]) }}">
                    <x-filament::icon icon="heroicon-m-plus" />
                </button>
            </x-slot>
            <x-filament::dropdown.list>
                @foreach ($flowDefinition->stepTypes() as $key => $type)
                    @foreach ($type->presets($flowDefinition) as $preset)
                        <x-filament::dropdown.list.item :icon="$preset->icon ?? $type->icon()" wire:click="insertFlowStep({{ $position }}, {{ \Illuminate\Support\Js::from($key) }}, {{ \Illuminate\Support\Js::from($preset->key) }}, {{ $laneJs }})">
                            <span class="ffb__menu-label">{{ $preset->label }}</span>
                            @if ($preset->description !== '')
                                <span class="ffb__menu-help">{{ $preset->description }}</span>
                            @endif
                        </x-filament::dropdown.list.item>
                    @endforeach
                @endforeach
            </x-filament::dropdown.list>
        </x-filament::dropdown>
        <span class="ffb__link"></span>
    @endunless
</li>
