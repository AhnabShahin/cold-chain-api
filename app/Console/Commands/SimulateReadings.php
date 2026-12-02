<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Sensor simulator.
 *
 * Pretends to be a physical sensor by POSTing readings to /api/readings over
 * HTTP, exactly like real hardware would — so it exercises the full pipeline
 * (sensor-key auth, validation, queue, alert state machine, webhooks), not just
 * the database.
 *
 * It is a standalone client: it talks to the running API and knows nothing about
 * the app internals. Point it at a sensor API key and watch readings flow.
 *
 * Scenarios
 *   normal   N safe readings, nothing should alert.
 *   breach   Readings above/below the threshold, back-dated so the rule's
 *            duration window is satisfied and the alert fires immediately.
 *   resolve  A single safe reading to clear an active alert.
 *   full     The whole story for a demo video: normal -> breach (ALERTING +
 *            webhook) -> normal (RESOLVED + webhook).
 *   edge     Demonstrates the tricky cases the brief calls out:
 *            duplicate (ignored), out-of-order (handled by timestamp),
 *            and a future timestamp (rejected with 422).
 *
 * Example:
 *   php artisan simulate:readings --key=sk_xxx --scenario=full
 */
class SimulateReadings extends Command
{
    protected $signature = 'simulate:readings
        {--key= : Sensor API key (X-Sensor-Key). Shown by db:seed.}
        {--url=http://127.0.0.1:8000 : Base URL of the running API.}
        {--sensor=fridge-01 : The sensor_id to report as.}
        {--scenario=full : normal | breach | resolve | full | edge}
        {--normal=4.0 : A value that does NOT break the rule.}
        {--breach=9.5 : A value that DOES break the rule.}
        {--count=5 : Readings to send in the "normal" scenario.}
        {--interval=2 : Real seconds to wait between sends (pacing for a demo).}
        {--duration=11 : Minutes to back-date the breach window opener; keep it above the rule duration.}';

    protected $description = 'Simulate a sensor sending readings to the API (for demos and testing).';

    private int $sent = 0;
    private int $accepted = 0;
    private int $rejected = 0;

    public function handle(): int
    {
        $key = (string) $this->option('key');

        if ($key === '') {
            $this->error('A sensor API key is required. Pass --key=sk_... (see `php artisan db:seed` output).');

            return self::FAILURE;
        }

        $scenario = (string) $this->option('scenario');

        $this->line("Simulating sensor <info>{$this->option('sensor')}</info> -> <info>{$this->option('url')}/api/readings</info>");
        $this->line("Scenario: <info>{$scenario}</info>");
        $this->newLine();

        match ($scenario) {
            'normal' => $this->runNormal(),
            'breach' => $this->runBreach(),
            'resolve' => $this->runResolve(),
            'full' => $this->runFull(),
            'edge' => $this->runEdge(),
            default => $this->error("Unknown scenario '{$scenario}'. Use: normal, breach, resolve, full, edge."),
        };

        $this->newLine();
        $this->info("Done. Sent {$this->sent}, accepted {$this->accepted}, rejected {$this->rejected}.");
        $this->comment('Make sure a worker is running so readings are processed: php artisan queue:work');

        return self::SUCCESS;
    }

    /** A handful of safe readings — the system should stay OK. */
    private function runNormal(): void
    {
        $count = max(1, (int) $this->option('count'));

        for ($i = $count; $i >= 1; $i--) {
            // Spread them back in time so they are distinct, in-order readings.
            $this->send((float) $this->option('normal'), now()->subSeconds($i * 5));
            $this->pace();
        }
    }

    /**
     * Open the breach window in the past and confirm it with a current reading,
     * so the rule's duration is already satisfied and it moves to ALERTING now
     * (instead of waiting the full real-world duration).
     */
    private function runBreach(): void
    {
        $breach = (float) $this->option('breach');
        $duration = max(1, (int) $this->option('duration'));

        $this->comment("Breaching with value {$breach} (window back-dated {$duration} min to satisfy the rule duration)...");
        $this->send($breach, now()->subMinutes($duration));      // opens the window
        $this->pace();
        $this->send($breach, now()->subMinutes(1));              // duration elapsed -> ALERTING + alert.triggered
        $this->pace();
    }

    /** One safe reading, newest of all, clears an active alert. */
    private function runResolve(): void
    {
        $this->comment('Sending a safe reading to resolve any active alert...');
        $this->send((float) $this->option('normal'), now());     // newest + no longer breaching -> RESOLVED + alert.resolved
        $this->pace();
    }

    /** The full narrative for a demo video. */
    private function runFull(): void
    {
        $normal = (float) $this->option('normal');
        $breach = (float) $this->option('breach');

        $this->comment('1/4  Normal reading — system OK');
        $this->send($normal, now()->subMinutes(12));
        $this->pace();

        $this->comment('2/4  Breach begins — opens the duration window (not alerting yet)');
        $this->send($breach, now()->subMinutes(11));
        $this->pace();

        $this->comment('3/4  Breach continues past the duration — expect ALERTING + alert.triggered webhook');
        $this->send($breach, now()->subMinutes(1));
        $this->pace();

        $this->comment('4/4  Back to normal — expect RESOLVED + alert.resolved webhook');
        $this->send($normal, now());
        $this->pace();
    }

    /** The out-of-order / duplicate / future edge cases from the brief. */
    private function runEdge(): void
    {
        $normal = (float) $this->option('normal');
        $fixed = now()->subMinutes(3);

        $this->comment('Duplicate: same (sensor, timestamp) sent twice — the second must be ignored safely.');
        $this->send($normal, $fixed);
        $this->pace();
        $this->send($normal, $fixed);   // duplicate -> accepted by API, ignored by the job
        $this->pace();

        $this->comment('Out-of-order: a newer reading, then an older one — handled by timestamp, not arrival time.');
        $this->send($normal, now()->subMinutes(1));
        $this->pace();
        $this->send($normal, now()->subMinutes(5));
        $this->pace();

        $this->comment('Future: a timestamp beyond the 5-minute tolerance — expect 422 rejection.');
        $this->send($normal, now()->addMinutes(10));   // should be rejected by validation
        $this->pace();
    }

    /** POST one reading and report the outcome. */
    private function send(float $value, Carbon $timestamp): void
    {
        $iso = $timestamp->toIso8601ZuluString();

        try {
            $response = Http::withHeaders(['X-Sensor-Key' => (string) $this->option('key')])
                ->acceptJson()
                ->post(rtrim((string) $this->option('url'), '/').'/api/readings', [
                    'sensor_id' => (string) $this->option('sensor'),
                    'value' => $value,
                    'timestamp' => $iso,
                ]);
        } catch (\Throwable $e) {
            $this->sent++;
            $this->rejected++;
            $this->line(sprintf('  <error>ERR</error>  value=%-6s ts=%s  (%s)', $value, $iso, $e->getMessage()));

            return;
        }

        $this->sent++;
        $code = $response->status();

        if ($code === 202) {
            $this->accepted++;
            $this->line(sprintf('  <info>202</info>  value=%-6s ts=%s  accepted', $value, $iso));
        } else {
            $this->rejected++;
            $reason = $response->json('message') ?? $response->json('errors.timestamp.0') ?? 'rejected';
            $this->line(sprintf('  <comment>%s</comment>  value=%-6s ts=%s  %s', $code, $value, $iso, $reason));
        }
    }

    /** Real-time pause so a viewer can follow along during a demo. */
    private function pace(): void
    {
        $seconds = (int) $this->option('interval');
        if ($seconds > 0) {
            sleep($seconds);
        }
    }
}
