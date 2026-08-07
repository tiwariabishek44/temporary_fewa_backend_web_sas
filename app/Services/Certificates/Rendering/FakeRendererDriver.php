<?php

namespace App\Services\Certificates\Rendering;

class FakeRendererDriver implements CertificateRendererDriver
{
    /**
     * @var array<int, array{html: string, options: array<string, mixed>}> 
     */
    public array $renders = [];

    /**
     * @param  array<string, mixed>  $options
     */
    public function render(string $html, array $options = []): string
    {
        $this->renders[] = [
            'html' => $html,
            'options' => $options,
        ];

        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR4nGNgYGD4DwABAgEAffhsiwAAAABJRU5ErkJggg==');
    }

    public function renderPdf(string $html, array $options = []): string
    {
        return '%PDF-1.4 fake';
    }
}
