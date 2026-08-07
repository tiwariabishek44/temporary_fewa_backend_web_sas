<?php

namespace App\Services\IdCards\Rendering;

interface IdCardRendererDriver
{
    /**
     * Render the given SVG markup into a PNG binary string.
     *
     * @param  array<string,mixed>  $options  Keys: width, height (target PNG size in px)
     */
    public function render(string $svg, array $options = []): string;
}
