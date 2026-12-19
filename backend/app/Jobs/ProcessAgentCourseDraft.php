<?php

namespace App\Jobs;

use App\Services\AI\AgentCourseDraftService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessAgentCourseDraft implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 120;
    public bool $failOnTimeout = true;

    public function __construct(public string $draftId) {}

    public function handle(AgentCourseDraftService $service): void
    {
        $service->process($this->draftId);
    }

    public function failed(?Throwable $error): void
    {
        app(AgentCourseDraftService::class)->fail($this->draftId);
    }
}
