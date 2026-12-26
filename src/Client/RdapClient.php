<?php

namespace Helge\Client;

class RdapClient implements RdapClientInterface
{
    protected int $timeout;
    protected string $userAgent;
    protected ?string $response = null;
    protected ?int $statusCode = null;

    public function __construct(int $timeout = 10, string $userAgent = 'helgesverre/domain-availability')
    {
        $this->timeout = $timeout;
        $this->userAgent = $userAgent;
    }

    public function query(string $endpoint, string $domain): int
    {
        $this->response = null;
        $this->statusCode = null;

        $url = rtrim($endpoint, '/') . '/domain/' . rawurlencode(strtolower(trim($domain)));

        if (function_exists('curl_init')) {
            return $this->queryWithCurl($url);
        }

        return $this->queryWithStreams($url);
    }

    protected function queryWithCurl(string $url): int
    {
        $ch = curl_init($url);
        if ($ch === false) {
            throw new \RuntimeException('Failed to initialize cURL session');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_TIMEOUT => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_HTTPHEADER => [
                'Accept: application/rdap+json, application/json',
            ],
            CURLOPT_USERAGENT => $this->userAgent,
        ]);

        $body = curl_exec($ch);
        if ($body === false) {
            $error = curl_error($ch);
            throw new \RuntimeException('RDAP request failed: ' . $error);
        }

        $statusCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        $this->response = is_string($body) ? $body : null;
        $this->statusCode = $statusCode;

        return $statusCode;
    }

    protected function queryWithStreams(string $url): int
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => "Accept: application/rdap+json, application/json\r\nUser-Agent: {$this->userAgent}\r\n",
                'timeout' => $this->timeout,
                'ignore_errors' => true,
                'follow_location' => 1,
                'max_redirects' => 5,
            ],
        ]);

        $stream = @fopen($url, 'rb', false, $context);
        if ($stream === false) {
            throw new \RuntimeException('RDAP request failed for URL: ' . $url);
        }

        $body = stream_get_contents($stream);
        $meta = stream_get_meta_data($stream);
        fclose($stream);

        if ($body === false) {
            throw new \RuntimeException('RDAP request failed for URL: ' . $url);
        }

        $statusCode = 0;
        $headers = $meta['wrapper_data'] ?? [];
        if (is_array($headers)) {
            foreach ($headers as $headerLine) {
                if (is_string($headerLine) && preg_match('#^HTTP/\S+\s+(\d{3})#i', $headerLine, $matches)) {
                    $statusCode = (int) $matches[1];
                }
            }
        }

        $this->response = $body;
        $this->statusCode = $statusCode;

        return $statusCode;
    }

    public function getResponse(): ?string
    {
        return $this->response;
    }

    public function getStatusCode(): ?int
    {
        return $this->statusCode;
    }
}
