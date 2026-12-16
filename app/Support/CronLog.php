<?php

namespace App\Support;

use App\Models\ScheduledRunLog;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Records every automatic (cron) run in scheduled_run_logs, for
 * Super Admin → API Request Manager → Automatic run log, and alerts Brand Adda
 * (admin bell + email to ADMIN_EMAIL) when a run fails or stops early.
 *
 * Wired in routes/console.php with ->before / ->onSuccess / ->onFailure, so it
 * also works for runs started in the background. Nothing here may break a run:
 * every step is wrapped, and problems only go to the Laravel log.
 */
class CronLog
{
    /** Commands print this to mark "stopped early" (circuit breaker, 429, shutdown). */
    public const STOPPED_MARK = '[stopped]';

    /** At most one email per task and status in this many hours. */
    public const ALERT_EVERY_HOURS = 6;

    /** Keep the last part of the output only. */
    private const OUTPUT_CHARS = 6000;

    public static function start(string $task, string $command): void
    {
        try {
            if (!self::ready()) {
                return;
            }

            // A row still "running" means the last run never finished: the server
            // restarted, the process was killed or PHP crashed. Close it as failed.
            ScheduledRunLog::where('task', $task)->where('status', 'running')->get()
                ->each(function (ScheduledRunLog $old) {
                    $old->update([
                        'status'      => 'failed',
                        'finished_at' => now(),
                        'output'      => trim($old->output . "\nStopped without finishing (server restart, crash or killed)."),
                    ]);
                    self::alert($old);
                });

            $row = ScheduledRunLog::create([
                'task'       => $task,
                'command'    => mb_substr($command, 0, 160),
                'status'     => 'running',
                'started_at' => now(),
            ]);
            Cache::put(self::key($task), $row->id, now()->addDay());
        } catch (Throwable $e) {
            Log::warning("Cron log start failed for {$task}: " . $e->getMessage());
        }
    }

    public static function finish(string $task, bool $ok, string $output): void
    {
        try {
            if (!self::ready()) {
                return;
            }

            $row = ($id = Cache::pull(self::key($task))) ? ScheduledRunLog::find($id) : null;
            $row ??= ScheduledRunLog::where('task', $task)->where('status', 'running')->latest('started_at')->first();
            $row ??= ScheduledRunLog::create(['task' => $task, 'started_at' => now()]);

            $status = !$ok ? 'failed' : (str_contains($output, self::STOPPED_MARK) ? 'stopped' : 'success');
            $row->update([
                'status'      => $status,
                'finished_at' => now(),
                'duration_ms' => (int) max(0, $row->started_at->diffInMilliseconds(now())),
                'output'      => mb_substr(trim($output), -self::OUTPUT_CHARS) ?: null,
            ]);

            if ($status !== 'success') {
                self::alert($row);
            }
        } catch (Throwable $e) {
            Log::warning("Cron log finish failed for {$task}: " . $e->getMessage());
        }
    }

    /** Admin bell + email, at most once per task/status every ALERT_EVERY_HOURS. */
    public static function alert(ScheduledRunLog $row): void
    {
        try {
            if (!Cache::add("cron-alert:{$row->task}:{$row->status}", 1, now()->addHours(self::ALERT_EVERY_HOURS))) {
                return; // already alerted recently
            }

            $what = $row->status === 'stopped' ? 'stopped early' : 'failed';
            $title = $row->label() . ' ' . $what;
            $summary = $row->summary() ?: 'No output.';
            $link = route('media.insights.usage') . '#amRuns';

            VendorAudit::notifyAdmin('cron_' . $row->status, $title, $summary, $link);

            $to = config('mail.admin_email');
            if (!$to) {
                $row->update(['alert_error' => 'ADMIN_EMAIL is not set, so no email was sent.']);
                return;
            }

            $body = "{$title} on " . config('app.name') . ".\n\n"
                . 'Started: ' . $row->started_at?->format('d M Y, h:i A') . "\n"
                . 'Finished: ' . ($row->finished_at?->format('d M Y, h:i A') ?? '—') . "\n"
                . "Status: {$row->status}\n\n"
                . "Last output:\n" . mb_substr((string) $row->output, -2000) . "\n\n"
                . "Full log: Super Admin → API Request Manager → Automatic run log\n" . $link;

            Mail::raw($body, fn ($m) => $m->to($to)->subject('[Brand Adda] ' . $title));
            $row->update(['alerted_at' => now(), 'alert_error' => null]);
        } catch (Throwable $e) {
            // e.g. SMTP refused the login: keep the run log, note why no email went out.
            Log::warning('Cron alert email failed: ' . $e->getMessage());
            try {
                $row->update(['alert_error' => mb_substr('Email not sent: ' . $e->getMessage(), 0, 255)]);
            } catch (Throwable) {
            }
        }
    }

    private static function key(string $task): string
    {
        return 'cron-log-run:' . $task;
    }

    /** False before the migration has run: then nothing is logged. */
    private static function ready(): bool
    {
        return Cache::remember('cron-log-ready', 3600, fn () => Schema::hasTable('scheduled_run_logs'));
    }
}
