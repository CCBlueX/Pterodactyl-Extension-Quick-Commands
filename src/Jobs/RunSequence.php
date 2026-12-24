<?php

declare(strict_types=1);

namespace QuickCommands\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use QuickCommands\Panel\Panel;
use QuickCommands\Support\Steps;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Sends the next batch of a delayed quick command and queues itself again if another wait follows.
 *
 * @phpstan-import-type Step from Steps
 */
final class RunSequence implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 45;

    /** @param list<Step> $steps */
    public function __construct(
        public int $serverId,
        public array $steps,
        public ?int $userId = null,
    ) {
        $this->onQueue('standard');
    }

    public function handle(Panel $panel): void
    {
        $server = $panel->server($this->serverId);

        if ($server === null || ! $panel->isAvailable($server)) {
            return;
        }

        try {
            Steps::run(
                $this->steps,
                fn (string $command) => $panel->send($server, $command, $this->userId),
                fn (array $remaining, int $delay) => self::dispatch($this->serverId, $remaining, $this->userId)->delay(now()->addSeconds($delay)),
            );
        } catch (DaemonConnectionException|HttpException) {
            // The server stopped or became unreachable while waiting; drop the rest of the sequence.
        }
    }
}
