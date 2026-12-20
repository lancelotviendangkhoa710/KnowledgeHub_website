<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
class ArticleEnrollment extends Model
{
    use HasUuids;
    protected $fillable = ['user_id', 'article_id', 'started_at'];
    protected $casts = ['started_at' => 'datetime'];
}
