<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Steps;

use Banyan\FilamentFlowBuilder\Data\Step;
use Banyan\FilamentFlowBuilder\Data\StepPreset;
use Banyan\FilamentFlowBuilder\Definitions\FlowDefinition;

/**
 * "If / else": splits the flow in two. The step's condition (its `when`, edited as "If" on the
 * panel) picks the "yes" or the "no" path; each path has its own steps, and both go on with the
 * steps after the branch. It does nothing itself and waits for nothing.
 *
 * A definition offers it by listing it in stepTypeClasses(); it needs at least one condition type.
 */
class BranchStep extends AbstractStepType
{
    public static function key(): string
    {
        return 'branch';
    }

    public function label(): string
    {
        return (string) __('flow-builder::flow.branch.label');
    }

    public function description(): string
    {
        return (string) __('flow-builder::flow.branch.description');
    }

    public function icon(): string
    {
        return 'heroicon-m-arrows-pointing-out';
    }

    public function color(): string
    {
        return 'warning';
    }

    /** A branch has its paths, not outcomes. */
    public function outcomes(Step $step, FlowDefinition $definition): array
    {
        return [];
    }

    public function presets(FlowDefinition $definition): array
    {
        if ($definition->conditionTypes() === []) {
            return []; // nothing to decide on: not offered
        }

        return [new StepPreset('default', $this->label(), $this->description(), $this->icon(), $this->label())];
    }

    public function validate(Step $step, FlowDefinition $definition): array
    {
        return $step->when === null ? [(string) __('flow-builder::flow.branch.no_condition')] : [];
    }

    public function summary(Step $step, FlowDefinition $definition): array
    {
        $sentence = self::sentence($step, $definition);

        return $sentence === null ? [] : [$sentence];
    }

    /**
     * The branch's test in words: the condition's sentence, read as "If …" rather than the
     * "Only when …" it says on other cards.
     */
    public static function sentence(Step $step, FlowDefinition $definition): ?string
    {
        $condition = $step->when === null ? null : $definition->conditionType($step->when->type);
        if ($condition === null) {
            return null;
        }
        $text = $condition->describe($step->when->settings, $definition);
        $onlyWhen = __('flow-builder::flow.panel.when').' ';

        return str_starts_with($text, $onlyWhen) ? __('flow-builder::flow.branch.if').' '.substr($text, strlen($onlyWhen)) : $text;
    }

    /** A new branch starts with two empty paths. */
    public static function make(string $id, string $name): Step
    {
        return new Step($id, static::key(), $name, branches: [Step::YES => [], Step::NO => []]);
    }

    /**
     * The path the branch takes for this context: "yes" when its condition holds. Without a
     * condition it can check (none chosen, or a type no longer registered) it takes "yes", so a
     * broken condition never hides the steps of the first path.
     *
     * @param  array<string, mixed>  $context
     */
    public static function decide(Step $step, FlowDefinition $definition, array $context): string
    {
        $condition = $step->when === null ? null : $definition->conditionType($step->when->type);

        if ($condition === null) {
            return Step::YES;
        }

        return $condition->passes($step->when->settings, $context, $definition) ? Step::YES : Step::NO;
    }
}
