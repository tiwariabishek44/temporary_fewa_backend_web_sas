<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Models\LandingPage;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;

/**
 * Renders CMS-managed marketing content. Each method maps to a fixed slug
 * that the superadmin CMS keeps editable; if the slug isn't published yet
 * the request renders the marketing-themed 404 page rather than the global
 * tenant-scoped error layout.
 */
class ContentController extends Controller
{
    public function about(): Responsable|Response
    {
        return $this->render('about', 'About FewaOMS');
    }

    public function terms(): Responsable|Response
    {
        return $this->render('terms', 'Terms of service');
    }

    public function privacy(): Responsable|Response
    {
        return $this->render('privacy', 'Privacy policy');
    }

    protected function render(string $slug, string $fallbackTitle): Response
    {
        $page = LandingPage::findPublishedBySlug($slug);

        if ($page === null) {
            return response()->view('marketing.errors.404', [], 404);
        }

        return response()->view('marketing.content.show', [
            'page' => $page,
            'fallbackTitle' => $fallbackTitle,
        ]);
    }
}
