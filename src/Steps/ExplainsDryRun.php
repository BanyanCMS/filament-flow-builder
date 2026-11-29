<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Steps;

use Banyan\FilamentFlowBuilder\Data\Step;
use Banyan\FilamentFlowBuilder\Definitions\FlowDefinition;

/**
 * A step type that can say, in a test run, what the step would do for this item: who is asked,
 * what is created, how long it waits. Optional: step types without it show their summary only.
 */
interface ExplainsDryRun
{
    /**
     * @param  array<string, mixed>  $context  the test input (the same keys as contextFields())
     * @return list<string> short lines, shown on the card while testing
     */
    public function explain(Step $step, FlowDefinition $definition, array $context): array;
}
