<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonInterface $date */
class TechnicianAttendance extends Model
{
    protected $table = 'technician_attendance';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_ot_eligible' => 'boolean',
            'is_manual_entry' => 'boolean',
            'is_manual_edit' => 'boolean',
            'is_auto_checkin' => 'boolean',
            'is_auto_checkout' => 'boolean',
            'is_leave_day' => 'boolean',
            'worked_on_leave_day' => 'boolean',
        ];
    }

    /** @return BelongsTo<Technician, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function importBatch()
    {
        return $this->belongsTo(AttendanceImportBatch::class, 'import_batch_id');
    }
}
