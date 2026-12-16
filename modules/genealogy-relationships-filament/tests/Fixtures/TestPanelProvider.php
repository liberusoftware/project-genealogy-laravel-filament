<?php

declare(strict_types=1);

namespace Liberu\Genealogy\Relationships\Filament\Tests\Fixtures;

use Filament\Panel;
use Filament\PanelProvider;
use Liberu\Genealogy\Relationships\Filament\RelationshipsFilamentPlugin;

final class TestPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->plugins([RelationshipsFilamentPlugin::make()]);
    }
}
