<?php

declare(strict_types=1);

namespace Liberu\Genealogy\People\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Liberu\Genealogy\GenealogyCore\Concerns\BelongsToTeam;

final class PersonLifeEvent extends Model
{
    use BelongsToTeam;
    use HasUuids;

    protected $table = 'genealogy_person_life_events';

    protected $fillable = ['team_id', 'person_id', 'type', 'date', 'place', 'place_id', 'description', 'metadata'];

    protected function casts(): array
    {
        return ['date' => 'date', 'metadata' => 'array'];
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class);
    }

    public function placeRecord(): BelongsTo
    {
        return $this->belongsTo(\Liberu\Genealogy\Places\Models\Place::class, 'place_id');
    }
}
