<?php

namespace App\Support\Environment;

use Illuminate\Filesystem\Filesystem;

class EnvWriter
{
    public function __construct(
        private readonly Filesystem $files,
        private ?string $path = null,
    ) {}

    public function setPath(?string $path): self
    {
        $this->path = $path;

        return $this;
    }

    public function write(array $values): void
    {
        $path = $this->path ?? app()->environmentFilePath();

        if (! $this->files->exists($path)) {
            $this->files->put($path, '');
        }

        $contents = $this->files->get($path);

        foreach ($values as $key => $value) {
            $line = $this->formatLine($key, $value);

            $pattern = '/^'.preg_quote($key, '/').'=.*/m';

            if (preg_match($pattern, $contents)) {
                $contents = preg_replace($pattern, $line, $contents);
            } else {
                $contents = rtrim($contents).PHP_EOL.$line.PHP_EOL;
            }
        }

        $this->files->put($path, rtrim($contents).PHP_EOL);
    }

    private function formatLine(string $key, mixed $value): string
    {
        return sprintf('%s=%s', $key, $this->formatValue($value));
    }

    private function formatValue(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_null($value)) {
            return '';
        }

        $stringValue = (string) $value;

        if ($stringValue === '') {
            return '';
        }

        if (preg_match('/\s|#|=|"/', $stringValue)) {
            return '"'.str_replace('"', '\\"', $stringValue).'"';
        }

        return $stringValue;
    }
}
