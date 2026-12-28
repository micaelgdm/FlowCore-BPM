<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'flowable_group_id', 'description'])]
class ProcessGroup extends Model
{
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'process_group_user');
    }

    public function monitoringAssignments(): HasMany
    {
        return $this->hasMany(ProcessFamilyMonitor::class);
    }
}
