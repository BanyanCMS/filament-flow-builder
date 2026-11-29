<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\DryRun;

/** A test run of a flow: what happened at each step, and how it ended. */
final readonly class Simulation
{
    public const string FINISHED = 'finished';

    public const string RETURNED = 'returned';

    public const string STUCK = 'stuck';

    /**
     * @param  array<string, StepTrace>  $steps  by step id, in flow order
     */
    public function __construct(
        public array $steps,
        public string $end,
        public string $outcome,
        public ?string $endStepId = null,
    ) {}

    public function trace(string $stepId): ?StepTrace
    {
        return $this->steps[$stepId] ?? null;
    }

    /** How many steps the item went through (branches only choose a path; they are not counted). */
    public function passedCount(): int
    {
        return count(array_filter($this->steps, static fn (StepTrace $trace): bool => $trace->path === null && in_array($trace->state, [StepTrace::PASSED, StepTrace::STOPPED], true)));
    }
}
