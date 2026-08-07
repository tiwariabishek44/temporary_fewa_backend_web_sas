<?php

namespace App\Support\Tenancy;

class TenantPaths
{
    public static function brandingLogo(): string    { return 'branding/logo.png'; }
    public static function brandingFavicon(): string { return 'branding/favicon.ico'; }
    public static function brandingPwa192(): string  { return 'branding/pwa-192.png'; }
    public static function brandingPwa512(): string  { return 'branding/pwa-512.png'; }

    public static function memberPhoto(int|string $memberId): string
    {
        return "members/{$memberId}/photo.jpg";
    }

    public static function newsCover(int|string $newsId): string
    {
        return "news/{$newsId}/cover.jpg";
    }

    public static function certificate(int|string $certId): string
    {
        return "certificates/{$certId}.pdf";
    }

    public static function document(string $modelClass, int|string $modelId, string $filename): string
    {
        $base = class_basename($modelClass);
        return "documents/{$base}/{$modelId}/{$filename}";
    }

    public static function import(string $filename): string
    {
        return "imports/{$filename}";
    }

    public static function export(string $filename): string
    {
        return "exports/{$filename}";
    }
}
