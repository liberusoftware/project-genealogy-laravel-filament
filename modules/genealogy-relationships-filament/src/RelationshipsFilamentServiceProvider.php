<?php

declare(strict_types=1);

namespace Liberu\Genealogy\Relationships\Filament;

use Illuminate\Support\ServiceProvider;

final class RelationshipsFilamentServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'genealogy-relationships-filament');
    }
}
