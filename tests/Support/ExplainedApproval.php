<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Tests\Support;

use Banyan\FilamentFlowBuilder\Data\Step;
use Banyan\FilamentFlowBuilder\Definitions\FlowDefinition;
use Banyan\FilamentFlowBuilder\Steps\ApprovalStep;
use Banyan\FilamentFlowBuilder\Steps\ExplainsDryRun;

/** An approval that says who it would ask in a test run. */
final class ExplainedApproval extends ApprovalStep implements ExplainsDryRun
{
    public function explain(Step $step, FlowDefinition $definition, array $context): array
    {
        return ['Asks: '.implode(', ', $this->chosenLabels($definition->approvers(), $step->settings['approvers'] ?? [])), 'Department: '.(is_string($context['department'] ?? null) ? $context['department'] : '—')];
    }
}
