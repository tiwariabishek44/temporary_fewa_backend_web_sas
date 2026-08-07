<?php

namespace Tests\Feature\I18n;

use App\Support\I18n\HasTranslatableJson;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\RefreshTwoDatabases as RefreshDatabase;
use Tests\TestCase;

/**
 * BUG 2 regression — a model that uses `$guarded` (allow-list OFF) must keep
 * mass-assigning its NON-translatable columns after adopting the trait.
 *
 * The defect: `HasTranslatableJson::initialize…()` unconditionally called
 * `mergeFillable($bases)`. On a `$guarded` model `$fillable` starts empty, so
 * that append flipped the model into fillable/allow-list mode and SILENTLY
 * dropped mass-assignment of every other column (`slug`, `publish_status`, …):
 * `create()` would persist only the JSON bases. The audit found the forms-batch
 * had worked around this by converting 4 models to explicit `$fillable`; the
 * real fix is in the trait, which now leaves `$fillable` untouched for guarded
 * models.
 *
 * The per-table suites all use explicit-`$fillable` models, so they could not
 * catch this — this test drives a purpose-built `$guarded` model (on a real
 * converted table) through the trait.
 */
class GuardedModelMassAssignmentTest extends TestCase
{
    use RefreshDatabase;
    use RequiresIsolatedI18nDatabase;

    protected function setUp(): void
    {
        $this->guardIsolatedI18nDatabase();
        parent::setUp();
    }

    public function test_guarded_model_mass_assigns_all_columns_through_the_trait(): void
    {
        // Sanity: the model is genuinely in $guarded (allow-list OFF) mode —
        // the trait must NOT have flipped it into fillable mode.
        $model = new GuardedNewsTestModel;
        $this->assertSame([], $model->getFillable(), 'model must stay in guarded mode');

        $created = GuardedNewsTestModel::create([
            'title' => ['en' => 'Guarded Title', 'ne' => 'गार्डेड'],
            'summary' => ['en' => 'S'],
            'body' => ['en' => 'B'],
            // Non-translatable columns that were silently dropped pre-fix:
            'slug' => 'guarded-mass-assign',
            'publish_status' => 'published',
            'is_featured' => true,
        ]);

        // Read back from the DB (bypassing the model) to prove they persisted.
        $row = DB::selectOne(
            'SELECT slug, publish_status, is_featured, title_en, title_ne
             FROM news WHERE id = ?',
            [$created->id]
        );

        // The JSON bases persisted...
        $this->assertSame('Guarded Title', $row->title_en);
        $this->assertSame('गार्डेड', $row->title_ne);
        // ...AND every non-translatable column persisted (the actual bug).
        $this->assertSame('guarded-mass-assign', $row->slug);
        $this->assertSame('published', $row->publish_status);
        $this->assertSame(1, (int) $row->is_featured);
    }
}

/**
 * A `$guarded` model (allow-list OFF) on the real converted `news` table.
 * Mirrors the shape the forms-batch models had BEFORE they were worked around
 * to explicit `$fillable`.
 */
class GuardedNewsTestModel extends Model
{
    use HasTranslatableJson;

    protected $table = 'news';

    public $timestamps = true;

    /** Allow-list OFF: nothing guarded → every column is mass-assignable. */
    protected $guarded = [];

    /** @var array<int, string> */
    protected array $translatable = ['title', 'summary', 'body'];

    /** @var array<int, string> */
    protected array $translatableNotNull = ['title'];
}
