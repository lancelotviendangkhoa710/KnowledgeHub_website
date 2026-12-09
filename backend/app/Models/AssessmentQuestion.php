<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ASM-01: one multiple-choice question of the placement test question bank. */
class AssessmentQuestion extends Model
{
    use HasUuids;

    public const TRACKS = [
        'data-engineer' => 'Data Engineer',
        'software-engineer' => 'Software Engineer',
    ];

    public const LEVELS = ['beginner', 'intermediate', 'advanced'];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    protected $fillable = ['author_id', 'track', 'skill', 'level', 'prompt', 'explanation'];

    protected $casts = ['published_at' => 'datetime'];

    public function options(): HasMany
    {
        return $this->hasMany(AssessmentOption::class, 'question_id')->orderBy('position');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
