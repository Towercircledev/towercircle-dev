<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A place found by the sweep. Remembered so the same place is never paid for twice. */
class VeenixSweepPlace extends Model
{
    protected $table = 'vx_sweep_places';

    protected $guarded = ['id'];

    protected $casts = ['details' => 'array'];
}
