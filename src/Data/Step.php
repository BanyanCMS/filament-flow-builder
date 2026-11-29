<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Data;

use Illuminate\Support\Str;

/**
 * One step of a flow: its type (registered in code), its name, the type's
 * settings, and an optional condition. A branch step (Steps\BranchStep) also
 * holds the steps of its two paths: its condition picks "yes" or "no".
 */
final readonly class Step
{
    public const string YES = 'yes';

    public const string NO = 'no';

    /** How deep branches may nest inside branches. */
    public const int MAX_DEPTH = 4;

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, list<Step>>  $branches  a branch step's paths ("yes", "no"); empty for every other step
     */
    public function __construct(
        public string $id,
        public string $type,
        public string $name = '',
        public array $settings = [],
        public ?Condition $when = null,
        public ?int $reminderDays = null,
        public array $branches = [],
    ) {}

    public static function newId(): string
    {
        return 'step_'.Str::lower(Str::random(10));
    }

    /** Whether this step splits the flow into a "yes" and a "no" path. */
    public function isBranch(): bool
    {
        return $this->branches !== [];
    }

    /** @return list<Step> */
    public function path(string $arm): array
    {
        return $this->branches[$arm] ?? [];
    }

    /** @param array<string, mixed> $changes */
    public function with(array $changes): self
    {
        return new self(
            id: $this->id,
            type: $this->type,
            name: array_key_exists('name', $changes) && is_string($changes['name']) ? $changes['name'] : $this->name,
            settings: array_key_exists('settings', $changes) ? Arr::stringKeyed($changes['settings']) : $this->settings,
            when: array_key_exists('when', $changes) ? Condition::fromArray($changes['when']) : $this->when,
            reminderDays: array_key_exists('reminder_days', $changes) ? self::days($changes['reminder_days']) : $this->reminderDays,
            branches: $this->branches,
        );
    }

    /** @param list<Step> $steps */
    public function withPath(string $arm, array $steps): self
    {
        return new self($this->id, $this->type, $this->name, $this->settings, $this->when, $this->reminderDays, [...$this->branches, $arm => $steps]);
    }

    public function withId(string $id): self
    {
        return new self($id, $this->type, $this->name, $this->settings, $this->when, $this->reminderDays, $this->branches);
    }

    /**
     * A step without branches has no "branches" key, so flows without branches keep the JSON
     * they always had.
     *
     * @return array{id: string, type: string, name: string, settings: array<string, mixed>, when: array{type: string, settings: array<string, mixed>}|null, reminder_days: int|null, branches?: array<string, list<array<string, mixed>>>}
     */
    public function toArray(): array
    {
        $array = [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'settings' => $this->settings,
            'when' => $this->when?->toArray(),
            'reminder_days' => $this->reminderDays,
        ];

        if ($this->isBranch()) {
            $array['branches'] = array_map(
                static fn (array $steps): array => array_map(static fn (Step $step): array => $step->toArray(), $steps),
                $this->branches,
            );
        }

        return $array;
    }

    public static function fromArray(mixed $data, int $depth = 0): ?self
    {
        if (! is_array($data) || ! is_string($data['type'] ?? null) || $data['type'] === '') {
            return null;
        }

        $id = is_string($data['id'] ?? null) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $data['id']) === 1 ? $data['id'] : self::newId();
        $branches = [];

        if (is_array($data['branches'] ?? null) && $depth < self::MAX_DEPTH) {
            foreach ([self::YES, self::NO] as $arm) {
                $branches[$arm] = [];

                foreach (is_array($data['branches'][$arm] ?? null) ? $data['branches'][$arm] : [] as $raw) {
                    $step = self::fromArray($raw, $depth + 1);

                    if ($step !== null) {
                        $branches[$arm][] = $step;
                    }
                }
            }
        }

        return new self(
            id: $id,
            type: $data['type'],
            name: is_string($data['name'] ?? null) ? $data['name'] : '',
            settings: Arr::stringKeyed($data['settings'] ?? []),
            when: Condition::fromArray($data['when'] ?? null),
            reminderDays: self::days($data['reminder_days'] ?? null),
            branches: $branches,
        );
    }

    /** A reminder of 1 to 365 days, or none. */
    public static function days(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value >= 1 ? min(365, (int) $value) : null;
    }
}
