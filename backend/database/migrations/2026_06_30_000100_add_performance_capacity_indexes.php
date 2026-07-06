<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const INDEXES = [
        'CREATE INDEX IF NOT EXISTS bansos_disbursements_disalurkan_individual_idx ON bansos_disbursements (individual_id) WHERE status = \'disalurkan\'',
        'CREATE INDEX IF NOT EXISTS bansos_disbursements_disalurkan_nominal_idx ON bansos_disbursements (nominal) WHERE status = \'disalurkan\'',
        'CREATE INDEX IF NOT EXISTS bansos_disbursements_program_periode_id_idx ON bansos_disbursements (program_id, periode, id)',
        'CREATE INDEX IF NOT EXISTS bansos_disbursements_individual_salur_idx ON bansos_disbursements (individual_id, tanggal_salur DESC, id DESC)',
        'CREATE INDEX IF NOT EXISTS households_kelurahan_id_id_idx ON households (kelurahan_id, id)',
        'CREATE INDEX IF NOT EXISTS households_desil_idx ON households (desil) WHERE desil IS NOT NULL',
        'CREATE INDEX IF NOT EXISTS individuals_household_id_id_idx ON individuals (household_id, id)',
        'CREATE INDEX IF NOT EXISTS individuals_difabel_id_idx ON individuals (id) WHERE is_difabel = true',
        'CREATE INDEX IF NOT EXISTS disabilities_jenis_idx ON disabilities (jenis)',
        'CREATE INDEX IF NOT EXISTS recipient_links_user_verified_idx ON recipient_links (user_id, verified_at) WHERE verified_at IS NOT NULL',
        'CREATE INDEX IF NOT EXISTS data_right_requests_user_id_id_idx ON data_right_requests (user_id, id DESC)',
        'CREATE INDEX IF NOT EXISTS data_right_requests_nik_hash_id_idx ON data_right_requests (nik_hash, id DESC)',
        'CREATE INDEX IF NOT EXISTS data_right_requests_status_type_id_idx ON data_right_requests (status, type, id DESC)',
        'CREATE INDEX IF NOT EXISTS audit_logs_created_id_idx ON audit_logs (created_at DESC, id DESC)',
        'CREATE INDEX IF NOT EXISTS audit_logs_entity_created_id_idx ON audit_logs (entity, created_at DESC, id DESC)',
        'CREATE INDEX IF NOT EXISTS audit_logs_action_created_id_idx ON audit_logs (action, created_at DESC, id DESC)',
        'CREATE INDEX IF NOT EXISTS audit_logs_actor_created_id_idx ON audit_logs (actor_sub, created_at DESC, id DESC)',
        'CREATE INDEX IF NOT EXISTS import_rows_import_row_no_idx ON import_rows (import_id, row_no)',
        'CREATE INDEX IF NOT EXISTS import_rows_import_id_id_idx ON import_rows (import_id, id)',
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $sql) {
            DB::statement($sql);
        }
    }

    public function down(): void
    {
        foreach ($this->indexNames() as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }

    private function indexNames(): array
    {
        return array_map(fn (string $sql) => explode(' ', $sql)[5], self::INDEXES);
    }
};
