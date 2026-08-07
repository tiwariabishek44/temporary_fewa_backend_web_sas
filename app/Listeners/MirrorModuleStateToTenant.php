<?php

namespace App\Listeners;

use App\Events\ModuleStateChanged;
use App\Models\AppSetting;
use App\Support\Settings\Settings;

class MirrorModuleStateToTenant
{
    public function handle(ModuleStateChanged $event): void
    {
        $event->tenant->run(function () use ($event) {
            AppSetting::updateOrCreate(
                ['key' => "modules.{$event->moduleKey}"],
                ['value_bool' => $event->isInstalled]
            );
            Settings::flushCache();
        });
    }
}
