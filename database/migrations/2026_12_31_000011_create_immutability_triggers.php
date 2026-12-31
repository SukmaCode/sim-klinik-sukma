<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** @var list<string> */
    private array $appendOnlyTables = [
        'medical_record_amendments',
        'lab_result_versions',
        'stock_movements',
        'queue_calls',
        'receipt_print_logs',
        'document_access_logs',
        'activity_logs',
        'access_logs',
        'medical_record_access_logs',
        'health_check_logs',
    ];

    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER medical_records_signed_before_update
            BEFORE UPDATE ON medical_records
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'signed' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Signed medical records are immutable; create an amendment instead.';
                END IF;
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER medical_records_signed_before_delete
            BEFORE DELETE ON medical_records
            FOR EACH ROW
            BEGIN
                IF OLD.status = 'signed' THEN
                    SIGNAL SQLSTATE '45000'
                        SET MESSAGE_TEXT = 'Signed medical records are immutable; create an amendment instead.';
                END IF;
            END
        SQL);

        foreach ($this->appendOnlyTables as $table) {
            DB::unprepared(<<<SQL
                CREATE TRIGGER {$table}_no_update
                BEFORE UPDATE ON {$table}
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; UPDATE is not permitted.';
                END
            SQL);

            DB::unprepared(<<<SQL
                CREATE TRIGGER {$table}_no_delete
                BEFORE DELETE ON {$table}
                FOR EACH ROW
                BEGIN
                    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'This table is append-only; DELETE is not permitted.';
                END
            SQL);
        }
    }

    public function down(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (array_reverse($this->appendOnlyTables) as $table) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_delete");
            DB::unprepared("DROP TRIGGER IF EXISTS {$table}_no_update");
        }

        DB::unprepared('DROP TRIGGER IF EXISTS medical_records_signed_before_delete');
        DB::unprepared('DROP TRIGGER IF EXISTS medical_records_signed_before_update');
    }
};
