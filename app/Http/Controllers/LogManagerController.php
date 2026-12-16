<?php

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class LogManagerController extends Controller
{
    public function index(string $server_id): View
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $logs = ['logs' => [], 'server_logs' => []];
        $error = null;

        try {
            $data = $this->serverRequest()->get($this->logsUrl($server))->throw()->json();
            $logs = array_merge($logs, is_array($data) ? $data : []);
        } catch (ConnectionException|RequestException $exception) {
            $error = 'The server is not reachable right now.';
        }

        return view('server.logs.index', compact('server', 'logs', 'error'));
    }

    /**
     * Search all logs on one server for a domain, an IP address or other text.
     */
    public function search(string $server_id, Request $request): View
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $term = trim((string) $request->query('term', ''));
        $results = ['term' => $term, 'matches' => [], 'truncated' => false];
        $error = null;

        if ($term !== '') {
            if (mb_strlen($term) < 2 || mb_strlen($term) > 100) {
                $error = 'Enter 2 to 100 characters.';
            } else {
                try {
                    $response = $this->serverRequest()
                        ->get($this->logsUrl($server, '/search'), ['term' => $term]);

                    $data = $response->successful() ? $response->json() : null;

                    if (is_array($data)) {
                        $results = $data;
                    } else {
                        $error = 'The server could not search its logs.';
                    }
                } catch (ConnectionException $exception) {
                    $error = 'The server is not reachable right now.';
                }
            }
        }

        return view('server.logs.search', compact('server', 'term', 'results', 'error'));
    }

    public function show(string $server_id, string $log): View
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);
        $name = $log;

        try {
            $data = $this->serverRequest()
                ->get($this->logsUrl($server, '/'.urlencode($log)))
                ->throw()
                ->json();

            $log = is_array($data) ? $data : ['name' => $name, 'log' => ''];
        } catch (ConnectionException|RequestException $exception) {
            abort(502, 'The server could not load this log.');
        }

        return view('server.logs.show', compact('server', 'log'));
    }

    public function download(string $server_id, string $log): Response
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);

        try {
            $response = $this->serverRequest()
                ->get($this->logsUrl($server, '/'.urlencode($log).'/download'))
                ->throw();
        } catch (ConnectionException|RequestException $exception) {
            abort(502, 'The server could not download this log.');
        }

        $content = $response->body();
        $filename = basename($log);

        return response($content)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function delete(string $server_id, string $log): RedirectResponse
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);
        $url = $this->logsUrl($server, '/'.urlencode($log));

        try {
            $this->serverRequest()->delete($url)->throw();
        } catch (ConnectionException|RequestException $exception) {
            return redirect()->route('logs.index', ['server_id' => $server_id])
                ->with('error', 'The server could not delete this log.');
        }

        return redirect()->route('logs.index', ['server_id' => $server_id])
            ->with('success', 'Log file deleted successfully');
    }

    /**
     * All calls to a server get a hard timeout so a dead IP cannot hang the panel.
     */
    private function serverRequest(): PendingRequest
    {
        return Http::timeout(10)->connectTimeout(5);
    }

    private function logsUrl(Server $server, string $path = ''): string
    {
        return 'http://'.$server->ip.'/api/logs'.$path;
    }

    /**
     * Sanitize log parameter to prevent path traversal.
     */
    private function sanitizeLogParam(string $log): string
    {
        if (str_contains($log, '..') || str_contains($log, "\0")) {
            abort(400, 'Invalid log path');
        }

        return $log;
    }
}
