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
            Schema::create('salons', function (Blueprint $table) {
                $table->id();
                $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
                $table->string('name');
                $table->string('phone', 20)->nullable();
                $table->text('address')->nullable();
                $table->string('receipt_footer_title', 100)->default('Terima kasih');
                $table->string('receipt_footer_message', 255)->default('Silakan datang kembali');
                $table->boolean('is_active')->default(true);
                $table->timestamp('subscription_started_at')->nullable();
                $table->timestamp('subscription_ends_at')->nullable();
                $table->timestamps();

                $table->index(['owner_id', 'is_active']);
            });
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 20)->default('owner')->after('username')->index();
            }
            if (! Schema::hasColumn('users', 'salon_id')) {
                $table->foreignId('salon_id')->nullable()->after('role')->constrained('salons')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'active_salon_id')) {
                $table->foreignId('active_salon_id')->nullable()->after('salon_id')->constrained('salons')->nullOnDelete();
            }
        });

        Schema::table('pelayanan_salons', function (Blueprint $table) {
            if (! Schema::hasColumn('pelayanan_salons', 'salon_id')) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnDelete();
            }
        });

        Schema::table('cashier_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('cashier_payments', 'salon_id')) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnDelete();
            }
        });

        Schema::table('subscription_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('subscription_payments', 'salon_id')) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnDelete();
            }
        });

        // Safe backfill: preserve all existing owners, salons, services, payments, and subscriptions
        DB::transaction(function () {
            DB::table('users')
                ->where('username', 'sa')
                ->update(['role' => 'super_admin']);

            $owners = DB::table('users')
                ->where('username', '!=', 'sa')
                ->whereNotNull('salon_name')
                ->get();

            foreach ($owners as $owner) {
                $existingSalon = DB::table('salons')
                    ->where('owner_id', $owner->id)
                    ->orderBy('id')
                    ->first();

                $salonId = $existingSalon?->id ?? DB::table('salons')->insertGetId([
                    'owner_id' => $owner->id,
                    'name' => $owner->salon_name,
                    'phone' => $owner->phone,
                    'address' => $owner->address,
                    'receipt_footer_title' => $owner->receipt_footer_title ?: 'Terima kasih',
                    'receipt_footer_message' => $owner->receipt_footer_message ?? 'Silakan datang kembali',
                    'is_active' => (bool) ($owner->flaging ?? true),
                    'subscription_started_at' => $owner->subscription_started_at,
                    'subscription_ends_at' => $owner->subscription_ends_at,
                    'created_at' => $owner->created_at ?? now(),
                    'updated_at' => $owner->updated_at ?? now(),
                ]);

                DB::table('users')
                    ->where('id', $owner->id)
                    ->update([
                        'role' => 'owner',
                        'active_salon_id' => $salonId,
                    ]);

                DB::table('pelayanan_salons')
                    ->where('user_id', $owner->id)
                    ->whereNull('salon_id')
                    ->update(['salon_id' => $salonId]);

                DB::table('cashier_payments')
                    ->where('user_id', $owner->id)
                    ->whereNull('salon_id')
                    ->update(['salon_id' => $salonId]);

                DB::table('subscription_payments')
                    ->where('user_id', $owner->id)
                    ->whereNull('salon_id')
                    ->update(['salon_id' => $salonId]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('subscription_payments', function (Blueprint $table) {
            if (Schema::hasColumn('subscription_payments', 'salon_id')) {
                $table->dropConstrainedForeignId('salon_id');
            }
        });

        Schema::table('cashier_payments', function (Blueprint $table) {
            if (Schema::hasColumn('cashier_payments', 'salon_id')) {
                $table->dropConstrainedForeignId('salon_id');
            }
        });

        Schema::table('pelayanan_salons', function (Blueprint $table) {
            if (Schema::hasColumn('pelayanan_salons', 'salon_id')) {
                $table->dropConstrainedForeignId('salon_id');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'active_salon_id')) {
                $table->dropConstrainedForeignId('active_salon_id');
            }
            if (Schema::hasColumn('users', 'salon_id')) {
                $table->dropConstrainedForeignId('salon_id');
            }
            if (Schema::hasColumn('users', 'role')) {
                $table->dropColumn('role');
            }
        });

        Schema::dropIfExists('salons');
    }
};
