<?php

namespace App\Livewire\Superadmin\Marketing;

use App\Models\LandingFaq;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class FaqsTable extends Component
{
    public string $question = '';

    public string $answer = '';

    public string $category = '';

    public string $sort_order = '0';

    public bool $is_active = true;

    public ?int $editingId = null;

    public function rules(): array
    {
        return [
            'question' => ['required', 'string', 'max:500'],
            'answer' => ['required', 'string', 'max:5000'],
            'category' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'is_active' => ['boolean'],
        ];
    }

    public function startEdit(int $id): void
    {
        $f = LandingFaq::findOrFail($id);
        $this->editingId = $f->id;
        $this->question = $f->question;
        $this->answer = $f->answer;
        $this->category = $f->category ?? '';
        $this->sort_order = (string) $f->sort_order;
        $this->is_active = $f->is_active;
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingId', 'question', 'answer', 'category', 'sort_order', 'is_active']);
        $this->is_active = true;
        $this->sort_order = '0';
    }

    public function save(): void
    {
        $data = $this->validate();
        $payload = [
            'question' => $data['question'],
            'answer' => $data['answer'],
            'category' => $data['category'] ?: null,
            'sort_order' => (int) $data['sort_order'],
            'is_active' => (bool) $data['is_active'],
        ];

        if ($this->editingId !== null) {
            LandingFaq::findOrFail($this->editingId)->update($payload);
            session()->flash('message', 'FAQ updated.');
        } else {
            LandingFaq::create($payload);
            session()->flash('message', 'FAQ added.');
        }

        $this->cancelEdit();
    }

    public function delete(int $id): void
    {
        LandingFaq::findOrFail($id)->delete();
        session()->flash('message', 'FAQ deleted.');
    }

    public function toggle(int $id): void
    {
        $f = LandingFaq::findOrFail($id);
        $f->update(['is_active' => ! $f->is_active]);
    }

    public function render(): View
    {
        return view('livewire.superadmin.marketing.faqs-table', [
            'faqs' => LandingFaq::query()->orderBy('category')->orderBy('sort_order')->orderBy('question')->get(),
        ])->layout('layouts.superadmin-dashboard', [
            'title' => 'FAQs',
        ]);
    }
}
