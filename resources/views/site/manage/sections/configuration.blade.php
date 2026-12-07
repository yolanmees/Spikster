@php
    $site ??= \App\Models\Site::where('site_id', $site_id)->firstOrFail();
@endphp

<div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="info" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Basic Information
            </div>
        </x-slot>
        <div class="space-y-4">
            <div>
                <label class="block mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">Domain:</label>
                <input type="text" placeholder="e.g. domain.tld" id="sitedomain" autocomplete="off"
                    class="w-full px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all" />
            </div>
            <button type="button" id="updateSite"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg transform hover:scale-105 active:scale-95 transition-all duration-200">
                Update Site
            </button>
        </div>
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="info" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Customer
            </div>
        </x-slot>
        @livewire('site.site-transfer', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Domain preference
            </div>
        </x-slot>
        @livewire('site.canonical-host', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Request filter
            </div>
        </x-slot>
        @livewire('site.waf-filter', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Preview site
            </div>
        </x-slot>
        @livewire('site.preview-url', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Bandwidth
            </div>
        </x-slot>
        @livewire('site.bandwidth', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="check" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Certificate check
            </div>
        </x-slot>
        @livewire('site.certificate-verification', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Document root
            </div>
        </x-slot>
        @livewire('site.document-root', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Index file order
            </div>
        </x-slot>
        @livewire('site.index-order', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Rewrite rules
            </div>
        </x-slot>
        @livewire('site.rewrite-rules', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Config files
            </div>
        </x-slot>
        @livewire('site.config-files', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="folder" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Copy or move file
            </div>
        </x-slot>
        @livewire('site.file-transfer', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                HTTP headers
            </div>
        </x-slot>
        @livewire('site.http-headers', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Nginx directives
            </div>
        </x-slot>
        @livewire('site.nginx-directives', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                CORS
            </div>
        </x-slot>
        @livewire('site.cors', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                MIME types
            </div>
        </x-slot>
        @livewire('site.mime-types', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Upload limit
            </div>
        </x-slot>
        @livewire('site.nginx-upload-limit', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Request timeout
            </div>
        </x-slot>
        @livewire('site.request-timeout', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Proxy headers
            </div>
        </x-slot>
        @livewire('site.proxy-headers', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Reverse proxy
            </div>
        </x-slot>
        @livewire('site.reverse-proxy', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                HTTP/2
            </div>
        </x-slot>
        @livewire('site.http2', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                HTTP/3
            </div>
        </x-slot>
        @livewire('site.http3', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Caching and compression
            </div>
        </x-slot>
        @livewire('site.compression', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="globe" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Full page cache
            </div>
        </x-slot>
        @livewire('site.page-cache', ['site' => $site])
    </x-card>

    <x-card size="md" dark="false">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="plus" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Aliases
            </div>
        </x-slot>
        <div class="space-y-4">
            <div>
                <p class="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">Add alias:</p>
                <p class="mb-2 text-xs text-zinc-500 dark:text-zinc-400">Use a host name or a wildcard one level below a domain, for example *.domain.tld.</p>
                <div class="flex gap-2">
                    <input type="text" placeholder="e.g. www.domain.tld or *.domain.tld" id="siteaddalias" autocomplete="off"
                        class="flex-1 px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all" />
                    <button type="button" id="siteaddaliassubmit"
                        class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white rounded-lg transform hover:scale-105 active:scale-95 transition-all">
                        <x-icon icon="plus" class="h-5 w-5" />
                    </button>
                </div>
            </div>
            <div>
                <p class="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">Current aliases:</p>
                <div id="sitealiaseslist" class="flex flex-wrap gap-2"></div>
            </div>
        </div>
    </x-card>

    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Runtime Tools
            </div>
        </x-slot>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div>
                <p class="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">PHP-FPM version:</p>
                <div class="flex gap-2">
                    <select id="sitephpver"
                        class="flex-1 px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all">
                        <option value="8.3" id="php83">8.3</option>
                        <option value="8.2" id="php82">8.2</option>
                        <option value="8.1" id="php81">8.1</option>
                        <option value="8.0" id="php80">8.0</option>
                        <option value="7.4" id="php74">7.4</option>
                    </select>
                    <button type="button" id="sitephpversubmit"
                        class="px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white rounded-lg transform hover:scale-105 active:scale-95 transition-all">
                        Save
                    </button>
                </div>
            </div>
            <div>
                <p class="mb-2 text-sm font-medium text-zinc-700 dark:text-zinc-300">Supervisor script:</p>
                <input type="text" id="sitesupervisor" autocomplete="off"
                    class="w-full px-4 py-2.5 rounded-lg border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-800 text-zinc-950 dark:text-white focus:ring-2 focus:ring-purple-700 focus:border-transparent transition-all mb-3" />
                <button type="button" id="sitesupervisorupdate"
                    class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg transform hover:scale-105 active:scale-95 transition-all">
                    Update Supervisor
                </button>
            </div>
        </div>
    </x-card>

    {{-- Nginx Config Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="server" class="h-5 w-5 text-zinc-700 dark:text-zinc-300" />
                Custom Nginx Config
            </div>
        </x-slot>
        <div class="space-y-4">
            <p class="text-sm text-zinc-500 dark:text-zinc-400">
                Custom nginx rules are included in the site's vhost. Changes are syntax-checked before reload.
            </p>
            <div id="nginxeditor" style="height:250px;width:100%;border-radius:0.5rem;overflow:hidden;border:1px solid #e4e4e7;"></div>
            <button type="button" id="sitenginxsubmit"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2.5 bg-zinc-950 hover:bg-zinc-800 dark:bg-white dark:text-zinc-950 dark:hover:bg-zinc-100 text-white font-semibold rounded-lg transform hover:scale-105 active:scale-95 transition-all">
                Update Nginx Config
            </button>
        </div>
    </x-card>

    {{-- PHP Settings Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                PHP Settings
            </div>
        </x-slot>
        @livewire('site.php-settings', ['siteId' => $site_id])
    </x-card>

    {{-- OPcache Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                OPcache
            </div>
        </x-slot>
        @livewire('site.opcache', ['siteId' => $site_id])
    </x-card>

    {{-- PHP FPM restart Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                PHP FPM restart
            </div>
        </x-slot>
        @livewire('site.php-fpm-reload', ['siteId' => $site_id])
    </x-card>

    {{-- Environment variables Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Environment variables
            </div>
        </x-slot>
        @livewire('site.env-variables', ['siteId' => $site_id])
    </x-card>

    {{-- Composer Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Composer
            </div>
        </x-slot>
        @livewire('site.composer', ['siteId' => $site_id])
    </x-card>

    {{-- Node.js runtime Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Node.js runtime
            </div>
        </x-slot>
        @livewire('site.node-runtime', ['siteId' => $site_id])
    </x-card>

    {{-- Python runtime Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Python runtime
            </div>
        </x-slot>
        @livewire('site.python-runtime', ['siteId' => $site_id])
    </x-card>

    {{-- Ruby runtime Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Ruby runtime
            </div>
        </x-slot>
        @livewire('site.ruby-runtime', ['siteId' => $site_id])
    </x-card>

    {{-- .NET runtime Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                .NET runtime
            </div>
        </x-slot>
        @livewire('site.dotnet-runtime', ['siteId' => $site_id])
    </x-card>

    {{-- Queue worker Card --}}
    <x-card size="md" dark="false" class="xl:col-span-2">
        <x-slot name="header">
            <div class="flex items-center gap-2">
                <x-icon icon="cog" class="h-5 w-5 text-purple-700 dark:text-purple-400" />
                Queue worker
            </div>
        </x-slot>
        @livewire('site.queue-worker', ['siteId' => $site_id])
    </x-card>
</div>
