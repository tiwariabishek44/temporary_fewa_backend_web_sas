<?php

namespace App\Http\Resources\Api\V1\Medicines;

use App\Models\Definition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One glossary term — `GET medicines/definitions` (Appendix B decision #3: flat
 * `items[]`, each row carrying `group`, `level`, `sort_order`).
 *
 * ## Every text field goes through localized*()
 * `definitions` is hybrid-JSON i18n, so `$this->name` is the raw `{"en":…}` MAP.
 * Emitting it directly would put a JSON object on the wire where the client
 * declares `String` — `name: json['name'] as String?` yields null and the whole
 * glossary renders blank. The localized*() chain also falls back to English when
 * `ne` is absent, which is the state the table actually ships in.
 *
 * ## `id` is the key; `name` is NOT
 * `terminology.json` defines "Indication" twice on purpose (the hierarchy concept
 * vs. the medicine's summary line), and the table has no unique index on `name`.
 * The client's model documents the same rule. Nothing here may dedupe by name.
 *
 * @mixin Definition
 */
class DefinitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'group' => $this->group,
            // 1..5 for ladder terms, null otherwise. Cast to int on the model, so
            // this is a real int or a real null — never the string "3".
            'level' => $this->level,
            'name' => $this->localizedName(),
            'explanation' => $this->localizedExplanation(),
            'example' => $this->localizedExample(),
            'example_explained' => $this->localizedExampleExplained(),
            'sort_order' => $this->sort_order,
        ];
    }
}
