<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Drop the four legacy "store" fields from `users` and `membership_requests`.
 *
 * History: these shipped as `store_name`/`store_address`/`store_lat`/`store_lng`
 * for a liquor-dealer tenant, were renamed to `user_*` by
 * `2026_04_02_160000_rename_store_columns_to_user_on_users_and_membership_requests`,
 * and have since been half-generic, half-store — a required "Store/Business Name"
 * that blocks political-party and cooperative applicants from registering at all.
 * The product decision is to remove them outright.
 *
 * ## This migration is DESTRUCTIVE but RECOVERABLE.
 *
 * Nothing is dropped before it is copied. `up()` runs in four phases, in order:
 *
 *   1. BACK UP  — four side tables, left in place permanently:
 *        - `user_store_fields_backup`               (every users row)
 *        - `membership_request_store_fields_backup` (every membership_requests row)
 *        - `store_removal_idcard_backup`            (pre-rewrite options_json)
 *        - `store_removal_regfield_backup`          (pre-change registration_fields rows)
 *      Every row of the two live tables is copied, not just the populated ones,
 *      so `down()` restores the columns byte-for-byte rather than approximately.
 *
 *   2. PRESERVE THE ID CARD — see below.
 *
 *   3. RETIRE THE REGISTRATION FIELDS — deactivate the `user_name`/`user_address`
 *      `registration_fields` rows (same treatment the legacy `phone` field got in
 *      `2026_05_10_150000_deactivate_legacy_phone_registration_field`). Rows and
 *      their historical `membership_request_field_values` are kept, so no answer a
 *      member ever gave is destroyed — the field simply stops being collected.
 *
 *   4. DROP the eight columns.
 *
 * `down()` reverses all four phases, restoring the column DATA from the backup
 * tables — not merely re-creating empty columns. The backup tables are NOT dropped
 * by `down()`; they are the recovery artefact and are meant to outlive it.
 *
 * ## Why the ID-card phase exists (the dangerous part)
 *
 * `id_card_templates.options_json.fields[]` holds per-tenant slot bindings resolved
 * at card-issue time by `App\Services\IdCards\IssueService::resolveSlotSource()`.
 * The `institutional-portrait-v2` preset ships a binding of
 *
 *     token  = temporary_address                     (अ.ठेगाना — a TEMPORARY ADDRESS,
 *     source = column:latestMembershipRequest.user_address   not a store detail)
 *
 * and `resources/idcards/layouts/institutional-portrait-v2/front.svg` prints
 * `{{temporary_address}}` on the card face. These cards are physically printed and
 * handed to members. Critically, the binding lives as a ROW IN EACH TENANT'S
 * DATABASE (assigned through the superadmin UI), not only in code — so patching
 * the code default is not enough.
 *
 * Worse, the failure mode is silent: `resolveSlotSource()` resolves a `column:` path
 * with `data_get()`, which returns null for a missing attribute rather than throwing,
 * and `applyFieldSlotMap()` then writes a blank token. Dropping the column would not
 * 500 — it would just quietly start printing cards with an empty अ.ठेगाना line.
 *
 * So, for any tenant whose templates bind a dropped column, this migration:
 *   a. turns the legacy `registration_fields` row into a properly-named custom field
 *      (`user_address` → `temporary_address`), preserving its id — and therefore its
 *      existing `membership_request_field_values` rows and its membership-type
 *      assignment, so it keeps being collected exactly where it was before;
 *   b. backfills that field's value for every membership request that has column data
 *      but no field value (requests created through the API / admin-onboard / import
 *      paths wrote the column only), into BOTH the denormalized
 *      `membership_requests.custom_field_values` JSON and the normalized
 *      `membership_request_field_values` table — the two places `custom:` reads;
 *   c. repoints the binding `column:…user_address` → `custom:temporary_address` in
 *      every template version (not just the default — old cards re-render off their
 *      original template_id).
 *
 * Net effect: the card keeps printing the same value from the same data, sourced from
 * the custom-field tables instead of a dropped column. Tenants with no such binding
 * get nothing but the deactivation in phase 3.
 */
return new class extends Migration
{
    /**
     * Dropped column => the custom-field code its ID-card binding migrates to.
     *
     * `user_address` is the real, observed case (institutional-portrait-v2).
     * `user_name` is defensive: no shipped preset binds it, but an operator can
     * hand-edit the slot-map JSON, and a silently-blanked slot on a printed card
     * is exactly the failure we are here to prevent. The lat/lng columns are
     * deliberately absent — a coordinate is not a printable card field.
     *
     * @var array<string, array{code: string, label_en: string, label_ne: string}>
     */
    private array $slotFieldMigrations = [
        'user_address' => [
            'code' => 'temporary_address',
            'label_en' => 'Temporary Address',
            'label_ne' => 'अस्थायी ठेगाना',
        ],
        'user_name' => [
            'code' => 'business_name',
            'label_en' => 'Business Name',
            'label_ne' => 'व्यवसायको नाम',
        ],
    ];

    /** @var array<int, string> */
    private array $legacyFieldCodes = ['user_name', 'user_address'];

    public function up(): void
    {
        $this->backUpColumnData();
        $this->preserveIdCardBindings();
        $this->deactivateLegacyRegistrationFields();
        $this->dropColumns();
    }

    public function down(): void
    {
        $this->restoreColumns();
        $this->restoreColumnData();
        $this->restoreRegistrationFields();
        $this->restoreIdCardBindings();
    }

    // ---------------------------------------------------------------- phase 1

    private function backUpColumnData(): void
    {
        if (! Schema::hasTable('user_store_fields_backup')) {
            Schema::create('user_store_fields_backup', function (Blueprint $table): void {
                $table->unsignedBigInteger('user_id')->primary();
                $table->string('user_name')->nullable();
                $table->string('user_address')->nullable();
                $table->decimal('user_lat', 10, 7)->nullable();
                $table->decimal('user_lng', 10, 7)->nullable();
                $table->timestamp('backed_up_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('membership_request_store_fields_backup')) {
            Schema::create('membership_request_store_fields_backup', function (Blueprint $table): void {
                $table->unsignedBigInteger('membership_request_id')->primary();
                // NOT NULL on the live table; nullable here so a partially-run
                // backup can never fail on a legacy NULL.
                $table->string('user_name')->nullable();
                $table->string('user_address')->nullable();
                $table->decimal('user_lat', 10, 7)->nullable();
                $table->decimal('user_lng', 10, 7)->nullable();
                $table->timestamp('backed_up_at')->useCurrent();
            });
        }

        // INSERT IGNORE + SELECT: idempotent, single round-trip, and safe to
        // re-run if the migration is retried after a mid-way failure.
        if ($this->liveColumnsPresent('users')) {
            DB::statement('INSERT IGNORE INTO `user_store_fields_backup`
                (`user_id`, `user_name`, `user_address`, `user_lat`, `user_lng`)
                SELECT `id`, `user_name`, `user_address`, `user_lat`, `user_lng` FROM `users`');
        }

        if ($this->liveColumnsPresent('membership_requests')) {
            DB::statement('INSERT IGNORE INTO `membership_request_store_fields_backup`
                (`membership_request_id`, `user_name`, `user_address`, `user_lat`, `user_lng`)
                SELECT `id`, `user_name`, `user_address`, `user_lat`, `user_lng` FROM `membership_requests`');
        }
    }

    // ---------------------------------------------------------------- phase 2

    private function preserveIdCardBindings(): void
    {
        if (! Schema::hasTable('id_card_templates') || ! Schema::hasTable('registration_fields')) {
            return;
        }

        if (! Schema::hasTable('store_removal_idcard_backup')) {
            Schema::create('store_removal_idcard_backup', function (Blueprint $table): void {
                $table->unsignedBigInteger('id_card_template_id')->primary();
                $table->json('options_json')->nullable();
                $table->timestamp('backed_up_at')->useCurrent();
            });
        }

        if (! Schema::hasTable('store_removal_regfield_backup')) {
            Schema::create('store_removal_regfield_backup', function (Blueprint $table): void {
                $table->unsignedBigInteger('registration_field_id')->primary();
                $table->string('code', 120);
                $table->json('label')->nullable();
                $table->json('placeholder')->nullable();
                $table->boolean('is_active');
                $table->timestamp('backed_up_at')->useCurrent();
            });
        }

        // Which dropped columns are actually bound by this tenant's card templates?
        $templates = DB::table('id_card_templates')
            ->select('id', 'options_json')
            ->get()
            ->filter(fn ($row): bool => is_string($row->options_json) && $row->options_json !== '');

        $boundColumns = [];

        foreach ($templates as $template) {
            foreach ($this->bindingsIn($template->options_json) as $column) {
                $boundColumns[$column] = true;
            }
        }

        if ($boundColumns === []) {
            return; // No tenant card depends on a dropped column. Nothing to preserve.
        }

        // a + b: give each bound column a real custom field, carrying its data.
        $codeFor = [];

        foreach (array_keys($boundColumns) as $column) {
            $codeFor[$column] = $this->promoteLegacyFieldToCustomField($column);
            $this->backfillFieldValues($column, $codeFor[$column]);
        }

        // c: repoint every template version.
        foreach ($templates as $template) {
            $decoded = json_decode($template->options_json, true);

            if (! is_array($decoded) || ! isset($decoded['fields']) || ! is_array($decoded['fields'])) {
                continue;
            }

            $changed = false;

            foreach ($decoded['fields'] as $i => $field) {
                if (! is_array($field) || ! isset($field['source']) || ! is_string($field['source'])) {
                    continue;
                }

                $column = $this->columnBoundBy($field['source']);

                if ($column === null || ! isset($codeFor[$column])) {
                    continue;
                }

                // Carry any `|bs` modifier across verbatim, so the rewrite is
                // strictly non-lossy even for a nonsensical hand-edited binding.
                $modifier = str_ends_with($field['source'], '|bs') ? '|bs' : '';

                $decoded['fields'][$i]['source'] = 'custom:'.$codeFor[$column].$modifier;
                $changed = true;
            }

            if (! $changed) {
                continue;
            }

            DB::table('store_removal_idcard_backup')->insertOrIgnore([
                'id_card_template_id' => $template->id,
                'options_json' => $template->options_json,
            ]);

            DB::table('id_card_templates')
                ->where('id', $template->id)
                ->update(['options_json' => json_encode($decoded, JSON_UNESCAPED_UNICODE)]);
        }
    }

    /**
     * Turn the legacy `registration_fields` row for a dropped column into a
     * properly-named custom field, KEEPING ITS ID so every existing
     * `membership_request_field_values` row and its membership-type assignment
     * follow it. Returns the code that `custom:` should now read.
     */
    private function promoteLegacyFieldToCustomField(string $column): string
    {
        $target = $this->slotFieldMigrations[$column];

        // Already promoted (re-run), or the tenant independently created a field
        // with that code: adopt it, rename nothing.
        $existing = DB::table('registration_fields')->where('code', $target['code'])->first();

        if ($existing !== null) {
            return $target['code'];
        }

        $legacy = DB::table('registration_fields')->where('code', $column)->first();

        if ($legacy !== null) {
            $this->backUpRegistrationField($legacy);

            DB::table('registration_fields')->where('id', $legacy->id)->update(array_merge(
                ['code' => $target['code'], 'is_active' => true],
                $this->labelPayload($target['label_en'], $target['label_ne']),
            ));

            return $target['code'];
        }

        // Defensive: the card binds the column but the tenant has no matching
        // registration field (the column was only ever written by the API /
        // admin-onboard / import paths). Mint one so the slot stays populatable
        // for future members, assigned to every active membership type — which is
        // where the legacy field would have applied.
        $membershipTypeIds = Schema::hasColumn('registration_fields', 'for_membership_type_ids')
            ? DB::table('membership_types')->where('is_active', true)->pluck('id')->all()
            : null;

        $insert = array_merge([
            'code' => $target['code'],
            'field_type' => 'text',
            'validation_rules' => json_encode(['max' => 255]),
            'order_index' => 20,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $this->labelPayload($target['label_en'], $target['label_ne']));

        if ($membershipTypeIds !== null) {
            $insert['for_membership_type_ids'] = json_encode(array_map('intval', $membershipTypeIds));
        }

        DB::table('registration_fields')->insert($insert);

        return $target['code'];
    }

    /**
     * Copy the live column into the two places `custom:<code>` reads — the
     * denormalized `membership_requests.custom_field_values` JSON and the
     * normalized `membership_request_field_values` table — for every request that
     * has column data. Existing field values WIN: they are the user's own answer,
     * the column is only a mirror of it.
     */
    private function backfillFieldValues(string $column, string $code): void
    {
        if (! Schema::hasColumn('membership_requests', $column)) {
            return;
        }

        $fieldId = DB::table('registration_fields')->where('code', $code)->value('id');

        if ($fieldId === null) {
            return;
        }

        $hasJsonColumn = Schema::hasColumn('membership_requests', 'custom_field_values');

        DB::table('membership_requests')
            ->select('id', 'custom_field_values', $column)
            ->whereNotNull($column)
            ->where($column, '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($requests) use ($column, $code, $fieldId, $hasJsonColumn): void {
                foreach ($requests as $request) {
                    $value = (string) $request->{$column};

                    // Normalized row — the `custom:` fallback path.
                    $existing = DB::table('membership_request_field_values')
                        ->where('membership_request_id', $request->id)
                        ->where('registration_field_id', $fieldId)
                        ->first();

                    if ($existing === null) {
                        DB::table('membership_request_field_values')->insert([
                            'membership_request_id' => $request->id,
                            'registration_field_id' => $fieldId,
                            'value' => $value,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    } elseif ((string) $existing->value === '') {
                        DB::table('membership_request_field_values')
                            ->where('id', $existing->id)
                            ->update(['value' => $value, 'updated_at' => now()]);
                    }

                    if (! $hasJsonColumn) {
                        continue;
                    }

                    // Denormalized JSON — the `custom:` fast path. Re-key the old
                    // legacy code across to the new one and drop the stale key.
                    $json = json_decode((string) ($request->custom_field_values ?? ''), true);
                    $json = is_array($json) ? $json : [];

                    $current = $json[$code] ?? null;

                    if (! is_scalar($current) || (string) $current === '') {
                        $json[$code] = $value;
                    }

                    unset($json[$column]);

                    DB::table('membership_requests')
                        ->where('id', $request->id)
                        ->update(['custom_field_values' => json_encode($json, JSON_UNESCAPED_UNICODE)]);
                }
            });
    }

    // ---------------------------------------------------------------- phase 3

    private function deactivateLegacyRegistrationFields(): void
    {
        if (! Schema::hasTable('registration_fields')) {
            return;
        }

        $rows = DB::table('registration_fields')
            ->whereIn('code', $this->legacyFieldCodes)
            ->where('is_active', true)
            ->get();

        foreach ($rows as $row) {
            $this->backUpRegistrationField($row);
        }

        DB::table('registration_fields')
            ->whereIn('code', $this->legacyFieldCodes)
            ->update(['is_active' => false]);
    }

    // ---------------------------------------------------------------- phase 4

    private function dropColumns(): void
    {
        foreach (['users', 'membership_requests'] as $table) {
            $present = array_values(array_filter(
                ['user_name', 'user_address', 'user_lat', 'user_lng'],
                fn (string $column): bool => Schema::hasColumn($table, $column)
            ));

            if ($present === []) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint) use ($present): void {
                $blueprint->dropColumn($present);
            });
        }
    }

    // ------------------------------------------------------------------ down()

    private function restoreColumns(): void
    {
        if (! Schema::hasColumn('users', 'user_name')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->string('user_name')->nullable()->after('phone');
                $table->string('user_address')->nullable()->after('user_name');
                $table->decimal('user_lat', 10, 7)->nullable()->after('user_address');
                $table->decimal('user_lng', 10, 7)->nullable()->after('user_lat');
            });
        }

        if (! Schema::hasColumn('membership_requests', 'user_name')) {
            Schema::table('membership_requests', function (Blueprint $table): void {
                // Re-created NULLABLE so the restore below can run; the original
                // NOT NULL is reinstated afterwards, once the data is back.
                $table->string('user_name')->nullable()->after('name');
                $table->string('user_address')->nullable()->after('email');
                $table->decimal('user_lat', 10, 7)->nullable()->after('user_address');
                $table->decimal('user_lng', 10, 7)->nullable()->after('user_lat');
            });
        }
    }

    private function restoreColumnData(): void
    {
        if (Schema::hasTable('user_store_fields_backup')) {
            DB::statement('UPDATE `users` u
                JOIN `user_store_fields_backup` b ON b.`user_id` = u.`id`
                SET u.`user_name` = b.`user_name`,
                    u.`user_address` = b.`user_address`,
                    u.`user_lat` = b.`user_lat`,
                    u.`user_lng` = b.`user_lng`');
        }

        if (Schema::hasTable('membership_request_store_fields_backup')) {
            DB::statement('UPDATE `membership_requests` m
                JOIN `membership_request_store_fields_backup` b ON b.`membership_request_id` = m.`id`
                SET m.`user_name` = b.`user_name`,
                    m.`user_address` = b.`user_address`,
                    m.`user_lat` = b.`user_lat`,
                    m.`user_lng` = b.`user_lng`');
        }

        // membership_requests.user_name was NOT NULL. Rows created AFTER this
        // migration ran (i.e. with no backup row) have no value to restore, so
        // give them the same non-null fallback the write paths used to use before
        // the NOT NULL can be reinstated.
        DB::statement("UPDATE `membership_requests` SET `user_name` = COALESCE(NULLIF(`user_name`, ''), `name`, '—') WHERE `user_name` IS NULL OR `user_name` = ''");
        DB::statement('ALTER TABLE `membership_requests` MODIFY COLUMN `user_name` VARCHAR(255) COLLATE utf8mb4_unicode_ci NOT NULL');
    }

    private function restoreRegistrationFields(): void
    {
        if (! Schema::hasTable('store_removal_regfield_backup') || ! Schema::hasTable('registration_fields')) {
            return;
        }

        foreach (DB::table('store_removal_regfield_backup')->get() as $backup) {
            $update = ['code' => $backup->code, 'is_active' => (bool) $backup->is_active];

            if (Schema::hasColumn('registration_fields', 'label')) {
                $update['label'] = $backup->label;
                $update['placeholder'] = $backup->placeholder;
            }

            DB::table('registration_fields')->where('id', $backup->registration_field_id)->update($update);
        }
    }

    private function restoreIdCardBindings(): void
    {
        if (! Schema::hasTable('store_removal_idcard_backup') || ! Schema::hasTable('id_card_templates')) {
            return;
        }

        foreach (DB::table('store_removal_idcard_backup')->get() as $backup) {
            DB::table('id_card_templates')
                ->where('id', $backup->id_card_template_id)
                ->update(['options_json' => $backup->options_json]);
        }
    }

    // ----------------------------------------------------------------- helpers

    /**
     * Every dropped column bound by a `column:` source inside one template's
     * options_json.
     *
     * @return array<int, string>
     */
    private function bindingsIn(string $optionsJson): array
    {
        $decoded = json_decode($optionsJson, true);

        if (! is_array($decoded) || ! isset($decoded['fields']) || ! is_array($decoded['fields'])) {
            return [];
        }

        $found = [];

        foreach ($decoded['fields'] as $field) {
            if (! is_array($field) || ! isset($field['source']) || ! is_string($field['source'])) {
                continue;
            }

            $column = $this->columnBoundBy($field['source']);

            if ($column !== null) {
                $found[] = $column;
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * The dropped column a slot `source` reads, or null. Only `column:` sources
     * can break — `custom:` reads the field tables and `text:` is a literal.
     *
     * Matching is on the whole `user_name`/`user_address` token, so the built-in
     * `column:name` alias (which expands to the relation path `user.name`) can
     * never be mistaken for `user_name`.
     */
    private function columnBoundBy(string $source): ?string
    {
        if (! str_starts_with($source, 'column:')) {
            return null;
        }

        $path = substr($source, 7);

        foreach (array_keys($this->slotFieldMigrations) as $column) {
            if (preg_match('/(^|\.)'.preg_quote($column, '/').'(\||$)/', $path.'|') === 1) {
                return $column;
            }
        }

        return null;
    }

    private function backUpRegistrationField(object $row): void
    {
        $hasJsonI18n = Schema::hasColumn('registration_fields', 'label');

        DB::table('store_removal_regfield_backup')->insertOrIgnore([
            'registration_field_id' => $row->id,
            'code' => $row->code,
            'label' => $hasJsonI18n ? ($row->label ?? null) : null,
            'placeholder' => $hasJsonI18n ? ($row->placeholder ?? null) : null,
            'is_active' => (bool) $row->is_active,
        ]);
    }

    /**
     * `registration_fields` went hybrid-JSON-i18n in `2026_07_09_000003…`:
     * `label_en`/`label_ne` are now STORED GENERATED columns and CANNOT be
     * written — the canonical `label` JSON column must be. Guarded so the
     * migration still works against a pre-i18n schema.
     *
     * @return array<string, string>
     */
    private function labelPayload(string $labelEn, string $labelNe): array
    {
        if (Schema::hasColumn('registration_fields', 'label')) {
            return [
                'label' => json_encode(['en' => $labelEn, 'ne' => $labelNe], JSON_UNESCAPED_UNICODE),
            ];
        }

        return ['label_en' => $labelEn, 'label_ne' => $labelNe];
    }

    private function liveColumnsPresent(string $table): bool
    {
        return Schema::hasColumn($table, 'user_name')
            && Schema::hasColumn($table, 'user_address')
            && Schema::hasColumn($table, 'user_lat')
            && Schema::hasColumn($table, 'user_lng');
    }
};
