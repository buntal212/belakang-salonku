<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class MigrationSafetyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pastikan setiap test berjalan di SQLite :memory: dengan foreign key enforcement aktif.
        DB::statement('PRAGMA foreign_keys = ON');
    }

    public function test_fresh_database_runs_all_migrations_cleanly_and_protects_financial_history(): void
    {
        $exitCode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitCode, Artisan::output());

        $this->assertTrue(Schema::hasColumns('cashier_payments', ['discount', 'customer_phone', 'salon_id']));
        $this->assertTrue(Schema::hasColumns('users', ['receipt_footer_title', 'receipt_footer_message', 'role', 'salon_id', 'active_salon_id']));
        $this->assertTrue(Schema::hasColumns('salons', [
            'owner_id',
            'name',
            'phone',
            'address',
            'logo_path',
            'udev_external_id',
            'udev_customer_id',
            'udev_synced_at',
            'udev_sync_error',
            'receipt_footer_title',
            'receipt_footer_message',
        ]));
        $this->assertTrue(Schema::hasTable('beban_headers'));
        $this->assertTrue(Schema::hasTable('beban_rincis'));

        // Uji proteksi restrictOnDelete: salon yang memiliki histori keuangan tidak boleh bisa terhapus cascade.
        $ownerId = DB::table('users')->insertGetId([
            'username' => 'owner_fresh',
            'role' => 'owner',
            'name' => 'Owner Fresh',
            'salon_name' => 'Salon Fresh',
            'email' => 'owner_fresh@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salonId = DB::table('salons')->insertGetId([
            'owner_id' => $ownerId,
            'name' => 'Salon Fresh',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('cashier_payments')->insert([
            'user_id' => $ownerId,
            'salon_id' => $salonId,
            'created_by' => $ownerId,
            'invoice_number' => 'KSR-FRESH-001',
            'payment_method' => 'cash',
            'subtotal' => 50000,
            'discount' => 0,
            'total' => 50000,
            'amount_paid' => 50000,
            'change_amount' => 0,
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('beban_headers')->insert([
            'salon_id' => $salonId,
            'user_id' => $ownerId,
            'created_by' => $ownerId,
            'nomor_beban' => 'BBN-FRESH-001',
            'tanggal' => now()->toDateString(),
            'metode_pembayaran' => 'cash',
            'total' => 25000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);
        DB::table('salons')->where('id', $salonId)->delete();
    }

    public function test_legacy_database_with_preexisting_columns_and_edge_cases_migrates_safely(): void
    {
        $this->runMigrationsUpTo('2026_08_04_000002_add_pengaturan_menu.php');

        // Simulasikan 4 kolom yang sudah ada di server HOMELAB sebelum migration 2026_08_07_*.
        Schema::table('cashier_payments', function (Blueprint $table) {
            $table->decimal('discount', 15, 2)->default(0)->after('subtotal');
            $table->string('customer_phone', 255)->nullable()->after('customer_name');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('receipt_footer_title', 255)->nullable()->after('address');
            $table->text('receipt_footer_message')->nullable()->after('receipt_footer_title');
        });

        $longFooterTitle = str_repeat('Terima kasih banyak atas kunjungan Anda ke Salon Cantik! ', 3); // > 100 chars
        $longFooterMessage = str_repeat('Silakan datang kembali untuk perawatan terbaik bersama tim profesional kami. ', 5); // > 255 chars
        $longPhone = '+62 812-3456-7890 ext 99999'; // > 20 chars

        $saId = DB::table('users')->insertGetId([
            'username' => 'sa',
            'name' => 'Super Admin',
            'email' => 'sa@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ownerAId = DB::table('users')->insertGetId([
            'username' => 'owner_a',
            'name' => 'Owner A',
            'salon_name' => 'Salon A',
            'email' => 'owner_a@example.test',
            'phone' => '081234567890',
            'address' => 'Jl. A No. 1',
            'receipt_footer_title' => $longFooterTitle,
            'receipt_footer_message' => $longFooterMessage,
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'subscription_started_at' => now()->subDays(5),
            'subscription_ends_at' => now()->addDays(25),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Edge case: username NULL pada database legacy.
        $ownerNullUsernameId = DB::table('users')->insertGetId([
            'username' => null,
            'name' => 'Owner Tanpa Username',
            'salon_name' => 'Salon Legacy Null',
            'email' => 'nulluser@example.test',
            'phone' => '081299998888',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Edge case: salon_name NULL tapi punya transaksi kasir.
        $ownerNullSalonNameId = DB::table('users')->insertGetId([
            'username' => 'owner_c',
            'name' => 'Owner C',
            'salon_name' => null,
            'email' => 'owner_c@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('pelayanan_salons')->insert([
            ['user_id' => $ownerAId, 'nama_pelayanan' => 'Potong Rambut', 'harga' => 40000, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $ownerNullUsernameId, 'nama_pelayanan' => 'Creambath', 'harga' => 60000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        DB::table('cashier_payments')->insert([
            [
                'user_id' => $ownerAId,
                'created_by' => $ownerAId,
                'invoice_number' => 'KSR-LEGACY-A1',
                'customer_name' => 'Pelanggan A',
                'customer_phone' => $longPhone,
                'payment_method' => 'cash',
                'subtotal' => 40000,
                'discount' => 5000,
                'total' => 35000,
                'amount_paid' => 40000,
                'change_amount' => 5000,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $ownerNullUsernameId,
                'created_by' => $ownerNullUsernameId,
                'invoice_number' => 'KSR-LEGACY-B1',
                'customer_name' => 'Pelanggan B',
                'customer_phone' => null,
                'payment_method' => 'qris',
                'subtotal' => 60000,
                'discount' => 0,
                'total' => 60000,
                'amount_paid' => 60000,
                'change_amount' => 0,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $ownerNullSalonNameId,
                'created_by' => $ownerNullSalonNameId,
                'invoice_number' => 'KSR-LEGACY-C1',
                'customer_name' => 'Pelanggan C',
                'customer_phone' => null,
                'payment_method' => 'transfer',
                'subtotal' => 75000,
                'discount' => 0,
                'total' => 75000,
                'amount_paid' => 75000,
                'change_amount' => 0,
                'paid_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        DB::table('subscription_payments')->insert([
            'user_id' => $ownerAId,
            'duration_days' => 30,
            'amount' => 100000,
            'paid_at' => now()->subDays(5),
            'confirmed_at' => now()->subDays(5),
            'confirmed_by' => $saId,
            'reference' => 'SUB-LEGACY-001',
            'previous_ends_at' => null,
            'new_ends_at' => now()->addDays(25),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $countsBefore = [
            'users' => DB::table('users')->count(),
            'pelayanan_salons' => DB::table('pelayanan_salons')->count(),
            'cashier_payments' => DB::table('cashier_payments')->count(),
            'subscription_payments' => DB::table('subscription_payments')->count(),
        ];

        // Jalankan seluruh migration pending (2026_08_07_* hingga 2027_01_01_*).
        $exitCode = Artisan::call('migrate', ['--force' => true]);
        $this->assertSame(0, $exitCode, Artisan::output());

        // 1. Jumlah record sebelum dan sesudah harus identik (zero data loss).
        $this->assertSame($countsBefore['users'], DB::table('users')->count());
        $this->assertSame($countsBefore['pelayanan_salons'], DB::table('pelayanan_salons')->count());
        $this->assertSame($countsBefore['cashier_payments'], DB::table('cashier_payments')->count());
        $this->assertSame($countsBefore['subscription_payments'], DB::table('subscription_payments')->count());

        // 2. Validasi data legacy panjang tidak terpotong.
        $paymentA = DB::table('cashier_payments')->where('invoice_number', 'KSR-LEGACY-A1')->first();
        $this->assertSame($longPhone, $paymentA->customer_phone);
        $this->assertEquals(5000.00, (float) $paymentA->discount);

        $salonA = DB::table('salons')->where('owner_id', $ownerAId)->first();
        $this->assertNotNull($salonA);
        $this->assertSame($longFooterTitle, $salonA->receipt_footer_title);
        $this->assertSame($longFooterMessage, $salonA->receipt_footer_message);

        // 3. Validasi role dan pemetaan owner (termasuk username NULL dan salon_name NULL).
        $this->assertSame('super_admin', DB::table('users')->where('id', $saId)->value('role'));
        $this->assertNull(DB::table('salons')->where('owner_id', $saId)->first());

        $salonB = DB::table('salons')->where('owner_id', $ownerNullUsernameId)->first();
        $salonC = DB::table('salons')->where('owner_id', $ownerNullSalonNameId)->first();
        $this->assertNotNull($salonB);
        $this->assertNotNull($salonC);
        $this->assertSame('Owner C', $salonC->name);

        $this->assertSame((int) $salonA->id, (int) DB::table('users')->where('id', $ownerAId)->value('active_salon_id'));
        $this->assertSame((int) $salonB->id, (int) DB::table('users')->where('id', $ownerNullUsernameId)->value('active_salon_id'));
        $this->assertSame((int) $salonC->id, (int) DB::table('users')->where('id', $ownerNullSalonNameId)->value('active_salon_id'));

        // 4. Zero orphan transactions & isolasi tenant terjaga.
        $this->assertSame(0, DB::table('pelayanan_salons')->whereNull('salon_id')->count());
        $this->assertSame(0, DB::table('cashier_payments')->whereNull('salon_id')->count());
        $this->assertSame(0, DB::table('subscription_payments')->whereNull('salon_id')->count());

        $this->assertSame((int) $salonA->id, (int) $paymentA->salon_id);
        $this->assertSame((int) $salonB->id, (int) DB::table('cashier_payments')->where('invoice_number', 'KSR-LEGACY-B1')->value('salon_id'));
        $this->assertSame((int) $salonC->id, (int) DB::table('cashier_payments')->where('invoice_number', 'KSR-LEGACY-C1')->value('salon_id'));
        $this->assertSame((int) $salonA->id, (int) DB::table('subscription_payments')->where('reference', 'SUB-LEGACY-001')->value('salon_id'));
    }

    public function test_partial_ddl_failure_rerun_preserves_kasir_role_active_salon_and_backfills_idempotently(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        $ownerId = DB::table('users')->insertGetId([
            'username' => 'owner_partial',
            'role' => 'owner',
            'name' => 'Owner Partial',
            'salon_name' => 'Salon Utama',
            'email' => 'owner_partial@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salon1Id = DB::table('salons')->insertGetId([
            'owner_id' => $ownerId,
            'name' => 'Salon Utama',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salon2Id = DB::table('salons')->insertGetId([
            'owner_id' => $ownerId,
            'name' => 'Salon Kedua',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Owner sudah memilih salon2 sebagai active_salon_id — tidak boleh tertimpa saat backfill ulang.
        DB::table('users')->where('id', $ownerId)->update(['active_salon_id' => $salon2Id]);

        // Kasir existing dengan role='kasir' dan salon_id=$salon1Id — tidak boleh tertimpa menjadi owner.
        $kasirId = DB::table('users')->insertGetId([
            'username' => 'kasir_partial',
            'role' => 'kasir',
            'salon_id' => $salon1Id,
            'active_salon_id' => $salon1Id,
            'name' => 'Kasir Satu',
            'salon_name' => 'Salon Utama',
            'email' => 'kasir_partial@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Transaksi yang tertinggal dengan salon_id NULL (user_id menunjuk ke kasir).
        DB::table('cashier_payments')->insert([
            'user_id' => $kasirId,
            'salon_id' => null,
            'created_by' => $kasirId,
            'invoice_number' => 'KSR-PARTIAL-001',
            'payment_method' => 'cash',
            'subtotal' => 30000,
            'discount' => 0,
            'total' => 30000,
            'amount_paid' => 30000,
            'change_amount' => 0,
            'paid_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Simulasikan migration multi-salon dijalankan ulang pasca kegagalan parsial DDL.
        $migration = require database_path('migrations/2026_12_30_000001_create_multi_salon_architecture.php');
        $migration->up();
        $migration->up();

        // Tidak ada salon duplikat yang terbuat.
        $this->assertSame(2, DB::table('salons')->count());
        // Role kasir tetap terjaga dan tidak dibuatkan salon sendiri.
        $this->assertSame('kasir', DB::table('users')->where('id', $kasirId)->value('role'));
        $this->assertSame(0, DB::table('salons')->where('owner_id', $kasirId)->count());
        // active_salon_id owner yang sudah valid tetap terjaga.
        $this->assertSame($salon2Id, (int) DB::table('users')->where('id', $ownerId)->value('active_salon_id'));
        // Transaksi yang sebelumnya salon_id NULL berhasil dipetakan ke salon kasir.
        $this->assertSame($salon1Id, (int) DB::table('cashier_payments')->where('invoice_number', 'KSR-PARTIAL-001')->value('salon_id'));
    }

    public function test_rollback_is_non_destructive_for_legacy_columns_and_populated_tables(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        $ownerId = DB::table('users')->insertGetId([
            'username' => 'owner_rb',
            'role' => 'owner',
            'name' => 'Owner Rollback',
            'salon_name' => 'Salon Rollback',
            'email' => 'owner_rb@example.test',
            'password' => Hash::make('secret123'),
            'flaging' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $salonId = DB::table('salons')->insertGetId([
            'owner_id' => $ownerId,
            'name' => 'Salon Rollback',
            'logo_path' => 'salon-logos/test.png',
            'udev_external_id' => 'SALON-1',
            'udev_synced_at' => now(),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('beban_headers')->insert([
            'salon_id' => $salonId,
            'user_id' => $ownerId,
            'created_by' => $ownerId,
            'nomor_beban' => 'BBN-RB-001',
            'tanggal' => now()->toDateString(),
            'metode_pembayaran' => 'cash',
            'total' => 15000,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Panggil down() pada seluruh migration yang diaudit — tidak boleh menghapus kolom legacy maupun tabel berisi data.
        foreach ([
            '2027_01_01_000001_add_udev_sync_columns_to_salons_table.php',
            '2026_12_31_000002_create_beban_tables.php',
            '2026_12_31_000001_add_logo_path_to_salons_table.php',
            '2026_12_30_000001_create_multi_salon_architecture.php',
            '2026_08_07_000002_add_receipt_settings_to_users_table.php',
            '2026_08_07_000001_add_customer_phone_to_cashier_payments_table.php',
            '2026_08_07_000000_add_discount_to_cashier_payments_table.php',
        ] as $file) {
            $migration = require database_path("migrations/{$file}");
            $migration->down();
        }

        $this->assertTrue(Schema::hasColumns('cashier_payments', ['discount', 'customer_phone', 'salon_id']));
        $this->assertTrue(Schema::hasColumns('users', ['receipt_footer_title', 'receipt_footer_message']));
        $this->assertTrue(Schema::hasTable('salons'));
        $this->assertTrue(Schema::hasColumns('salons', ['logo_path', 'udev_synced_at']));
        $this->assertTrue(Schema::hasTable('beban_headers'));
        $this->assertSame(1, DB::table('salons')->count());
        $this->assertSame(1, DB::table('beban_headers')->count());
    }

    private function runMigrationsUpTo(string $stopAtFilename): void
    {
        $files = collect(glob(database_path('migrations/*.php')))
            ->sort()
            ->values();

        foreach ($files as $filePath) {
            $base = basename($filePath);
            $exitCode = Artisan::call('migrate', [
                '--path' => "database/migrations/{$base}",
                '--force' => true,
            ]);
            $this->assertSame(0, $exitCode, "Failed running {$base}: ".Artisan::output());

            if ($base === $stopAtFilename) {
                break;
            }
        }
    }
}
