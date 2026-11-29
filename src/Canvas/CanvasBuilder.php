<?php

declare(strict_types=1);

namespace Banyan\FilamentFlowBuilder\Canvas;

use Banyan\FilamentFlowBuilder\Data\Flow;
use Banyan\FilamentFlowBuilder\Data\Outcome;
use Banyan\FilamentFlowBuilder\Data\Step;
use Banyan\FilamentFlowBuilder\Definitions\FlowDefinition;
use Banyan\FilamentFlowBuilder\DryRun\Simulation;

/**
 * Turns a flow into what the canvas draws: one card per step, and the Start
 * card. It reads the flow and the problems it is given and changes nothing.
 *
 * @internal used by InteractsWithFlowBuilder
 */
final readonly class CanvasBuilder
{
    /** The Start card's id, in the problems lists too. */
    public const string START = 'start';

    /**
     * @param  array<string, list<string>>  $problems  what the validator found, by step id
     * @param  array<string, list<string>>  $hostProblems  what the host found (e.g. on save), by step id
     * @param  array<string, list<string>>  $warnings  FlowDefinition::warnings(): worth a look, not blocking
     * @param  Simulation|null  $simulation  the test run, while testing
     */
    public function __construct(
        private Flow $flow,
        private FlowDefinition $definition,
        private array $problems,
        private array $hostProblems = [],
        private array $warnings = [],
        private ?Simulation $simulation = null,
    ) {}

    /**
     * The step cards of the flow, in running order. A branch card carries the cards of its two
     * paths in `paths` ("yes", "no"); its condition is the branch's own test, so `condition` (the
     * "only when" of other cards) stays null for it.
     *
     * @return list<array<string, mixed>>
     */
    public function cards(): array
    {
        $number = 0;

        return $this->laneCards($this->flow->steps, true, $number);
    }

    /**
     * @param  list<Step>  $steps
     * @param  bool  $endsFlow  whether nothing follows this lane (its last card leads to the finish)
     * @return list<array<string, mixed>>
     */
    private function laneCards(array $steps, bool $endsFlow, int &$number): array
    {
        $definition = $this->definition;
        $last = count($steps) - 1;
        $cards = [];

        foreach ($steps as $index => $step) {
            $type = $definition->stepType($step->type);
            $final = $endsFlow && $index === $last;
            $condition = $step->when === null || $step->isBranch() ? null : $definition->conditionType($step->when->type);

            $chips = $type?->summary($step, $definition) ?? [];

            if ($step->reminderDays !== null && $type?->remindable() === true) {
                $chips[] = (string) trans_choice('flow-builder::flow.reminder_chip', $step->reminderDays, ['days' => $step->reminderDays]);
            }

            $card = [
                'id' => $step->id,
                'number' => ++$number,
                'kind' => $type?->cardKind($step, $definition) ?? $step->type,
                'name' => $step->name,
                'icon' => $type?->cardIcon($step, $definition) ?? 'heroicon-m-question-mark-circle',
                'color' => $type?->cardColor($step, $definition) ?? 'gray',
                'chips' => $chips,
                'outcomes' => array_map(fn (Outcome $outcome): array => [
                    'label' => $this->outcomeLabel($outcome, $final),
                    'tone' => $outcome->tone,
                ], $type?->outcomes($step, $definition) ?? []),
                'condition' => $condition?->describe($step->when->settings ?? [], $definition),
                'problems' => [...($this->problems[$step->id] ?? []), ...($this->hostProblems[$step->id] ?? [])],
                'warnings' => $this->warnings[$step->id] ?? [],
                'test' => $this->test($step->id),
                'first' => $index === 0,
                'last' => $index === $last,
                'final' => $final,
                'paths' => null,
            ];

            if ($step->isBranch()) {
                $paths = [];

                foreach ([Step::YES, Step::NO] as $arm) {
                    $paths[$arm] = [
                        'lane' => Flow::lane($step->id, $arm),
                        'cards' => $this->laneCards($step->path($arm), $final, $number),
                        'taken' => $this->taken($step->id, $arm),
                    ];
                }

                $card['paths'] = $paths;
            }

            $cards[] = $card;
        }

        return $cards;
    }

    /** While testing: whether the branch took this path; null when not testing or not reached. */
    private function taken(string $branchId, string $arm): ?bool
    {
        $path = $this->simulation?->trace($branchId)?->path;

        return $path === null ? null : $path === $arm;
    }

    /**
     * The Start card: the flow's own settings when the definition has any.
     *
     * @return array{selectable: bool, chips: list<string>, problems: list<string>, warnings: list<string>}
     */
    public function start(): array
    {
        return [
            'selectable' => $this->definition->settingsSchema() !== [],
            'chips' => $this->definition->startSummary($this->flow->settings),
            'problems' => [...($this->problems[self::START] ?? []), ...($this->hostProblems[self::START] ?? [])],
            'warnings' => $this->warnings[self::START] ?? [],
        ];
    }

    /** @return array{state: string, outcome: string|null, why: string|null, notes: list<string>}|null */
    private function test(string $stepId): ?array
    {
        $trace = $this->simulation?->trace($stepId);

        return $trace === null ? null : ['state' => $trace->state, 'outcome' => $trace->outcome, 'why' => $trace->why, 'notes' => $trace->notes];
    }

    private function outcomeLabel(Outcome $outcome, bool $last): string
    {
        $where = match (true) {
            $outcome->goesTo === Outcome::START => $this->definition->returnLabel(),
            $outcome->goesTo === Outcome::FINISH, $last => $this->definition->finishLabel(),
            default => __('flow-builder::flow.goes_next'),
        };

        return $outcome->label.' → '.$where;
    }
}
