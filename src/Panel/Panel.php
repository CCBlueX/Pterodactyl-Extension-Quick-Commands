<?php

declare(strict_types=1);

namespace QuickCommands\Panel;

use Pterodactyl\Contracts\Servers\SendsServerCommands;
use Pterodactyl\Exceptions\Http\Server\ServerStateConflictException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/**
 * The only place this extension touches Panel internals.
 */
final readonly class Panel
{
    public function __construct(private SendsServerCommands $commands) {}

    public function send(Server $server, string $command, ?int $userId = null): void
    {
        $this->commands->send($server, $command);

        $log = Activity::event('server:console.command')->subject($server)->property(['command' => $command, 'via' => 'quick-commands']);
        $user = $userId === null ? null : User::query()->find($userId);

        if ($user !== null) {
            $log->actor($user);
        }

        $log->log();
    }

    public function server(int $id): ?Server
    {
        return Server::query()->find($id);
    }

    public function isAvailable(Server $server): bool
    {
        try {
            $server->validateCurrentState();

            return true;
        } catch (ServerStateConflictException) {
            return false;
        }
    }

    /** @return list<array{id: int, name: string}> */
    public function eggs(): array
    {
        return Egg::query()->orderBy('name')->get(['id', 'name'])->map(static fn (Egg $egg): array => ['id' => $egg->id, 'name' => $egg->name])->all();
    }
}
