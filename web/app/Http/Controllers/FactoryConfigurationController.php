<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Enums\OperationType;
use App\Enums\ProcessCode;
use App\Enums\TransferType;
use App\Exceptions\SimulationServiceException;
use App\Models\FactoryConfiguration;
use App\Models\FactoryProcess;
use App\Models\ProductionLine;
use App\Services\SimulationServiceClient;
use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Illuminate\View\View;

class FactoryConfigurationController extends Controller
{
    private const int MAX_PROCESSES = 6;

    public function index(SimulationServiceClient $client): View
    {
        $lineId = (string) config('services.sim.line_id');
        [$processes, $globals, $warning] = $this->resolvePrefill($client, $lineId);

        $line = ProductionLine::query()->where('line_id', $lineId)->first();

        return view('konfigurasi_pabrik', [
            'processes' => $processes,
            'globals' => $globals,
            'processCount' => count($processes),
            'configWarning' => $warning,
            'configVersion' => $line?->activeConfiguration()?->version,
            'facilityName' => config('planoptima.facility_name'),
        ]);
    }

    public function store(Request $request, SimulationServiceClient $client): RedirectResponse
    {
        $validator = $this->makeValidator($request);
        $validated = $validator->validate();

        $lineId = (string) config('services.sim.line_id');
        $payload = $this->buildPayload($validated);

        try {
            $result = $client->updateLine($lineId, $payload, 300);
        } catch (SimulationServiceException $exception) {
            ActivityLogger::log(ActivityAction::UpdateConfig, metadata: [
                'status' => 'failed',
                'error' => $exception->getMessage(),
            ]);

            return $this->failureRedirect($exception->getMessage());
        }

        // No 404 branch in updateLine(): a null/empty body means no retrain ack.
        if ($result === null || $result === []) {
            ActivityLogger::log(ActivityAction::UpdateConfig, metadata: [
                'status' => 'failed',
                'error' => 'Layanan simulasi tidak mengonfirmasi penyimpanan konfigurasi.',
            ]);

            return $this->failureRedirect('Layanan simulasi tidak mengonfirmasi penyimpanan konfigurasi.');
        }

        $configuration = $this->persistVersion($lineId, $validated);

        ActivityLogger::log(ActivityAction::UpdateConfig, $configuration);

        [$count, $sample] = $this->fetchStaffings($client, $lineId);

        $redirect = redirect()->route('konfigurasi-pabrik.index')
            ->with('config_success', $count !== null
                ? "Konfigurasi tersimpan. Sampel staffing tersedia: {$count} kombin."
                : 'Konfigurasi tersimpan.')
            ->with('staffings_count', $count)
            ->with('staffings_sample', $sample);

        if ($count === null) {
            $redirect->with('staffings_warning', 'Sampel staffing tidak tersedia — konfigurasi tetap tersimpan.');
        }

        return $redirect;
    }

    private function failureRedirect(string $message): RedirectResponse
    {
        $stripped = str_replace('body.', '', $message);

        return redirect()->back()
            ->withInput()
            ->withErrors(['config' => $stripped === $message ? $message : "Konfigurasi ditolak: {$stripped}"]);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function buildPayload(array $validated): array
    {
        $processes = [];

        foreach ($validated['processes'] as $process) {
            $operationType = (string) $process['operation_type'];
            $processes[] = [
                'rho' => (float) $process['rho'],
                'alpha' => (int) $process['alpha'],
                'beta' => (int) $process['beta'],
                'tau_ut' => (int) $process['tau_ut'],
                'tau_bt' => (int) $process['tau_bt'],
                't_ut' => (float) $process['t_ut'],
                't_bt' => (float) $process['t_bt'],
                't_set' => (float) $process['t_set'],
                'Mmax' => (int) $process['Mmax'],
                'Mmin' => (int) $process['Mmin'],
                'Mlabor' => (int) $process['Mlabor'],
                'Lmax' => (int) $process['Lmax'],
                'Lmin' => (int) $process['Lmin'],
                'Lm' => (int) $process['Lm'],
                'Omega_l' => $operationType === OperationType::L->value ? 1 : 0,
                'Omega_lom' => $operationType === OperationType::Lom->value ? 1 : 0,
                'Omega_lmi' => $operationType === OperationType::Lmi->value ? 1 : 0,
                'CMdaily' => (float) $process['CMdaily'],
            ];
        }

        return [
            'name' => trim((string) $validated['name']),
            'processes' => $processes,
            'CLdaily' => (float) $validated['CLdaily'],
            'Tmax' => (float) $validated['Tmax'],
            'Rmin' => (int) $validated['Rmin'],
            'Rmax' => (int) $validated['Rmax'],
            'train_n_samples' => (int) $validated['train_n_samples'],
            'train_splits' => array_map(
                fn (mixed $split): float => (float) $split,
                $validated['train_splits_list'],
            ),
        ];
    }

    /**
     * Short transaction after the HTTP call: lock the line, deactivate every
     * active row, bump the version, and copy the payload per the DB mapping.
     *
     * @param  array<string, mixed>  $validated
     */
    private function persistVersion(string $lineId, array $validated): FactoryConfiguration
    {
        return DB::transaction(function () use ($lineId, $validated): FactoryConfiguration {
            $line = ProductionLine::query()
                ->where('line_id', $lineId)
                ->lockForUpdate()
                ->first()
                ?? ProductionLine::create([
                    'line_id' => $lineId,
                    'name' => 'Roti Makmur - '.$lineId,
                    'is_active' => true,
                ]);

            $line->factoryConfigurations()
                ->where('is_active', true)
                ->update(['is_active' => false]);

            $version = ((int) $line->factoryConfigurations()->max('version')) + 1;

            $configuration = FactoryConfiguration::create([
                'production_line_id' => $line->id,
                'version' => $version,
                'Rmin' => (int) $validated['Rmin'],
                'Rmax' => (int) $validated['Rmax'],
                'Tmax' => (float) $validated['Tmax'],
                'CLdaily' => (float) $validated['CLdaily'],
                'train_n_samples' => (int) $validated['train_n_samples'],
                'train_splits' => array_map(
                    fn (mixed $split): float => (float) $split,
                    $validated['train_splits_list'],
                ),
                'is_active' => true,
                'change_reason' => isset($validated['change_reason']) && trim((string) $validated['change_reason']) !== ''
                    ? trim((string) $validated['change_reason'])
                    : null,
                'created_by' => null,
            ]);

            foreach ($validated['processes'] as $index => $process) {
                $alpha = (int) $process['alpha'];
                $beta = (int) $process['beta'];
                $tauUt = (int) $process['tau_ut'];
                $tauBt = (int) $process['tau_bt'];

                FactoryProcess::create([
                    'factory_configuration_id' => $configuration->id,
                    'process_code' => ProcessCode::from('P'.($index + 1)),
                    'name' => trim((string) $process['name']) !== '' ? trim((string) $process['name']) : 'P'.($index + 1),
                    'operation_type' => OperationType::from((string) $process['operation_type']),
                    'XLmin' => (int) $process['Lmin'],
                    'XLmax' => (int) $process['Lmax'],
                    'XMmin' => (int) $process['Mmin'],
                    'XMmax' => (int) $process['Mmax'],
                    'CMdaily' => (float) $process['CMdaily'],
                    'rho' => (float) $process['rho'],
                    'conversion_in' => (float) $alpha,
                    'conversion_out' => (float) $beta,
                    'conversion_ratio' => $beta / $alpha,
                    'k_workers_per_machine' => (int) $process['Lm'],
                    'k_machines_per_worker' => (int) $process['Mlabor'],
                    'tset' => (float) $process['t_set'],
                    'transfer_type' => $tauBt === 1 && $tauUt === 0
                        ? TransferType::Batch
                        : ($tauUt === 1 && $tauBt === 0 ? TransferType::Unit : ($tauBt === 1 ? TransferType::Batch : TransferType::Unit)),
                    'transfer_time_unit' => (float) $process['t_ut'],
                    'transfer_time_batch' => (float) $process['t_bt'],
                ]);
            }

            return $configuration;
        });
    }

    /**
     * @return array{0: int|null, 1: array<int, mixed>|null}
     */
    private function fetchStaffings(SimulationServiceClient $client, string $lineId): array
    {
        try {
            $staffings = $client->staffingsSample($lineId);
        } catch (SimulationServiceException) {
            return [null, null];
        }

        if ($staffings === null || ! isset($staffings['count']) || ! is_numeric($staffings['count'])) {
            return [null, null];
        }

        $sample = isset($staffings['sample']) && is_array($staffings['sample']) ? $staffings['sample'] : null;

        return [(int) $staffings['count'], $sample];
    }

    /**
     * Prefill order: server line() config → DB active configuration → 6 blanks.
     *
     * @return array{0: array<int, array<string, mixed>>, 1: array<string, mixed>, 2: string|null}
     */
    private function resolvePrefill(SimulationServiceClient $client, string $lineId): array
    {
        $warning = null;

        try {
            $line = $client->line($lineId);
        } catch (SimulationServiceException) {
            $line = null;
        }

        if ($line !== null && is_array($line['config'] ?? null)) {
            $config = $line['config'];
            $serverProcesses = is_array($config['processes'] ?? null) ? $config['processes'] : [];

            if (count($serverProcesses) > self::MAX_PROCESSES) {
                $warning = 'Konfigurasi server memiliki lebih dari 6 proses; hanya 6 pertama yang ditampilkan. Menyimpan dengan lebih dari 6 proses ditolak.';
            }

            $processes = [];

            foreach (array_slice($serverProcesses, 0, self::MAX_PROCESSES) as $index => $process) {
                $processes[] = $this->processFromServer(is_array($process) ? $process : [], $index);
            }

            return [$processes, $this->globalsFromServer($config), $warning];
        }

        $db = ProductionLine::query()
            ->where('line_id', $lineId)
            ->with(['factoryConfigurations' => fn (HasMany $query): HasMany => $query->where('is_active', true)->latest()->limit(1)])
            ->first();

        $configuration = $db?->factoryConfigurations->first();

        if ($configuration !== null) {
            $processes = [];

            foreach ($configuration->processes()->orderBy('process_code')->get() as $index => $process) {
                $processes[] = $this->processFromModel($process, $index);
            }

            return [$processes, $this->globalsFromModel($configuration), $warning];
        }

        return [$this->blankProcesses(), [
            'name' => 'butter-bun-line',
            'CLdaily' => 300,
            'Tmax' => 18,
            'Rmin' => 500,
            'Rmax' => 5000,
            'train_n_samples' => 1000,
            'train_splits' => '0.25, 0.5, 0.75',
            'change_reason' => '',
        ], $warning];
    }

    /**
     * @param  array<string, mixed>  $process
     * @return array<string, mixed>
     */
    private function processFromServer(array $process, int $index): array
    {
        $operationType = 'l';

        if ((int) ($process['Omega_lom'] ?? 0) === 1) {
            $operationType = 'lom';
        } elseif ((int) ($process['Omega_lmi'] ?? 0) === 1) {
            $operationType = 'lmi';
        }

        $name = isset($process['name']) && is_string($process['name']) && trim($process['name']) !== ''
            ? trim($process['name'])
            : 'P'.($index + 1);

        return [
            'name' => $name,
            'operation_type' => $operationType,
            'rho' => $this->num($process['rho'] ?? null),
            'alpha' => $this->num($process['alpha'] ?? null),
            'beta' => $this->num($process['beta'] ?? null),
            'tau_ut' => $this->num($process['tau_ut'] ?? null),
            'tau_bt' => $this->num($process['tau_bt'] ?? null),
            't_ut' => $this->num($process['t_ut'] ?? null),
            't_bt' => $this->num($process['t_bt'] ?? null),
            't_set' => $this->num($process['t_set'] ?? null),
            'Mmin' => $this->num($process['Mmin'] ?? null),
            'Mmax' => $this->num($process['Mmax'] ?? null),
            'Lmin' => $this->num($process['Lmin'] ?? null),
            'Lmax' => $this->num($process['Lmax'] ?? null),
            'Lm' => $this->num($process['Lm'] ?? null),
            'Mlabor' => $this->num($process['Mlabor'] ?? null),
            'CMdaily' => $this->num($process['CMdaily'] ?? null),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function processFromModel(FactoryProcess $process, int $index): array
    {
        $operationType = $process->operation_type instanceof OperationType
            ? $process->operation_type->value
            : (string) ($process->operation_type ?? 'l');
        $transferType = $process->transfer_type instanceof TransferType
            ? $process->transfer_type->value
            : (string) ($process->transfer_type ?? 'unit');

        return [
            'name' => trim((string) $process->name) !== '' ? (string) $process->name : 'P'.($index + 1),
            'operation_type' => in_array($operationType, ['l', 'lom', 'lmi'], true) ? $operationType : 'l',
            'rho' => $this->num($process->rho),
            'alpha' => $this->num($process->conversion_in),
            'beta' => $this->num($process->conversion_out),
            'tau_ut' => $transferType === 'unit' ? 1 : 0,
            'tau_bt' => $transferType === 'batch' ? 1 : 0,
            't_ut' => $this->num($process->transfer_time_unit),
            't_bt' => $this->num($process->transfer_time_batch),
            't_set' => $this->num($process->tset),
            'Mmin' => $this->num($process->XMmin),
            'Mmax' => $this->num($process->XMmax),
            'Lmin' => $this->num($process->XLmin),
            'Lmax' => $this->num($process->XLmax),
            'Lm' => $this->num($process->k_workers_per_machine),
            'Mlabor' => $this->num($process->k_machines_per_worker),
            'CMdaily' => $this->num($process->CMdaily),
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    private function globalsFromServer(array $config): array
    {
        $splits = isset($config['train_splits']) && is_array($config['train_splits'])
            ? implode(', ', array_map(fn (mixed $split): string => is_numeric($split) ? (string) (float) $split : '', $config['train_splits']))
            : '0.25, 0.5, 0.75';

        return [
            'name' => isset($config['name']) && is_string($config['name']) && trim($config['name']) !== '' ? $config['name'] : 'butter-bun-line',
            'CLdaily' => $this->num($config['CLdaily'] ?? null, 300),
            'Tmax' => $this->num($config['Tmax'] ?? null, 18),
            'Rmin' => $this->num($config['Rmin'] ?? null, 500),
            'Rmax' => $this->num($config['Rmax'] ?? null, 5000),
            'train_n_samples' => $this->num($config['train_n_samples'] ?? null, 1000),
            'train_splits' => $splits !== '' ? $splits : '0.25, 0.5, 0.75',
            'change_reason' => '',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function globalsFromModel(FactoryConfiguration $configuration): array
    {
        $splits = is_array($configuration->train_splits) && $configuration->train_splits !== []
            ? implode(', ', array_map(fn (mixed $split): string => is_numeric($split) ? (string) (float) $split : '', $configuration->train_splits))
            : '0.25, 0.5, 0.75';

        return [
            'name' => 'butter-bun-line',
            'CLdaily' => $this->num($configuration->CLdaily, 300),
            'Tmax' => $this->num($configuration->Tmax, 18),
            'Rmin' => $this->num($configuration->Rmin, 500),
            'Rmax' => $this->num($configuration->Rmax, 5000),
            'train_n_samples' => $this->num($configuration->train_n_samples, 1000),
            'train_splits' => $splits !== '' ? $splits : '0.25, 0.5, 0.75',
            'change_reason' => '',
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function blankProcesses(): array
    {
        $processes = [];

        for ($index = 0; $index < self::MAX_PROCESSES; $index++) {
            $processes[] = [
                'name' => 'P'.($index + 1),
                'operation_type' => 'l',
                'rho' => '',
                'alpha' => '',
                'beta' => '',
                'tau_ut' => 1,
                'tau_bt' => 0,
                't_ut' => '',
                't_bt' => '',
                't_set' => '',
                'Mmin' => '',
                'Mmax' => '',
                'Lmin' => '',
                'Lmax' => '',
                'Lm' => '',
                'Mlabor' => '',
                'CMdaily' => '',
            ];
        }

        return $processes;
    }

    private function num(mixed $value, int|float|null $default = null): int|float|string
    {
        if ($value === null || $value === '') {
            return $default !== null ? $default : '';
        }

        if (is_int($value)) {
            return $value;
        }

        if (is_float($value)) {
            return $value === floor($value) && abs($value) < 1e15 ? (int) $value : $value;
        }

        if (is_numeric((string) $value)) {
            $string = (string) $value;

            return str_contains($string, '.') ? (float) $string : (int) $string;
        }

        return $default !== null ? $default : '';
    }

    private function makeValidator(Request $request): Validator
    {
        $this->normalizeSplits($request);

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), $this->rules(), [
            'processes.max' => 'Jumlah proses harus 1–6.',
        ]);

        $validator->after(function (Validator $validator): void {
            $processes = $validator->getData()['processes'] ?? null;

            if (! is_array($processes)) {
                return;
            }

            foreach ($processes as $index => $process) {
                if (! is_array($process)) {
                    continue;
                }

                if (isset($process['Mmin'], $process['Mmax']) && is_numeric($process['Mmin']) && is_numeric($process['Mmax']) && (int) $process['Mmin'] > (int) $process['Mmax']) {
                    $validator->errors()->add("processes.{$index}.Mmin", 'Nilai minimum mesin tidak boleh melebihi maksimum.');
                }

                if (isset($process['Lmin'], $process['Lmax']) && is_numeric($process['Lmin']) && is_numeric($process['Lmax']) && (int) $process['Lmin'] > (int) $process['Lmax']) {
                    $validator->errors()->add("processes.{$index}.Lmin", 'Nilai minimum pekerja tidak boleh melebihi maksimum.');
                }
            }

            $data = $validator->getData();

            if (isset($data['Rmin'], $data['Rmax']) && is_numeric($data['Rmin']) && is_numeric($data['Rmax']) && (int) $data['Rmin'] > (int) $data['Rmax']) {
                $validator->errors()->add('Rmin', 'Rmin tidak boleh melebihi Rmax.');
            }

            $splitsRaw = $data['train_splits'] ?? null;

            if ($splitsRaw !== null && (! isset($data['train_splits_list']) || $data['train_splits_list'] === null)) {
                $validator->errors()->add('train_splits', 'Setiap train_splits harus angka antara 0 dan 1 (pisahkan dengan koma, desimal titik).');
            }
        });

        return $validator;
    }

    private function normalizeSplits(Request $request): void
    {
        $raw = $request->input('train_splits');

        if ($raw === null || $raw === '') {
            $request->merge(['train_splits_list' => null]);

            return;
        }

        if (is_array($raw)) {
            $request->merge(['train_splits_list' => $raw]);

            return;
        }

        $tokens = array_map('trim', explode(',', (string) $raw));
        $parsed = [];
        $valid = true;

        foreach ($tokens as $token) {
            if ($token === '' || ! is_numeric($token)) {
                $valid = false;
                break;
            }

            $value = (float) $token;

            if (! ($value > 0 && $value < 1)) {
                $valid = false;
                break;
            }

            $parsed[] = $value;
        }

        $request->merge(['train_splits_list' => $valid ? $parsed : null]);
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'min:1'],
            'change_reason' => ['nullable', 'string'],
            'CLdaily' => ['required', 'numeric', 'min:0'],
            'Tmax' => ['required', 'numeric', 'gt:0'],
            'Rmin' => ['required', 'integer', 'min:0'],
            'Rmax' => ['required', 'integer', 'min:0'],
            'train_n_samples' => ['required', 'integer', 'min:100', 'max:100000'],
            'train_splits' => ['required', 'string'],
            'train_splits_list' => ['required', 'array', 'min:1'],
            'train_splits_list.*' => ['numeric', 'gt:0', 'lt:1'],
            'processes' => ['required', 'array', 'min:1', 'max:6'],
            'processes.*.name' => ['required', 'string', 'min:1'],
            'processes.*.operation_type' => ['required', 'string', Rule::in(['l', 'lom', 'lmi'])],
            'processes.*.rho' => ['required', 'numeric', 'gt:0'],
            'processes.*.alpha' => ['required', 'integer', 'min:1'],
            'processes.*.beta' => ['required', 'integer', 'min:1'],
            'processes.*.tau_ut' => ['required', 'integer', 'in:0,1'],
            'processes.*.tau_bt' => ['required', 'integer', 'in:0,1'],
            'processes.*.t_ut' => ['required', 'numeric', 'min:0'],
            'processes.*.t_bt' => ['required', 'numeric', 'min:0'],
            'processes.*.t_set' => ['required', 'numeric', 'min:0'],
            'processes.*.Mmin' => ['required', 'integer', 'min:0'],
            'processes.*.Mmax' => ['required', 'integer', 'min:0'],
            'processes.*.Lmin' => ['required', 'integer', 'min:0'],
            'processes.*.Lmax' => ['required', 'integer', 'min:0'],
            'processes.*.Lm' => ['required', 'integer', 'min:0'],
            'processes.*.Mlabor' => ['required', 'integer', 'min:0'],
            'processes.*.CMdaily' => ['required', 'numeric', 'min:0'],
        ];

        return $rules;
    }
}
