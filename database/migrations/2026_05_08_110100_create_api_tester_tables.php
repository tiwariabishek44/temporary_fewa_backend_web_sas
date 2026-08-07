<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::connection('central')->create('api_endpoints', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->string('method', 8);
            $t->string('uri', 512);
            $t->string('route_name')->nullable();
            $t->string('controller_action', 512)->nullable();
            $t->json('middleware')->nullable();
            $t->string('tag', 128)->index();
            $t->boolean('auth_required')->default(false);
            $t->json('path_params')->nullable();
            $t->json('request_rules')->nullable();
            $t->string('summary', 1024)->nullable();
            $t->longText('description')->nullable();
            $t->timestamp('deprecated_at')->nullable();
            $t->boolean('is_orphaned')->default(false)->index();
            $t->timestamp('last_synced_at')->nullable();
            $t->timestamps();

            $t->unique(['method', 'uri'], 'api_endpoints_method_uri_unique');
        });

        Schema::connection('central')->create('api_endpoint_runs', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('api_endpoint_id');
            $t->unsignedBigInteger('ran_by_admin_user_id')->nullable();
            $t->enum('run_as', ['superadmin', 'staff', 'member', 'anonymous', 'custom']);
            $t->string('request_method', 8);
            $t->string('request_uri', 1024);
            $t->json('request_headers');
            $t->longText('request_body')->nullable();
            $t->boolean('dry_run')->default(false);
            $t->smallInteger('response_status');
            $t->json('response_headers');
            $t->longText('response_body');
            $t->unsignedInteger('response_size_bytes');
            $t->unsignedInteger('duration_ms');
            $t->string('error_message', 1024)->nullable();
            $t->boolean('pinned')->default(false)->index();
            $t->timestamp('created_at')->useCurrent();

            $t->index(['api_endpoint_id', 'created_at'], 'api_endpoint_runs_endpoint_created_idx');
            $t->foreign('api_endpoint_id')
                ->references('id')->on('api_endpoints')
                ->cascadeOnDelete();
            $t->foreign('ran_by_admin_user_id')
                ->references('id')->on('superadmin_users')
                ->nullOnDelete();
        });

        Schema::connection('central')->create('api_endpoint_fixtures', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('api_endpoint_id');
            $t->string('name');
            $t->json('request_payload')->nullable();
            $t->smallInteger('response_status');
            $t->json('response_headers');
            $t->longText('response_body');
            $t->unsignedBigInteger('pinned_from_run_id')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('created_by_admin_user_id')->nullable();
            $t->timestamps();

            $t->unique(['api_endpoint_id', 'name'], 'api_endpoint_fixtures_endpoint_name_unique');
            $t->foreign('api_endpoint_id')
                ->references('id')->on('api_endpoints')
                ->cascadeOnDelete();
            $t->foreign('pinned_from_run_id')
                ->references('id')->on('api_endpoint_runs')
                ->nullOnDelete();
            $t->foreign('created_by_admin_user_id')
                ->references('id')->on('superadmin_users')
                ->nullOnDelete();
        });

        Schema::connection('central')->create('tenant_test_credentials', function (Blueprint $t): void {
            $t->bigIncrements('id');
            $t->uuid('tenant_id')->index();
            $t->string('label', 64);
            $t->string('username');
            $t->text('token_encrypted');
            $t->timestamp('last_rotated_at')->nullable();
            $t->boolean('is_default')->default(false);
            $t->timestamps();

            $t->unique(['tenant_id', 'label'], 'tenant_test_credentials_tenant_label_unique');
        });
    }

    public function down(): void
    {
        Schema::connection('central')->dropIfExists('tenant_test_credentials');
        Schema::connection('central')->dropIfExists('api_endpoint_fixtures');
        Schema::connection('central')->dropIfExists('api_endpoint_runs');
        Schema::connection('central')->dropIfExists('api_endpoints');
    }
};
