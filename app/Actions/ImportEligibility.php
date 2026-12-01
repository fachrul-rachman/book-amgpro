<?php

namespace App\Actions;

use App\Exceptions\ImportRejected;
use App\Models\AuditLog;
use App\Models\EligibleAgency;
use App\Support\EligibilitySheet;
use Illuminate\Support\Facades\DB;

/**
 * Adds and updates eligible agencies from a spreadsheet. All or nothing: the file is validated completely
 * first, then written in one transaction. Records missing from the file are never removed.
 */
class ImportEligibility
{
    /**
     * @return array{added: int, changed: int, unchanged: int}
     *
     * @throws ImportRejected
     */
    public function handle(string $path): array
    {
        // A big file can take a while to read; the normal 30-second limit is for web requests.
        // (Only when a limit is in force: on the command line there is none, and setting one would cut the whole process short.)
        if ((int) ini_get('max_execution_time') !== 0) {
            set_time_limit(180);
        }

        $rows = EligibilitySheet::read($path);

        if ($rows === []) {
            throw ImportRejected::because('File tidak berisi data peserta.');
        }

        return DB::transaction(function () use ($rows) {
            $result = ['added' => 0, 'changed' => 0, 'unchanged' => 0];
            $now = now();

            foreach (array_chunk($rows, 1000) as $chunk) {
                $existing = EligibleAgency::query()->whereIn('agency_code', array_column($chunk, 'code'))->get()->keyBy('agency_code');
                $write = [];

                foreach ($chunk as $row) {
                    $current = $existing->get($row['code']);

                    if ($current === null) {
                        $result['added']++;
                    } elseif ($current->full_name !== $row['name'] || $current->level !== $row['level']) {
                        $result['changed']++;
                    } else {
                        $result['unchanged']++;

                        continue; // identical: not an update
                    }

                    $write[] = ['agency_code' => $row['code'], 'full_name' => $row['name'], 'level' => $row['level'], 'created_at' => $now, 'updated_at' => $now];
                }

                if ($write !== []) {
                    EligibleAgency::query()->upsert($write, ['agency_code'], ['full_name', 'level', 'updated_at']);
                }
            }

            // Counts only: names and levels are not copied into the audit log.
            AuditLog::record('eligibility.imported', 'eligible_agency', 'import', $result);

            return $result;
        });
    }
}
