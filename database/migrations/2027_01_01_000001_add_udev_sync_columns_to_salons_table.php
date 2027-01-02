<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('salons')) {
            return;
        }

        Schema::table('salons', function (Blueprint $table) {
            if (! Schema::hasColumn('salons', 'udev_external_id')) {
                $table->string('udev_external_id', 100)->nullable()->after('logo_path');
            }
            if (! Schema::hasColumn('salons', 'udev_customer_id')) {
                $table->unsignedBigInteger('udev_customer_id')->nullable()->after('udev_external_id');
            }
            if (! Schema::hasColumn('salons', 'udev_synced_at')) {
                $table->timestamp('udev_synced_at')->nullable()->after('udev_customer_id');
            }
            if (! Schema::hasColumn('salons', 'udev_sync_error')) {
                $table->string('udev_sync_error', 255)->nullable()->after('udev_synced_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('salons')) {
            return;
        }

        // Cegah penghapusan kolom jika sudah ada data sinkronisasi UDEV tersimpan.
        if (
            Schema::hasColumn('salons', 'udev_synced_at') &&
            DB::table('salons')->whereNotNull('udev_synced_at')->exists()
        ) {
            return;
        }

        Schema::table('salons', function (Blueprint $table) {
            foreach (['udev_sync_error', 'udev_synced_at', 'udev_customer_id', 'udev_external_id'] as $col) {
                if (Schema::hasColumn('salons', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
