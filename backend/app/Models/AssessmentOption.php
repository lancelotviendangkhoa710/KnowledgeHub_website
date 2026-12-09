<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ASM-01: one answer choice of a question; exactly one choice per question is correct. */
class AssessmentOption extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['question_id', 'position', 'body', 'is_correct'];

    protected $casts = ['is_correct' => 'boolean', 'position' => 'integer'];

    public function question(): BelongsTo
    {
        return $this->belongsTo(AssessmentQuestion::class, 'question_id');
    }
}
