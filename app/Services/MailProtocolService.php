<?php

namespace App\Services;

use App\Jobs\Email\ApplyMailProtocolsSSH;
use App\Models\MailProtocol;
use App\Models\Server;

class MailProtocolService
{
    /**
     * Wanted protocols for a server. A server without a saved row uses the
     * mail defaults of a fresh install, where every protocol is on.
     *
     * @return array{server_id: string, imap: bool, pop3: bool, smtp: bool}
     */
    public function status(Server $server): array
    {
        $protocols = MailProtocol::where('server_id', $server->id)->first();

        if (! $protocols) {
            return [
                'server_id' => $server->server_id,
                'imap' => true,
                'pop3' => true,
                'smtp' => true,
            ];
        }

        return [
            'server_id' => $server->server_id,
            'imap' => (bool) $protocols->imap,
            'pop3' => (bool) $protocols->pop3,
            'smtp' => (bool) $protocols->smtp,
        ];
    }

    /**
     * Save the wanted protocols and queue the change on the server.
     * Returns null when all three protocols would be switched off.
     *
     * @return array{server_id: string, imap: bool, pop3: bool, smtp: bool}|null
     */
    public function update(Server $server, bool $imap, bool $pop3, bool $smtp): ?array
    {
        if (! $imap && ! $pop3 && ! $smtp) {
            return null;
        }

        MailProtocol::updateOrCreate(
            ['server_id' => $server->id],
            ['imap' => $imap, 'pop3' => $pop3, 'smtp' => $smtp],
        );

        ApplyMailProtocolsSSH::dispatch($server, $imap, $pop3, $smtp);

        return $this->status($server);
    }
}
