<?php

namespace App\Http\Controllers;

use App\Models\Alias;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ConfController extends Controller
{
    /**
     * Crontab file configuration
     */
    public function cron(string $server_id): Response
    {
        $server = Server::where('server_id', $server_id)->where('status', 1)->firstOrFail();

        $script = (string) Storage::get('cipi/cron.conf');
        if ($server->cron) {
            $script = Str::replaceArray('???', [
                $server->cron,
            ], (string) $script);
        } else {
            $script = Str::replaceArray('???', [
                ' ',
            ], (string) $script);
        }

        return response($script)
            ->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Cipi nginx configuration
     */
    public function panel(): Response
    {
        $server = Server::where('default', 1)->firstOrFail();

        $site = Site::where('server_id', $server->id)->where('panel', 1)->firstOrFail();
        $script = (string) Storage::get('cipi/panel.conf');
        $script = Str::replaceArray('???', [
            $site->domain,
        ], (string) $script);

        return response($script)
            ->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Site host configuration
     */
    public function host(string $site_id): Response
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();

        if ($site->basepath) {
            $basepath = '/home/'.$site->username.'/web/'.$site->basepath;
        } else {
            $basepath = '/home/'.$site->username.'/web';
        }

        $script = (string) Storage::get('cipi/host.conf');
        $script = str_replace('???USER???', $site->username, (string) $script);
        $script = str_replace('???BASE???', $basepath, (string) $script);
        $script = str_replace('???PHP???', $site->php, (string) $script);
        $script = str_replace('???DOMAIN???', $site->domain, (string) $script);

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Nodejs Site host configuration
     */
    public function hostNodeJs(string $site_id): Response
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $script = (string) Storage::get('cipi/host_nodejs.conf');
        $script = str_replace('???USER???', $site->username, $script);
        $script = str_replace('???PORT???', str_pad((string) $site->id, 4, '0', STR_PAD_RIGHT), (string) $script);
        $script = str_replace('???DOMAIN???', $site->domain, (string) $script);

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Site alias configuration
     */
    public function alias(string $alias_id): Response
    {
        $alias = Alias::where('alias_id', $alias_id)->firstOrFail();

        if ($alias->site->basepath) {
            $basepath = '/home/'.$alias->site->username.'/web/'.$alias->site->basepath;
        } else {
            $basepath = '/home/'.$alias->site->username.'/web';
        }

        $script = (string) Storage::get('cipi/host.conf');
        $script = str_replace('???USER???', $alias->site->username, $script);
        $script = str_replace('???BASE???', $basepath, $script);
        $script = str_replace('???PHP???', $alias->site->php, $script);
        $script = str_replace('???DOMAIN???', $alias->domain, $script);

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Site PHP configuration
     */
    public function php(string $site_id): Response
    {
        $site = Site::where('site_id', $site_id)->firstOrFail();

        $script = (string) Storage::get('cipi/php.conf');
        $script = str_replace('???USER???', $site->username, $script);
        $script = str_replace('???PHP???', $site->php, $script);

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Site nginx configuration
     */
    public function nginx(): Response
    {
        $script = Storage::get('cipi/nginx.conf');

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }

    /**
     * Site supervisor configuration
     */
    public function supervisor(): Response
    {
        $script = Storage::get('cipi/supervisor.conf');

        return response($script)->withHeaders(['Content-Type' => 'text/plain']);
    }
}
