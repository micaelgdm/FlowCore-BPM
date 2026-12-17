<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ImportGlpiUsersSeeder extends Seeder
{
    public function run(): void
    {
        $initialPassword = config('flowcore.import_initial_password');
        if (! is_string($initialPassword) || $initialPassword === '') {
            throw new RuntimeException('Configure FLOWCORE_IMPORT_INITIAL_PASSWORD no arquivo .env antes de importar.');
        }

        $path = storage_path('app/private/glpi-users-import.csv');
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Não foi possível abrir o CSV privado de importação.');
        }

        try {
            $header = fgetcsv($handle, null, ';', '"', '\\');
            if (! is_array($header)) {
                throw new RuntimeException('O CSV está vazio.');
            }

            $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
            $normalizedHeader = array_map(static fn ($value) => mb_strtolower(trim((string) $value)), $header);
            $firstIndex = array_search('nome', $normalizedHeader, true);
            $lastIndex = array_search('último nome', $normalizedHeader, true);
            $emailIndex = array_search('e-mails', $normalizedHeader, true);
            if ($firstIndex === false || $lastIndex === false || $emailIndex === false) {
                throw new RuntimeException('Cabeçalho esperado: Nome;Último nome;E-mails.');
            }

            $rows = [];
            $line = 1;
            while (($fields = fgetcsv($handle, null, ';', '"', '\\')) !== false) {
                $line++;
                if ($fields === [null] || $fields === []) {
                    continue;
                }
                $fields = array_pad($fields, count($header), '');
                $first = preg_replace('/\s+/u', ' ', trim((string) ($fields[$firstIndex] ?? '')));
                $last = preg_replace('/\s+/u', ' ', trim((string) ($fields[$lastIndex] ?? '')));
                $email = mb_strtolower(trim((string) ($fields[$emailIndex] ?? '')), 'UTF-8');
                $rows[] = ['line' => $line, 'first' => $first, 'last' => $last, 'email' => $email];
            }
        } finally {
            fclose($handle);
        }

        $emailCounts = [];
        foreach ($rows as $row) {
            if ($row['email'] !== '') {
                $emailCounts[$row['email']] = ($emailCounts[$row['email']] ?? 0) + 1;
            }
        }

        $candidates = [];
        $issues = ['duplicate_email' => [], 'missing_fields' => [], 'invalid_email' => [], 'field_too_long' => []];
        foreach ($rows as $row) {
            if (($emailCounts[$row['email']] ?? 0) > 1) {
                $issues['duplicate_email'][] = $row['line'];
                continue;
            }
            if ($row['first'] === '' || $row['last'] === '' || $row['email'] === '') {
                $issues['missing_fields'][] = $row['line'];
                continue;
            }
            if (filter_var($row['email'], FILTER_VALIDATE_EMAIL) === false) {
                $issues['invalid_email'][] = $row['line'];
                continue;
            }

            $name = trim($row['first'].' '.$row['last']);
            if (mb_strlen($name, 'UTF-8') > 255 || mb_strlen($row['email'], 'UTF-8') > 255) {
                $issues['field_too_long'][] = $row['line'];
                continue;
            }
            $candidates[] = ['line' => $row['line'], 'name' => $name, 'email' => $row['email']];
        }

        $master = User::query()
            ->where('role', UserRole::Master->value)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
        if (! $master) {
            throw new RuntimeException('Não há um Administrador Master ativo para registrar a auditoria.');
        }

        $created = 0;
        $existing = [];
        DB::transaction(function () use ($candidates, $master, $initialPassword, &$created, &$existing): void {
            foreach ($candidates as $candidate) {
                if (User::query()->where('email', $candidate['email'])->exists()) {
                    $existing[] = $candidate['line'];
                    continue;
                }

                $user = User::query()->create([
                    'name' => $candidate['name'],
                    'email' => $candidate['email'],
                    'role' => UserRole::User->value,
                    'is_active' => true,
                    'password' => $initialPassword,
                    'must_change_password' => true,
                    'password_changed_at' => now(),
                ]);

                AuditEvent::query()->create([
                    'actor_id' => $master->id,
                    'actor_name' => mb_substr($master->name, 0, 120),
                    'action' => 'user.created',
                    'subject' => 'Conta de usuário #'.$user->id,
                    'details' => [
                        'role' => $user->role,
                        'is_active' => true,
                        'must_change_password' => true,
                        'source' => 'GLPI CSV import',
                    ],
                ]);
                $created++;
            }
        });

        $report = [
            'csv_rows='.count($rows),
            'valid_unambiguous_rows='.count($candidates),
            'created='.$created,
            'skipped_existing_email='.count($existing),
        ];
        foreach ($issues as $reason => $lines) {
            $report[] = 'skipped_'.$reason.'_count='.count($lines).'; rows='.implode(',', $lines);
        }
        $report[] = 'skipped_existing_rows='.implode(',', $existing);
        file_put_contents(storage_path('app/private/glpi-import-report.txt'), implode(PHP_EOL, $report).PHP_EOL);

        echo 'GLPI import complete: '.$created.' users created; '.count($existing).' existing emails left unchanged.'.PHP_EOL;
        foreach ($issues as $reason => $lines) {
            echo 'Skipped '.$reason.': '.count($lines).PHP_EOL;
        }
    }
}
