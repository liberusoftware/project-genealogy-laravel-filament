<?php

declare(strict_types=1);

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Liberu\Genealogy\Timeline\Actions\CreateTimelineEvent as CreateTimelineEventAction;
use Liberu\Genealogy\Timeline\Actions\DeleteTimelineEvent;
use Liberu\Genealogy\Timeline\Actions\UpdateTimelineEvent as UpdateTimelineEventAction;
use Liberu\Genealogy\Timeline\Filament\Resources\TimelineEventResource;
use Liberu\Genealogy\Timeline\Filament\Resources\TimelineEventResource\Pages\CreateTimelineEvent;
use Liberu\Genealogy\Timeline\Filament\Resources\TimelineEventResource\Pages\EditTimelineEvent;
use Liberu\Genealogy\Timeline\Filament\Resources\TimelineEventResource\Pages\ListTimelineEvents;
use Liberu\Genealogy\Timeline\Filament\TimelineFilamentPlugin;
use Liberu\Genealogy\Timeline\Filament\TimelineFilamentServiceProvider;
use Liberu\Genealogy\Timeline\Models\TimelineEvent;

it('registers the timeline filament provider and plugin', function (): void {
    $provider = $this->app->register(TimelineFilamentServiceProvider::class, force: true);
    expect($provider)->toBeInstanceOf(TimelineFilamentServiceProvider::class);

    $plugin = TimelineFilamentPlugin::make();
    $panel = Panel::make()->id('admin')->path('admin');
    $plugin->register($panel);
    $plugin->boot($panel);

    expect($plugin->getId())->toBe('genealogy-timeline-filament')
        ->and($panel->getResources())->toContain(TimelineEventResource::class);
});

it('configures TimelineEventResource form, table, pages, and delegates CRUD actions', function (): void {
    $listPage = new ListTimelineEvents();
    $headerActions = Closure::bind(fn (): array => $this->getHeaderActions(), $listPage, ListTimelineEvents::class)();

    expect($headerActions)->toHaveCount(1)
        ->and($headerActions[0])->toBeInstanceOf(CreateAction::class)
        ->and(array_keys(TimelineEventResource::getPages()))->toBe(['index', 'create', 'edit']);

    $schema = TimelineEventResource::form(Schema::make($listPage));
    expect($schema->getComponents())->not->toBeEmpty();

    $deleted = [];
    $this->app->instance(DeleteTimelineEvent::class, new class($deleted)
    {
        /** @param array<int, Model> $deleted */
        public function __construct(public array &$deleted) {}

        public function execute(Model $record): bool
        {
            $this->deleted[] = $record;

            return true;
        }
    });

    $record = new TimelineEvent(['name' => 'Census 1901']);

    $table = TimelineEventResource::table(Table::make($listPage));
    expect($table->getColumns())->toHaveCount(5);

    $tableDelete = collect($table->getRecordActions())
        ->first(static fn (mixed $action): bool => $action instanceof DeleteAction);
    expect($tableDelete)->toBeInstanceOf(DeleteAction::class);
    $tableDelete->record($record)->call(['record' => $record]);

    $createdPayload = null;
    $this->app->instance(CreateTimelineEventAction::class, new class($createdPayload, $record)
    {
        public function __construct(public mixed &$createdPayload, private readonly Model $record) {}

        /** @param array<string, mixed> $data */
        public function execute(array $data): Model
        {
            $this->createdPayload = $data;

            return $this->record;
        }
    });

    $createPage = new CreateTimelineEvent();
    $created = Closure::bind(
        fn (array $data): Model => $this->handleRecordCreation($data),
        $createPage,
        CreateTimelineEvent::class,
    )(['name' => 'Birth']);

    expect($created)->toBe($record)
        ->and($createdPayload)->toBe(['name' => 'Birth']);

    $updatedPayload = null;
    $this->app->instance(UpdateTimelineEventAction::class, new class($updatedPayload)
    {
        public function __construct(public mixed &$updatedPayload) {}

        /** @param array<string, mixed> $data */
        public function execute(Model $model, array $data): Model
        {
            $this->updatedPayload = [$model, $data];

            return $model;
        }
    });

    $editPage = new EditTimelineEvent();
    $updated = Closure::bind(
        fn (Model $model, array $data): Model => $this->handleRecordUpdate($model, $data),
        $editPage,
        EditTimelineEvent::class,
    )($record, ['name' => 'Updated Event']);

    expect($updated)->toBe($record)
        ->and($updatedPayload)->toBe([$record, ['name' => 'Updated Event']]);

    $editHeaderActions = Closure::bind(fn (): array => $this->getHeaderActions(), $editPage, EditTimelineEvent::class)();
    expect($editHeaderActions)->toHaveCount(1)
        ->and($editHeaderActions[0])->toBeInstanceOf(DeleteAction::class);
    $editHeaderActions[0]->record($record)->call(['record' => $record]);

    expect($deleted)->toHaveCount(2);
});
