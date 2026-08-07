@props(['colors' => []])
{{--
  Scopes a public section to a per-section color override. Re-declares the
  overridden RAW palette vars AND the @theme alias/derived tokens so that tokens
  like --color-brand-primary (computed at :root from --color-primary) recompute
  against the override inside this subtree. Same-name tokens (surface/border/text)
  are covered by the raw loop and must NOT be re-aliased (would self-reference).
  Keep the alias block in sync with resources/css/app.css @theme (lines 50-62).
--}}
@if (!empty($colors))
    <div style="@foreach ($colors as $t => $hex)--color-{{ $t }}:{{ $hex }};@endforeach
        --color-brand-primary:var(--color-primary);
        --color-brand-primary-600:color-mix(in srgb,var(--color-primary) 80%,black);
        --color-brand-secondary:var(--color-secondary);
        --color-brand-accent:var(--color-accent);
        --color-surface-alt:var(--color-background);
        --color-surface-footer:color-mix(in srgb,var(--color-text) 95%,black);
        --color-text-muted:var(--color-text_muted);">{{ $slot }}</div>
@else
    {{ $slot }}
@endif
