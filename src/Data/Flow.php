<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Data;

/**
 * A flow as people design it: an ordered list of steps between a fixed start
 * and finish. A branch step splits it into a "yes" and a "no" path, each its
 * own list of steps; both paths then go on with the steps after the branch.
 * A plain value — the host app stores it (usually as JSON) and decides what it
 * means; the builder only edits it.
 *
 * Lists of steps are addressed by lane: "" is the flow itself, "<branch id>:yes"
 * and "<branch id>:no" are a branch's paths.
 */
final readonly class Flow
{
    public const string ROOT = '';

    /**
     * @param  list<Step>  $steps
     * @param  array<string, mixed>  $settings  the flow's own settings, edited on the Start card
     */
    public function __construct(public array $steps = [], public array $settings = []) {}

    public static function fromArray(mixed $data): self
    {
        $steps = [];
        $seen = [];

        foreach (is_array($data) && is_array($data['steps'] ?? null) ? $data['steps'] : [] as $raw) {
            $step = Step::fromArray($raw);

            if ($step !== null) {
                $steps[] = self::uniqueIds($step, $seen);
            }
        }

        return new self($steps, Arr::stringKeyed(is_array($data) ? ($data['settings'] ?? []) : []));
    }

    /**
     * Ids are unique within a flow, branches included; a duplicate gets a fresh one.
     *
     * @param  array<string, true>  $seen
     */
    private static function uniqueIds(Step $step, array &$seen): Step
    {
        if (isset($seen[$step->id])) {
            $step = $step->withId(Step::newId());
        }

        $seen[$step->id] = true;

        foreach ($step->branches as $arm => $path) {
            $unique = [];

            foreach ($path as $inner) {
                $unique[] = self::uniqueIds($inner, $seen);
            }

            $step = $step->withPath($arm, $unique);
        }

        return $step;
    }

    /** @return array{steps: list<array<string, mixed>>, settings: array<string, mixed>} */
    public function toArray(): array
    {
        return ['steps' => array_map(static fn (Step $step): array => $step->toArray(), $this->steps), 'settings' => $this->settings];
    }

    /** @param array<string, mixed> $settings */
    public function withSettings(array $settings): self
    {
        return new self($this->steps, $settings);
    }

    public static function lane(string $branchId, string $arm): string
    {
        return "{$branchId}:{$arm}";
    }

    /**
     * Every step, branches and their paths included, in running order.
     *
     * @return list<Step>
     */
    public function all(): array
    {
        return array_map(static fn (PlacedStep $placed): Step => $placed->step, $this->sequence());
    }

    /**
     * Every step in running order with the branch paths it sits on: a branch, then its "yes"
     * path, then its "no" path, then what follows the branch.
     *
     * @return list<PlacedStep>
     */
    public function sequence(): array
    {
        return self::place($this->steps, []);
    }

    /**
     * @param  list<Step>  $steps
     * @param  list<array{0: string, 1: string}>  $guards
     * @return list<PlacedStep>
     */
    private static function place(array $steps, array $guards): array
    {
        $placed = [];

        foreach ($steps as $step) {
            $placed[] = new PlacedStep($step, $guards);

            foreach ($step->branches as $arm => $path) {
                $placed = [...$placed, ...self::place($path, [...$guards, [$step->id, $arm]])];
            }
        }

        return $placed;
    }

    public function find(string $id): ?Step
    {
        foreach ($this->all() as $step) {
            if ($step->id === $id) {
                return $step;
            }
        }

        return null;
    }

    /** The lane the step sits in, or null when it is not in the flow. */
    public function laneOf(string $id): ?string
    {
        if ($this->indexIn(self::ROOT, $id) !== null) {
            return self::ROOT;
        }

        foreach ($this->all() as $step) {
            foreach (array_keys($step->branches) as $arm) {
                if ($this->indexIn(self::lane($step->id, $arm), $id) !== null) {
                    return self::lane($step->id, $arm);
                }
            }
        }

        return null;
    }

    /** @return list<Step> the steps of a lane; empty for a lane that does not exist */
    public function stepsIn(string $lane): array
    {
        if ($lane === self::ROOT) {
            return $this->steps;
        }

        [$branchId, $arm] = array_pad(explode(':', $lane, 2), 2, '');

        return $this->find($branchId)?->path($arm) ?? [];
    }

    /** Where the step sits in its own lane. */
    public function indexOf(string $id): ?int
    {
        $lane = $this->laneOf($id);

        return $lane === null ? null : $this->indexIn($lane, $id);
    }

    private function indexIn(string $lane, string $id): ?int
    {
        foreach ($this->stepsIn($lane) as $index => $step) {
            if ($step->id === $id) {
                return $index;
            }
        }

        return null;
    }

    /** Whether the lane exists: the flow itself, or a path of one of its branches. */
    public function hasLane(string $lane): bool
    {
        if ($lane === self::ROOT) {
            return true;
        }

        [$branchId, $arm] = array_pad(explode(':', $lane, 2), 2, '');

        return array_key_exists($arm, $this->find($branchId)->branches ?? []);
    }

    public function insert(int $position, Step $step, string $lane = self::ROOT): self
    {
        if (! $this->hasLane($lane)) {
            return $this;
        }

        return $this->mapLane($lane, static function (array $steps) use ($position, $step): array {
            array_splice($steps, max(0, min($position, count($steps))), 0, [$step]);

            return $steps;
        });
    }

    public function replace(Step $step): self
    {
        return new self(self::replaceIn($this->steps, $step), $this->settings);
    }

    /**
     * @param  list<Step>  $steps
     * @return list<Step>
     */
    private static function replaceIn(array $steps, Step $step): array
    {
        return array_map(static function (Step $current) use ($step): Step {
            if ($current->id === $step->id) {
                return $step;
            }

            foreach ($current->branches as $arm => $path) {
                $current = $current->withPath($arm, self::replaceIn($path, $step));
            }

            return $current;
        }, $steps);
    }

    /** Removes the step; a branch goes with the steps on its paths. */
    public function remove(string $id): self
    {
        return new self(self::removeFrom($this->steps, $id), $this->settings);
    }

    /**
     * @param  list<Step>  $steps
     * @return list<Step>
     */
    private static function removeFrom(array $steps, string $id): array
    {
        $kept = [];

        foreach ($steps as $step) {
            if ($step->id === $id) {
                continue;
            }

            foreach ($step->branches as $arm => $path) {
                $step = $step->withPath($arm, self::removeFrom($path, $id));
            }

            $kept[] = $step;
        }

        return $kept;
    }

    /**
     * Moves a step to sit before the step now at $position of $lane ("+" rows are numbered
     * 0…count); its own lane when none is given. A branch cannot move into its own paths.
     */
    public function move(string $id, int $position, ?string $lane = null): self
    {
        $from = $this->laneOf($id);
        $step = $this->find($id);
        $lane ??= $from;

        if ($from === null || $step === null || $lane === null || ! $this->hasLane($lane) || $this->contains($step, $lane)) {
            return $this;
        }

        $index = $this->indexIn($from, $id) ?? 0;
        $without = $this->remove($id);

        return $without->insert($lane === $from && $position > $index ? $position - 1 : $position, $step, $lane);
    }

    /** Whether the lane is one of the step's own paths, or nested inside them. */
    private function contains(Step $step, string $lane): bool
    {
        foreach ((new self([$step]))->all() as $inner) {
            foreach (array_keys($inner->branches) as $arm) {
                if (self::lane($inner->id, $arm) === $lane) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param callable(list<Step>): list<Step> $change */
    private function mapLane(string $lane, callable $change): self
    {
        if ($lane === self::ROOT) {
            return new self($change($this->steps), $this->settings);
        }

        [$branchId, $arm] = array_pad(explode(':', $lane, 2), 2, '');
        $branch = $this->find($branchId);

        return $branch === null ? $this : $this->replace($branch->withPath($arm, $change($branch->path($arm))));
    }
}
