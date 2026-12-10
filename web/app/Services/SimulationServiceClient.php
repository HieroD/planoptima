<?php

namespace App\Services;

use App\Exceptions\SimulationServiceException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;

class SimulationServiceClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 5,
    ) {}

    /**
     * @return array<string, mixed>|null
     */
    public function line(string $lineId): ?array
    {
        return $this->get("/lines/{$lineId}");
    }

    /**
     * @return array<string, mixed>
     */
    public function demandSeries(string $lineId, int $weeks = 12): array
    {
        return $this->get("/lines/{$lineId}/demand/series?weeks={$weeks}") ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function toTarget(
        string $lineId,
        float $S = 0,
        float $I = 50,
        int $batch = 20,
        float $alpha = 0.9,
        int $horizon = 7,
    ): ?array {
        try {
            $response = $this->request()->post("/lines/{$lineId}/forecast/to-target", [
                'S' => $S,
                'I' => $I,
                'batch' => $batch,
                'alpha' => $alpha,
                'use_ensemble' => true,
                'weekly' => true,
                'horizon' => $horizon,
            ]);
        } catch (ConnectionException) {
            throw SimulationServiceException::unavailable();
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new SimulationServiceException("Layanan simulasi mengembalikan status {$response->status()}.");
        }

        return $response->json();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function latestPlan(string $lineId): ?array
    {
        return $this->get("/lines/{$lineId}/plan/latest");
    }

    /**
     * @return array<string, mixed>|null
     */
    public function uploadDemand(string $lineId, UploadedFile $file): ?array
    {
        try {
            $response = $this->request()
                ->attach('file', $file->getContent(), $file->getClientOriginalName())
                ->post("/lines/{$lineId}/demand/upload");
        } catch (ConnectionException) {
            throw SimulationServiceException::unavailable();
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            $detail = $response->json('detail');
            $message = is_string($detail) && $detail !== ''
                ? "Layanan simulasi menolak berkas: {$detail}."
                : "Layanan simulasi mengembalikan status {$response->status()}.";

            throw new SimulationServiceException($message);
        }

        return $response->json();
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>|null
     */
    public function trainForecast(string $lineId, array $params, int $timeout = 300): ?array
    {
        try {
            $response = $this->request($timeout)->post("/lines/{$lineId}/forecast/train", [
                'horizon' => $params['horizon'],
                'pmax' => $params['pmax'],
                'qmax' => $params['qmax'],
                'lstm_window' => $params['lstm_window'],
                'n_layers' => $params['n_layers'],
                'train_split' => $params['train_split'],
                'seed' => $params['seed'],
            ]);
        } catch (ConnectionException) {
            throw SimulationServiceException::unavailable();
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            $detail = $response->json('detail');
            $message = is_string($detail) && $detail !== ''
                ? "Layanan simulasi menolak pelatihan: {$detail}."
                : "Layanan simulasi mengembalikan status {$response->status()}.";

            throw new SimulationServiceException($message);
        }

        return $response->json();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function forecastMetrics(string $lineId): ?array
    {
        return $this->get("/lines/{$lineId}/forecast/metrics");
    }

    /**
     * @return array<string, mixed>|null
     */
    private function get(string $path): ?array
    {
        try {
            $response = $this->request()->get($path);
        } catch (ConnectionException) {
            throw SimulationServiceException::unavailable();
        }

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new SimulationServiceException("Layanan simulasi mengembalikan status {$response->status()}.");
        }

        return $response->json();
    }

    private function request(?int $timeout = null): PendingRequest
    {
        return Http::baseUrl($this->baseUrl)
            ->acceptJson()
            ->connectTimeout(2)
            ->timeout($timeout ?? $this->timeout);
    }
}
