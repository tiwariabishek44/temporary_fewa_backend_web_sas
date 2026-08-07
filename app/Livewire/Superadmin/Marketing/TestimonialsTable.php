<?php

namespace App\Livewire\Superadmin\Marketing;

use App\Models\LandingTestimonial;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class TestimonialsTable extends Component
{
    public string $name = '';

    public string $organization = '';

    public string $role = '';

    public string $quote = '';

    public string $sort_order = '0';

    public bool $is_active = true;

    public ?int $editingId = null;

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'organization' => ['nullable', 'string', 'max:255'],
            'role' => ['nullable', 'string', 'max:255'],
            'quote' => ['required', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    public function startEdit(int $id): void
    {
        $t = LandingTestimonial::findOrFail($id);
        $this->editingId = $t->id;
        $this->name = $t->name;
        $this->organization = $t->organization ?? '';
        $this->role = $t->role ?? '';
        $this->quote = $t->quote;
        $this->sort_order = (string) $t->sort_order;
        $this->is_active = $t->is_active;
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingId', 'name', 'organization', 'role', 'quote', 'sort_order', 'is_active']);
        $this->is_active = true;
        $this->sort_order = '0';
    }

    public function save(): void
    {
        $data = $this->validate();
        $payload = [
            'name' => $data['name'],
            'organization' => $data['organization'] ?: null,
            'role' => $data['role'] ?: null,
            'quote' => $data['quote'],
            'sort_order' => (int) $data['sort_order'],
            'is_active' => (bool) $data['is_active'],
        ];

        if ($this->editingId !== null) {
            LandingTestimonial::findOrFail($this->editingId)->update($payload);
            session()->flash('message', 'Testimonial updated.');
        } else {
            LandingTestimonial::create($payload);
            session()->flash('message', 'Testimonial added.');
        }

        $this->cancelEdit();
    }

    public function delete(int $id): void
    {
        LandingTestimonial::findOrFail($id)->delete();
        session()->flash('message', 'Testimonial deleted.');
    }

    public function toggle(int $id): void
    {
        $t = LandingTestimonial::findOrFail($id);
        $t->update(['is_active' => ! $t->is_active]);
    }

    public function render(): View
    {
        return view('livewire.superadmin.marketing.testimonials-table', [
            'testimonials' => LandingTestimonial::query()->orderBy('sort_order')->orderBy('name')->get(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'Testimonials',
        ]);
    }
}
