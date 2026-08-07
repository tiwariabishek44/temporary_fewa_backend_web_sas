<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class CertificateServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(
            \App\Services\Certificates\Rendering\CertificateRendererDriver::class,
            function ($app) {
                $driver = config('certificates.renderer.driver', 'snappy');

                return match ($driver) {
                    'fake'   => new \App\Services\Certificates\Rendering\FakeRendererDriver(),
                    'snappy' => new \App\Services\Certificates\Rendering\SnappyRendererDriver(
                        pdf: $app->make(\Barryvdh\Snappy\PdfWrapper::class),
                        deviceScaleFactor: (int) config('certificates.renderer.snappy.device_scale_factor', 2),
                    ),
                    default  => throw new \RuntimeException("Unknown certificate renderer: {$driver}"),
                };
            }
        );
    }
}
