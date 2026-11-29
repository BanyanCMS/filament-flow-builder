<?php

declare(strict_types=1);

use Banyan\FilamentFlowBuilder\Data\Flow;
use Banyan\FilamentFlowBuilder\DryRun\Simulation;
use Banyan\FilamentFlowBuilder\DryRun\StepTrace;
use Banyan\FilamentFlowBuilder\Forms\FlowBuilderField;
use Banyan\FilamentFlowBuilder\Livewire\FlowBuilder;
use Banyan\FilamentFlowBuilder\Tests\Support\ContextFlow;
use Banyan\FilamentFlowBuilder\Tests\Support\PurchaseFlow;
use Livewire\Livewire;

/** @return array<string, mixed> */
function testModeFlow(): array
{
    return ['steps' => [
        ['id' => 'manager', 'type' => 'approval', 'name' => 'Manager', 'settings' => ['approvers' => ['manager'], 'rule' => 'any']],
        ['id' => 'director', 'type' => 'approval', 'name' => 'Director', 'settings' => ['approvers' => ['director'], 'rule' => 'any'],
            'when' => ['type' => 'value', 'settings' => ['field' => 'amount', 'operator' => 'greater_than', 'value' => '10000']]],
        ['id' => 'it', 'type' => 'budget-check', 'name' => 'IT budget', 'settings' => ['budget_code' => 'IT-01']],
    ], 'settings' => ['title' => 'Purchases']];
}

it('simulates the flow with input and chosen outcomes', function (): void {
    $definition = new PurchaseFlow;
    $flow = Flow::fromArray(testModeFlow());

    $small = $definition->simulate($flow, ['amount' => '5000']);
    expect($small->end)->toBe(Simulation::FINISHED)
        ->and($small->trace('manager')?->state)->toBe(StepTrace::PASSED)
        ->and($small->trace('director')?->state)->toBe(StepTrace::SKIPPED)
        ->and($small->trace('director')?->why)->toContain('Amount (HKD)')
        ->and($small->passedCount())->toBe(2);

    $returned = $definition->simulate($flow, ['amount' => '20000'], ['director' => 'changes']);
    expect($returned->end)->toBe(Simulation::RETURNED)
        ->and($returned->trace('director')?->state)->toBe(StepTrace::STOPPED)
        ->and($returned->trace('it')?->state)->toBe(StepTrace::NOT_REACHED)
        ->and($returned->endStepId)->toBe('director');

    // An outcome key the step does not have falls back to the first way forward.
    expect($definition->simulate($flow, ['amount' => '20000'], ['manager' => 'nope'])->trace('manager')?->state)->toBe(StepTrace::PASSED);
});

it('keeps the classic text walk', function (): void {
    $result = (new PurchaseFlow)->dryRun(Flow::fromArray(testModeFlow()), ['amount' => '5000']);

    expect($result->lines)->toHaveCount(3)
        ->and($result->lines[1])->toContain('Director')
        ->and($result->outcome)->toBe('Order placed');
});

it('tests on the canvas: the path lights up, decisions change it, and a card change ends the test', function (): void {
    $test = Livewire::test(FlowBuilder::class, ['definition' => 'purchase', 'flow' => testModeFlow()])
        ->call('startFlowTest')
        ->assertSet('flowTesting', true)
        ->assertSeeHtml('data-testid="flow-test-panel"')
        ->assertSee('Stop testing')
        ->set('flowTestInput.amount', '20000')
        ->assertSeeHtml('data-test-state="passed"')
        ->assertSee('Through 3 steps')
        ->set('flowTestChoices.director', 'changes')
        ->assertSeeHtml('data-test-state="stopped"')
        ->assertSeeHtml('data-test-state="not_reached"')
        ->assertSee('Back to');

    $test->set('flowTestInput.amount', '10')
        ->assertSeeHtml('data-test-state="skipped"');

    $test->call('selectFlowNode', 'manager')->assertSet('flowTesting', false)->assertDontSeeHtml('data-testid="flow-test-panel"');
    $test->call('startFlowTest')->call('stopFlowTest')->assertSet('flowTesting', false);

    // A canvas without dry run has no test mode.
    Livewire::test(FlowBuilder::class, ['definition' => 'purchase', 'flow' => testModeFlow(), 'dryRun' => false])
        ->call('startFlowTest')->assertSet('flowTesting', false);
});

it('passes the field context to the canvas and the definition, and shows explanations and warnings', function (): void {
    $field = FlowBuilderField::make('flow')->definition(ContextFlow::class)->context(['form' => 'Laptop']);
    expect($field->getContext())->toBe(['form' => 'Laptop'])
        ->and($field->getDefinition()->context())->toBe(['form' => 'Laptop'])
        ->and($field->getDefinition()->contextFields())->toBe(['department' => 'Department (Laptop)']);

    $flow = ['steps' => [['id' => 'a', 'type' => 'approval', 'name' => 'Approve', 'settings' => ['approvers' => ['manager', 'nobody'], 'rule' => 'any']]]];
    Livewire::test(FlowBuilder::class, ['definition' => 'context', 'flow' => $flow, 'context' => ['form' => 'Laptop']])
        ->assertSee('Nobody can approve this step yet.')
        ->assertSeeHtml('has-warning')
        ->call('startFlowTest')
        ->set('flowTestInput.department', 'it')
        ->assertSee('Asks: Line manager, Nobody yet')
        ->assertSee('Department: it');

    expect(Livewire::test(FlowBuilder::class, ['definition' => 'context', 'context' => ['form' => 'Laptop']])->instance()->flowDefinition()->context())->toBe(['form' => 'Laptop']);
});

it('shows only the test panel while testing', function (): void {
    Livewire::test(FlowBuilder::class, ['definition' => 'purchase', 'flow' => testModeFlow()])
        ->assertSee('Select a step to change it')
        ->call('startFlowTest')
        ->assertDontSee('Select a step to change it');
});
