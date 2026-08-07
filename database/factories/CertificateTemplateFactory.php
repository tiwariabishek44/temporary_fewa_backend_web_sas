<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\CertificateTemplate>
 */
class CertificateTemplateFactory extends Factory
{
    public function definition(): array
    {
        $name = 'Cert '.Str::random(6);

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'is_default' => false,
            'width' => 1200,
            'height' => 1600,
            'header_config' => null,
            'title_config' => null,
            'body_config' => null,
            'footer_config' => null,
            'options_json' => null,
        ];
    }
}
