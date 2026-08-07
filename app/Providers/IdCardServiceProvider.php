<?php

namespace App\Providers;

use App\Services\IdCards\Renderer;
use Illuminate\Support\ServiceProvider;

class IdCardServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            \App\Services\IdCards\Rendering\IdCardRendererDriver::class,
            function ($app) {
                $driver = config('id-cards.renderer.driver', 'imagick');

                return match ($driver) {
                    'fake'    => new \App\Services\IdCards\Rendering\FakeIdCardDriver(),
                    'imagick' => new \App\Services\IdCards\Rendering\ImagickIdCardDriver(
                        deviceScaleFactor: (int) config('id-cards.renderer.imagick.device_scale_factor', 2),
                    ),
                    default   => throw new \RuntimeException("Unknown ID card renderer: {$driver}"),
                };
            }
        );

        $this->app->singleton(Renderer::class, function ($app) {
            return new Renderer(
                $app->make(\App\Services\IdCards\Rendering\IdCardRendererDriver::class),
                $app->make('filesystem')
            );
        });
    }
}
