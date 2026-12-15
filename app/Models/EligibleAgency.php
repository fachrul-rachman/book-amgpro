<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An agency allowed to register for free. The code is the identity (changing it means delete + create).
 * Not a foreign-key target: bookings keep their own snapshot of name and level.
 *
 * @property string $agency_code
 * @property string $full_name
 * @property string $level
 * @property string $memorial_director_name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['agency_code', 'full_name', 'level', 'memorial_director_name'])]
class EligibleAgency extends Model
{
    protected $table = 'eligible_agencies';

    protected $primaryKey = 'agency_code';

    public $incrementing = false;

    protected $keyType = 'string';
}
