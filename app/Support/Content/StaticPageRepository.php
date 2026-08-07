<?php

namespace App\Support\Content;

use App\Models\AboutPage;
use App\Models\ContactPage;
use App\Models\PrivacyPolicyPage;
use App\Models\TermsPage;
use App\Support\Media\MediaResolver;

class StaticPageRepository
{
    public static function about(string $locale): ?array
    {
        $page = AboutPage::query()
            ->where('is_published', true)
            ->with([
                'mottos' => fn ($query) => $query->where('is_active', true)->orderBy('order_index'),
                'values' => fn ($query) => $query->where('is_active', true)->orderBy('order_index'),
                'faqs' => fn ($query) => $query->where('is_active', true)->orderBy('order_index'),
            ])
            ->first();

        if (! $page) {
            return null;
        }

        return [
            'banner' => [
                'title' => $page->localized('banner_title', $locale) ?? '',
                'subtitle' => $page->localized('banner_subtitle', $locale) ?? '',
                'image_url' => MediaResolver::url($page->banner_image_path),
            ],
            'story' => [
                'title' => $page->localized('story_title', $locale) ?? '',
                'body' => $page->localized('story_body', $locale) ?? '',
                'image_url' => MediaResolver::url($page->story_image_path),
                'image_alt' => $page->localized('story_image_alt', $locale) ?? '',
            ],
            'mottos' => $page->mottos->map(fn ($motto) => [
                'title' => $motto->localized('title', $locale) ?? '',
                'description' => $motto->localized('description', $locale) ?? '',
            ])->values()->all(),
            'values' => $page->values->map(fn ($value) => [
                'text' => $value->localized('value', $locale) ?? '',
            ])->values()->all(),
            'faqs' => $page->faqs->map(fn ($faq) => [
                'question' => $faq->localized('question', $locale) ?? '',
                'answer' => $faq->localized('answer', $locale) ?? '',
            ])->values()->all(),
        ];
    }

    public static function privacy(string $locale): ?array
    {
        $page = PrivacyPolicyPage::query()
            ->where('is_published', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('order_index')])
            ->first();

        if (! $page) {
            return null;
        }

        return [
            'banner' => [
                'title' => $page->localized('banner_title', $locale) ?? '',
                'subtitle' => $page->localized('banner_subtitle', $locale) ?? '',
                'image_url' => MediaResolver::url($page->banner_image_path),
            ],
            'sections' => $page->sections->map(fn ($section) => [
                'title' => $section->localized('title', $locale) ?? '',
                'body' => $section->localized('body', $locale) ?? '',
            ])->values()->all(),
        ];
    }

    public static function terms(string $locale): ?array
    {
        $page = TermsPage::query()
            ->where('is_published', true)
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('order_index')])
            ->first();

        if (! $page) {
            return null;
        }

        return [
            'banner' => [
                'title' => $page->localized('banner_title', $locale) ?? '',
                'subtitle' => $page->localized('banner_subtitle', $locale) ?? '',
                'image_url' => MediaResolver::url($page->banner_image_path),
            ],
            'sections' => $page->sections->map(fn ($section) => [
                'title' => $section->localized('title', $locale) ?? '',
                'body' => $section->localized('body', $locale) ?? '',
            ])->values()->all(),
        ];
    }

    public static function contact(string $locale): ?array
    {
        $page = ContactPage::query()
            ->where('is_published', true)
            ->with(['details' => fn ($query) => $query->where('is_active', true)->orderBy('order_index')])
            ->first();

        if (! $page) {
            return null;
        }

        return [
            'banner' => [
                'title' => $page->localized('banner_title', $locale) ?? '',
                'subtitle' => $page->localized('banner_subtitle', $locale) ?? '',
                'image_url' => MediaResolver::url($page->banner_image_path),
            ],
            'intro' => [
                'title' => $page->localized('intro_title', $locale) ?? '',
                'body' => $page->localized('intro_body', $locale) ?? '',
            ],
            'details' => $page->details->map(fn ($detail) => [
                'label' => $detail->localized('label', $locale) ?? '',
                'value' => $detail->localized('value', $locale) ?? '',
            ])->values()->all(),
            'form' => [
                'heading' => $page->localized('form_heading', $locale) ?? '',
                'description' => $page->localized('form_description', $locale) ?? '',
                'success_message' => $page->localized('form_success_message', $locale) ?? '',
            ],
            'map' => [
                'latitude' => $page->map_latitude ? (float) $page->map_latitude : null,
                'longitude' => $page->map_longitude ? (float) $page->map_longitude : null,
                'zoom' => $page->map_zoom ?? 15,
            ],
        ];
    }
}
