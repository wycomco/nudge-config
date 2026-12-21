<?php

namespace App\Models\Concerns;

use App\Enums\DataSource;
use App\Support\SofaSyncContext;
use Illuminate\Support\Facades\Auth;

/**
 * Marks a row as `manual` when a signed-in admin saves it, so the SOFA sync
 * leaves it alone. Writes of the sync itself (SofaSyncContext) keep the source
 * the sync sets, even when an admin started the run in the panel.
 */
trait HasDataSource
{
    public static function bootHasDataSource(): void
    {
        static::saving(function (self $model) {
            if (! SofaSyncContext::isRunning() && Auth::check()) {
                $model->source = DataSource::Manual;
            }
        });
    }

    public function initializeHasDataSource(): void
    {
        $this->mergeCasts(['source' => DataSource::class]);
    }

    public function isManual(): bool
    {
        return $this->source === DataSource::Manual;
    }
}
