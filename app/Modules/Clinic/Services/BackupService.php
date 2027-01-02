<?php

namespace App\Modules\Clinic\Services;

use App\Models\Clinic;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Clinic\Models\BackupLog;
use App\Modules\Clinic\Models\SystemSetting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PDO;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

// ponytail: Pure-PHP AES-256-CBC + HMAC-SHA256 + gzip backup envelope avoids external backup packages
class BackupService
{
    private const ENVELOPE_MAGIC = 'SIMKBK01';

    private const CIPHER = 'AES-256-CBC';

    private const VERIFY_SCHEMA = 'sim_klinik_restore_verify';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /** @return array{schedule_enabled: bool, retention_days: int, rpo_target_minutes: int, rto_target_minutes: int, offsite_copy_path: string} */
    public function getPolicy(string $clinicId): array
    {
        $row = SystemSetting::query()
            ->where('clinic_id', $clinicId)
            ->where('setting_key', 'backup.policy')
            ->first();

        $value = $row?->setting_value ?? [];

        return [
            'schedule_enabled' => (bool) ($value['schedule_enabled'] ?? true),
            'retention_days' => max(3, (int) ($value['retention_days'] ?? 14)),
            'rpo_target_minutes' => max(15, (int) ($value['rpo_target_minutes'] ?? 60)),
            'rto_target_minutes' => max(15, (int) ($value['rto_target_minutes'] ?? 120)),
            'offsite_copy_path' => (string) ($value['offsite_copy_path'] ?? ''),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{schedule_enabled: bool, retention_days: int, rpo_target_minutes: int, rto_target_minutes: int, offsite_copy_path: string}
     */
    public function updatePolicy(User $actor, array $data, ?Request $request = null): array
    {
        $policy = [
            'schedule_enabled' => (bool) ($data['schedule_enabled'] ?? true),
            'retention_days' => max(3, min(365, (int) ($data['retention_days'] ?? 14))),
            'rpo_target_minutes' => max(15, min(1440, (int) ($data['rpo_target_minutes'] ?? 60))),
            'rto_target_minutes' => max(15, min(1440, (int) ($data['rto_target_minutes'] ?? 120))),
            'offsite_copy_path' => trim((string) ($data['offsite_copy_path'] ?? '')),
        ];

        SystemSetting::query()->updateOrCreate(
            [
                'clinic_id' => $actor->clinic_id,
                'setting_key' => 'backup.policy',
            ],
            [
                'setting_value' => $policy,
                'description' => 'Kebijakan backup terjadwal, retensi, dan target RPO/RTO klinik.',
                'updated_by' => $actor->id,
            ],
        );

        $this->auditLogger->logActivity(
            clinicId: $actor->clinic_id,
            actorUserId: $actor->id,
            module: 'clinic',
            action: 'backup.policy_updated',
            recordType: 'system_settings',
            recordId: $actor->clinic_id,
            newValues: $policy,
            request: $request,
        );

        return $policy;
    }

    public function createEncryptedBackup(
        string $clinicId,
        string $backupType = 'full',
        ?User $actor = null,
        ?Request $request = null,
    ): BackupLog {
        if (! in_array($backupType, ['database', 'files', 'full'], true)) {
            throw ValidationException::withMessages(['backup_type' => 'Tipe backup tidak valid.']);
        }

        $clinic = Clinic::query()->findOrFail($clinicId);
        $policy = $this->getPolicy($clinicId);

        $log = BackupLog::query()->create([
            'clinic_id' => $clinicId,
            'backup_type' => $backupType,
            'storage_location' => 'pending',
            'status' => 'started',
            'started_at' => now(),
            'triggered_by' => $actor?->id,
        ]);

        try {
            $databaseSql = in_array($backupType, ['database', 'full'], true)
                ? $this->exportDatabaseSql()
                : null;

            $files = in_array($backupType, ['files', 'full'], true)
                ? $this->collectPrivateDocuments()
                : [];

            $manifest = [
                'format' => 'sim-klinik-backup-v1',
                'clinic_code' => $clinic->clinic_code,
                'backup_type' => $backupType,
                'created_at' => now()->toIso8601String(),
                'database_sql' => $databaseSql,
                'files' => $files,
            ];

            $json = json_encode($manifest, JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException('Gagal mengodekan manifest backup ke JSON.');
            }

            $envelope = $this->encryptEnvelope($json);
            $safeClinicCode = preg_replace('/[^A-Za-z0-9\-_]/', '_', $clinic->clinic_code) ?: 'CLINIC';
            $shortId = substr(str_replace('-', '', $log->id), 0, 8);
            $relativePath = 'backups/'.$safeClinicCode.'/backup-'.$backupType.'-'.now()->format('Ymd-His').'-'.$shortId.'.simkbk';
            $absPath = $this->privateRootPath().DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

            $dir = dirname($absPath);
            if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
                throw new RuntimeException("Gagal membuat direktori backup: {$dir}");
            }

            if (file_put_contents($absPath, $envelope) === false) {
                throw new RuntimeException('Gagal menulis file backup terenkripsi ke penyimpanan privat.');
            }

            $checksum = hash_file('sha256', $absPath) ?: '';
            $sizeBytes = filesize($absPath) ?: 0;

            $offsiteWarning = null;
            if ($policy['offsite_copy_path'] !== '') {
                $offsiteDir = $policy['offsite_copy_path'];
                if (is_dir($offsiteDir) && is_writable($offsiteDir)) {
                    $fileName = basename($absPath);
                    @copy($absPath, rtrim($offsiteDir, '\\/').DIRECTORY_SEPARATOR.$fileName);
                    @file_put_contents(rtrim($offsiteDir, '\\/').DIRECTORY_SEPARATOR.$fileName.'.sha256', "{$checksum}  {$fileName}\n");
                } else {
                    $offsiteWarning = 'Lokasi salinan offsite belum tersedia atau tidak dapat ditulis.';
                }
            }

            $log->forceFill([
                'storage_location' => $relativePath,
                'status' => 'succeeded',
                'size_bytes' => $sizeBytes,
                'checksum' => $checksum,
                'finished_at' => now(),
            ])->save();

            $this->pruneExpiredBackups($clinicId, $policy['retention_days']);

            $this->auditLogger->logActivity(
                clinicId: $clinicId,
                actorUserId: $actor?->id,
                module: 'clinic',
                action: 'backup.created',
                recordType: 'backup_logs',
                recordId: $log->id,
                newValues: [
                    'backup_type' => $backupType,
                    'storage_location' => $relativePath,
                    'size_bytes' => $sizeBytes,
                    'checksum_prefix' => substr($checksum, 0, 12),
                    'files_count' => count($files),
                    ...($offsiteWarning ? ['offsite_warning' => $offsiteWarning] : []),
                ],
                request: $request,
            );

            return $log->fresh();
        } catch (Throwable $e) {
            $log->forceFill([
                'status' => 'failed',
                'error_message' => $e->getMessage(),
                'finished_at' => now(),
            ])->save();

            throw $e;
        }
    }

    /**
     * @return array{tables_restored: int, clinics_count: int, files_verified: int, sql_bytes: int, restore_tested: bool, elapsed_ms: int}
     */
    public function verifyBackup(
        BackupLog $log,
        ?User $actor = null,
        bool $runSandboxSqlRestore = false,
        ?Request $request = null,
    ): array {
        $start = hrtime(true);
        $absPath = $this->resolveDownloadPath($log);

        $actualChecksum = hash_file('sha256', $absPath) ?: '';
        if (empty($log->checksum) || ! hash_equals(strtolower((string) $log->checksum), strtolower($actualChecksum))) {
            throw ValidationException::withMessages([
                'backup' => 'Checksum SHA-256 file backup tidak cocok. File kemungkinan rusak atau dimodifikasi.',
            ]);
        }

        $envelope = file_get_contents($absPath);
        if ($envelope === false) {
            throw ValidationException::withMessages([
                'backup' => 'Gagal membaca file backup terenkripsi.',
            ]);
        }

        $json = $this->decryptEnvelope($envelope);
        $manifest = json_decode($json, true);
        if (! is_array($manifest) || ($manifest['format'] ?? '') !== 'sim-klinik-backup-v1') {
            throw ValidationException::withMessages([
                'backup' => 'Format manifest backup di dalam arsip tidak valid.',
            ]);
        }

        $filesVerified = 0;
        foreach ($manifest['files'] ?? [] as $fileEntry) {
            if (! is_array($fileEntry)) {
                throw ValidationException::withMessages(['backup' => 'Entri berkas backup tidak valid.']);
            }
            $decoded = base64_decode((string) ($fileEntry['content_base64'] ?? ''), true);
            if ($decoded === false || ! hash_equals((string) ($fileEntry['sha256'] ?? ''), hash('sha256', $decoded))) {
                throw ValidationException::withMessages([
                    'backup' => 'Integritas berkas pasien di dalam arsip backup gagal diverifikasi.',
                ]);
            }
            $filesVerified++;
        }

        $sql = isset($manifest['database_sql']) && is_string($manifest['database_sql']) ? $manifest['database_sql'] : '';
        $sqlBytes = strlen($sql);
        $tablesRestored = 0;
        $clinicsCount = 0;
        $restoreTested = false;

        if (in_array($log->backup_type, ['database', 'full'], true)) {
            if ($sqlBytes === 0) {
                throw ValidationException::withMessages([
                    'backup' => 'Dump SQL database di dalam backup kosong.',
                ]);
            }

            foreach (['clinics', 'patients', 'medical_records', 'payments'] as $requiredTable) {
                if (! str_contains($sql, "`{$requiredTable}`")) {
                    throw ValidationException::withMessages([
                        'backup' => "Tabel inti '{$requiredTable}' tidak ditemukan di dalam backup SQL.",
                    ]);
                }
            }

            if ($runSandboxSqlRestore) {
                $restoreStats = $this->restoreSqlToVerifySchema($sql);
                $tablesRestored = $restoreStats['tables_restored'];
                $clinicsCount = $restoreStats['clinics_count'];
                $restoreTested = true;
            }
        }

        $elapsedMs = (int) round((hrtime(true) - $start) / 1_000_000);

        $log->forceFill([
            'status' => 'verified',
            'verified_at' => now(),
            'error_message' => null,
        ])->save();

        $this->auditLogger->logActivity(
            clinicId: $log->clinic_id,
            actorUserId: $actor?->id,
            module: 'clinic',
            action: 'backup.verified',
            recordType: 'backup_logs',
            recordId: $log->id,
            newValues: [
                'restore_tested' => $restoreTested,
                'tables_restored' => $tablesRestored,
                'clinics_count' => $clinicsCount,
                'files_verified' => $filesVerified,
                'elapsed_ms' => $elapsedMs,
            ],
            request: $request,
        );

        return [
            'tables_restored' => $tablesRestored,
            'clinics_count' => $clinicsCount,
            'files_verified' => $filesVerified,
            'sql_bytes' => $sqlBytes,
            'restore_tested' => $restoreTested,
            'elapsed_ms' => $elapsedMs,
        ];
    }

    public function resolveDownloadPath(BackupLog $log): string
    {
        $relative = str_replace(['..', '\\'], ['', '/'], (string) $log->storage_location);
        if ($relative === '' || $relative === 'pending' || ! str_starts_with($relative, 'backups/')) {
            throw ValidationException::withMessages([
                'backup' => 'Lokasi file backup tidak valid.',
            ]);
        }

        $root = realpath($this->privateRootPath());
        $absPath = $root !== false ? $root.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relative) : '';

        if ($absPath === '' || ! is_file($absPath)) {
            throw ValidationException::withMessages([
                'backup' => 'File backup tidak ditemukan di penyimpanan privat server.',
            ]);
        }

        $resolved = realpath($absPath);
        if ($resolved === false || ! str_starts_with($resolved, $root)) {
            throw ValidationException::withMessages([
                'backup' => 'Akses file backup ditolak.',
            ]);
        }

        return $resolved;
    }

    private function exportDatabaseSql(): string
    {
        // Use pure-PHP PDO exporter inside active transactions (e.g. PHPUnit RefreshDatabase)
        // so uncommitted test rows are captured without breaking the outer transaction.
        $mysqldump = $this->findMysqlBinary('mysqldump', (string) config('services.backup.mysqldump_path', ''));
        if (DB::transactionLevel() === 0 && $mysqldump !== null) {
            return $this->exportViaMysqldump($mysqldump);
        }

        return $this->exportDatabaseViaPdo();
    }

    private function exportViaMysqldump(string $binary): string
    {
        $cfg = config('database.connections.'.config('database.default'));
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? '3306');
        $database = (string) ($cfg['database'] ?? '');
        $username = (string) ($cfg['username'] ?? 'root');
        $password = (string) ($cfg['password'] ?? '');

        $args = [
            $binary,
            "--host={$host}",
            "--port={$port}",
            "--user={$username}",
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--no-tablespaces',
            '--skip-triggers',
            '--set-gtid-purged=OFF',
            $database,
        ];

        $env = $password !== '' ? ['MYSQL_PWD' => $password] : [];
        $process = new Process($args, null, $env);
        $process->setTimeout(120);
        $process->run();

        if (! $process->isSuccessful()) {
            // Fallback cleanly to PDO exporter if mysqldump flags mismatch
            return $this->exportDatabaseViaPdo();
        }

        $output = $process->getOutput();
        if (trim($output) === '') {
            throw new RuntimeException('mysqldump menghasilkan output kosong.');
        }

        return $output;
    }

    private function exportDatabaseViaPdo(): string
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $database = (string) $connection->getDatabaseName();

        $tables = $connection->select(
            'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = ? ORDER BY TABLE_NAME',
            [$database, 'BASE TABLE'],
        );

        $lines = [
            '-- SIM Klinik PDO Backup Export',
            '-- Database: '.$database,
            'SET NAMES utf8mb4;',
            'SET FOREIGN_KEY_CHECKS=0;',
            '',
        ];

        foreach ($tables as $tableRow) {
            $table = (string) $tableRow->TABLE_NAME;
            $quotedTable = '`'.str_replace('`', '``', $table).'`';

            $createRow = $connection->selectOne("SHOW CREATE TABLE {$quotedTable}");
            $createSql = $createRow?->{'Create Table'} ?? null;
            if (! is_string($createSql)) {
                continue;
            }

            $lines[] = "DROP TABLE IF EXISTS {$quotedTable};";
            $lines[] = $createSql.';';
            $lines[] = '';

            // Exclude STORED/VIRTUAL generated columns to avoid MySQL Error 3105 on restore
            $columns = $connection->select(
                'SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND EXTRA NOT LIKE ? ORDER BY ORDINAL_POSITION',
                [$database, $table, '%GENERATED%'],
            );

            $colNames = array_map(fn ($c): string => (string) $c->COLUMN_NAME, $columns);
            if (count($colNames) === 0) {
                continue;
            }

            $quotedCols = implode(', ', array_map(fn (string $c): string => '`'.str_replace('`', '``', $c).'`', $colNames));
            $rows = $connection->table($table)->select($colNames)->get();

            foreach ($rows as $row) {
                $rowArr = (array) $row;
                $values = [];
                foreach ($colNames as $col) {
                    $val = $rowArr[$col] ?? null;
                    if ($val === null) {
                        $values[] = 'NULL';
                    } elseif (is_bool($val)) {
                        $values[] = $val ? '1' : '0';
                    } elseif (is_int($val) || is_float($val)) {
                        $values[] = (string) $val;
                    } else {
                        $values[] = $pdo->quote((string) $val);
                    }
                }
                $lines[] = "INSERT INTO {$quotedTable} ({$quotedCols}) VALUES (".implode(', ', $values).');';
            }

            $lines[] = '';
        }

        $lines[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $lines)."\n";
    }

    /** @return list<array{path: string, size: int, sha256: string, content_base64: string}> */
    private function collectPrivateDocuments(): array
    {
        $root = $this->privateRootPath().DIRECTORY_SEPARATOR.'patient-documents';
        if (! is_dir($root)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if (! $fileInfo->isFile()) {
                continue;
            }
            $abs = $fileInfo->getPathname();
            $relative = ltrim(str_replace('\\', '/', substr($abs, strlen($root))), '/');
            $content = file_get_contents($abs);
            if ($content === false) {
                continue;
            }
            $files[] = [
                'path' => $relative,
                'size' => strlen($content),
                'sha256' => hash('sha256', $content),
                'content_base64' => base64_encode($content),
            ];
        }

        return $files;
    }

    /** @return array{tables_restored: int, clinics_count: int} */
    private function restoreSqlToVerifySchema(string $sql): array
    {
        $cfg = config('database.connections.'.config('database.default'));
        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (string) ($cfg['port'] ?? '3306');
        $username = (string) ($cfg['username'] ?? 'root');
        $password = (string) ($cfg['password'] ?? '');

        // Always use a brand-new standalone PDO connection so active Laravel transactions are unaffected
        $adminPdo = new PDO(
            "mysql:host={$host};port={$port};charset=utf8mb4",
            $username,
            $password,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );

        $schema = self::VERIFY_SCHEMA;
        $adminPdo->exec("DROP DATABASE IF EXISTS `{$schema}`");
        $adminPdo->exec("CREATE DATABASE `{$schema}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci");

        try {
            $mysqlExe = $this->findMysqlBinary('mysql', (string) config('services.backup.mysql_path', ''));
            if ($mysqlExe !== null) {
                $tmpSql = tempnam(sys_get_temp_dir(), 'simk_verify_');
                if ($tmpSql === false) {
                    throw new RuntimeException('Gagal membuat file SQL sementara untuk uji restore.');
                }

                try {
                    file_put_contents($tmpSql, $sql);
                    $env = $password !== '' ? ['MYSQL_PWD' => $password] : [];
                    $process = new Process([
                        $mysqlExe,
                        "--host={$host}",
                        "--port={$port}",
                        "--user={$username}",
                        '--default-character-set=utf8mb4',
                        $schema,
                    ], null, $env);
                    $process->setTimeout(120);
                    $process->setInput(file_get_contents($tmpSql) ?: '');
                    $process->run();

                    if (! $process->isSuccessful()) {
                        throw new RuntimeException('Uji restore MySQL gagal: '.$process->getErrorOutput());
                    }
                } finally {
                    @unlink($tmpSql);
                }
            } else {
                $verifyPdo = new PDO(
                    "mysql:host={$host};port={$port};dbname={$schema};charset=utf8mb4",
                    $username,
                    $password,
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
                );
                $verifyPdo->exec($sql);
            }

            $verifyPdo = new PDO(
                "mysql:host={$host};port={$port};dbname={$schema};charset=utf8mb4",
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
            );

            $tablesRestored = (int) $verifyPdo->query(
                "SELECT COUNT(*) FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = '{$schema}' AND TABLE_TYPE = 'BASE TABLE'"
            )->fetchColumn();

            $clinicsCount = (int) $verifyPdo->query('SELECT COUNT(*) FROM clinics')->fetchColumn();

            return [
                'tables_restored' => $tablesRestored,
                'clinics_count' => $clinicsCount,
            ];
        } finally {
            $adminPdo->exec("DROP DATABASE IF EXISTS `{$schema}`");
        }
    }

    private function encryptEnvelope(string $plaintext): string
    {
        $compressed = gzencode($plaintext, 6);
        if ($compressed === false) {
            throw new RuntimeException('Gagal mengompresi arsip backup.');
        }

        [$encKey, $macKey] = $this->deriveKeys();
        $iv = random_bytes(16);
        $ciphertext = openssl_encrypt($compressed, self::CIPHER, $encKey, OPENSSL_RAW_DATA, $iv);
        if ($ciphertext === false) {
            throw new RuntimeException('Gagal mengenkripsi arsip backup.');
        }

        $hmac = hash_hmac('sha256', self::ENVELOPE_MAGIC.$iv.$ciphertext, $macKey, true);

        return self::ENVELOPE_MAGIC.$iv.$hmac.$ciphertext;
    }

    private function decryptEnvelope(string $envelope): string
    {
        $minLength = strlen(self::ENVELOPE_MAGIC) + 16 + 32 + 1;
        if (strlen($envelope) < $minLength || ! str_starts_with($envelope, self::ENVELOPE_MAGIC)) {
            throw ValidationException::withMessages([
                'backup' => 'Header file backup terenkripsi tidak valid.',
            ]);
        }

        $magicLen = strlen(self::ENVELOPE_MAGIC);
        $iv = substr($envelope, $magicLen, 16);
        $hmac = substr($envelope, $magicLen + 16, 32);
        $ciphertext = substr($envelope, $magicLen + 48);

        [$encKey, $macKey] = $this->deriveKeys();
        $expectedHmac = hash_hmac('sha256', self::ENVELOPE_MAGIC.$iv.$ciphertext, $macKey, true);

        if (! hash_equals($expectedHmac, $hmac)) {
            throw ValidationException::withMessages([
                'backup' => 'Tanda tangan HMAC arsip backup tidak cocok (kunci berbeda atau file rusak).',
            ]);
        }

        $compressed = openssl_decrypt($ciphertext, self::CIPHER, $encKey, OPENSSL_RAW_DATA, $iv);
        if ($compressed === false) {
            throw ValidationException::withMessages([
                'backup' => 'Gagal mendekripsi arsip backup.',
            ]);
        }

        $plaintext = gzdecode($compressed);
        if ($plaintext === false) {
            throw ValidationException::withMessages([
                'backup' => 'Gagal mengekstrak kompresi gzip arsip backup.',
            ]);
        }

        return $plaintext;
    }

    /** @return array{0: string, 1: string} */
    private function deriveKeys(): array
    {
        $master = trim((string) config('services.backup.encryption_key', ''));
        if ($master === '') {
            $master = (string) config('app.key', '');
        }
        if ($master === '') {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY atau APP_KEY wajib tersedia untuk enkripsi backup.');
        }

        $encKey = hash_hmac('sha256', 'sim-klinik-backup-enc-v1', $master, true);
        $macKey = hash_hmac('sha256', 'sim-klinik-backup-mac-v1', $master, true);

        return [$encKey, $macKey];
    }

    private function pruneExpiredBackups(string $clinicId, int $retentionDays): void
    {
        $candidates = BackupLog::query()
            ->where('clinic_id', $clinicId)
            ->whereIn('status', ['succeeded', 'verified'])
            ->orderByDesc('started_at')
            ->get();

        // Always keep at least the 3 newest backups regardless of age
        $cutoff = now()->subDays($retentionDays);
        foreach ($candidates->slice(3) as $oldLog) {
            if ($oldLog->started_at && $oldLog->started_at->lt($cutoff)) {
                try {
                    $path = $this->resolveDownloadPath($oldLog);
                    @unlink($path);
                } catch (Throwable) {
                    // File already removed manually
                }
            }
        }
    }

    private function findMysqlBinary(string $name, string $configuredPath): ?string
    {
        if ($configuredPath !== '' && is_file($configuredPath)) {
            return $configuredPath;
        }

        $exeName = PHP_OS_FAMILY === 'Windows' ? "{$name}.exe" : $name;
        $paths = array_merge(
            glob("D:\\Apps\\laragon\\bin\\mysql\\*\\bin\\{$exeName}") ?: [],
            glob("C:\\laragon\\bin\\mysql\\*\\bin\\{$exeName}") ?: [],
            ["/usr/bin/{$name}", "/usr/local/bin/{$name}"],
        );

        foreach ($paths as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    private function privateRootPath(): string
    {
        return storage_path('app/private');
    }
}
