<?php

declare(strict_types=1);

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Liberu\Genealogy\GenealogyCore\TeamContext;
use Liberu\Genealogy\Relationships\Actions\CreateRelationship as CreateRelationshipAction;
use Liberu\Genealogy\Relationships\Actions\DeleteRelationship;
use Liberu\Genealogy\Relationships\Actions\UpdateRelationship as UpdateRelationshipAction;
use Liberu\Genealogy\Relationships\Filament\Pages\RelationshipCalculator;
use Liberu\Genealogy\Relationships\Filament\RelationshipsFilamentPlugin;
use Liberu\Genealogy\Relationships\Filament\RelationshipsFilamentServiceProvider;
use Liberu\Genealogy\Relationships\Filament\Resources\RelationshipResource;
use Liberu\Genealogy\Relationships\Filament\Resources\RelationshipResource\Pages\CreateRelationship;
use Liberu\Genealogy\Relationships\Filament\Resources\RelationshipResource\Pages\EditRelationship;
use Liberu\Genealogy\Relationships\Filament\Resources\RelationshipResource\Pages\ListRelationships;
use Liberu\Genealogy\Relationships\Models\Relationship;
use Livewire\Livewire;

it('registers the relationships filament provider, views, and plugin', function (): void {
    $provider = $this->app->register(RelationshipsFilamentServiceProvider::class, force: true);
    expect($provider)->toBeInstanceOf(RelationshipsFilamentServiceProvider::class)
        ->and(View::exists('genealogy-relationships-filament::relationship-calculator'))->toBeTrue();

    $plugin = RelationshipsFilamentPlugin::make();
    $panel = Panel::make()->id('test')->path('test');
    $plugin->register($panel);
    $plugin->boot($panel);

    expect($plugin->getId())->toBe('genealogy-relationships-filament')
        ->and($panel->getResources())->toContain(RelationshipResource::class)
        ->and($panel->getPages())->toContain(RelationshipCalculator::class);
});

it('configures RelationshipResource form, table, pages, and delegates CRUD actions', function (): void {
    $listPage = new ListRelationships();
    $headerActions = Closure::bind(fn (): array => $this->getHeaderActions(), $listPage, ListRelationships::class)();

    expect($headerActions)->toHaveCount(1)
        ->and($headerActions[0])->toBeInstanceOf(CreateAction::class)
        ->and(array_keys(RelationshipResource::getPages()))->toBe(['index', 'create', 'edit']);

    $schema = RelationshipResource::form(Schema::make($listPage));
    expect($schema->getComponents())->not->toBeEmpty();

    $deleted = [];
    $this->app->instance(DeleteRelationship::class, new class($deleted)
    {
        /** @param array<int, Model> $deleted */
        public function __construct(public array &$deleted) {}

        public function execute(Model $record): bool
        {
            $this->deleted[] = $record;

            return true;
        }
    });

    $record = new Relationship(['type' => 'parent', 'confidence' => 100]);

    $table = RelationshipResource::table(Table::make($listPage));
    expect($table->getColumns())->toHaveCount(5);

    $tableDelete = collect($table->getRecordActions())
        ->first(static fn (mixed $action): bool => $action instanceof DeleteAction);
    expect($tableDelete)->toBeInstanceOf(DeleteAction::class);
    $tableDelete->record($record)->call(['record' => $record]);

    $createdPayload = null;
    $this->app->instance(CreateRelationshipAction::class, new class($createdPayload, $record)
    {
        public function __construct(public mixed &$createdPayload, private readonly Model $record) {}

        /** @param array<string, mixed> $data */
        public function execute(array $data): Model
        {
            $this->createdPayload = $data;

            return $this->record;
        }
    });

    $createPage = new CreateRelationship();
    $created = Closure::bind(
        fn (array $data): Model => $this->handleRecordCreation($data),
        $createPage,
        CreateRelationship::class,
    )(['type' => 'parent']);

    expect($created)->toBe($record)
        ->and($createdPayload)->toBe(['type' => 'parent']);

    $updatedPayload = null;
    $this->app->instance(UpdateRelationshipAction::class, new class($updatedPayload)
    {
        public function __construct(public mixed &$updatedPayload) {}

        /** @param array<string, mixed> $data */
        public function execute(Model $model, array $data): Model
        {
            $this->updatedPayload = [$model, $data];

            return $model;
        }
    });

    $editPage = new EditRelationship();
    $updated = Closure::bind(
        fn (Model $model, array $data): Model => $this->handleRecordUpdate($model, $data),
        $editPage,
        EditRelationship::class,
    )($record, ['confidence' => 80]);

    expect($updated)->toBe($record)
        ->and($updatedPayload)->toBe([$record, ['confidence' => 80]]);

    $editHeaderActions = Closure::bind(fn (): array => $this->getHeaderActions(), $editPage, EditRelationship::class)();
    expect($editHeaderActions)->toHaveCount(1)
        ->and($editHeaderActions[0])->toBeInstanceOf(DeleteAction::class);
    $editHeaderActions[0]->record($record)->call(['record' => $record]);

    expect($deleted)->toHaveCount(2);
});

it('calculates a relationship between two people on the RelationshipCalculator page', function (): void {
    SchemaFacade::dropIfExists('genealogy_relationships');
    SchemaFacade::dropIfExists('genealogy_people');

    SchemaFacade::create('genealogy_people', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('team_id');
        $table->string('sex')->nullable();
        $table->softDeletes();
        $table->timestamps();
    });

    SchemaFacade::create('genealogy_relationships', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('team_id');
        $table->uuid('person_id');
        $table->uuid('related_person_id');
        $table->string('type');
        $table->unsignedInteger('confidence')->default(100);
        $table->json('metadata')->nullable();
        $table->timestamps();
    });

    $this->app->singleton(TeamContext::class);
    $this->app->make(TeamContext::class)->set('team-1');

    $firstId = (string) Str::uuid();
    $secondId = (string) Str::uuid();

    Livewire::test(RelationshipCalculator::class)
        ->set('firstPersonId', $firstId)
        ->set('secondPersonId', $secondId)
        ->call('calculate')
        ->assertHasNoErrors()
        ->assertSet('result.relationship', 'no traceable relationship');
});
