<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            if (! Schema::hasColumn('invoices', 'marked_paid_by')) {
                $table->foreignId('marked_paid_by')
                    ->nullable()
                    ->after('issued_by')
                    ->constrained('admin_users')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('invoices', 'marked_paid_at')) {
                $table->dateTime('marked_paid_at')->nullable()->after('marked_paid_by');
            }

            if (! Schema::hasColumn('invoices', 'manual_payment_note')) {
                $table->text('manual_payment_note')->nullable()->after('marked_paid_at');
            }

            if (! $this->hasForeignKey('invoices', 'invoices_member_id_foreign') && Schema::hasColumn('invoices', 'member_id')) {
                $table->foreign('member_id')
                    ->references('id')
                    ->on('members')
                    ->nullOnDelete();
            }
        });

        // Attempt to backfill invoices.member_id where possible.
        $this->backfillInvoiceMembers();

        Schema::table('notices', function (Blueprint $table): void {
            if (! Schema::hasColumn('notices', 'scheduled_for')) {
                $table->dateTime('scheduled_for')->nullable()->after('published_at');
                $table->index('scheduled_for');
            }

            if (! Schema::hasColumn('notices', 'priority')) {
                $table->enum('priority', ['normal', 'high', 'critical'])->default('normal')->after('scheduled_for');
            }
        });

        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_jobs', 'response_payload')) {
                $table->json('response_payload')->nullable()->after('provider_response');
            }
        });

        Schema::table('notification_recipients', function (Blueprint $table): void {
            if (! Schema::hasColumn('notification_recipients', 'last_error_at')) {
                $table->dateTime('last_error_at')->nullable()->after('error_message');
            }
        });

        Schema::table('notifications', function (Blueprint $table): void {
            if (! Schema::hasColumn('notifications', 'notice_id')) {
                $table->foreignId('notice_id')->nullable()->after('topic')->constrained('notices')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('notification_recipients', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_recipients', 'last_error_at')) {
                $table->dropColumn('last_error_at');
            }
        });

        Schema::table('notification_jobs', function (Blueprint $table): void {
            if (Schema::hasColumn('notification_jobs', 'response_payload')) {
                $table->dropColumn('response_payload');
            }
        });

        Schema::table('notices', function (Blueprint $table): void {
            if (Schema::hasColumn('notices', 'priority')) {
                $table->dropColumn('priority');
            }

            if (Schema::hasColumn('notices', 'scheduled_for')) {
                $table->dropIndex('notices_scheduled_for_index');
                $table->dropColumn('scheduled_for');
            }
        });

        Schema::table('notifications', function (Blueprint $table): void {
            if (Schema::hasColumn('notifications', 'notice_id')) {
                $table->dropForeign(['notice_id']);
                $table->dropColumn('notice_id');
            }
        });

        Schema::table('invoices', function (Blueprint $table): void {
            if ($this->hasForeignKey('invoices', 'invoices_member_id_foreign')) {
                $table->dropForeign('invoices_member_id_foreign');
            }

            if (Schema::hasColumn('invoices', 'manual_payment_note')) {
                $table->dropColumn('manual_payment_note');
            }

            if (Schema::hasColumn('invoices', 'marked_paid_at')) {
                $table->dropColumn('marked_paid_at');
            }

            if (Schema::hasColumn('invoices', 'marked_paid_by')) {
                $table->dropForeign('invoices_marked_paid_by_foreign');
                $table->dropColumn('marked_paid_by');
            }
        });
    }

    private function backfillInvoiceMembers(): void
    {
        if (! Schema::hasColumn('invoices', 'member_id')) {
            return;
        }

        $invoices = DB::table('invoices')
            ->select('invoices.id', 'invoices.member_id', 'membership_requests.user_id')
            ->leftJoin('membership_requests', 'invoices.membership_request_id', '=', 'membership_requests.id')
            ->whereNull('invoices.member_id')
            ->whereNotNull('membership_requests.user_id')
            ->get();

        if ($invoices->isEmpty()) {
            return;
        }

        $userIds = $invoices->pluck('user_id')->filter()->unique()->all();

        if (empty($userIds)) {
            return;
        }

        $memberMap = DB::table('members')
            ->whereIn('user_id', $userIds)
            ->pluck('id', 'user_id');

        DB::transaction(function () use ($invoices, $memberMap): void {
            foreach ($invoices as $invoice) {
                if (! $invoice->user_id) {
                    continue;
                }

                $memberId = $memberMap->get($invoice->user_id);

                if (! $memberId) {
                    continue;
                }

                DB::table('invoices')
                    ->where('id', $invoice->id)
                    ->update(['member_id' => $memberId]);
            }
        });
    }

    private function hasForeignKey(string $table, string $keyName): bool
    {
        try {
            $connection = DB::connection()->getDoctrineSchemaManager();
            $doctrineTable = $connection->listTableDetails($table);

            return $doctrineTable->hasForeignKey($keyName);
        } catch (\Throwable $exception) {
            return false;
        }
    }
};
