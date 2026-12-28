<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['family_uuid', 'user_id', 'process_group_id'])]
class ProcessFamilyMonitor extends Model
{
    protected $table = 'process_family_monitors';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(ProcessGroup::class, 'process_group_id');
    }

    public static function assignmentsFor(User $user): Builder
    {
        $groupIds = $user->processGroups()->pluck('process_groups.id');

        return static::query()->where(function (Builder $query) use ($user, $groupIds): void {
            $query->where('user_id', $user->id)
                ->orWhereIn('process_group_id', $groupIds);
        });
    }

    public static function familyUuidsFor(User $user): Builder
    {
        return static::assignmentsFor($user)->select('family_uuid')->distinct();
    }

    public static function userCanMonitor(User $user, string $familyUuid): bool
    {
        return $user->role === 'master'
            || static::assignmentsFor($user)->where('family_uuid', $familyUuid)->exists();
    }
}
