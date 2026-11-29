# Upgrading

## From 0.3 to 0.4

Nothing breaks for flows without branches: their JSON is unchanged.

- **If / else.** Add `Steps\BranchStep::class` to `stepTypeClasses()` to offer it. A branch step stores its paths in `branches` (`{"yes": [...], "no": [...]}`).
- **Walk the tree, not `$flow->steps`.** `$flow->steps` is still the top level only. Code that looks at every step (warnings, reports, your own runtime) should use `$flow->all()`, or `$flow->sequence()` with `PlacedStep::offPath()` to follow the path a branch takes.
- **Runtimes of your own.** Treat a step with `isBranch()` as a decision, not a stop: `BranchStep::decide()` picks the path, and its `when` is the test, not an "only when".
- **Livewire.** `insertFlowStep()` takes a fourth argument, the lane (`""`, `"<id>:yes"`, `"<id>:no"`). `moveFlowStep()` takes the lane as a third. Both default to the old behaviour.
- **Canvas data.** `CanvasBuilder::cards()` items gain `first`, `last`, `final` and `paths` (for a branch: `yes` and `no`, each with `lane`, `cards` and `taken`). `StepTrace` gains `path`.

## From 0.2 to 0.3

Nothing breaks; the new pieces are optional.

- **"Test it as…" runs on the canvas.** The toolbar button starts a test mode (`startFlowTest()`) instead of opening the `flowDryRun` dialog. `DryRunAction` and `dryRun()` still exist for hosts that render them themselves. To show what a step would do, implement `Steps\ExplainsDryRun` on its type.
- **Context.** `FlowBuilderField::context([...])` (or `flowContext()` on your own host) tells the definition where the flow belongs; read it with `$this->context()` in `contextFields()`, `dryRunSchema()`, `approvers()` or `warnings()`. Definitions are resolved through `withContext()`, which clones them; do not keep request state in other properties.
- **Warnings.** Override `FlowDefinition::warnings(Flow $flow)` for amber notes that do not block saving.
- **Canvas data.** `CanvasBuilder::cards()` items gain `warnings` and `test` keys; `start()` gains `warnings`. Hosts that render their own cards can ignore them.


## From 0.1 to 0.2

Version 0.2 renames some classes and methods. Stored flow data (the JSON), translation keys and CSS classes do not change. Nothing needs a migration.

Search your code for each old name below and replace it.

### Dry run ("Test it as…")

The `Testing` namespace held the "Test it as…" dry run, not test helpers. It is now `DryRun`.

| 0.1 | 0.2 |
|---|---|
| `Testing\FlowWalker` | `DryRun\FlowWalker` |
| `Testing\FlowTestResult` | `DryRun\DryRunResult` |
| `Actions\TestFlowAction` | `Actions\DryRunAction` |
| `TestFlowAction::getDefaultName()` returns `testFlow` | `DryRunAction::getDefaultName()` returns `flowDryRun` |
| `FlowDefinition::test(Flow $flow, array $input)` | `FlowDefinition::dryRun(Flow $flow, array $input)` |
| `FlowDefinition::testSchema()` | `FlowDefinition::dryRunSchema()` |
| `flowIsTestable()` (host page) | `flowHasDryRun()` |
| `<livewire:flow-builder :testable="false" />` | `<livewire:flow-builder :dry-run="false" />` |

If you override `test()` or `testSchema()` in a definition, rename the method. The return type of `dryRun()` is `DryRunResult`.

### Livewire members of `InteractsWithFlowBuilder`

The trait's public members now start with `flow`, so they cannot clash with the members of your page. This matters for `wire:click`, `wire:model`, `$wire.…`, `Livewire::test()->call()` and `->set()`, and for error keys such as `stepData.name`.

| 0.1 | 0.2 |
|---|---|
| `$selected` | `$flowSelected` |
| `$stepData` (and `stepData.…` keys) | `$flowStepData` (and `flowStepData.…` keys) |
| `updatedStepData()` | `updatedFlowStepData()` |
| `select()` | `selectFlowNode()` |
| `insertStep()` | `insertFlowStep()` |
| `removeStep()` | `removeFlowStep()` |
| `moveStep()` | `moveFlowStep()` |
| `moveStepUp()` | `moveFlowStepUp()` |
| `moveStepDown()` | `moveFlowStepDown()` |
| `stepForm()` (schema name) | `flowStepForm()` |
| `settingsForm()` (schema name) | `flowSettingsForm()` |
| `testAction()` and the action name `test` | `flowDryRunAction()` and the action name `flowDryRun` |

These stay the same: `$flow`, `$flowSettings`, `$flowProblems`, `flowDefinitionKey()`, `flowDefinition()`, `flowIsReadOnly()`, `flowChanged()`, `flowFull()`, `flowCanvas()`, `flowCards()`, `flowStartCard()` and the `FLOW_START` and `FLOW_ALWAYS` constants.

If you copied the canvas Blade view, change its `wire:click` calls to the new names. If you include `flow-builder::canvas`, you do not need to do anything.

### Removed

| 0.1 | 0.2 |
|---|---|
| `Data\Condition::stringKeyed()` (deprecated) | Removed. It was internal. |

### `FlowBuilderField::definition()` no longer registers

In 0.1, `FlowBuilderField::make()->definition(MyFlow::class)` registered the class in the app-wide registry if it was missing. That only worked while the form was being built. The builder looks the definition up again on every Livewire request, so a definition registered only by the field could not be found later.

In 0.2 the field does not register anything. If the definition is not registered, `definition()` throws an `InvalidArgumentException` that says how to fix it. Register each definition once on your panel:

```php
->plugin(FlowBuilderPlugin::make()->definitions([MyFlow::class]))
```
