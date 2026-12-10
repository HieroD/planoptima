<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>Log Aktivitas — {{ config('app.name', 'PlanOptima') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-dvh bg-canvas font-sans text-ink">
        <main class="mx-auto max-w-[1600px] px-4 pb-28 pt-6 sm:px-6 lg:px-8">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="font-display text-[28px] leading-[33.6px] tracking-[-0.7px] text-ink">Log Aktivitas</h1>
                    <p class="pt-1 text-sm leading-[20.3px] text-muted">Jejak aktivitas pengguna dan sistem PlanOptima.</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('admin.dashboard') }}" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                        Dashboard Admin
                    </a>
                    <form method="POST" action="{{ route('auth.logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex h-11 items-center justify-center gap-2 rounded-control border-[0.667px] border-line bg-surface px-4 text-xs font-semibold text-ink transition-colors hover:bg-canvas">
                            <x-fas-arrow-right-from-bracket class="size-[17px]" />
                            Keluar
                        </button>
                    </form>
                </div>
            </div>

            <div class="space-y-6 pt-6">
                @if ($errors->any())
                    <div class="rounded-card border-[0.667px] border-danger/30 bg-danger-soft p-4 text-sm text-danger" role="alert">
                        <ul class="list-disc ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="rounded-card border-[0.667px] border-line bg-surface p-6 shadow-card" aria-label="Daftar log aktivitas">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div>
                            <h2 class="font-display text-lg font-bold text-ink">Daftar Log Aktivitas</h2>
                            <p class="pt-1 text-sm text-muted">{{ $logs->total() }} aktivitas tercatat.</p>
                        </div>

                        <form method="GET" action="{{ route('admin.activity-logs') }}" class="flex flex-wrap items-center gap-2">
                            <label for="log-search" class="sr-only">Cari pengguna</label>
                            <input id="log-search" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Cari nama atau email" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                            <label for="log-action-filter" class="sr-only">Filter aksi</label>
                            <select id="log-action-filter" name="action" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                                <option value="">Semua aksi</option>
                                @foreach ($actions as $actionCase)
                                    <option value="{{ $actionCase->value }}" @selected($filters['action'] === $actionCase->value)>{{ $actionLabels[$actionCase->value] }}</option>
                                @endforeach
                            </select>
                            <label for="log-date-from" class="sr-only">Tanggal mulai</label>
                            <input id="log-date-from" type="date" name="date_from" value="{{ $filters['date_from'] }}" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                            <label for="log-date-to" class="sr-only">Tanggal akhir</label>
                            <input id="log-date-to" type="date" name="date_to" value="{{ $filters['date_to'] }}" class="h-11 rounded-control border-[0.667px] border-line bg-canvas px-3 text-sm text-ink">
                            <button type="submit" class="inline-flex h-11 items-center justify-center rounded-control bg-brand-strong px-4 text-xs font-semibold text-white transition-colors hover:bg-ink">Terapkan</button>
                        </form>
                    </div>

                    <div class="mt-4 overflow-x-auto">
                        <table class="w-full min-w-[900px] text-left text-sm">
                            <thead>
                                <tr class="border-b-[0.667px] border-line text-xs font-semibold uppercase tracking-wide text-muted">
                                    <th scope="col" class="pb-3 pr-4">Waktu</th>
                                    <th scope="col" class="pb-3 pr-4">Pengguna</th>
                                    <th scope="col" class="pb-3 pr-4">Aksi</th>
                                    <th scope="col" class="pb-3 pr-4">Subjek</th>
                                    <th scope="col" class="pb-3 pr-4">IP</th>
                                    <th scope="col" class="pb-3">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse ($logs as $log)
                                    @php
                                        $actionValue = $log->action instanceof \App\Enums\ActivityAction
                                            ? $log->action->value
                                            : (string) ($log->action ?? '');
                                        $actionLabel = $actionLabels[$actionValue] ?? ($actionValue !== '' ? $actionValue : '—');
                                        $subject = '—';
                                        if ($log->subject_type && $log->subject_id !== null) {
                                            $base = $log->subject_type;
                                            $slash = strrpos($base, '\\');
                                            $shortcut = $slash === false ? $base : substr($base, $slash + 1);
                                            $subject = $shortcut.'#'.$log->subject_id;
                                        }
                                        $metadata = is_array($log->metadata) ? $log->metadata : [];
                                        $rawStatus = $metadata['status'] ?? null;
                                        $statusLabel = null;
                                        $statusTone = 'neutral';
                                        if (is_string($rawStatus) && $rawStatus !== '') {
                                            $statusLabel = $statusLabels[$rawStatus] ?? $rawStatus;
                                            $statusTone = match ($rawStatus) {
                                                'success' => 'success',
                                                'failed' => 'danger',
                                                'failed_inactive' => 'danger',
                                                default => 'neutral',
                                            };
                                        }
                                    @endphp
                                    <tr class="border-b-[0.667px] border-line/60 last:border-0">
                                        <td class="py-3 pr-4 text-muted">{{ $log->created_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}</td>
                                        <td class="py-3 pr-4">
                                            @if ($log->user)
                                                <span class="block font-semibold text-ink">{{ $log->user->name }}</span>
                                                <span class="block pt-0.5 text-xs text-muted">{{ $log->user->email }}</span>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                        <td class="py-3 pr-4"><x-badge tone="neutral">{{ $actionLabel }}</x-badge></td>
                                        <td class="py-3 pr-4 text-muted">{{ $subject }}</td>
                                        <td class="py-3 pr-4 text-muted">{{ $log->ip_address ?? '—' }}</td>
                                        <td class="py-3">
                                            @if ($statusLabel !== null)
                                                <x-badge :tone="$statusTone">{{ $statusLabel }}</x-badge>
                                            @else
                                                <span class="text-muted">—</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="py-6 text-center text-muted">Tidak ada aktivitas yang cocok.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="pt-4">
                        {{ $logs->links() }}
                    </div>
                </section>
            </div>
        </main>
    </body>
</html>
