@php
    /**
     * One lane of the canvas: the flow itself ("") or a branch's path ("<id>:yes"), as "+" rows
     * and cards. A branch card draws its two paths below it with this same partial.
     *
     * @var list<array<string, mixed>> $laneCards
     * @var string $lane
     * @var string $laneAfter what the first "+" comes after (for its label)
     */
@endphp

@foreach ($laneCards as $laneIndex => $laneCard)
    @include('flow-builder::livewire.partials.plus', ['position' => $laneIndex, 'lane' => $lane, 'after' => $laneIndex === 0 ? $laneAfter : $laneCards[$laneIndex - 1]['name']])

    <li
        class="ffb__item"
        wire:key="ffb-{{ $laneCard['id'] }}"
        @unless ($this->flowIsReadOnly())
            draggable="true"
            x-on:dragstart.stop="dragging = {{ \Illuminate\Support\Js::from($laneCard['id']) }}; $event.dataTransfer.effectAllowed = 'move'"
            x-on:dragend="dragging = null; over = null"
        @endunless
        x-bind:class="{ 'is-dragging': dragging === {{ \Illuminate\Support\Js::from($laneCard['id']) }} }"
    >
        @if ($laneCard['paths'] !== null)
            @include('flow-builder::livewire.partials.card', ['card' => $laneCard, 'first' => $laneCard['first'], 'final' => $laneCard['last']])
            <div class="ffb__split" data-testid="flow-paths-{{ $laneCard['id'] }}">
                @foreach ($laneCard['paths'] as $arm => $path)
                    <div @class(['ffb__path', 'ffb__path--'.$arm, 'is-taken' => $path['taken'] === true, 'is-not-taken' => $path['taken'] === false]) data-testid="flow-path-{{ $laneCard['id'] }}-{{ $arm }}">
                        <span class="ffb__lane-label ffb__lane-label--{{ $arm }}">{{ __('flow-builder::flow.'.$arm) }}</span>
                        <ol class="ffb__flow ffb__flow--path">
                            @include('flow-builder::livewire.partials.lane', ['laneCards' => $path['cards'], 'lane' => $path['lane'], 'laneAfter' => __('flow-builder::flow.'.$arm)])
                        </ol>
                        @if ($path['cards'] === [])
                            <span class="ffb__path-empty">{{ __('flow-builder::flow.branch.empty') }}</span>
                        @endif
                        <span class="ffb__path-tail" aria-hidden="true"></span>
                    </div>
                @endforeach
            </div>
        @elseif ($laneCard['condition'] !== null)
            @php($testState = $laneCard['test']['state'] ?? null)
            <div @class(['ffb__condition', 'is-test-yes' => $testState !== null && $testState !== 'skipped' && $testState !== 'not_reached', 'is-test-no' => $testState === 'skipped'])>
                <span class="ffb__icon ffb__icon--warning"><x-filament::icon icon="heroicon-m-arrows-right-left" /></span>
                {{ $laneCard['condition'] }}
            </div>
            <div @class(['ffb__branch', 'is-test-yes' => $testState !== null && $testState !== 'skipped' && $testState !== 'not_reached', 'is-test-no' => $testState === 'skipped']) data-testid="flow-branch-{{ $laneCard['id'] }}">
                <span aria-hidden="true"></span>
                <div class="ffb__lane">
                    <span class="ffb__lane-label ffb__lane-label--yes">{{ __('flow-builder::flow.yes') }}</span>
                    @include('flow-builder::livewire.partials.card', ['card' => $laneCard, 'first' => $laneCard['first'], 'final' => $laneCard['last']])
                </div>
                <div class="ffb__lane ffb__lane--no">
                    <span class="ffb__lane-label ffb__lane-label--no">{{ __('flow-builder::flow.no') }}</span>
                    <span class="ffb__skip">{{ __('flow-builder::flow.skipped') }}</span>
                </div>
                <span class="ffb__merge" aria-hidden="true"></span>
            </div>
        @else
            @include('flow-builder::livewire.partials.card', ['card' => $laneCard, 'first' => $laneCard['first'], 'final' => $laneCard['last']])
        @endif
    </li>
@endforeach

@include('flow-builder::livewire.partials.plus', ['position' => count($laneCards), 'lane' => $lane, 'after' => $laneCards === [] ? $laneAfter : $laneCards[count($laneCards) - 1]['name']])
