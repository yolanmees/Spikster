<?php

namespace App\Http\Controllers;

use App\Models\Server;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class LogManagerController extends Controller
{
    public function index($server_id): View
    {
        $server = Server::where(['server_id' => $server_id])->first();
        $server_url = 'http://'.$server->ip.'/api/logs';
        $logs = json_decode(file_get_contents($server_url), true);

        return view('server.logs.index', compact('server', 'logs'));
    }

    /**
     * Search all logs on one server for a domain, an IP address or other text.
     */
    public function search($server_id, Request $request): View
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
                    $response = Http::timeout(10)
                        ->get('http://'.$server->ip.'/api/logs/search', ['term' => $term]);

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

    public function show($server_id, $log): View
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);
        $server_url = 'http://'.$server->ip.'/api/logs/'.urlencode($log);
        $log = json_decode(file_get_contents($server_url), true);

        return view('server.logs.show', compact('server', 'log'));
    }

    public function download($server_id, $log)
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);
        $server_url = 'http://'.$server->ip.'/api/logs/'.urlencode($log).'/download';

        // Stream the file from the remote server
        $content = file_get_contents($server_url);
        $filename = basename($log);

        return response($content)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', 'attachment; filename="'.$filename.'"');
    }

    public function delete($server_id, $log): RedirectResponse
    {
        $server = Server::where(['server_id' => $server_id])->firstOrFail();
        $log = $this->sanitizeLogParam($log);
        $server_url = 'http://'.$server->ip.'/api/logs/'.urlencode($log);

        // Create a DELETE request
        $context = stream_context_create([
            'http' => [
                'method' => 'DELETE',
                'header' => 'Content-Type: application/json',
            ],
        ]);

        $result = file_get_contents($server_url, false, $context);

        return redirect()->route('logs.index', ['server_id' => $server_id])
            ->with('success', 'Log file deleted successfully');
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
