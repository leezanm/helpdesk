<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Two additions to the configurable aduan notifications:
 *
 * 1. include_wakil — the counterpart of a "bagi pihak" aduan received nothing.
 *    When the represented person has a local account they own the aduan
 *    (report_by_id) and the acting wakil sits in bp_user_id, so include_reporter
 *    reaches only the represented person. When the represented person is
 *    AD-only it is the reverse: the wakil owns the aduan and the represented
 *    person's address sits unused in reports.bp_email. The flag covers whichever
 *    of the two is not the owner.
 *
 * 2. The KIV events. Putting an aduan on hold (tindakan 3) and resuming it
 *    (tindakan 4) only wrote a trail row, so a paused aduan looked abandoned to
 *    the complainant.
 *
 * Existing rows keep the superadmin's choices. include_wakil is switched on only
 * for the two events that already notify the pengadu, which is where the wakil
 * belongs too; the column did not exist before, so no stored preference is
 * overridden.
 *
 * Event keys and labels are written literally on purpose: a migration must keep
 * working even if App\Support\NotificationEvents is refactored later.
 */
return new class extends Migration
{
    private const REPORTER_EVENTS = ['aduan_dihantar_pengadu', 'aduan_selesai_pengadu'];

    private const NEW_EVENTS = [
        'aduan_kiv_mula' => 'Aduan di-KIV — makluman kepada pengadu & pegawai',
        'aduan_kiv_tamat' => 'KIV Tamat / Aduan Disambung Semula',
    ];

    public function up(): void
    {
        Schema::table('notification_settings', function (Blueprint $table) {
            $table->boolean('include_wakil')->default(false)->after('include_assigned_officer');
        });

        DB::table('notification_settings')
            ->whereIn('event_key', self::REPORTER_EVENTS)
            ->update(['include_wakil' => true, 'updated_at' => now()]);

        foreach (self::NEW_EVENTS as $key => $label) {
            // The seeder may already have created the row on a fresh install.
            if (DB::table('notification_settings')->where('event_key', $key)->exists()) {
                continue;
            }

            DB::table('notification_settings')->insert([
                'event_key' => $key,
                'label' => $label,
                'enabled' => true,
                'roles' => json_encode([]),
                'include_reporter' => true,
                'include_assigned_officer' => true,
                'include_wakil' => true,
                'extra_emails' => json_encode([]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('notification_settings')
            ->whereIn('event_key', array_keys(self::NEW_EVENTS))
            ->delete();

        Schema::table('notification_settings', function (Blueprint $table) {
            $table->dropColumn('include_wakil');
        });
    }
};
