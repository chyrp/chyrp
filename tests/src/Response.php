<?php

namespace Chyrp\Tests;

final class Response {
    /** @var array<string, string[]> Every value of each header, by lower-cased name. */
    private array $headers = [];

    public function __construct(
        public readonly string $url,
        public readonly int $status,
        string $raw_headers,
        public readonly string $body,
    ) {
        foreach (preg_split("/\r?\n/", $raw_headers) as $line)
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $this->headers[strtolower(trim($name))][] = trim($value);
            }
    }

    /** The last value of a header. */
    public function header(string $name): ?string {
        $values = $this->headers(strtolower($name));
        return $values ? end($values) : null;
    }

    /** @return string[] Every value of a header, such as each Set-Cookie. */
    public function headers(string $name): array {
        return $this->headers[strtolower($name)] ?? [];
    }

    /** PHP errors, warnings and notices printed into the page. */
    public function phpErrors(): array {
        preg_match_all('~<b>(?:Fatal error|Parse error|Warning|Notice|Deprecated)</b>:.*?(?:<br />|$)|Uncaught [A-Za-z\\\\]+.*~m',
                       $this->body, $matches);
        return array_map(fn($m) => trim(strip_tags($m)), $matches[0]);
    }

    /** The value of the first <input name="$name"> in the page. */
    public function inputValue(string $name): ?string {
        if (preg_match('~<input[^>]*\bname="'.preg_quote($name, '~').'"[^>]*\bvalue="([^"]*)"~', $this->body, $m) or
            preg_match('~<input[^>]*\bvalue="([^"]*)"[^>]*\bname="'.preg_quote($name, '~').'"~', $this->body, $m))
            return html_entity_decode($m[1], ENT_QUOTES);
        return null;
    }
}
