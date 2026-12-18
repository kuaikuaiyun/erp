<?php

namespace App\Portals\Operation;

use App\Models\AliExpressSelectionSku;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpFoundation\Response;

final class AliExpressProductImageProxy
{
    private const MAX_BYTES = 12 * 1024 * 1024;
    private const MEDIA_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif'];

    public static function url(?string $source): ?string
    {
        if ($source === null) {
            return null;
        }

        $token = rtrim(strtr(Crypt::encryptString('op-ae-image:'.$source), '+/', '-_'), '=');

        return route('operation.aliexpress-product-library.image', ['token' => $token], false);
    }

    public function respond(string $token): Response
    {
        abort_if(strlen($token) > 5000, 404);
        try {
            $value = Crypt::decryptString(strtr($token, '-_', '+/'));
        } catch (DecryptException) {
            abort(404);
        }

        $prefix = 'op-ae-image:';
        abort_unless(str_starts_with($value, $prefix), 404);
        $source = AliExpressSelectionSku::supplierImageUrl(substr($value, strlen($prefix)));
        abort_if($source === null, 404);

        $deadline = microtime(true) + 12;
        try {
            $upstream = Http::withoutRedirecting()->connectTimeout(4)->timeout(12)
                ->withOptions(['stream' => true, 'read_timeout' => 4])
                ->get($source);
        } catch (\Exception) {
            abort(502);
        }

        $body = $upstream->toPsrResponse()->getBody();
        try {
            abort_unless($upstream->status() === 200, 502);
            abort_if((int) $upstream->header('Content-Length') > self::MAX_BYTES, 502);

            $bytes = '';
            while (!$body->eof()) {
                abort_if(microtime(true) >= $deadline, 502);
                try {
                    $chunk = $body->read(65536);
                } catch (\RuntimeException) {
                    abort(502);
                }
                abort_if($chunk === '' && !$body->eof(), 502);
                $bytes .= $chunk;
                abort_if(strlen($bytes) > self::MAX_BYTES, 502);
            }
        } finally {
            $body->close();
        }

        $type = @getimagesizefromstring($bytes)['mime'] ?? null;
        abort_unless(in_array($type, self::MEDIA_TYPES, true), 502);

        return response($bytes, 200, [
            'Content-Type' => $type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
