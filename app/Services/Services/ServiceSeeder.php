<?php

namespace App\Services\Services;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceFieldDefinition;

class ServiceSeeder
{
    public function seed(): void
    {
        if (ServiceFieldDefinition::query()->exists()) {
            return; // first-install guard: never resurrect deleted defaults or duplicate examples
        }

        foreach ($this->defaultDefinitions() as $def) {
            ServiceFieldDefinition::create($def);
        }

        $categories = [];
        foreach ($this->sampleCategories() as $cat) {
            $categories[$cat['name_en']] = ServiceCategory::create($cat);
        }

        foreach ($this->exampleServices() as $ex) {
            Service::create([
                'service_category_id' => $categories[$ex['category']]->id ?? null,
                'custom_fields' => $ex['custom_fields'],
                'is_example' => true,
                'is_active' => true,
                'sort_order' => $ex['sort_order'],
            ]);
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function defaultDefinitions(): array
    {
        return [
            ['key' => 'title_en', 'label_en' => 'Title (English)', 'label_ne' => 'शीर्षक (अंग्रेजी)', 'type' => 'text', 'required' => true, 'is_default' => true, 'sort_order' => 10],
            ['key' => 'title_ne', 'label_en' => 'Title (Nepali)', 'label_ne' => 'शीर्षक (नेपाली)', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 20],
            ['key' => 'description_en', 'label_en' => 'Description (English)', 'label_ne' => 'विवरण (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 30],
            ['key' => 'description_ne', 'label_en' => 'Description (Nepali)', 'label_ne' => 'विवरण (नेपाली)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 40],
            ['key' => 'required_documents_en', 'label_en' => 'Required Documents / Eligibility (English)', 'label_ne' => 'आवश्यक कागजात / योग्यता (अंग्रेजी)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 50],
            ['key' => 'required_documents_ne', 'label_en' => 'Required Documents / Eligibility (Nepali)', 'label_ne' => 'आवश्यक कागजात / योग्यता (नेपाली)', 'type' => 'textarea', 'required' => false, 'is_default' => true, 'sort_order' => 60],
            ['key' => 'fees', 'label_en' => 'Fees / Charges (NPR)', 'label_ne' => 'शुल्क (रू)', 'type' => 'number', 'required' => false, 'is_default' => true, 'sort_order' => 70],
            ['key' => 'turnaround_time', 'label_en' => 'Turnaround time', 'label_ne' => 'लाग्ने समय', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 80],
            ['key' => 'branches', 'label_en' => 'Branch(es) that provide the service', 'label_ne' => 'सेवा प्रदान गर्ने शाखा(हरू)', 'type' => 'text', 'required' => false, 'is_default' => true, 'sort_order' => 90],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function sampleCategories(): array
    {
        return [
            ['name_en' => 'General Services', 'name_ne' => 'सामान्य सेवाहरू', 'sort_order' => 10, 'is_active' => true],
            ['name_en' => 'Membership Services', 'name_ne' => 'सदस्यता सेवाहरू', 'sort_order' => 20, 'is_active' => true],
            ['name_en' => 'Certificate Services', 'name_ne' => 'प्रमाणपत्र सेवाहरू', 'sort_order' => 30, 'is_active' => true],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function exampleServices(): array
    {
        return [
            ['category' => 'Membership Services', 'sort_order' => 10, 'custom_fields' => [
                'title_en' => '[Example] New Membership Registration', 'title_ne' => '[उदाहरण] नयाँ सदस्यता दर्ता',
                'description_en' => 'Sample service — safe to delete. Register as a new member of the organisation.',
                'fees' => 500.0, 'turnaround_time' => 'within 2 days',
            ]],
            ['category' => 'Certificate Services', 'sort_order' => 20, 'custom_fields' => [
                'title_en' => '[Example] Certificate Issuance', 'title_ne' => '[उदाहरण] प्रमाणपत्र जारी',
                'description_en' => 'Sample service — safe to delete. Request issuance of an official certificate.',
                'fees' => 200.0, 'turnaround_time' => 'within 1 day',
            ]],
            ['category' => 'General Services', 'sort_order' => 30, 'custom_fields' => [
                'title_en' => '[Example] Document Verification', 'title_ne' => '[उदाहरण] कागजात प्रमाणीकरण',
                'description_en' => 'Sample service — safe to delete. Verify the authenticity of a submitted document.',
                'fees' => 0.0, 'turnaround_time' => 'same day',
            ]],
        ];
    }
}
