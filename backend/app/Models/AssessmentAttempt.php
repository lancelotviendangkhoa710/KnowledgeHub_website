<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ASM-02: a graded placement test of one user. */
class AssessmentAttempt extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'track', 'level', 'score', 'correct_count', 'question_count', 'results'];

    protected $casts = [
        'results' => 'array',
        'score' => 'integer',
        'correct_count' => 'integer',
        'question_count' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
