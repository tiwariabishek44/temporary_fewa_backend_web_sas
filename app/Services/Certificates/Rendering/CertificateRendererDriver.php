<?php

namespace App\Services\Certificates\Rendering;

interface CertificateRendererDriver
{
    /**
     * Render the given HTML markup into a PNG binary string.
     *
     * @param  array<string,mixed>  $options
     */
    public function render(string $html, array $options = []): string;

    /**
     * Render the given HTML markup into a PDF binary string.
     * Drivers that don't support PDF should throw RuntimeException.
     *
     * @param  array<string,mixed>  $options
     */
    public function renderPdf(string $html, array $options = []): string;
}
