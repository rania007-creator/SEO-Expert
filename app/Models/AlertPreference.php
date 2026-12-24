<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A user's notification choice for one alert type in one project (Module 11). Type '*' is the user's default for the project and carries the
 * daily-digest choice. No row = the defaults in AlertPreferences.
 *
 * @property int $id
 * @property int $user_id
 * @property int $project_id
 * @property string $type
 * @property bool $email_enabled
 * @property bool $in_app_enabled
 * @property bool $digest
 */
class AlertPreference extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['email_enabled' => 'boolean', 'in_app_enabled' => 'boolean', 'digest' => 'boolean'];
    }
}
