<?php

namespace App\Portals\Assistant;

use DateTimeImmutable;
use RuntimeException;

class MailboxVerificationCodeService
{
    private const MICROSOFT_DOMAINS = ['outlook.com', 'hotmail.com', 'live.com', 'office365.com'];

    private const PROVIDERS = [
        'gmail.com' => 'imap.gmail.com',
        'googlemail.com' => 'imap.gmail.com',
        'outlook.com' => 'outlook.office365.com',
        'hotmail.com' => 'outlook.office365.com',
        'live.com' => 'outlook.office365.com',
        'office365.com' => 'outlook.office365.com',
        'qq.com' => 'imap.qq.com',
        'foxmail.com' => 'imap.qq.com',
        '163.com' => 'imap.163.com',
        '126.com' => 'imap.126.com',
        'yeah.net' => 'imap.yeah.net',
        'aliyun.com' => 'imap.aliyun.com',
    ];

    /** @return array{code:string,subject:string,from:string,received_at:?string,excerpt:string,imap_host:string} */
    public function latest(string $email, string $password, ?string $customHost, int $hours): array
    {
        return $this->readLatest($email, $password, $customHost, $hours);
    }

    /** @return array{code:string,subject:string,from:string,received_at:?string,excerpt:string,imap_host:string,account:string} */
    public function latestForwarded(string $targetEmail, int $hours): array
    {
        if (! $this->requiresMicrosoftOAuth($targetEmail)) {
            throw new RuntimeException('目前仅支持查询 Outlook、Hotmail 或 Live 邮箱。');
        }
        $mailbox = strtolower(trim((string) config('services.forwarded_mailbox.address')));
        $password = trim((string) config('services.forwarded_mailbox.password'));
        $host = strtolower(trim((string) config('services.forwarded_mailbox.imap_host')));
        if ($mailbox === '' || $password === '' || $host === '') {
            throw new RuntimeException('统一验证码收件箱尚未配置，请联系管理员填写 163 邮箱 IMAP 授权码。');
        }

        return $this->readLatest($mailbox, $password, $host, $hours, strtolower(trim($targetEmail)));
    }

    public function forwardedMailboxConfigured(): bool
    {
        return trim((string) config('services.forwarded_mailbox.address')) !== ''
            && trim((string) config('services.forwarded_mailbox.password')) !== ''
            && trim((string) config('services.forwarded_mailbox.imap_host')) !== '';
    }

    /** @return array{code:string,subject:string,from:string,received_at:?string,excerpt:string,imap_host:string,account?:string} */
    private function readLatest(string $email, string $password, ?string $customHost, int $hours, ?string $targetEmail = null): array
    {
        $host = $this->resolveHost($email, $customHost);
        $this->assertPublicHost($host);
        $socket = @stream_socket_client(
            'tls://'.$host.':993',
            $errorNumber,
            $errorMessage,
            15,
            STREAM_CLIENT_CONNECT,
            stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'SNI_enabled' => true]])
        );
        if (! is_resource($socket)) {
            throw new RuntimeException('无法连接邮箱服务器，请检查 IMAP 地址或网络。');
        }

        stream_set_timeout($socket, 20);
        try {
            $greeting = fgets($socket);
            if (! is_string($greeting) || ! str_starts_with($greeting, '* OK')) {
                throw new RuntimeException('邮箱服务器没有返回有效的 IMAP 响应。');
            }

            $this->command($socket, 'LOGIN '.$this->quote($email).' '.$this->quote($password), '邮箱账号、密码或授权码不正确。');
            // NetEase mailboxes accept LOGIN first but reject mailbox access as
            // "Unsafe Login" unless third-party clients identify themselves.
            if (in_array($host, ['imap.163.com', 'imap.126.com', 'imap.yeah.net'], true)) {
                $this->command(
                    $socket,
                    'ID ("name" "KKY ERP Mailbox Verification" "version" "1.0" "vendor" "KKY")',
                    '网易邮箱拒绝第三方客户端标识，请稍后重试或检查邮箱安全设置。'
                );
            }
            $this->command($socket, 'EXAMINE INBOX', '无法以只读方式打开收件箱。');
            $since = now()->subHours($hours)->subDay()->locale('en')->format('d-M-Y');
            $search = $this->command($socket, 'UID SEARCH SINCE '.$since, '搜索收件箱失败。');
            preg_match('/^\* SEARCH(?:\s+(.*))?\r?$/mi', $search, $match);
            $uids = array_values(array_filter(array_map('intval', preg_split('/\s+/', trim((string) ($match[1] ?? ''))) ?: [])));
            rsort($uids, SORT_NUMERIC);

            foreach (array_slice($uids, 0, 100) as $uid) {
                $response = $this->command($socket, 'UID FETCH '.$uid.' (BODY.PEEK[])', '读取邮件失败。');
                $rawMessage = $this->literal($response);
                if ($rawMessage === null) {
                    continue;
                }
                $mail = $this->parseMessage($rawMessage);
                $receivedAt = $this->receivedAt($mail['headers']['date'] ?? null);
                if ($receivedAt && $receivedAt->getTimestamp() < now()->subHours($hours)->getTimestamp()) {
                    continue;
                }
                if ($targetEmail !== null && ! $this->messageMatchesTarget($mail, $targetEmail)) {
                    continue;
                }
                $code = $this->extractCode($mail['subject'].'\n'.$mail['text']);
                if ($code === null) {
                    continue;
                }

                return [
                    'code' => $code,
                    'subject' => $mail['subject'] ?: '（无主题）',
                    'from' => $this->decodeHeader((string) ($mail['headers']['from'] ?? '')) ?: '未知发件人',
                    'received_at' => $receivedAt?->format('Y-m-d H:i:s'),
                    'excerpt' => mb_substr(trim(preg_replace('/\s+/u', ' ', $mail['text']) ?? ''), 0, 240),
                    'imap_host' => $host,
                    'account' => $targetEmail,
                ];
            }

            throw new RuntimeException($targetEmail === null
                ? '指定时间范围内没有找到包含验证码的邮件。'
                : '指定时间范围内没有找到该 Outlook 邮箱转发的验证码，请确认已开启自动转发。');
        } finally {
            if (is_resource($socket)) {
                @fwrite($socket, "ZZ99 LOGOUT\r\n");
                fclose($socket);
            }
            $password = '';
        }
    }

    /** @param array{headers:array<string,string>,subject:string,text:string} $mail */
    private function messageMatchesTarget(array $mail, string $targetEmail): bool
    {
        $headers = $mail['headers'];
        $searchable = implode("\n", [
            (string) ($headers['to'] ?? ''),
            (string) ($headers['delivered-to'] ?? ''),
            (string) ($headers['x-original-to'] ?? ''),
            (string) ($headers['resent-to'] ?? ''),
            (string) ($headers['x-forwarded-to'] ?? ''),
            $mail['subject'],
            $mail['text'],
        ]);

        return preg_match('/(?<![A-Z0-9._%+\-])'.preg_quote($targetEmail, '/').'(?![A-Z0-9._%+\-])/iu', $searchable) === 1;
    }

    public function requiresMicrosoftOAuth(string $email): bool
    {
        $domain = strtolower(ltrim((string) strrchr(trim($email), '@'), '@'));

        return in_array($domain, self::MICROSOFT_DOMAINS, true);
    }

    private function resolveHost(string $email, ?string $customHost): string
    {
        if ($customHost !== null && trim($customHost) !== '') {
            return strtolower(trim($customHost));
        }
        $domain = strtolower((string) strrchr($email, '@'));
        $domain = ltrim($domain, '@');
        if (isset(self::PROVIDERS[$domain])) {
            return self::PROVIDERS[$domain];
        }
        if ($domain !== '') {
            return 'imap.'.$domain;
        }

        throw new RuntimeException('无法识别邮箱服务商，请填写自定义 IMAP 地址。');
    }

    private function assertPublicHost(string $host): void
    {
        $addresses = gethostbynamel($host) ?: [];
        if ($addresses === []) {
            throw new RuntimeException('无法解析 IMAP 服务器地址。');
        }
        foreach ($addresses as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('出于安全原因，IMAP 地址不能指向内网或保留地址。');
            }
        }
    }

    /** @param resource $socket */
    private function command($socket, string $command, string $failureMessage): string
    {
        static $sequence = 0;
        $tag = 'A'.str_pad((string) ++$sequence, 4, '0', STR_PAD_LEFT);
        if (@fwrite($socket, $tag.' '.$command."\r\n") === false) {
            throw new RuntimeException('与邮箱服务器的连接已中断。');
        }
        $response = '';
        while (! feof($socket)) {
            $line = fgets($socket);
            if (! is_string($line)) {
                $meta = stream_get_meta_data($socket);
                throw new RuntimeException(($meta['timed_out'] ?? false) ? '邮箱服务器响应超时。' : '读取邮箱服务器响应失败。');
            }
            $response .= $line;
            if (preg_match('/\{(\d+)\}\r?\n$/', $line, $literalMatch)) {
                $remaining = (int) $literalMatch[1];
                while ($remaining > 0) {
                    $chunk = fread($socket, $remaining);
                    if (! is_string($chunk) || $chunk === '') {
                        throw new RuntimeException('读取邮件内容时连接中断。');
                    }
                    $response .= $chunk;
                    $remaining -= strlen($chunk);
                }
            }
            if (preg_match('/^'.preg_quote($tag, '/').'\s+(OK|NO|BAD)\b/i', $line, $status)) {
                if (strtoupper($status[1]) !== 'OK') {
                    throw new RuntimeException($failureMessage);
                }

                return $response;
            }
        }

        throw new RuntimeException('邮箱服务器提前关闭了连接。');
    }

    private function quote(string $value): string
    {
        return '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"';
    }

    private function literal(string $response): ?string
    {
        if (! preg_match('/\{(\d+)\}\r?\n/', $response, $match, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $start = $match[0][1] + strlen($match[0][0]);

        return substr($response, $start, (int) $match[1][0]);
    }

    /** @return array{headers:array<string,string>,subject:string,text:string} */
    private function parseMessage(string $raw): array
    {
        [$headerBlock, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2) ?: [], 2, '');
        $headers = $this->headers($headerBlock);

        return [
            'headers' => $headers,
            'subject' => $this->decodeHeader((string) ($headers['subject'] ?? '')),
            'text' => $this->bodyText($headers, $body),
        ];
    }

    /** @return array<string,string> */
    private function headers(string $block): array
    {
        $block = preg_replace("/\r?\n[ \t]+/", ' ', $block) ?? $block;
        $headers = [];
        foreach (preg_split('/\r?\n/', $block) ?: [] as $line) {
            if (! str_contains($line, ':')) continue;
            [$name, $value] = explode(':', $line, 2);
            $headers[strtolower(trim($name))] = trim($value);
        }

        return $headers;
    }

    /** @param array<string,string> $headers */
    private function bodyText(array $headers, string $body): string
    {
        $contentType = strtolower((string) ($headers['content-type'] ?? 'text/plain'));
        if (str_starts_with($contentType, 'multipart/') && preg_match('/boundary=(?:"([^"]+)"|([^;\s]+))/i', $contentType, $match)) {
            $boundary = $match[1] ?: $match[2];
            $texts = [];
            foreach (explode('--'.$boundary, $body) as $part) {
                $part = trim($part, "\r\n-");
                if ($part === '') continue;
                [$partHeaders, $partBody] = array_pad(preg_split("/\r?\n\r?\n/", $part, 2) ?: [], 2, '');
                $parsedHeaders = $this->headers($partHeaders);
                $type = strtolower((string) ($parsedHeaders['content-type'] ?? 'text/plain'));
                if (str_contains(strtolower((string) ($parsedHeaders['content-disposition'] ?? '')), 'attachment')) continue;
                $texts[] = $this->bodyText($parsedHeaders, $partBody);
            }

            return trim(implode("\n", array_filter($texts)));
        }

        $encoding = strtolower((string) ($headers['content-transfer-encoding'] ?? ''));
        $decoded = match ($encoding) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body) ?? '', true) ?: '',
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };
        if (preg_match('/charset=(?:"([^"]+)"|([^;\s]+))/i', (string) ($headers['content-type'] ?? ''), $charsetMatch)) {
            $charset = $charsetMatch[1] ?: $charsetMatch[2];
            if ($charset && strcasecmp($charset, 'utf-8') !== 0) {
                $decoded = mb_convert_encoding($decoded, 'UTF-8', $charset);
            }
        }
        if (str_contains($contentType, 'text/html')) {
            $decoded = html_entity_decode(strip_tags($decoded), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim($decoded);
    }

    private function decodeHeader(string $value): string
    {
        return trim((string) @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8'));
    }

    private function receivedAt(?string $value): ?DateTimeImmutable
    {
        if (! $value) return null;
        try {
            return (new DateTimeImmutable($value))->setTimezone(new \DateTimeZone('Asia/Shanghai'));
        } catch (\Throwable) {
            return null;
        }
    }

    public function extractCode(string $content): ?string
    {
        $content = html_entity_decode($content, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $patterns = [
            '/(?:验证码|校验码|动态码|确认码|verification\s*code|security\s*code|one[- ]time\s*(?:password|code)|OTP)[^\pL\pN]{0,24}([A-Z0-9]{4,8})/iu',
            '/\b([0-9]{6,8})\b/u',
        ];
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $content, $match)) return strtoupper($match[1]);
        }

        return null;
    }
}
