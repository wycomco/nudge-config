<?php

namespace App\Support;

use App\Support\SofaSyncContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Spatie\Activitylog\Actions\LogActivityAction as BaseLogActivityAction;

/**
 * Adds where a change came from (IP address and user agent, or "console")
 * to every audit log entry, and marks changes made by the SOFA sync.
 * Registered in config/activitylog.php.
 */
class LogActivityAction extends BaseLogActivityAction
{
    protected function beforeActivityLogged(Model $activity): void
    {
        parent::beforeActivityLogged($activity);

        $origin = app()->runningInConsole() && ! app()->runningUnitTests()
            ? ['source' => 'console']
            : [
                'ip' => request()->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 255, ''),
            ];

        if (SofaSyncContext::isRunning()) {
            $origin['via'] = 'SOFA sync';
        }

        $activity->properties = collect($activity->properties)->merge($origin);
    }
}
