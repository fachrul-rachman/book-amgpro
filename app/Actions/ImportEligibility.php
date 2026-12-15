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
     * @return array{added: int, changed: int, unchanged: int, duplicates: int}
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

        ['rows' => $rows, 'duplicates' => $duplicates] = EligibilitySheet::read($path);

        if ($rows === []) {
            throw ImportRejected::because('File tidak berisi data peserta.');
        }

        return DB::transaction(function () use ($rows, $duplicates) {
            $result = ['added' => 0, 'changed' => 0, 'unchanged' => 0, 'duplicates' => $duplicates];
            $now = now();

            foreach (array_chunk($rows, 1000) as $chunk) {
                $existing = EligibleAgency::query()->whereIn('agency_code', array_column($chunk, 'code'))->get()->keyBy('agency_code');
                $write = [];
                $writeWithDirector = [];

                foreach ($chunk as $row) {
                    $current = $existing->get($row['code']);

                    if ($current === null) {
                        $result['added']++;
                    } elseif ($current->full_name !== $row['name'] || $current->level !== $row['level']
                        || ($row['director'] !== null && $current->memorial_director_name !== $row['director'])) {
                        $result['changed']++;
                    } else {
                        $result['unchanged']++;

                        continue; // identical: not an update
                    }

                    $record = ['agency_code' => $row['code'], 'full_name' => $row['name'], 'level' => $row['level'], 'created_at' => $now, 'updated_at' => $now];
                    if ($row['director'] === null) {
                        $write[] = $record;
                    } else {
                        $writeWithDirector[] = [...$record, 'memorial_director_name' => $row['director']];
                    }
                }

                if ($write !== []) {
                    EligibleAgency::query()->upsert($write, ['agency_code'], ['full_name', 'level', 'updated_at']);
                }
                if ($writeWithDirector !== []) {
                    EligibleAgency::query()->upsert($writeWithDirector, ['agency_code'], ['full_name', 'level', 'memorial_director_name', 'updated_at']);
                }
            }

            // Record counts without copying participant data into the audit log.
            AuditLog::record('eligibility.imported', 'eligible_agency', 'import', $result);

            return $result;
        });
    }
}
