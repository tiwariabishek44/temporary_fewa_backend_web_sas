<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            if (! Schema::hasColumn('users', 'profile_banner_path')) {
                $table->string('profile_banner_path')->nullable()->after('avatar_url');
            }

            if (! Schema::hasColumn('users', 'profile_banner_file_id')) {
                $table->foreignId('profile_banner_file_id')
                    ->nullable()
                    ->after('profile_banner_path')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });

        // Migrate any existing banner data from members → users.
        // Production currently has zero rows (feature just shipped), but be safe
        // in case any developer test data exists.
        if (Schema::hasColumn('members', 'profile_banner_path') || Schema::hasColumn('members', 'profile_banner_file_id')) {
            $columns = ['user_id'];
            if (Schema::hasColumn('members', 'profile_banner_path')) {
                $columns[] = 'profile_banner_path';
            }
            if (Schema::hasColumn('members', 'profile_banner_file_id')) {
                $columns[] = 'profile_banner_file_id';
            }

            DB::table('members')
                ->whereNotNull('user_id')
                ->where(function ($query): void {
                    if (Schema::hasColumn('members', 'profile_banner_path')) {
                        $query->whereNotNull('profile_banner_path');
                    }
                    if (Schema::hasColumn('members', 'profile_banner_file_id')) {
                        $query->orWhereNotNull('profile_banner_file_id');
                    }
                })
                ->select($columns)
                ->orderBy('id')
                ->chunk(200, function ($rows): void {
                    foreach ($rows as $row) {
                        $update = [];
                        if (property_exists($row, 'profile_banner_path') && $row->profile_banner_path !== null) {
                            $update['profile_banner_path'] = $row->profile_banner_path;
                        }
                        if (property_exists($row, 'profile_banner_file_id') && $row->profile_banner_file_id !== null) {
                            $update['profile_banner_file_id'] = $row->profile_banner_file_id;
                        }

                        if ($update !== []) {
                            DB::table('users')->where('id', $row->user_id)->update($update);
                        }
                    }
                });
        }

        Schema::table('members', function (Blueprint $table): void {
            if (Schema::hasColumn('members', 'profile_banner_file_id')) {
                $table->dropConstrainedForeignId('profile_banner_file_id');
            }

            if (Schema::hasColumn('members', 'profile_banner_path')) {
                $table->dropColumn('profile_banner_path');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            if (! Schema::hasColumn('members', 'profile_banner_path')) {
                $table->string('profile_banner_path')->nullable()->after('profile_photo_path');
            }

            if (! Schema::hasColumn('members', 'profile_banner_file_id')) {
                $table->foreignId('profile_banner_file_id')
                    ->nullable()
                    ->after('profile_photo_file_id')
                    ->constrained('files')
                    ->nullOnDelete();
            }
        });

        // Copy data back from users → members (only for members rows)
        if (Schema::hasColumn('users', 'profile_banner_path') || Schema::hasColumn('users', 'profile_banner_file_id')) {
            $userColumns = ['id'];
            if (Schema::hasColumn('users', 'profile_banner_path')) {
                $userColumns[] = 'profile_banner_path';
            }
            if (Schema::hasColumn('users', 'profile_banner_file_id')) {
                $userColumns[] = 'profile_banner_file_id';
            }

            DB::table('users')
                ->where(function ($query): void {
                    if (Schema::hasColumn('users', 'profile_banner_path')) {
                        $query->whereNotNull('profile_banner_path');
                    }
                    if (Schema::hasColumn('users', 'profile_banner_file_id')) {
                        $query->orWhereNotNull('profile_banner_file_id');
                    }
                })
                ->select($userColumns)
                ->orderBy('id')
                ->chunk(200, function ($rows): void {
                    foreach ($rows as $row) {
                        $update = [];
                        if (property_exists($row, 'profile_banner_path') && $row->profile_banner_path !== null) {
                            $update['profile_banner_path'] = $row->profile_banner_path;
                        }
                        if (property_exists($row, 'profile_banner_file_id') && $row->profile_banner_file_id !== null) {
                            $update['profile_banner_file_id'] = $row->profile_banner_file_id;
                        }

                        if ($update !== []) {
                            DB::table('members')->where('user_id', $row->id)->update($update);
                        }
                    }
                });
        }

        Schema::table('users', function (Blueprint $table): void {
            if (Schema::hasColumn('users', 'profile_banner_file_id')) {
                $table->dropConstrainedForeignId('profile_banner_file_id');
            }

            if (Schema::hasColumn('users', 'profile_banner_path')) {
                $table->dropColumn('profile_banner_path');
            }
        });
    }
};
