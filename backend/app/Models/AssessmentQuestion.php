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

    /**
     * ASM-04: one track per career of the career orientation quiz (resources/data/career-orientation.json),
     * plus BI Analyst. A track opens on the placement page once it has enough published questions.
     */
    public const TRACKS = [
        'data-engineer' => 'Data Engineer',
        'data-analyst' => 'Data Analyst',
        'bi-analyst' => 'BI Analyst',
        'software-engineer' => 'Software Engineer',
        'frontend-developer' => 'Frontend Developer',
        'qa-tester' => 'QA / Tester',
        'devops-cloud' => 'DevOps / Cloud',
        'security' => 'An toàn thông tin',
        'ui-ux-designer' => 'UI/UX Designer',
        'product-manager' => 'Product Manager',
        'ai-engineer' => 'AI / Machine Learning Engineer',
        'mobile-developer' => 'Mobile Developer',
        'game-developer' => 'Game Developer',
        'it-support' => 'IT Support / Quản trị hệ thống',
        'business-analyst' => 'Business Analyst',
        'digital-marketing' => 'Digital Marketing',
        'finance-accounting' => 'Tài chính – Kế toán',
        'sales' => 'Kinh doanh / Sales',
        'human-resources' => 'Nhân sự (HR)',
        'logistics' => 'Logistics – Chuỗi cung ứng',
        'auditing' => 'Kiểm toán',
        'banking' => 'Ngân hàng – Tín dụng',
        'ecommerce' => 'Thương mại điện tử',
        'communications' => 'Truyền thông – PR / Content',
        'project-management' => 'Quản lý dự án',
        'import-export' => 'Xuất nhập khẩu',
        'business-consulting' => 'Tư vấn doanh nghiệp',
        'customer-service' => 'Chăm sóc khách hàng',
    ];

    /** Tracks of the business field; every other track is IT. */
    public const BUSINESS_TRACKS = [
        'business-analyst', 'digital-marketing', 'finance-accounting', 'sales', 'human-resources', 'logistics', 'auditing',
        'banking', 'ecommerce', 'communications', 'project-management', 'import-export', 'business-consulting', 'customer-service',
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
