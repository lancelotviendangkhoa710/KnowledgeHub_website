<?php

namespace App\Jobs;

use App\Services\AI\NotebookService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessNotebookDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 300;
    public bool $failOnTimeout = true;

    public function __construct(public string $documentId) {}

    public function handle(NotebookService $service): void
    {
        $service->process($this->documentId);
    }

    public function failed(?Throwable $error): void
    {
        app(NotebookService::class)->fail($this->documentId, 'worker', $error ?? new \RuntimeException('Worker failed.'));
    }
}
