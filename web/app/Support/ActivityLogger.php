<?php

namespace App\Support;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Throwable;

class ActivityLogger
{
    /**
     * Persist an activity-log row without throwing into the host request.
     *
     * $userId semantics: null means "use the current auth" (Auth::id()),
     * NOT "force guest". Passing an explicit id — e.g. an id captured
     * before Auth::logout() — is the only way to attribute the row to a
     * user who is not the current auth. Guest attribution works only
     * because Auth::id() is already null at the callsite.
     *
     * @param  array<string, mixed>  $metadata
     */
    public static function log(ActivityAction $action, ?Model $subject = null, array $metadata = [], ?int $userId = null): void
    {
        try {
            ActivityLog::create([
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'metadata' => array_merge(['status' => 'success'], $metadata),
                'ip_address' => request()?->ip(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('ActivityLogger failed to persist activity log', [
                'action' => $action->value,
                'exception' => $exception->getMessage(),
            ]);
        }
    }
}
