<?php

declare(strict_types=1);

use Banyan\FilamentFlowBuilder\Data\Flow;
use Banyan\FilamentFlowBuilder\Data\Step;
use Banyan\FilamentFlowBuilder\DryRun\Simulation;
use Banyan\FilamentFlowBuilder\DryRun\StepTrace;
use Banyan\FilamentFlowBuilder\Livewire\FlowBuilder;
use Banyan\FilamentFlowBuilder\Runtime\FlowRunner;
use Banyan\FilamentFlowBuilder\Tests\Support\PurchaseFlow;
use Banyan\FilamentFlowBuilder\Validation\FlowValidator;
use Livewire\Livewire;

/**
 * Big purchases go to the director then the CFO, small ones to the team lead; IT checks the
 * budget either way.
 *
 * @return array<string, mixed>
 */
function branchFlow(): array
{
    $approval = static fn (string $id, string $name): array => ['id' => $id, 'type' => 'approval', 'name' => $name, 'settings' => ['approvers' => ['manager'], 'rule' => 'any']];

    return ['steps' => [
        ['id' => 'big', 'type' => 'branch', 'name' => 'Big purchase?',
            'when' => ['type' => 'value', 'settings' => ['field' => 'amount', 'operator' => 'greater_than', 'value' => '10000']],
            'branches' => [
                'yes' => [$approval('director', 'Director'), $approval('cfo', 'CFO')],
                'no' => [$approval('lead', 'Team lead')],
            ]],
        ['id' => 'it', 'type' => 'budget-check', 'name' => 'IT budget', 'settings' => ['budget_code' => 'IT-01']],
    ], 'settings' => ['title' => 'Purchases']];
}

it('keeps branches in the JSON, and flows without them exactly as before', function (): void {
    $flow = Flow::fromArray(branchFlow());

    expect(Flow::fromArray($flow->toArray())->toArray())->toBe($flow->toArray())
        ->and($flow->find('big')?->isBranch())->toBeTrue()
        ->and(array_map(static fn (Step $s): string => $s->id, $flow->all()))->toBe(['big', 'director', 'cfo', 'lead', 'it'])
        ->and($flow->laneOf('cfo'))->toBe('big:yes')
        ->and($flow->indexOf('cfo'))->toBe(1)
        ->and($flow->toArray()['steps'][1])->not->toHaveKey('branches');

    $plain = ['steps' => [['id' => 'a', 'type' => 'approval', 'name' => 'A', 'settings' => [], 'when' => null, 'reminder_days' => null]], 'settings' => []];
    expect(Flow::fromArray($plain)->toArray())->toBe($plain);
});

it('gives duplicate ids inside branches a fresh one', function (): void {
    $data = branchFlow();
    $data['steps'][0]['branches']['no'][0]['id'] = 'director';

    $ids = array_map(static fn (Step $s): string => $s->id, Flow::fromArray($data)->all());
    expect(array_unique($ids))->toHaveCount(5);
});

it('inserts, moves and removes steps in a path', function (): void {
    $flow = Flow::fromArray(branchFlow());
    $new = new Step('extra', 'approval', 'Extra');

    $flow = $flow->insert(1, $new, 'big:no');
    expect(array_map(static fn (Step $s): string => $s->id, $flow->stepsIn('big:no')))->toBe(['lead', 'extra']);

    $flow = $flow->move('extra', 0, 'big:yes');
    expect(array_map(static fn (Step $s): string => $s->id, $flow->stepsIn('big:yes')))->toBe(['extra', 'director', 'cfo'])
        ->and($flow->stepsIn('big:no'))->toHaveCount(1);

    $flow = $flow->move('it', 2, 'big:no'); // out of the main line into a path
    expect($flow->laneOf('it'))->toBe('big:no');

    // A branch cannot go into its own path; a lane that does not exist takes nothing.
    expect($flow->move('big', 0, 'big:yes')->toArray())->toBe($flow->toArray())
        ->and($flow->insert(0, $new, 'nope:yes')->toArray())->toBe($flow->toArray());

    $flow = $flow->remove('big');
    expect($flow->all())->toBe([]);
});

it('tests a branch: the path taken goes through, the other is skipped', function (): void {
    $definition = new PurchaseFlow;
    $flow = Flow::fromArray(branchFlow());

    $big = $definition->simulate($flow, ['amount' => '20000']);
    expect($big->trace('big')?->path)->toBe('yes')
        ->and($big->trace('big')?->outcome)->toBe('Yes')
        ->and($big->trace('director')?->state)->toBe(StepTrace::PASSED)
        ->and($big->trace('lead')?->state)->toBe(StepTrace::SKIPPED)
        ->and($big->trace('lead')?->why)->toBe('on the No path of Big purchase?, which was not taken')
        ->and($big->trace('it')?->state)->toBe(StepTrace::PASSED)
        ->and($big->passedCount())->toBe(3);

    $small = $definition->simulate($flow, ['amount' => '500']);
    expect($small->trace('big')?->path)->toBe('no')
        ->and($small->trace('cfo')?->state)->toBe(StepTrace::SKIPPED)
        ->and($small->trace('lead')?->state)->toBe(StepTrace::PASSED);

    // Stopping on a path leaves what follows the branch unreached.
    $stopped = $definition->simulate($flow, ['amount' => '20000'], ['director' => 'changes']);
    expect($stopped->end)->toBe(Simulation::RETURNED)->and($stopped->trace('it')?->state)->toBe(StepTrace::NOT_REACHED);
});

it('runs a branch: the runner stops only at steps on the path taken', function (): void {
    $runner = app(FlowRunner::class);
    $definition = new PurchaseFlow;
    $flow = Flow::fromArray(branchFlow());

    $at = $runner->start($definition, $flow, ['amount' => '500']);
    expect($at->stepId)->toBe('lead');
    $at = $runner->decide($definition, $flow, $at, 'approve', ['amount' => '500']);
    expect($at->stepId)->toBe('it');

    $at = $runner->start($definition, $flow, ['amount' => '20000']);
    expect($at->stepId)->toBe('director');
    $at = $runner->decide($definition, $flow, $at, 'approve', ['amount' => '20000']);
    expect($at->stepId)->toBe('cfo');
    $at = $runner->decide($definition, $flow, $at, 'approve', ['amount' => '20000']);
    expect($at->stepId)->toBe('it');
});

it('needs a condition on a branch, and checks the steps of its paths', function (): void {
    $data = branchFlow();
    unset($data['steps'][0]['when']);
    $data['steps'][0]['branches']['no'][0]['name'] = '';

    $problems = app(FlowValidator::class)->problems(Flow::fromArray($data), new PurchaseFlow);
    expect($problems['big'] ?? [])->toBe(['Choose what decides the path.'])
        ->and($problems)->toHaveKey('lead');
});

it('draws the paths on the canvas and adds steps to them', function (): void {
    $test = Livewire::test(FlowBuilder::class, ['definition' => 'purchase', 'flow' => branchFlow()])
        ->assertSeeHtml('data-testid="flow-paths-big"')
        ->assertSeeHtml('data-testid="flow-path-big-yes"')
        ->assertSeeHtml('data-testid="flow-plus-big:no-1"')
        ->assertSee('If / else')
        ->call('insertFlowStep', 1, 'approval', 'default', 'big:no');

    $flow = Flow::fromArray($test->get('flow'));
    expect($flow->stepsIn('big:no'))->toHaveCount(2);

    // A new branch starts with two empty paths and asks for its condition.
    $test->call('insertFlowStep', 0, 'branch', 'default', '');
    $flow = Flow::fromArray($test->get('flow'));
    expect($flow->steps[0]->isBranch())->toBeTrue()
        ->and($flow->steps[0]->path('yes'))->toBe([])
        ->and($flow->steps[0]->when)->toBeNull();
    $test->assertSee('Choose what decides the path.')->assertSee('No steps: goes straight on')->assertSee('If');

    // A branch moves with its paths; a step can be dragged into a path.
    $test->call('moveFlowStep', 'it', 0, 'big:yes');
    expect(Flow::fromArray($test->get('flow'))->laneOf('it'))->toBe('big:yes');
});

it('lights up the path taken while testing', function (): void {
    Livewire::test(FlowBuilder::class, ['definition' => 'purchase', 'flow' => branchFlow()])
        ->call('startFlowTest')
        ->set('flowTestInput.amount', '500')
        ->assertSeeHtml('ffb__path ffb__path--yes is-not-taken')
        ->assertSeeHtml('ffb__path ffb__path--no is-taken');
});
