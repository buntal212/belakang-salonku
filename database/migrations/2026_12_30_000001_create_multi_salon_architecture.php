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
                $table->foreignId('owner_id')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
                $table->string('name');
                $table->string('phone', 30)->nullable();
                $table->text('address')->nullable();
                $table->string('receipt_footer_title', 255)->nullable()->default('Terima kasih');
                $table->text('receipt_footer_message')->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamp('subscription_started_at')->nullable();
                $table->timestamp('subscription_ends_at')->nullable();
                $table->timestamps();

                $table->index(['owner_id', 'is_active']);
            });
        } else {
            // Jika tabel salons sudah terbentuk (mis. dari kegagalan parsial DDL sebelumnya),
            // pastikan kolom footer cukup lebar untuk menampung data legacy users tanpa truncating.
            $driver = Schema::getConnection()->getDriverName();
            if (in_array($driver, ['mysql', 'mariadb', 'pgsql'], true)) {
                Schema::table('salons', function (Blueprint $table) {
                    if (Schema::hasColumn('salons', 'phone')) {
                        $table->string('phone', 30)->nullable()->change();
                    }
                    if (Schema::hasColumn('salons', 'receipt_footer_title')) {
                        $table->string('receipt_footer_title', 255)->nullable()->default('Terima kasih')->change();
                    }
                    if (Schema::hasColumn('salons', 'receipt_footer_message')) {
                        $table->text('receipt_footer_message')->nullable()->change();
                    }
                });
            }
        }

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'role')) {
                $table->string('role', 20)->default('owner')->after('username')->index();
            }
            if (! Schema::hasColumn('users', 'salon_id')) {
                $table->foreignId('salon_id')->nullable()->after('role')->constrained('salons')->cascadeOnUpdate()->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'active_salon_id')) {
                $table->foreignId('active_salon_id')->nullable()->after('salon_id')->constrained('salons')->cascadeOnUpdate()->nullOnDelete();
            }
        });

        if (Schema::hasTable('pelayanan_salons') && ! Schema::hasColumn('pelayanan_salons', 'salon_id')) {
            Schema::table('pelayanan_salons', function (Blueprint $table) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnUpdate()->restrictOnDelete();
            });
        }

        if (Schema::hasTable('cashier_payments') && ! Schema::hasColumn('cashier_payments', 'salon_id')) {
            Schema::table('cashier_payments', function (Blueprint $table) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnUpdate()->restrictOnDelete();
            });
        }

        if (Schema::hasTable('subscription_payments') && ! Schema::hasColumn('subscription_payments', 'salon_id')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $table->foreignId('salon_id')->nullable()->after('user_id')->constrained('salons')->cascadeOnUpdate()->restrictOnDelete();
            });
        }

        $this->backfillMultiSalonData();
    }

    public function down(): void
    {
        // Cegah penghapusan struktur multi-salon jika sudah ada data salon/tenant agar tidak kehilangan data.
        if (Schema::hasTable('salons') && DB::table('salons')->exists()) {
            return;
        }

        if (Schema::hasTable('subscription_payments') && Schema::hasColumn('subscription_payments', 'salon_id')) {
            Schema::table('subscription_payments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('salon_id');
            });
        }

        if (Schema::hasTable('cashier_payments') && Schema::hasColumn('cashier_payments', 'salon_id')) {
            Schema::table('cashier_payments', function (Blueprint $table) {
                $table->dropConstrainedForeignId('salon_id');
            });
        }

        if (Schema::hasTable('pelayanan_salons') && Schema::hasColumn('pelayanan_salons', 'salon_id')) {
            Schema::table('pelayanan_salons', function (Blueprint $table) {
                $table->dropConstrainedForeignId('salon_id');
            });
        }

        if (Schema::hasTable('users')) {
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
        }

        Schema::dropIfExists('salons');
    }

    private function backfillMultiSalonData(): void
    {
        DB::transaction(function () {
            $hasReceiptTitle = Schema::hasColumn('users', 'receipt_footer_title');
            $hasReceiptMessage = Schema::hasColumn('users', 'receipt_footer_message');

            // 1. Pastikan super admin 'sa' memiliki role super_admin.
            DB::table('users')
                ->where('username', 'sa')
                ->update(['role' => 'super_admin']);

            // 2. Pastikan user non-sa yang belum memiliki role valid diset sebagai owner (tanpa menimpa role kasir/super_admin existing).
            DB::table('users')
                ->where(function ($query) {
                    $query->whereNull('username')
                        ->orWhere('username', '!=', 'sa');
                })
                ->where(function ($query) {
                    $query->whereNull('role')
                        ->orWhere('role', '')
                        ->orWhereNotIn('role', ['super_admin', 'owner', 'kasir']);
                })
                ->update(['role' => 'owner']);

            // 3. Kumpulkan user_id yang memiliki data operasional/transaksi meskipun salon_name-nya NULL.
            $userIdsWithData = collect();
            foreach (['pelayanan_salons', 'cashier_payments', 'subscription_payments'] as $table) {
                if (Schema::hasTable($table)) {
                    $userIdsWithData = $userIdsWithData->merge(
                        DB::table($table)->whereNotNull('user_id')->distinct()->pluck('user_id')
                    );
                }
            }
            $userIdsWithData = $userIdsWithData->unique()->values()->all();

            // 4. Ambil seluruh calon owner (termasuk yang username-nya NULL, kecualikan sa dan kasir).
            $owners = DB::table('users')
                ->where(function ($query) {
                    $query->whereNull('username')
                        ->orWhere('username', '!=', 'sa');
                })
                ->where(function ($query) {
                    $query->whereNull('role')
                        ->orWhere('role', 'owner');
                })
                ->where(function ($query) use ($userIdsWithData) {
                    $query->where(function ($sub) {
                        $sub->whereNotNull('salon_name')
                            ->where('salon_name', '!=', '');
                    });

                    if (! empty($userIdsWithData)) {
                        $query->orWhereIn('id', $userIdsWithData);
                    }
                })
                ->orderBy('id')
                ->get();

            $existingSalonIds = DB::table('salons')->pluck('id')->flip()->all();

            foreach ($owners as $owner) {
                $existingSalon = DB::table('salons')
                    ->where('owner_id', $owner->id)
                    ->orderBy('id')
                    ->first();

                if ($existingSalon) {
                    $salonId = (int) $existingSalon->id;
                } else {
                    $resolvedName = trim((string) ($owner->salon_name ?? ''));
                    if ($resolvedName === '') {
                        $resolvedName = trim((string) ($owner->name ?? ''))
                            ?: (trim((string) ($owner->username ?? '')) ?: "Salon #{$owner->id}");
                    }

                    $footerTitle = $hasReceiptTitle ? ($owner->receipt_footer_title ?? null) : null;
                    $footerMessage = $hasReceiptMessage ? ($owner->receipt_footer_message ?? null) : null;

                    $salonId = (int) DB::table('salons')->insertGetId([
                        'owner_id' => $owner->id,
                        'name' => $resolvedName,
                        'phone' => $owner->phone ?? null,
                        'address' => $owner->address ?? null,
                        'receipt_footer_title' => ($footerTitle !== null && $footerTitle !== '') ? $footerTitle : 'Terima kasih',
                        'receipt_footer_message' => $footerMessage !== null ? $footerMessage : 'Silakan datang kembali',
                        'is_active' => (bool) ($owner->flaging ?? true),
                        'subscription_started_at' => $owner->subscription_started_at ?? null,
                        'subscription_ends_at' => $owner->subscription_ends_at ?? null,
                        'created_at' => $owner->created_at ?? now(),
                        'updated_at' => $owner->updated_at ?? now(),
                    ]);
                    $existingSalonIds[$salonId] = true;
                }

                // Jangan timpa active_salon_id yang sudah valid.
                $currentActiveSalonId = $owner->active_salon_id ?? null;
                $hasValidActiveSalon = $currentActiveSalonId !== null && isset($existingSalonIds[(int) $currentActiveSalonId]);

                $userUpdates = [];
                if (($owner->role ?? null) !== 'owner') {
                    $userUpdates['role'] = 'owner';
                }
                if (! $hasValidActiveSalon) {
                    $userUpdates['active_salon_id'] = $salonId;
                }

                if (! empty($userUpdates)) {
                    DB::table('users')
                        ->where('id', $owner->id)
                        ->update($userUpdates);
                }

                // Backfill transaksi dan layanan milik owner ini yang belum memiliki salon_id.
                foreach (['pelayanan_salons', 'cashier_payments', 'subscription_payments'] as $table) {
                    if (Schema::hasTable($table) && Schema::hasColumn($table, 'salon_id')) {
                        DB::table($table)
                            ->where('user_id', $owner->id)
                            ->whereNull('salon_id')
                            ->update(['salon_id' => $salonId]);
                    }
                }
            }

            // 5. Fallback backfill untuk transaksi/layanan yang masih salon_id IS NULL
            // (misalnya user_id adalah kasir yang terikat ke salon_id atau user dengan active_salon_id valid).
            $ownerSalonMap = DB::table('salons')
                ->orderBy('id')
                ->get(['id', 'owner_id'])
                ->unique('owner_id')
                ->pluck('id', 'owner_id')
                ->all();

            $userSalonMap = DB::table('users')
                ->get(['id', 'salon_id', 'active_salon_id'])
                ->mapWithKeys(function ($u) use ($ownerSalonMap, $existingSalonIds) {
                    $candidate = $u->salon_id
                        ?? $ownerSalonMap[$u->id]
                        ?? $u->active_salon_id
                        ?? null;

                    return [$u->id => ($candidate !== null && isset($existingSalonIds[(int) $candidate])) ? (int) $candidate : null];
                })
                ->filter()
                ->all();

            foreach (['pelayanan_salons', 'cashier_payments', 'subscription_payments'] as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'salon_id')) {
                    continue;
                }

                $unmappedUserIds = DB::table($table)
                    ->whereNull('salon_id')
                    ->whereNotNull('user_id')
                    ->distinct()
                    ->pluck('user_id');

                foreach ($unmappedUserIds as $uid) {
                    if (isset($userSalonMap[$uid])) {
                        DB::table($table)
                            ->where('user_id', $uid)
                            ->whereNull('salon_id')
                            ->update(['salon_id' => $userSalonMap[$uid]]);
                    }
                }
            }
        });
    }
};
