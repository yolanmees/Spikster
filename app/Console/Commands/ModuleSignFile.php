<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ModuleSignFile extends Command
{
    protected $signature = 'module:sign-file {--path= : Path to catalog file} {--out= : Output signature file path}';

    protected $description = 'Create a detached Ed25519 signature for a catalog file';

    public function handle(): int
    {
        $path = (string) $this->option('path');
        $out = (string) $this->option('out');

        if ($path === '' || ! File::exists($path)) {
            $this->error('File not found.');

            return self::FAILURE;
        }

        $secretKey = (string) getenv('SPIKSTER_SIGNING_SECRET_KEY');

        if ($secretKey === '') {
            $this->error('Signing key not configured. Set SPIKSTER_SIGNING_SECRET_KEY.');

            return self::FAILURE;
        }

        $secretKeyBin = base64_decode($secretKey, true);

        if ($secretKeyBin === false || strlen($secretKeyBin) !== SODIUM_CRYPTO_SIGN_SECRETKEYBYTES) {
            $this->error('Invalid signing key.');

            return self::FAILURE;
        }

        $content = File::get($path);
        $signature = sodium_crypto_sign_detached($content, $secretKeyBin);
        $encoded = base64_encode($signature);

        $outPath = $out !== '' ? $out : $path.'.sig';

        File::put($outPath, $encoded);

        $this->info(sprintf('Wrote signature to %s.', $outPath));

        return self::SUCCESS;
    }
}
