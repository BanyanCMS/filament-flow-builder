<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\DryRun;

/** What a test run did at one step. */
final readonly class StepTrace
{
    /** The item went through the step. */
    public const string PASSED = 'passed';

    /** The step's condition did not hold. */
    public const string SKIPPED = 'skipped';

    /** The chosen outcome ended the flow here, or sent the item back to the start. */
    public const string STOPPED = 'stopped';

    /** The item never got this far. */
    public const string NOT_REACHED = 'not_reached';

    /** The step has no outcome that moves on: the item would wait here. */
    public const string STUCK = 'stuck';

    /**
     * @param  list<string>  $notes  what the step would do (ExplainsDryRun)
     * @param  string|null  $path  for a branch: the path it took ("yes" or "no")
     */
    public function __construct(
        public string $state,
        public ?string $outcome = null,
        public ?string $why = null,
        public array $notes = [],
        public ?string $path = null,
    ) {}
}
