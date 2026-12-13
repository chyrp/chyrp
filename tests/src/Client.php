<?php

namespace Chyrp\Tests;

/**
 * A small HTTP client with its own cookie jar, so each client is one browser session.
 */
final class Client
{
    private \CurlHandle $curl;

    public function __construct(private string $base)
    {
        $this->base = rtrim($base, "/");
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_COOKIEFILE => "",          # in-memory cookie jar
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERAGENT => "Chyrp HTTP tests",
        ]);
    }

    public function url(string $path): string
    {
        return preg_match("~^https?://~", $path) ? $path : $this->base."/".ltrim($path, "/");
    }

    public function get(string $path): Response
    {
        return $this->send($path, ["CURLOPT_HTTPGET" => true]);
    }

    /** @param array<string, string|\CURLFile> $fields Sent as multipart/form-data. */
    public function post(string $path, array $fields): Response
    {
        return $this->send($path, ["CURLOPT_POST" => true, "CURLOPT_POSTFIELDS" => $fields]);
    }

    /** Sends a raw body, e.g. an XML-RPC request. */
    public function postRaw(string $path, string $body, string $contentType): Response
    {
        return $this->send($path, ["CURLOPT_POST" => true, "CURLOPT_POSTFIELDS" => $body,
                                   "CURLOPT_HTTPHEADER" => ["Content-Type: $contentType"]]);
    }

    /** Puts a cookie in this client's jar, as if someone had planted it in the browser. */
    public function plantCookie(string $name, string $value): void
    {
        $host = parse_url($this->base, PHP_URL_HOST);
        curl_setopt($this->curl, CURLOPT_COOKIELIST, "Set-Cookie: $name=$value; domain=$host; path=/");
    }

    /** @return string[] The values of every cookie with this name in the jar. */
    public function cookies(string $name): array
    {
        $values = [];
        foreach (curl_getinfo($this->curl, CURLINFO_COOKIELIST) as $line) {
            $fields = explode("\t", $line);
            if (($fields[5] ?? null) === $name)
                $values[] = $fields[6] ?? "";
        }
        return $values;
    }

    /** Follows a redirect response with a GET, as a browser would after a form POST. */
    public function follow(Response $response): Response
    {
        $location = $response->header("location");
        if ($location === null)
            throw new \RuntimeException("Response {$response->status} has no Location header.");
        return $this->get($location);
    }

    /** @param array<string, mixed> $options */
    private function send(string $path, array $options): Response
    {
        $url = $this->url($path);
        # Reset per-request options left over from a previous request.
        curl_setopt_array($this->curl, [CURLOPT_URL => $url, CURLOPT_HTTPGET => true, CURLOPT_HTTPHEADER => []]);
        foreach ($options as $name => $value)
            curl_setopt($this->curl, constant($name), $value);

        $raw = curl_exec($this->curl);
        if ($raw === false)
            throw new \RuntimeException("Request to $url failed: ".curl_error($this->curl));

        $headerSize = curl_getinfo($this->curl, CURLINFO_HEADER_SIZE);
        return new Response(
            $url,
            curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE),
            substr($raw, 0, $headerSize),
            substr($raw, $headerSize),
        );
    }
}
