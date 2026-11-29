<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Data;

/**
 * A step in running order (Flow::sequence()), with the branch paths it sits on: it runs only
 * when every branch in $guards took the path named there.
 */
final readonly class PlacedStep
{
    /** @param list<array{0: string, 1: string}> $guards  [branch step id, "yes" | "no"], outermost first */
    public function __construct(public Step $step, public array $guards = []) {}

    /**
     * The first guard the decisions so far rule out, or null when the step is on the path taken.
     *
     * @param  array<string, string>  $decisions  branch step id => the path it took
     * @return array{0: string, 1: string}|null
     */
    public function offPath(array $decisions): ?array
    {
        foreach ($this->guards as $guard) {
            if (($decisions[$guard[0]] ?? null) !== $guard[1]) {
                return $guard;
            }
        }

        return null;
    }
}
