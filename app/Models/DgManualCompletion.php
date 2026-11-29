<?php

namespace App\Models;

use App\Models\Concerns\ResolvesBranchSlug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

class DgManualCompletion extends Model
{
    use ResolvesBranchSlug;

    protected $table = 'dg_manual';

    protected $fillable = [
        'branch_id',
        'person_id',
        'stage',
        'completed_on',
        'notes',
    ];

    protected $casts = [
        'completed_on' => 'date:Y-m-d',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function person(): BelongsTo
    {
        return $this->belongsTo(Person::class, 'person_id');
    }

    /**
     * @param  array<int, int>  $branchIds
     * @param  array<int, int>  $personIds
     * @return Collection<int, DiscipleshipGroupPerson>
     */
    public static function syntheticMembershipsForPeople(array $branchIds, array $personIds): Collection
    {
        if ($branchIds === [] || $personIds === []) {
            return collect();
        }

        return static::query()
            ->whereIn('branch_id', $branchIds)
            ->whereIn('person_id', $personIds)
            ->orderBy('id')
            ->get()
            ->map(static fn (self $row): DiscipleshipGroupPerson => $row->toSyntheticGroupPerson());
    }

    public function toSyntheticGroupPerson(): DiscipleshipGroupPerson
    {
        $completedOn = $this->completed_on !== null
            ? $this->completed_on->format('Y-m-d')
            : null;

        $model = new DiscipleshipGroupPerson;
        $model->forceFill([
            'id' => -1 * (int) $this->getKey(),
            'branch_id' => (int) $this->branch_id,
            'discipleship_group_id' => null,
            'person_id' => (int) $this->person_id,
            'role' => 'member',
            'stage' => normalize_dg_progress_value((string) $this->stage),
            'status' => 'completed',
            'started_on' => $completedOn,
            'ended_on' => $completedOn,
            'end_reason' => 'manual_completion',
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'source' => 'manual',
            'notes' => trim((string) ($this->notes ?? '')),
        ]);

        return $model;
    }
}
