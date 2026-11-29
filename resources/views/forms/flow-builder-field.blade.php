<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <livewire:flow-builder
        wire:model="{{ $getStatePath() }}"
        :definition="$getDefinitionKey()"
        :context="$getContext()"
        :read-only="$isDisabled()"
        :wire:key="$getLivewireKey()"
    />
</x-dynamic-component>
