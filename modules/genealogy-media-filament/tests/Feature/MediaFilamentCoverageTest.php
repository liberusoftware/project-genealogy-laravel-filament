<?php

declare(strict_types=1);

use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Panel;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Liberu\Genealogy\Media\Actions\CreateMediaAsset as CreateMediaAssetAction;
use Liberu\Genealogy\Media\Actions\DeleteMediaAsset;
use Liberu\Genealogy\Media\Actions\StoreMediaUpload;
use Liberu\Genealogy\Media\Actions\UpdateMediaAsset;
use Liberu\Genealogy\Media\Filament\MediaFilamentPlugin;
use Liberu\Genealogy\Media\Filament\MediaFilamentServiceProvider;
use Liberu\Genealogy\Media\Filament\Resources\MediaAssetResource;
use Liberu\Genealogy\Media\Filament\Resources\MediaAssetResource\Pages\CreateMediaAsset;
use Liberu\Genealogy\Media\Filament\Resources\MediaAssetResource\Pages\EditMediaAsset;
use Liberu\Genealogy\Media\Filament\Resources\MediaAssetResource\Pages\ListMediaAssets;
use Liberu\Genealogy\Media\Models\MediaAsset;

it('registers the media filament provider and plugin', function (): void {
    $provider = $this->app->register(MediaFilamentServiceProvider::class, force: true);
    expect($provider)->toBeInstanceOf(MediaFilamentServiceProvider::class);

    $plugin = MediaFilamentPlugin::make();
    $panel = Panel::make()->id('admin')->path('admin');
    $plugin->register($panel);
    $plugin->boot($panel);

    expect($plugin->getId())->toBe('genealogy-media-filament')
        ->and($panel->getResources())->toContain(MediaAssetResource::class);
});

it('configures MediaAssetResource form, table, pages, and delegates CRUD actions', function (): void {
    $listPage = new ListMediaAssets();
    $headerActions = Closure::bind(fn (): array => $this->getHeaderActions(), $listPage, ListMediaAssets::class)();

    expect($headerActions)->toHaveCount(1)
        ->and($headerActions[0])->toBeInstanceOf(CreateAction::class)
        ->and(array_keys(MediaAssetResource::getPages()))->toBe(['index', 'create', 'edit']);

    $schema = MediaAssetResource::form(Schema::make($listPage));
    expect($schema->getComponents())->not->toBeEmpty();

    $deleted = [];
    $this->app->instance(DeleteMediaAsset::class, new class($deleted)
    {
        /** @param array<int, Model> $deleted */
        public function __construct(public array &$deleted) {}

        public function execute(Model $record): bool
        {
            $this->deleted[] = $record;

            return true;
        }
    });

    $record = new MediaAsset(['name' => 'Census Scan']);

    $table = MediaAssetResource::table(Table::make($listPage));
    expect($table->getColumns())->toHaveCount(6);

    $tableDelete = collect($table->getRecordActions())
        ->first(static fn (mixed $action): bool => $action instanceof DeleteAction);
    expect($tableDelete)->toBeInstanceOf(DeleteAction::class);
    $tableDelete->record($record)->call(['record' => $record]);

    $uploaded = null;
    $this->app->instance(StoreMediaUpload::class, new class($uploaded, $record)
    {
        public function __construct(public mixed &$uploaded, private readonly Model $record) {}

        /** @param array<string, mixed> $data */
        public function execute(UploadedFile $file, array $data): Model
        {
            $this->uploaded = [$file, $data];

            return $this->record;
        }
    });

    $createdPayload = null;
    $this->app->instance(CreateMediaAssetAction::class, new class($createdPayload, $record)
    {
        public function __construct(public mixed &$createdPayload, private readonly Model $record) {}

        /** @param array<string, mixed> $data */
        public function execute(array $data): Model
        {
            $this->createdPayload = $data;

            return $this->record;
        }
    });

    $createPage = new CreateMediaAsset();
    $file = UploadedFile::fake()->create('photo.jpg', 10);

    $fromUpload = Closure::bind(
        fn (array $data): Model => $this->handleRecordCreation($data),
        $createPage,
        CreateMediaAsset::class,
    )(['upload' => $file, 'name' => 'Uploaded Photo']);

    expect($fromUpload)->toBe($record)
        ->and($uploaded)->toBe([$file, ['name' => 'Uploaded Photo']]);

    $fromData = Closure::bind(
        fn (array $data): Model => $this->handleRecordCreation($data),
        $createPage,
        CreateMediaAsset::class,
    )(['name' => 'Direct Asset']);

    expect($fromData)->toBe($record)
        ->and($createdPayload)->toBe(['name' => 'Direct Asset']);

    $updatedPayload = null;
    $this->app->instance(UpdateMediaAsset::class, new class($updatedPayload)
    {
        public function __construct(public mixed &$updatedPayload) {}

        /** @param array<string, mixed> $data */
        public function execute(Model $model, array $data): Model
        {
            $this->updatedPayload = [$model, $data];

            return $model;
        }
    });

    $editPage = new EditMediaAsset();
    $updated = Closure::bind(
        fn (Model $model, array $data): Model => $this->handleRecordUpdate($model, $data),
        $editPage,
        EditMediaAsset::class,
    )($record, ['name' => 'Updated Asset']);

    expect($updated)->toBe($record)
        ->and($updatedPayload)->toBe([$record, ['name' => 'Updated Asset']]);

    $editHeaderActions = Closure::bind(fn (): array => $this->getHeaderActions(), $editPage, EditMediaAsset::class)();
    expect($editHeaderActions)->toHaveCount(1)
        ->and($editHeaderActions[0])->toBeInstanceOf(DeleteAction::class);
    $editHeaderActions[0]->record($record)->call(['record' => $record]);

    expect($deleted)->toHaveCount(2);
});
