<?php

namespace App\Console\Commands;

use App\Models\AdminUser;
use App\Models\BusinessCategory;
use App\Models\BusinessListingFieldDefinition;
use App\Models\District;
use App\Models\LocalLevel;
use App\Models\Province;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BusinessDirectory\ListingService;
use App\Services\BusinessDirectory\SeedDefaultFieldDefinitions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class ImportWholesalePharmaciesCommand extends Command
{
    protected $signature = 'app:import-wholesale-pharmacies
        {--tenant= : Tenant ID or domain to initialize tenancy}
        {--limit=200 : Number of Wholesale listings to import}';

    protected $description = 'Import Wholesale pharmacy listings from docs/ncda-docs/Kathmandu(9).xlsx into the database.';

    public function handle(): int
    {
        $tenantId = (string) $this->option('tenant');

        if ($tenantId === '') {
            $this->error('--tenant option is required.');

            return self::FAILURE;
        }

        // Resolve tenant
        $tenant = Tenant::query()
            ->where('id', $tenantId)
            ->orWhereHas('domains', fn ($q) => $q->where('domain', $tenantId))
            ->first();

        if (! $tenant) {
            $this->error("No tenant found matching: {$tenantId}");

            return self::FAILURE;
        }

        $this->info("Initializing tenancy for tenant ID: {$tenant->id}");
        tenancy()->initialize($tenant);

        // Run seeders for default categories and field definitions if missing
        $this->ensureCategoriesAndFieldDefinitions();

        // Load Excel file
        $filePath = base_path('docs/ncda-docs/Kathmandu(9).xlsx');
        if (! file_exists($filePath)) {
            $this->error("Excel file not found at: {$filePath}");

            return self::FAILURE;
        }

        $this->info("Loading Excel file from: {$filePath} ...");
        $reader = IOFactory::createReaderForFile($filePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($filePath);
        $sheet = $spreadsheet->getActiveSheet();
        $highestRow = $sheet->getHighestRow();

        $this->info("Successfully loaded sheet. Row count: {$highestRow}");

        // Find Admin actor to attach to created listings
        $admin = AdminUser::where('username', 'ncda-admin')->first()
            ?? AdminUser::where('email', 'like', '%admin%')->first()
            ?? AdminUser::first();

        if (! $admin) {
            $this->error('No AdminUser found. Please seed admin_users table first.');

            return self::FAILURE;
        }

        $this->info("Using Admin User: {$admin->name} (ID: {$admin->id}) as listing creator.");

        // Find locations
        $province = Province::where('name_en', 'like', '%Bagmati%')->first()
            ?? Province::first();
        $provinceId = $province ? $province->id : null;

        $district = District::where('name_en', 'like', '%Kathmandu%')->first()
            ?? District::first();
        $districtId = $district ? $district->id : null;

        if (! $provinceId || ! $districtId) {
            $this->error('Locations are not seeded. Please seed provinces and districts first.');

            return self::FAILURE;
        }

        $wholesaleCategory = BusinessCategory::where('name_en', 'Wholesale')->firstOrFail();
        $ownerNameField = BusinessListingFieldDefinition::where('key', 'owner_name')->first();
        $addressField = BusinessListingFieldDefinition::where('key', 'address_line')->first();

        $limit = (int) $this->option('limit');
        $importedCount = 0;
        $skippedCount = 0;

        $listingService = app(ListingService::class);

        $this->info('Scanning rows and importing Wholesale listings...');

        for ($row = 2; $row <= $highestRow && $importedCount < $limit; $row++) {
            $pharmacyType = trim((string) $sheet->getCell('N'.$row)->getValue());
            if ($pharmacyType !== 'Wholesale') {
                continue;
            }

            $pharmacyName = trim((string) $sheet->getCell('B'.$row)->getValue());
            if ($pharmacyName === '') {
                $this->warn("Row {$row}: Pharmacy Name English is blank. Skipping.");
                $skippedCount++;

                continue;
            }

            $registrationNumber = trim((string) $sheet->getCell('I'.$row)->getValue());
            if ($registrationNumber === '') {
                $registrationNumber = 'row-'.$row;
            }

            // Fallback rules for contact and owner name
            $ownerName = trim((string) $sheet->getCell('O'.$row)->getValue());
            if ($ownerName === '') {
                $ownerName = $pharmacyName;
            }

            $contact = trim((string) $sheet->getCell('D'.$row)->getValue());
            if ($contact === '' || $contact === '0') {
                $contact = $registrationNumber;
            }

            // Check if user already exists with this email or registration number
            $email = 'bd-'.str_replace([' ', '/', '\\', '#'], '-', strtolower($registrationNumber)).'@ncdaktm.org.np';
            $existingUserByEmail = User::where('email', $email)->first();
            if ($existingUserByEmail) {
                $this->warn("Row {$row}: Email {$email} already taken. Skipping.");
                $skippedCount++;

                continue;
            }

            // Phone must be unique for users table
            $phoneForUser = $contact;
            $existingUserByPhone = User::where('phone', $phoneForUser)->first();
            if ($existingUserByPhone) {
                // Suffix with row number to guarantee uniqueness
                $phoneForUser = $phoneForUser.'-'.$row;
            }

            // Address: Place + Ward No
            $place = trim((string) $sheet->getCell('G'.$row)->getValue());
            $wardNo = trim((string) $sheet->getCell('H'.$row)->getValue());
            $address = $place;
            if ($wardNo !== '') {
                $address .= ($address !== '' ? ', ' : '').'Ward No. '.$wardNo;
            }

            // Local Level matching
            $excelLocalLevel = trim((string) $sheet->getCell('F'.$row)->getValue());
            $localLevelId = null;
            if ($excelLocalLevel !== '') {
                $cleanLocalLevel = preg_replace('/(metropolitan city|municipality|rural municipality|city|rm)/i', '', $excelLocalLevel);
                $cleanLocalLevel = trim($cleanLocalLevel);

                $localLevel = LocalLevel::where('district_id', $districtId)
                    ->where(function ($q) use ($cleanLocalLevel) {
                        $q->where('name_en', 'like', "%{$cleanLocalLevel}%")
                            ->orWhere('name_ne', 'like', "%{$cleanLocalLevel}%");
                    })
                    ->first();
                if ($localLevel) {
                    $localLevelId = $localLevel->id;
                }
            }

            // Fallback for Local Level to Kathmandu Metropolitan City (ID 307 or lookup)
            if (! $localLevelId) {
                $fallbackLocalLevel = LocalLevel::where('district_id', $districtId)
                    ->where('name_en', 'Kathmandu')
                    ->first();
                if ($fallbackLocalLevel) {
                    $localLevelId = $fallbackLocalLevel->id;
                }
            }

            try {
                DB::transaction(function () use (
                    $ownerName,
                    $email,
                    $phoneForUser,
                    $pharmacyName,
                    $contact,
                    $provinceId,
                    $districtId,
                    $localLevelId,
                    $wholesaleCategory,
                    $ownerNameField,
                    $addressField,
                    $address,
                    $admin,
                    $listingService
                ) {
                    // 1. Create owner user account
                    $user = User::create([
                        'name' => $ownerName,
                        'email' => $email,
                        'phone' => $phoneForUser,
                        'password' => bcrypt('Password123!'),
                        'registered_at' => now(),
                        'onboarded_at' => now(),
                    ]);

                    // is_active / is_member are not mass-assignable — set explicitly.
                    $user->forceFill([
                        'is_active' => true,
                        'is_member' => false,
                    ])->save();

                    // 2. Prepare listing attributes and EAV custom field values
                    $attributes = [
                        'business_name' => $pharmacyName,
                        'category_id' => $wholesaleCategory->id,
                        'phone_primary' => $contact,
                        'province_id' => $provinceId,
                        'district_id' => $districtId,
                        'local_level_id' => $localLevelId,
                        'gps_lat' => null,
                        'gps_lng' => null,
                    ];

                    $fieldInputs = [];
                    if ($ownerNameField) {
                        $fieldInputs[] = [
                            'field_definition_id' => $ownerNameField->id,
                            'value_text' => $ownerName,
                        ];
                    }
                    if ($addressField && $address !== '') {
                        $fieldInputs[] = [
                            'field_definition_id' => $addressField->id,
                            'value_text' => $address,
                        ];
                    }

                    // 3. Create listing using ListingService
                    $listingService->createByAdmin(
                        $user,
                        $admin,
                        $attributes,
                        $fieldInputs
                    );
                });

                $importedCount++;
                $this->info("Row {$row}: Imported '{$pharmacyName}' (Registration: {$registrationNumber}) -> Owner Email: {$email}");

            } catch (Throwable $e) {
                $this->error("Row {$row}: Failed to import. Error: {$e->getMessage()}");
                $skippedCount++;
            }
        }

        $this->info("Import process complete. Imported: {$importedCount}, Skipped/Failed: {$skippedCount}");

        return self::SUCCESS;
    }

    private function ensureCategoriesAndFieldDefinitions(): void
    {
        // Seed categories if missing
        $categories = ['Wholesale', 'Retail', 'Importer', 'Manufacturer'];
        foreach ($categories as $catName) {
            BusinessCategory::query()->firstOrCreate(
                ['name_en' => $catName],
                [
                    'name_ne' => $catName === 'Wholesale' ? 'थोक' : ($catName === 'Retail' ? 'खुद्रा' : $catName),
                    'slug' => Str::slug($catName),
                    'is_active' => true,
                ]
            );
        }

        // Seed default EAV field definitions
        (new SeedDefaultFieldDefinitions)->run();
    }
}
