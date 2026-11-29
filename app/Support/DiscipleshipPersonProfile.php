<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class DiscipleshipPersonProfile
{
    /**
     * @param  array<int, int>  $personIds
     * @return array<int, string>
     */
    public static function namesByPersonIds(array $personIds): array
    {
        $personIds = array_values(array_filter(array_unique($personIds), static fn (int $id): bool => $id > 0));
        if ($personIds === []) {
            return [];
        }

        return DB::table('orang as p')
            ->whereIn('p.id', $personIds)
            ->pluck('p.full_name', 'p.id')
            ->map(static fn (mixed $name): string => trim((string) $name))
            ->all();
    }
}
