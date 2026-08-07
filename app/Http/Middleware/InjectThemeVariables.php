<?php

namespace App\Http\Middleware;

use App\Support\Theme\Theme;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class InjectThemeVariables
{
    /**
     * Handle an incoming request.
     *
     * Injects theme colors as CSS variables into the view.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Skip on central domain — theme_settings lives in tenant DBs only.
        if (! tenancy()->initialized) {
            return $response;
        }

        // Only inject for HTML responses
        if ($response instanceof Response && str_contains($response->headers->get('Content-Type', ''), 'text/html')) {
            $content = $response->getContent();

            // Get theme colors from selected palette
            $colors = Theme::colors();

            // Generate CSS variables
            $cssVariables = '<style id="theme-variables">';
            $cssVariables .= ':root {';
            foreach ($colors as $key => $value) {
                $cssVariables .= "--color-{$key}: {$value};";
            }
            $cssVariables .= '}</style>';

            // Inject before closing head tag
            $content = str_replace('</head>', $cssVariables.'</head>', $content);
            $response->setContent($content);
        }

        return $response;
    }
}
