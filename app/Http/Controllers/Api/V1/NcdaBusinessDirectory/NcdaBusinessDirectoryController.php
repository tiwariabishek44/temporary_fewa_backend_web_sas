<?php

namespace App\Http\Controllers\Api\V1\NcdaBusinessDirectory;

use App\Http\Controllers\Controller;
use App\Http\Resources\NcdaBusinessFieldDefinitionResource;
use App\Http\Resources\NcdaBusinessListingResource;
use App\Models\AppSetting;
use App\Models\NcdaBusinessCategory;
use App\Models\NcdaBusinessListing;
use App\Models\NcdaBusinessListingFieldDefinition;
use App\Support\Api\ApiResponse;
use App\Support\I18n\ApiLocale;
use App\Support\Visibility\AudienceScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Public-facing API for the NCDA Business Directory module (fork of
 * BusinessDirectoryController).
 *
 * Mirrors the anonymous web page at [Index.php](app/Livewire/Public/NcdaBusinessDirectory/Index.php).
 * The `ncda_business_directory.public_enabled` kill switch is honoured —
 * when disabled the endpoints respond 404 to match the web behaviour.
 *
 * All routes here are wrapped in `module:ncda_business_directory` middleware
 * upstream in [tenant-api.php](routes/tenant-api.php), so an unenrolled
 * tenant gets 404 before this controller is ever hit.
 */
class NcdaBusinessDirectoryController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $pageSize = (int) $request->integer('page_size', 20);
        $pageSize = max(5, min($pageSize, 50));
        $search = trim((string) $request->query('search', ''));
        $provinceId = $request->integer('province_id') ?: null;
        $districtId = $request->integer('district_id') ?: null;
        $localLevelId = $request->integer('local_level_id') ?: null;
        $categoryId = $this->resolveCategoryId($request);

        $query = NcdaBusinessListing::active()
            ->with(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        // These routes are registered in the public group (no `auth:sanctum`),
        // so `$request->user()` resolves against the default `web` guard and
        // returns null even when a valid Bearer token is sent. The mobile
        // app authenticates with Sanctum tokens, so resolve explicitly via
        // that guard for the audience-scope gate to work.
        AudienceScope::applyToQuery($query, 'ncda_business_directory', $request->user('sanctum'));

        if ($search !== '') {
            $query->where('business_name', 'like', '%'.$search.'%');
        }
        if ($provinceId) {
            $query->where('province_id', $provinceId);
        }
        if ($districtId) {
            $query->where('district_id', $districtId);
        }
        if ($localLevelId) {
            $query->where('local_level_id', $localLevelId);
        }
        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $paginator = $query->orderByDesc('approved_at')->paginate($pageSize);

        return ApiResponse::success(
            ['items' => NcdaBusinessListingResource::collection($paginator)->resolve($request)],
            [
                'page' => $paginator->currentPage(),
                'page_size' => $paginator->perPage(),
                'total' => $paginator->total(),
                'total_pages' => $paginator->lastPage(),
            ],
        );
    }

    public function show(Request $request, NcdaBusinessListing $ncdaBusinessListing): JsonResponse
    {
        $this->ensurePublicEnabled();

        // See note in index(): public-group route → must resolve via Sanctum
        // explicitly, otherwise Bearer tokens are ignored and every caller
        // looks like a guest.
        abort_if(
            ! AudienceScope::userCanSee($request->user('sanctum'), 'ncda_business_directory'),
            403,
            'BUSINESS_DIRECTORY_MEMBERS_ONLY'
        );

        if (! $ncdaBusinessListing->isActive()) {
            return ApiResponse::error('NOT_FOUND', __('Business listing not found.'), status: 404);
        }

        $ncdaBusinessListing->load(['province', 'district', 'localLevel', 'category', 'fieldValues.definition']);

        return ApiResponse::success(
            ['listing' => (new NcdaBusinessListingResource($ncdaBusinessListing))->resolve($request)],
        );
    }

    public function fields(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $definitions = NcdaBusinessListingFieldDefinition::query()
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return ApiResponse::success(
            ['items' => NcdaBusinessFieldDefinitionResource::collection($definitions)->resolve($request)],
            ['count' => $definitions->count()],
        );
    }

    public function categories(Request $request): JsonResponse
    {
        $this->ensurePublicEnabled();

        $locale = ApiLocale::resolve($request);

        $categories = NcdaBusinessCategory::query()
            ->where('is_active', true)
            ->orderBy('name_en')
            ->get();

        return ApiResponse::success(
            ['items' => $categories->map(fn (NcdaBusinessCategory $c) => [
                'id' => $c->id,
                'name' => $locale === 'ne' && $c->name_ne ? $c->name_ne : $c->name_en,
                'slug' => $c->slug,
            ])->all()],
            ['count' => $categories->count()],
        );
    }

    /**
     * Resolve the category filter, accepting EITHER a slug (`?category=retail`)
     * or a numeric id (`?category=7`, or the legacy `?category_id=7`).
     *
     * Slug is the preferred key per the standing project decision — ids are
     * per-tenant and forced mobile to hard-code them. Dual-accept is the
     * transition path; `category_id` stays valid so shipped clients keep
     * working.
     *
     * An UNKNOWN slug/id is a 422, never a silent no-op. Silently ignoring an
     * unrecognised filter is the exact bug that made mobile hard-code numeric
     * ids in the first place: the backend accepted a slug, dropped it, and
     * returned the unfiltered list, which looks like a working filter that
     * matches everything.
     *
     * @throws ValidationException
     */
    private function resolveCategoryId(Request $request): ?int
    {
        $raw = $request->query('category') ?? $request->query('category_id');

        if ($raw === null || $raw === '') {
            return null;
        }

        $raw = (string) $raw;

        $category = ctype_digit($raw)
            ? NcdaBusinessCategory::query()->find((int) $raw)
            : NcdaBusinessCategory::query()->where('slug', $raw)->first();

        if ($category === null) {
            throw ValidationException::withMessages([
                'category' => __('Unknown category filter: :value', ['value' => $raw]),
            ]);
        }

        return (int) $category->id;
    }

    /**
     * Honours the public kill switch from `app_settings.ncda_business_directory`.
     * The web page aborts 404; the API mirrors that for parity.
     */
    private function ensurePublicEnabled(): void
    {
        $settings = (array) (AppSetting::query()->where('key', 'ncda_business_directory')->first()?->value_json ?? []);
        if (array_key_exists('public_enabled', $settings) && $settings['public_enabled'] === false) {
            abort(404);
        }
    }
}
