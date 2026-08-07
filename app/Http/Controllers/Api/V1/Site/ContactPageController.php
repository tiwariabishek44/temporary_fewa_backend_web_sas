<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Http\Controllers\Api\V1\Site\Concerns\StaticPageHelpers;
use App\Http\Controllers\Controller;
use App\Support\Api\ApiResponse;
use App\Support\Content\StaticPageRepository;
use Illuminate\Http\JsonResponse;

class ContactPageController extends Controller
{
    use StaticPageHelpers;

    public function __invoke(): JsonResponse
    {
        $locale = $this->resolveLocale();

        $data = StaticPageRepository::contact($locale);

        if (! $data) {
            return ApiResponse::error('NOT_FOUND', __('Content not available.'), [], 404);
        }

        $data['form']['success_message'] = $data['form']['success_message'] ?: trans('cms.contact.api_thank_you', [], $locale);
        $data['form']['fields'] = $this->formFields($locale);
        $data['form']['endpoint'] = route('api.v1.site.contact.message');
        $hasCoordinates = filled($data['map']['latitude']) && filled($data['map']['longitude']);
        $zoom = $data['map']['zoom'] ?? 15;

        $data['map']['is_enabled'] = $hasCoordinates;
        $data['map']['embed_url'] = $hasCoordinates
            ? sprintf(
                'https://www.google.com/maps?q=%s,%s&z=%s&output=embed',
                $data['map']['latitude'],
                $data['map']['longitude'],
                $zoom
            )
            : null;

        return ApiResponse::success($data, ['page' => 'contact']);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function formFields(string $locale): array
    {
        return [
            [
                'name' => 'name',
                'label' => trans('cms.contact.form_fields.name', [], $locale),
                'type' => 'text',
                'required' => true,
            ],
            [
                'name' => 'email',
                'label' => trans('cms.contact.form_fields.email', [], $locale),
                'type' => 'email',
                'required' => true,
            ],
            [
                'name' => 'message',
                'label' => trans('cms.contact.form_fields.message', [], $locale),
                'type' => 'textarea',
                'required' => true,
                'rows' => 4,
            ],
        ];
    }
}
