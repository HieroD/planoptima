<?php
// Example Laravel client for sim-service (Approach B, blocking retrain)
// Put in app/Services/SimService.php or use directly in controller.

class SimServiceClient
{
    private string $baseUrl;
    public function __construct(string $baseUrl = 'http://localhost:8010') {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function createDefaultButterBun(): array
    {
        return $this->post('/lines/butter-bun/default', []);
    }

    public function createLine(string $lineId, array $grandConfig): array
    {
        // grandConfig matches GrandConfig schema: processes[], CLdaily, Tmax, Rmin, Rmax, train_n_samples
        return $this->post('/lines', ['line_id' => $lineId, 'config' => $grandConfig]);
    }

    public function updateLine(string $lineId, array $grandConfig): array
    {
        // Blocking: triggers retrain, frontend should show spinner
        return $this->put("/lines/{$lineId}", $grandConfig);
    }

    public function plan(string $lineId, int $targetYield): array
    {
        $res = $this->post("/lines/{$lineId}/plan", ['target_yield' => $targetYield]);
        // Returns single GA best: result_yield, gap, toper, cost, xl[6], xm[6], Lact, Mact
        return $res;
    }

    public function metrics(string $lineId): array
    {
        return $this->get("/lines/{$lineId}/metrics");
    }

    // --- http helpers ---
    private function post(string $path, array $body): array { return $this->request('POST', $path, $body); }
    private function put(string $path, array $body): array { return $this->request('PUT', $path, $body); }
    private function get(string $path): array { return $this->request('GET', $path); }

    private function request(string $method, string $path, array $body = null): array
    {
        $url = $this->baseUrl . $path;
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 300); // training can take minutes
        if ($body !== null) {
            $json = json_encode($body);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $resp = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($resp === false) throw new \Exception(curl_error($ch));
        curl_close($ch);
        $data = json_decode($resp, true);
        if ($code >= 400) throw new \Exception("HTTP $code: $resp");
        return $data;
    }
}

// Usage example:
// $sim = new SimServiceClient('http://sim-service:8010');
// $sim->createDefaultButterBun(); // once
// $plan = $sim->plan('butter-bun', 2421);
// echo "Need {$plan['Lact']} workers, cost {$plan['cost']} THB, yield {$plan['result_yield']}";
