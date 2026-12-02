<?php

namespace App\Services\AI;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CompanionRoadmapAiClient
{
    public function post(string $path, array $payload): array
    {
        $url = AiServiceUrl::configured();
        $token = (string) config('services.ai.token', '');
        if ($url === '' || $token === '') {
            throw new RuntimeException('Roadmap generation is temporarily unavailable.', 503);
        }

        try {
            $response = Http::withHeader('X-Service-Token', $token)
                ->timeout(45)
                ->post(rtrim($url, '/').$path, $payload);
        } catch (ConnectionException $exception) {
            Log::warning('ai.roadmap_service_failed', ['category' => 'connection']);
            throw new RuntimeException('Roadmap generation is temporarily unavailable.', 503, $exception);
        }

        if ($response->failed()) {
            $status = $response->status() === 504 ? 504 : ($response->status() === 503 ? 503 : 502);
            Log::warning('ai.roadmap_service_failed', ['category' => 'upstream', 'status' => $response->status()]);
            throw new RuntimeException(match ($status) {
                504 => 'Roadmap generation timed out. Please retry.',
                503 => 'Roadmap generation is temporarily unavailable.',
                default => 'Roadmap generation failed. Please retry.',
            }, $status);
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Roadmap generation returned an invalid response.', 502);
        }

        return $data;
    }
}
