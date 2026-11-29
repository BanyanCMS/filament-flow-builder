<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\DryRun;

use Banyan\FilamentFlowBuilder\Data\Flow;
use Banyan\FilamentFlowBuilder\Data\Outcome;
use Banyan\FilamentFlowBuilder\Definitions\FlowDefinition;
use Banyan\FilamentFlowBuilder\Steps\ExplainsDryRun;

/**
 * "Test it as…": walks the flow as it is on screen (saved or not) with the context the tester
 * entered, and says what happens at every step. At each step it takes the outcome the tester chose,
 * or the first one that moves forward. Nothing is dispatched or stored. A definition can replace it
 * (FlowDefinition::simulate()).
 */
final class FlowWalker
{
    /**
     * @param  array<string, mixed>  $context  the test input
     * @param  array<string, string>  $choices  step id => outcome key the tester picked
     */
    public function simulate(FlowDefinition $definition, Flow $flow, array $context, array $choices = []): Simulation
    {
        $traces = [];
        $end = Simulation::FINISHED;
        $endStep = null;
        $stopped = false;

        foreach ($flow->steps as $step) {
            if ($stopped) {
                $traces[$step->id] = new StepTrace(StepTrace::NOT_REACHED);

                continue;
            }
            $condition = $step->when === null ? null : $definition->conditionType($step->when->type);
            $settings = $step->when === null ? [] : $step->when->settings;
            if ($condition !== null && ! $condition->passes($settings, $context, $definition)) {
                $traces[$step->id] = new StepTrace(StepTrace::SKIPPED, why: $condition->describe($settings, $definition));

                continue;
            }

            $type = $definition->stepType($step->type);
            $notes = $type instanceof ExplainsDryRun ? $type->explain($step, $definition, $context) : ($type?->summary($step, $definition) ?? []);
            $outcomes = $type?->outcomes($step, $definition) ?? [];
            $chosen = null;
            foreach ($outcomes as $outcome) {
                if (($choices[$step->id] ?? null) === $outcome->key) {
                    $chosen = $outcome;
                }
            }
            foreach ($outcomes as $outcome) {
                if ($chosen === null && in_array($outcome->goesTo, [Outcome::NEXT, Outcome::FINISH], true)) {
                    $chosen = $outcome;
                }
            }

            if ($chosen === null) {
                $traces[$step->id] = new StepTrace(StepTrace::STUCK, notes: $notes);
                [$end, $endStep, $stopped] = [Simulation::STUCK, $step->id, true];

                continue;
            }
            if ($chosen->goesTo === Outcome::NEXT) {
                $traces[$step->id] = new StepTrace(StepTrace::PASSED, $chosen->label, notes: $notes);

                continue;
            }
            $traces[$step->id] = new StepTrace(StepTrace::STOPPED, $chosen->label, notes: $notes);
            [$end, $endStep, $stopped] = [$chosen->goesTo === Outcome::START ? Simulation::RETURNED : Simulation::FINISHED, $step->id, true];
        }

        $stepName = static function (?string $id) use ($flow): string {
            $step = $id === null ? null : $flow->find($id);

            return $step === null || $step->name === '' ? (string) __('flow-builder::flow.unnamed') : $step->name;
        };
        $outcome = match ($end) {
            Simulation::STUCK => (string) __('flow-builder::flow.test.outcome_stuck', ['step' => $stepName($endStep)]),
            Simulation::RETURNED => (string) __('flow-builder::flow.test.outcome_returned', ['start' => $definition->returnLabel()]),
            default => (string) __('flow-builder::flow.test.outcome_finished', ['finish' => $definition->finishLabel()]),
        };

        return new Simulation($traces, $end, $outcome, $endStep);
    }

    /**
     * The test run as lines of text (the classic dialog).
     *
     * @param  array<string, mixed>  $context
     */
    public function walk(FlowDefinition $definition, Flow $flow, array $context): DryRunResult
    {
        $simulation = $this->simulate($definition, $flow, $context);
        $lines = [];
        foreach ($flow->steps as $step) {
            $trace = $simulation->trace($step->id);
            $name = $step->name !== '' ? $step->name : (string) __('flow-builder::flow.unnamed');
            $line = match ($trace?->state) {
                StepTrace::SKIPPED => (string) __('flow-builder::flow.test.skipped', ['step' => $name, 'why' => (string) $trace->why]),
                StepTrace::PASSED, StepTrace::STOPPED => (string) __('flow-builder::flow.test.passed', ['step' => $name, 'outcome' => (string) $trace->outcome]),
                StepTrace::STUCK => (string) __('flow-builder::flow.test.stuck_at', ['step' => $name]),
                default => null,
            };
            if ($line !== null) {
                $lines[] = $line;
            }
        }

        return new DryRunResult($lines, $simulation->outcome);
    }
}
