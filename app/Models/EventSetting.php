<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Singleton row (id = 1), created empty by the migration.
 *
 * @property int $id
 * @property string|null $event_name
 * @property string|null $banner_object_key
 * @property string|null $bank_name
 * @property string|null $bank_account_number
 * @property string|null $bank_account_holder
 * @property Carbon|null $updated_at
 */
#[Fillable(['event_name', 'banner_object_key', 'bank_name', 'bank_account_number', 'bank_account_holder'])]
class EventSetting extends Model
{
    public $incrementing = false;

    public static function current(): self
    {
        return static::query()->findOrFail(1);
    }

    /** Event name and complete bank details: required before a paid phase can be scheduled. */
    public function isCompleteForPaidPhase(): bool
    {
        foreach ([$this->event_name, $this->bank_name, $this->bank_account_number, $this->bank_account_holder] as $value) {
            if (blank($value)) {
                return false;
            }
        }

        return true;
    }
}
