<?php

namespace App\Livewire\Admin\Certificates;

use App\Models\CertificateTemplate;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class CertificateDesigner extends Component
{
    public function presetLayouts(): array
    {
        return [
            'membership-certificate' => 'Membership Certificate',
            'training-completion'    => 'Training Completion',
            'appreciation'           => 'Appreciation',
            'award-of-excellence'    => 'Award of Excellence',
            'renewal-confirmation'   => 'Renewal Confirmation',
        ];
    }

    public function cloneFromPreset(string $layoutKey): void
    {
        $template = CertificateTemplate::query()
            ->where('source', 'preset')
            ->where('layout_key', $layoutKey)
            ->firstOrFail();

        session()->flash('status', 'Preset selected: '.$template->name);
        $this->dispatch('preset-cloned', templateId: $template->id);
    }

    public function render(): View
    {
        return view('livewire.admin.certificates.certificate-designer', [
            'templateList' => $this->loadTemplateList(),
        ]);
    }

    protected function loadTemplateList(): array
    {
        return CertificateTemplate::query()
            ->withCount(['fields', 'issues'])
            ->with('creator')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(fn (CertificateTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'slug' => $template->slug,
                'is_default' => $template->is_default,
                'width' => $template->width,
                'height' => $template->height,
                'fields_count' => $template->fields_count,
                'issues_count' => $template->issues_count,
                'created_by_name' => $template->creator?->name ?? '—',
                'created_at' => $template->created_at?->format('Y-m-d'),
                'updated_at' => $template->updated_at?->diffForHumans(),
            ])
            ->all();
    }
}
